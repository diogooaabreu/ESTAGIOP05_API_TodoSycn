<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Todo extends Model
{
    protected $fillable = [
        'user_id', 'task', 'description',
        'is_recurring', 'recurring_days', 'is_completed'
    ];

    protected $casts = [
        'is_recurring'  => 'boolean',
        'is_completed'  => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function shares()
    {
        return $this->hasMany(TodoShare::class);
    }

    public function sharedWithUsers()
    {
        return $this->belongsToMany(User::class, 'todo_shares', 'todo_id', 'shared_with_user_id');
    }

    public function completions()
    {
        return $this->hasMany(TodoCompletion::class);
    }

    public function getRecurringDaysArray(): array
    {
        if (empty($this->recurring_days)) return [];
        return array_map('intval', explode(',', $this->recurring_days));
    }

    public function isCompletedTodayByUser(int $userId): bool
    {
        return $this->completions()
            ->where('user_id', $userId)
            ->whereDate('completed_at', today())
            ->exists();
    }

    public function lastSevenDays(int $userId): array
    {
        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i);
            $days[] = [
                'date' => $date->toDateString(),
                'label' => $date->locale('pt')->isoFormat('ddd'),
                'done'  => $this->completions()
                    ->where('user_id', $userId)
                    ->whereDate('completed_at', $date)
                    ->exists(),
            ];
        }
        return $days;
    }

    public function statsForUser(int $userId): array
    {
        $completions = $this->completions()->where('user_id', $userId);
        return [
            'this_week'  => (clone $completions)->whereBetween('completed_at', [
                \Carbon\Carbon::now()->startOfWeek(),
                \Carbon\Carbon::now()->endOfWeek(),
            ])->count(),
            'this_month' => (clone $completions)->whereMonth('completed_at', now()->month)->count(),
            'total'      => (clone $completions)->count(),
        ];
    }
    public function fullHistory(int $userId): array
    {
        $completions = $this->completions()
            ->where('user_id', $userId)
            ->orderBy('completed_at', 'desc')
            ->get()
            ->groupBy(fn($c) => \Carbon\Carbon::parse($c->completed_at)->format('Y-m'));

        $history = [];
        foreach ($completions as $mesKey => $items) {
            $history[] = [
                'mes'   => \Carbon\Carbon::parse($mesKey . '-01')->locale('pt')->isoFormat('MMMM YYYY'),
                'total' => $items->count(),
                'dias'  => $items->map(fn($c) => \Carbon\Carbon::parse($c->completed_at)->day)->toArray(),
            ];
        }

        return $history;
    }
}
