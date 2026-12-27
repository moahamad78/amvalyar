<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_instance_nodes', function (Blueprint $table): void {
            $table->json('configuration')
                ->nullable()
                ->after('label');
        });
    }

    public function down(): void
    {
        Schema::table('workflow_instance_nodes', function (Blueprint $table): void {
            $table->dropColumn('configuration');
        });
    }
};
