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
            $table->timestamp('published_at')
                ->nullable()
                ->after('is_default');

            $table->unsignedBigInteger('published_by')
                ->nullable()
                ->after('published_at');

            $table->unsignedInteger('graph_revision')
                ->default(0)
                ->after('published_by');
        });
    }

    public function down(): void
    {
        Schema::table('workflows', function (Blueprint $table): void {
            $table->dropColumn(['published_at', 'published_by', 'graph_revision']);
        });
    }
};
