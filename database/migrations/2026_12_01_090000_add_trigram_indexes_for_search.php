<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Search columns are queried with whereLike(..., caseSensitive: false), which
 * becomes ILIKE '%term%' on PostgreSQL. A btree index cannot serve a leading
 * wildcard, so those filters degrade into a sequential scan as the tables grow.
 * pg_trgm GIN indexes make the same ILIKE queries index-backed.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: list<string>}> */
    private array $targets = [
        ['assets', ['title', 'asset_code', 'inventory_code', 'serial_number']],
        ['employees', ['display_name', 'personnel_code', 'job_title']],
        ['users', ['name']],
        ['support_tickets', ['tracking_code', 'name', 'mobile', 'organization']],
        ['work_orders', ['external_provider_name']],
    ];

    public function up(): void
    {
        if (! $this->isPostgres()) {
            return;
        }

        try {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        } catch (\Throwable $exception) {
            // Without the extension gin_trgm_ops cannot be used. The app keeps
            // working with plain ILIKE; the indexes are a performance layer.
            Log::warning('pg_trgm is unavailable; skipping trigram search indexes.', [
                'exception' => $exception->getMessage(),
            ]);

            return;
        }

        foreach ($this->targets as [$table, $columns]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }

                DB::statement(sprintf(
                    'CREATE INDEX IF NOT EXISTS %s ON %s USING gin (%s gin_trgm_ops)',
                    $this->quoted($this->indexName($table, $column)),
                    $this->quoted($table),
                    $this->quoted($column),
                ));
            }
        }
    }

    public function down(): void
    {
        if (! $this->isPostgres()) {
            return;
        }

        foreach ($this->targets as [$table, $columns]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }

                DB::statement(sprintf('DROP INDEX IF EXISTS %s', $this->quoted($this->indexName($table, $column))));
            }
        }
    }

    private function isPostgres(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    private function indexName(string $table, string $column): string
    {
        return $table.'_'.$column.'_trgm_idx';
    }

    private function quoted(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
};
