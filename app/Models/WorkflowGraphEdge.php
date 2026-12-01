<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class WorkflowGraphEdge extends Model
{
    protected $fillable = [
        'workflow_id',
        'source_node_id',
        'target_node_id',
        'transition_key',
        'label',
        'conditions',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'conditions' => 'array',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(WorkflowGraphNode::class, 'source_node_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(WorkflowGraphNode::class, 'target_node_id');
    }
}
