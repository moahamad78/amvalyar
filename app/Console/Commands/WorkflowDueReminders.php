<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\WorkflowDueReminderService;
use Illuminate\Console\Command;

final class WorkflowDueReminders extends Command
{
    protected $signature = 'app:workflow-due-reminders';

    protected $description = 'ثبت یادآوری و تشدید برای مراحل گذشته از مهلت گردش‌کار';

    public function handle(WorkflowDueReminderService $service): int
    {
        $result = $service->run();

        $this->info('reminded: '.$result['reminded'].', escalated: '.$result['escalated']);

        return self::SUCCESS;
    }
}
