<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A help-desk request sent in by a client site. It waits here until an
 * admin accepts it (which creates the real Task) or rejects it.
 */
class ClientRequest extends Model
{
    public const STATUSES = ['Pending', 'Accepted', 'Rejected'];

    protected $fillable = [
        'customer_id',
        'title',
        'task_type',
        'priority',
        'description',
        'requester_name',
        'requester_email',
        'requester_phone',
        'page_url',
        'status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
        'task_id',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ClientRequestAttachment::class);
    }

    /**
     * The client-facing progress label. Internal details (who's working on
     * it, cannot-complete reasons) stay inside the task manager.
     */
    public function progressLabel(): string
    {
        if ($this->status !== 'Accepted') {
            return $this->status === 'Pending' ? 'Pending Review' : 'Rejected';
        }

        $task = $this->task;

        if (! $task) {
            return 'Closed';
        }

        return match ($task->status) {
            'Done' => 'Completed',
            'In Progress', 'Paused' => 'In Progress',
            'Undone' => 'On Hold',
            default => $task->assigned_staff_id ? 'Assigned' : 'Accepted',
        };
    }
}
