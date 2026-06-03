<?php
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TodoController;
use Illuminate\Support\Facades\Route;

// Rotas públicas (sem token)
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

// Rotas protegidas (precisam de token Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me',      [AuthController::class, 'me']);

    Route::get('/todos',                          [TodoController::class, 'index']);
    Route::post('/todos',                         [TodoController::class, 'store']);
    Route::get('/todos/{id}',                     [TodoController::class, 'show']);
    Route::put('/todos/{id}',                     [TodoController::class, 'update']);
    Route::delete('/todos/{id}',                  [TodoController::class, 'destroy']);
    Route::post('/todos/{id}/toggle',             [TodoController::class, 'toggle']);
    Route::post('/todos/{id}/share',              [TodoController::class, 'share']);
    Route::delete('/todos/{id}/share/{userId}',   [TodoController::class, 'removeShare']);
});
