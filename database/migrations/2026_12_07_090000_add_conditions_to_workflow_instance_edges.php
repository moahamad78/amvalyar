<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'workflow_instance_edges',
            function (Blueprint $table): void {

                /*
                 * شرط یال در snapshot همان درخواست کپی می‌شود تا ویرایش بعدی
                 * بوم، مسیر درخواست‌های در جریان را عوض نکند.
                 */

                $table->json('conditions')
                    ->nullable()
                    ->after('transition_key');
            }
        );
    }


    public function down(): void
    {
        Schema::table(
            'workflow_instance_edges',
            function (Blueprint $table): void {
                $table->dropColumn('conditions');
            }
        );
    }
};
