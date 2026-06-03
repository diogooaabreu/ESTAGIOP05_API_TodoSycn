<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TodoCompletion extends Model
{
    protected $fillable = ['todo_id', 'user_id', 'completed_at'];

    protected $casts = ['completed_at' => 'date'];

    public function todo()
    {
        return $this->belongsTo(Todo::class);
    }
}
