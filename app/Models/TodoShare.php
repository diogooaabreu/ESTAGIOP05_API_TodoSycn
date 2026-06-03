<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TodoShare extends Model
{
    protected $fillable = ['todo_id', 'shared_with_user_id'];

    public function todo()
    {
        return $this->belongsTo(Todo::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'shared_with_user_id');
    }
}
