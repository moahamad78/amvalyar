<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * نسخهٔ ثابت یک گره از بوم طراحی برای نمونهٔ درخواست.
 *
 * ویرایش بعدی استودیو روی گراف طراحی اثر می‌گذارد، نه روی درخواست در جریان.
 */
final class WorkflowInstanceNode extends Model
{
    protected $fillable = [
        'workflow_instance_id',
        'workflow_instance_step_id',
        'workflow_graph_node_id',
        'node_key',
        'node_type',
        'label',
        'configuration',
        'sort_order',
    ];

    protected $casts = [
        'workflow_instance_step_id' => 'integer',
        'workflow_graph_node_id' => 'integer',
        'configuration' => 'array',
        'sort_order' => 'integer',
    ];


    public function instance(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowInstance::class,
            'workflow_instance_id'
        );
    }


    public function step(): BelongsTo
    {
        return $this->belongsTo(
            WorkflowInstanceStep::class,
            'workflow_instance_step_id'
        );
    }


    public function outgoingEdges(): HasMany
    {
        return $this->hasMany(
            WorkflowInstanceEdge::class,
            'source_node_id'
        );
    }


    public function incomingEdges(): HasMany
    {
        return $this->hasMany(
            WorkflowInstanceEdge::class,
            'target_node_id'
        );
    }
}
