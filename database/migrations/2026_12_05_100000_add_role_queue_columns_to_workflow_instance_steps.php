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
            'workflow_instance_steps',
            function (Blueprint $table): void {

                /*
                |--------------------------------------------------------------------------
                | Approval Mode
                |--------------------------------------------------------------------------
                |
                | single     = یک تأییدکنندهٔ مشخص (رفتار قدیمی)
                | role_queue = هر یک از دارندگان نقش؛ کار را برمی‌دارد
                | role_all   = همهٔ دارندگان فعال نقش باید امضا کنند
                |
                */

                $table->string('approval_mode', 20)
                    ->default('single');

                $table->unsignedBigInteger('resolved_role_id')
                    ->nullable();

                $table->unsignedBigInteger('claimed_by_user_id')
                    ->nullable();

                $table->timestamp('claimed_at')
                    ->nullable();

                $table->string('outcome_key', 100)
                    ->nullable();

                $table->index([
                    'resolved_role_id',
                    'status',
                ]);

                $table->index([
                    'approval_mode',
                    'status',
                ]);
            }
        );
    }


    public function down(): void
    {
        Schema::table(
            'workflow_instance_steps',
            function (Blueprint $table): void {

                $table->dropIndex([
                    'resolved_role_id',
                    'status',
                ]);

                $table->dropIndex([
                    'approval_mode',
                    'status',
                ]);

                $table->dropColumn([
                    'approval_mode',
                    'resolved_role_id',
                    'claimed_by_user_id',
                    'claimed_at',
                    'outcome_key',
                ]);
            }
        );
    }
};
