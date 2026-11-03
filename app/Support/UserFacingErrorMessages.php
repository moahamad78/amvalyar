<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Keeps technical or legacy English validation errors out of the user UI.
 * The original exception remains available in logs; only the returned form
 * message is translated into an actionable Persian instruction.
 */
final class UserFacingErrorMessages
{
    public static function translateErrors(array $errors): array
    {
        foreach ($errors as $field => $messages) {
            $errors[$field] = array_map(
                static fn (mixed $message): string => self::translate((string) $message),
                (array) $messages,
            );
        }

        return $errors;
    }

    public static function translate(string $message): string
    {
        $message = trim($message);
        if ($message === '' || preg_match('/[A-Za-z]/u', $message) !== 1) {
            return $message;
        }

        $known = [
            'no active asset repair workflow is configured for this company.' => 'گردش‌کار فعال «تعمیر و نگهداری اموال» برای شرکت تنظیم نشده است. با مدیر سامانه شرکت تماس بگیرید تا آن را از بخش مدیریت ← گردش‌کارها فعال یا تنظیم کند.',
            'only draft repair requests can be submitted.' => 'فقط درخواست تعمیر در وضعیت پیش‌نویس قابل ارسال است. صفحه را به‌روزرسانی کنید؛ اگر وضعیت نامشخص است با مسئول سامانه تماس بگیرید.',
            'this repair request is already linked to a workflow.' => 'برای این درخواست قبلاً گردش‌کار ایجاد شده است. از ارسال دوباره خودداری کنید و وضعیت را در کارهای من بررسی کنید.',
            'asset company does not match repair request company.' => 'شرکت دارایی با شرکت درخواست تعمیر یکسان نیست. این مورد نیاز به بررسی مسئول سامانه دارد.',
            'requester does not belong to the asset company.' => 'ثبت‌کننده درخواست متعلق به شرکت این دارایی نیست. با مدیر سامانه شرکت تماس بگیرید.',
            'requester employee does not belong to the asset company.' => 'پرسنل ثبت‌کننده به شرکت این دارایی تعلق ندارد. با مدیر سامانه شرکت تماس بگیرید.',
            'requester employee is not linked to the requester user.' => 'حساب کاربری شما به رکورد پرسنلی صحیح متصل نیست. با مدیر سامانه شرکت تماس بگیرید.',
            'inactive or destroyed assets cannot enter repair workflow.' => 'دارایی غیرفعال یا اسقاط‌شده قابل ورود به فرایند تعمیر نیست. ابتدا وضعیت دارایی را با مسئول اموال بررسی کنید.',
            'invalid repair priority.' => 'اولویت انتخاب‌شده برای تعمیر معتبر نیست. فرم را دوباره بررسی و ارسال کنید.',
            'an open repair request already exists for this asset.' => 'برای این دارایی یک درخواست تعمیر باز وجود دارد. برای جلوگیری از ثبت تکراری، همان درخواست را پیگیری کنید.',
        ];

        $key = mb_strtolower($message);
        if (isset($known[$key])) {
            return $known[$key];
        }

        if (str_contains($key, 'required')) {
            return 'یکی از اطلاعات الزامی فرم وارد نشده است. فرم را تکمیل کنید و دوباره تلاش کنید.';
        }

        if (str_contains($key, 'not found')) {
            return 'اطلاعات موردنظر پیدا نشد یا دیگر در دسترس شما نیست. صفحه را به‌روزرسانی کنید؛ اگر مشکل ادامه داشت با مسئول سامانه تماس بگیرید.';
        }

        if (str_contains($key, 'not authorized') || str_contains($key, 'forbidden') || str_contains($key, 'permission')) {
            return 'شما مجوز انجام این عملیات را ندارید. در صورت نیاز با مدیر سامانه شرکت تماس بگیرید.';
        }

        return 'امکان انجام عملیات به‌دلیل خطای سیستمی یا ناسازگاری اطلاعات وجود ندارد. اطلاعات فرم را بررسی کنید و اگر مشکل ادامه داشت با مسئول سامانه تماس بگیرید.';
    }
}
