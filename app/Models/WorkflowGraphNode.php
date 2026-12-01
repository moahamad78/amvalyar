<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class WorkflowGraphNode extends Model
{
    protected $fillable = [
        'workflow_id',
        'workflow_step_id',
        'node_key',
        'node_type',
        'label',
        'position_x',
        'position_y',
        'lane_key',
        'configuration',
        'is_active',
    ];

    protected $casts = [
        'position_x' => 'integer',
        'position_y' => 'integer',
        'configuration' => 'array',
        'is_active' => 'boolean',
    ];

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function workflowStep(): BelongsTo
    {
        return $this->belongsTo(WorkflowStep::class);
    }

    public function outgoingEdges(): HasMany
    {
        return $this->hasMany(WorkflowGraphEdge::class, 'source_node_id');
    }

    public function incomingEdges(): HasMany
    {
        return $this->hasMany(WorkflowGraphEdge::class, 'target_node_id');
    }
}
