<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_instance_steps', function (Blueprint $table): void {
            $table->timestamp('reminded_at')
                ->nullable()
                ->after('due_at');

            $table->timestamp('escalated_at')
                ->nullable()
                ->after('reminded_at');
        });
    }

    public function down(): void
    {
        Schema::table('workflow_instance_steps', function (Blueprint $table): void {
            $table->dropColumn(['reminded_at', 'escalated_at']);
        });
    }
};
