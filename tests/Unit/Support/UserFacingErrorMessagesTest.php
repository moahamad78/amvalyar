<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\UserFacingErrorMessages;
use PHPUnit\Framework\TestCase;

final class UserFacingErrorMessagesTest extends TestCase
{
    public function test_it_translates_legacy_repair_workflow_errors(): void
    {
        $this->assertSame(
            'گردش‌کار فعال «تعمیر و نگهداری اموال» برای شرکت تنظیم نشده است. با مدیر سامانه شرکت تماس بگیرید تا آن را از بخش مدیریت ← گردش‌کارها فعال یا تنظیم کند.',
            UserFacingErrorMessages::translate('No active asset repair workflow is configured for this company.'),
        );
    }

    public function test_it_replaces_unknown_english_messages_with_safe_guidance(): void
    {
        $this->assertSame(
            'امکان انجام عملیات به‌دلیل خطای سیستمی یا ناسازگاری اطلاعات وجود ندارد. اطلاعات فرم را بررسی کنید و اگر مشکل ادامه داشت با مسئول سامانه تماس بگیرید.',
            UserFacingErrorMessages::translate('Unexpected internal validation detail.'),
        );
    }

    public function test_it_preserves_existing_persian_guidance(): void
    {
        $message = 'اطلاعات فرم را بررسی کنید.';

        $this->assertSame($message, UserFacingErrorMessages::translate($message));
    }
}
