<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflows', function (Blueprint $table): void {
            $table->string('designer_mode', 20)
                ->default('linear')
                ->after('description');

            $table->json('canvas_viewport')
                ->nullable()
                ->after('designer_mode');
        });

        Schema::create('workflow_graph_nodes', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('workflow_id')
                ->constrained()
                ->cascadeOnDelete();

            // A business node points to an existing, auditable workflow step.
            // Start/end nodes deliberately have no step.
            $table->foreignId('workflow_step_id')
                ->nullable()
                ->constrained('workflow_steps')
                ->nullOnDelete();

            $table->string('node_key', 100);
            $table->string('node_type', 50);
            $table->string('label', 255)->nullable();
            $table->integer('position_x')->default(0);
            $table->integer('position_y')->default(0);
            $table->string('lane_key', 100)->nullable();
            $table->json('configuration')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['workflow_id', 'node_key']);
            $table->unique(['workflow_id', 'workflow_step_id']);
            $table->index(['workflow_id', 'node_type', 'is_active']);
        });

        Schema::create('workflow_graph_edges', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('workflow_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('source_node_id')
                ->constrained('workflow_graph_nodes')
                ->cascadeOnDelete();

            $table->foreignId('target_node_id')
                ->constrained('workflow_graph_nodes')
                ->cascadeOnDelete();

            $table->string('transition_key', 80)->default('default');
            $table->string('label', 255)->nullable();
            $table->json('conditions')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique([
                'workflow_id',
                'source_node_id',
                'target_node_id',
                'transition_key',
            ], 'workflow_graph_edges_unique_transition');
            $table->index(['workflow_id', 'source_node_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_graph_edges');
        Schema::dropIfExists('workflow_graph_nodes');

        Schema::table('workflows', function (Blueprint $table): void {
            $table->dropColumn(['designer_mode', 'canvas_viewport']);
        });
    }
};
