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
            'workflow_step_claims',
            function (Blueprint $table): void {

                $table->id();

                $table->foreignId('workflow_instance_step_id')
                    ->constrained('workflow_instance_steps')
                    ->cascadeOnDelete();

                $table->foreignId('user_id')
                    ->constrained('users')
                    ->cascadeOnDelete();

                $table->timestamp('claimed_at');

                $table->timestamp('released_at')
                    ->nullable();

                $table->timestamps();

                $table->unique([
                    'workflow_instance_step_id',
                    'user_id',
                ]);

                $table->index([
                    'workflow_instance_step_id',
                    'released_at',
                ]);
            }
        );
    }


    public function down(): void
    {
        Schema::dropIfExists('workflow_step_claims');
    }
};
