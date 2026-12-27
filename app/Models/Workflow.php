<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Workflow extends Model
{
    use BelongsToCompany;


    protected $fillable = [

        'company_id',
        'name',
        'code',
        'process_type',
        'description',
        'designer_mode',
        'canvas_viewport',
        'is_active',
        'is_default',
        'published_at',
        'published_by',
        'graph_revision',
        'version',
        'created_by',
        'updated_by',
    ];


    protected $casts = [

        'is_active' =>
            'boolean',

        'is_default' =>
            'boolean',

        'version' =>
            'integer',

        'published_at' =>
            'datetime',

        'published_by' =>
            'integer',

        'graph_revision' =>
            'integer',

        'canvas_viewport' =>
            'array',
    ];


    public function company(): BelongsTo
    {
        return $this->belongsTo(
            Company::class
        );
    }


    public function steps(): HasMany
    {
        return $this->hasMany(
            WorkflowStep::class
        )
        ->orderBy('sort_order')
        ->orderBy('id');
    }


    public function activeSteps(): HasMany
    {
        return $this->steps()
            ->where(
                'is_active',
            true
        );
    }


    /**
     * Persisted nodes for the visual Studio canvas. These are intentionally
     * separate from the runtime step list while graph execution is introduced
     * in a backwards-compatible release.
     */
    public function graphNodes(): HasMany
    {
        return $this->hasMany(WorkflowGraphNode::class);
    }


    public function graphEdges(): HasMany
    {
        return $this->hasMany(WorkflowGraphEdge::class);
    }


    /**
     * Workflow instances keep their own step snapshot, so historical and
     * in-flight requests remain stable even when the designer changes.
     */
    public function instances(): HasMany
    {
        return $this->hasMany(
            WorkflowInstance::class
        );
    }


    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }


    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'updated_by'
        );
    }
}
