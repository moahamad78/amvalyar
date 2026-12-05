<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'workflow_instance_nodes',
            function (Blueprint $table): void {

                $table->id();

                $table->foreignId('workflow_instance_id')
                    ->constrained('workflow_instances')
                    ->cascadeOnDelete();

                /*
                |--------------------------------------------------------------------------
                | Node -> step
                |--------------------------------------------------------------------------
                |
                | Start/end nodes carry no step. Business nodes point at the step row
                | that was copied into this very instance, so later Studio edits can
                | never re-point a running request at another stage.
                |
                */

                $table->foreignId('workflow_instance_step_id')
                    ->nullable()
                    ->constrained('workflow_instance_steps')
                    ->cascadeOnDelete();

                $table->unsignedBigInteger('workflow_graph_node_id')
                    ->nullable();

                $table->string('node_key', 100);
                $table->string('node_type', 50);
                $table->string('label', 255)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique([
                    'workflow_instance_id',
                    'node_key',
                ]);

                $table->index([
                    'workflow_instance_id',
                    'node_type',
                ]);

                $table->index('workflow_instance_step_id');
            }
        );

        Schema::create(
            'workflow_instance_edges',
            function (Blueprint $table): void {

                $table->id();

                $table->foreignId('workflow_instance_id')
                    ->constrained('workflow_instances')
                    ->cascadeOnDelete();

                $table->foreignId('source_node_id')
                    ->constrained('workflow_instance_nodes')
                    ->cascadeOnDelete();

                $table->foreignId('target_node_id')
                    ->constrained('workflow_instance_nodes')
                    ->cascadeOnDelete();

                $table->string('transition_key', 80)
                    ->default('default');

                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(
                    [
                        'workflow_instance_id',
                        'source_node_id',
                        'sort_order',
                    ],
                    'workflow_instance_edges_source_index'
                );
            }
        );
    }


    public function down(): void
    {
        Schema::dropIfExists('workflow_instance_edges');
        Schema::dropIfExists('workflow_instance_nodes');
    }
};
