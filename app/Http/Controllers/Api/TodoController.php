<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Todo;
use App\Models\TodoCompletion;
use App\Models\TodoShare;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TodoController extends Controller
{
    // GET /api/todos — lista todas as tarefas (próprias + partilhadas)
    public function index()
    {
        $userId = Auth::id();

        $myTodos = Todo::where('user_id', $userId)->latest()->get()
            ->map(fn($todo) => $this->formatTodo($todo, $userId));

        $sharedTodos = Todo::whereHas('shares', fn($q) =>
        $q->where('shared_with_user_id', $userId)
        )->with('user')->latest()->get()
            ->map(fn($todo) => $this->formatTodo($todo, $userId, shared: true));

        return response()->json([
            'my_todos'     => $myTodos,
            'shared_todos' => $sharedTodos,
        ]);
    }

    // GET /api/todos/{id} — detalhe de uma tarefa
    // GET /api/todos/{id} — detalhe de uma tarefa
    // SUBSTITUI o método show() existente no TodoController.php da API
    public function show(int $id)
    {
        $todo   = Todo::with(['user', 'sharedWithUsers', 'completions'])->findOrFail($id);
        $userId = Auth::id();

        $this->authorizeAccess($todo, $userId);

        return response()->json([
            'todo' => [
                'id'             => $todo->id,
                'user_id'        => $todo->user_id,
                'task'           => $todo->task,
                'description'    => $todo->description,
                'is_recurring'   => $todo->is_recurring,
                'is_completed'   => $todo->is_completed,
                'recurring_days' => $todo->getRecurringDaysArray(),
                'completed_today'=> $todo->isCompletedTodayByUser($userId),
                'shared_with'    => $todo->sharedWithUsers->map(fn($u) => [
                    'id'    => $u->id,
                    'name'  => $u->name,
                    'email' => $u->email,
                ])->toArray(),
                'created_at'     => $todo->created_at,
            ],
            'seven_days' => $todo->lastSevenDays($userId),
            'stats'      => $todo->statsForUser($userId),
            'history'    => $todo->fullHistory($userId),
        ]);
    }


    // POST /api/todos — criar nova tarefa
    public function store(Request $request)
    {
        $request->validate(['task' => 'required|min:3']);

        $todo = Todo::create([
            'user_id'        => Auth::id(),
            'task'           => $request->task,
            'description'    => $request->description ?? '',
            'is_recurring'   => $request->boolean('is_recurring'),
            'recurring_days' => $request->boolean('is_recurring') && $request->filled('recurring_days')
                ? implode(',', $request->recurring_days)
                : null,
        ]);

        return response()->json($todo, 201);
    }

    // PUT /api/todos/{id} — editar tarefa (só o dono)
    public function update(Request $request, int $id)
    {
        $todo = Todo::where('id', $id)->where('user_id', Auth::id())->firstOrFail();

        $request->validate([
            'task'        => 'required|min:3',
            'description' => 'nullable|string|max:500',
        ]);

        $todo->update([
            'task'           => $request->task,
            'description'    => $request->description ?? '',
            'is_recurring'   => $request->boolean('is_recurring'),
            'recurring_days' => $request->boolean('is_recurring') && $request->filled('recurring_days')
                ? implode(',', $request->recurring_days)
                : null,
        ]);

        return response()->json($todo);
    }

    // DELETE /api/todos/{id} — eliminar tarefa (só o dono)
    public function destroy(int $id)
    {
        Todo::where('id', $id)->where('user_id', Auth::id())->firstOrFail()->delete();
        return response()->json(['message' => 'Tarefa eliminada.']);
    }

    // POST /api/todos/{id}/toggle — marcar/desmarcar concluída
    public function toggle(int $id)
    {
        $todo   = Todo::findOrFail($id);
        $userId = Auth::id();

        $isOwner  = $todo->user_id === $userId;
        $isShared = TodoShare::where('todo_id', $id)
            ->where('shared_with_user_id', $userId)->exists();

        if (!$isOwner && !$isShared) {
            return response()->json(['message' => 'Sem permissão.'], 403);
        }

        if ($todo->is_recurring || (!$isOwner && $isShared)) {
            $existing = TodoCompletion::where('todo_id', $id)
                ->where('user_id', $userId)
                ->whereDate('completed_at', today())
                ->first();

            $existing ? $existing->delete()
                : TodoCompletion::create(['todo_id' => $id, 'user_id' => $userId, 'completed_at' => today()]);
        } else {
            $todo->update(['is_completed' => !$todo->is_completed]);
        }

        return response()->json(['completed_today' => $todo->fresh()->isCompletedTodayByUser($userId)]);
    }

    // POST /api/todos/{id}/share — partilhar tarefa
    public function share(Request $request, int $id)
    {
        $todo = Todo::where('id', $id)->where('user_id', Auth::id())->firstOrFail();

        $request->validate(['email' => 'required|email']);

        $user = User::where('email', trim($request->email))->first();

        if (!$user) return response()->json(['message' => 'Utilizador não encontrado.'], 404);
        if ($user->id === Auth::id()) return response()->json(['message' => 'Não podes partilhar contigo próprio.'], 422);

        $exists = TodoShare::where('todo_id', $id)->where('shared_with_user_id', $user->id)->exists();
        if ($exists) return response()->json(['message' => 'Já partilhado com ' . $user->name . '.'], 422);

        TodoShare::create(['todo_id' => $id, 'shared_with_user_id' => $user->id]);

        return response()->json(['message' => 'Partilhado com ' . $user->name . '!']);
    }

    // DELETE /api/todos/{id}/share/{userId} — remover partilha
    public function removeShare(int $id, int $userId)
    {
        Todo::where('id', $id)->where('user_id', Auth::id())->firstOrFail();

        TodoShare::where('todo_id', $id)->where('shared_with_user_id', $userId)->delete();

        return response()->json(['message' => 'Partilha removida.']);
    }

    // ---- Helpers privados ----

    private function formatTodo(Todo $todo, int $userId, bool $shared = false): array
    {
        return [
            'id'             => $todo->id,
            'task'           => $todo->task,
            'description'    => $todo->description,
            'is_recurring'   => $todo->is_recurring,
            'recurring_days' => $todo->getRecurringDaysArray(),
            'is_completed'   => $todo->is_completed,
            'completed_today'=> $todo->is_recurring
                ? $todo->isCompletedTodayByUser($userId)
                : ($shared ? $todo->isCompletedTodayByUser($userId) : $todo->is_completed),
            'seven_days'     => $todo->is_recurring ? $todo->lastSevenDays($userId) : [],
            'owner'          => $shared ? ['name' => $todo->user->name ?? ''] : null,
            'created_at'     => $todo->created_at,
        ];
    }

    private function authorizeAccess(Todo $todo, int $userId): void
    {
        $isOwner  = $todo->user_id === $userId;
        $isShared = $todo->sharedWithUsers->contains('id', $userId);
        if (!$isOwner && !$isShared) abort(403);
    }
}
