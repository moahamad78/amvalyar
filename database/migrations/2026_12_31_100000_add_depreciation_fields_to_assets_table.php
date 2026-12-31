<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            if (! Schema::hasColumn('assets', 'useful_life_years')) {
                $table->unsignedSmallInteger('useful_life_years')
                    ->nullable()
                    ->after('acquisition_document_number');
            }
            if (! Schema::hasColumn('assets', 'salvage_value')) {
                $table->decimal('salvage_value', 18, 2)
                    ->default(0)
                    ->after('useful_life_years');
            }
            if (! Schema::hasColumn('assets', 'depreciation_start_date')) {
                $table->date('depreciation_start_date')
                    ->nullable()
                    ->after('salvage_value');
            }
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $columns = [];
            foreach (['useful_life_years', 'salvage_value', 'depreciation_start_date'] as $column) {
                if (Schema::hasColumn('assets', $column)) {
                    $columns[] = $column;
                }
            }
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
