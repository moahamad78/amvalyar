<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * یالِ نسخهٔ ثابت گراف برای نمونهٔ درخواست.
 */
final class WorkflowInstanceEdge extends Model
{
    protected $fillable = [
        'workflow_instance_id',
        'source_node_id',
        'target_node_id',
        'transition_key',
        'conditions',
        'sort_order',
    ];

    protected $casts = [
        'source_node_id' => 'integer',
        'target_node_id' => 'integer',
        'conditions' => 'array',
        'sort_order' => 'integer',
    ];


    public function instance(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowInstance::class,
            'workflow_instance_id'
        );
    }


    public function source(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowInstanceNode::class,
            'source_node_id'
        );
    }


    public function target(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowInstanceNode::class,
            'target_node_id'
        );
    }
}
