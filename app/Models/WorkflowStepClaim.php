<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class WorkflowStepClaim extends Model
{
    protected $fillable = [
        'workflow_instance_step_id',
        'user_id',
        'claimed_at',
        'released_at',
    ];

    protected $casts = [
        'claimed_at' => 'datetime',
        'released_at' => 'datetime',
    ];


    public function step(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowInstanceStep::class,
            'workflow_instance_step_id'
        );
    }


    public function user(): BelongsTo
    {
        return $this->belongsTo(
            User::class
        );
    }
}
