<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use BelongsToSchool;

    protected $guarded = [];

    protected $casts = [
        'due_at' => 'datetime',
        'done_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saved(fn (Task $task) => \App\Services\CalendarTasks::push($task));
        static::deleting(fn (Task $task) => \App\Services\CalendarTasks::remove($task));
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
