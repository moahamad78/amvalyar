<?php

declare(strict_types=1);

namespace App\Services;

/**
 * ارزیاب مشترک شرط‌ها برای مرحلهٔ «شرط» و یال‌های بوم.
 *
 * شرط فقط از context همان درخواست می‌خواند و هیچ کدی اجرا نمی‌کند. شرایط
 * خالی یعنی عبور، تا گردش‌های قدیمی و یال‌های بدون شرط مثل قبل کار کنند.
 * شکل پذیرفته‌شده یک قاعدهٔ تکی {field, operator, value} یا
 * {'all' => [قاعده، ...]} است.
 */
final class WorkflowConditionEvaluator
{
    /**
     * عملگرهایی که هم ارزیاب و هم فرم «تنظیم اتصال بوم» می‌شناسند.
     *
     * @var list<string>
     */
    public const OPERATORS = [
        'equals',
        'not_equals',
        'exists',
        'empty',
        'greater_than',
        'greater_than_or_equal',
        'less_than',
        'less_than_or_equal',
        'in',
    ];
    /**
     * @param array<string, mixed> $context
     */
    public function matches(
        mixed $conditions,
        array $context
    ): bool {

        if (!is_array($conditions) || $conditions === []) {
            return true;
        }


        $rules =
            isset($conditions['all']) && is_array($conditions['all'])
                ? $conditions['all']
                : [$conditions];


        foreach ($rules as $rule) {

            if (!is_array($rule) || empty($rule['field'])) {
                return false;
            }


            $actual =
                data_get(
                    $context,
                    (string) $rule['field']
                );


            $expected =
                $rule['value']
                ?? null;


            $operator =
                $rule['operator']
                ?? 'equals';


            $matches =
                match ($operator) {
                    'equals' =>
                        $actual == $expected,

                    'not_equals' =>
                        $actual != $expected,

                    'exists' =>
                        filled($actual),

                    'empty' =>
                        blank($actual),

                    'greater_than' =>
                        is_numeric($actual)
                        && is_numeric($expected)
                        && (float) $actual > (float) $expected,

                    'greater_than_or_equal' =>
                        is_numeric($actual)
                        && is_numeric($expected)
                        && (float) $actual >= (float) $expected,

                    'less_than' =>
                        is_numeric($actual)
                        && is_numeric($expected)
                        && (float) $actual < (float) $expected,

                    'less_than_or_equal' =>
                        is_numeric($actual)
                        && is_numeric($expected)
                        && (float) $actual <= (float) $expected,

                    'in' =>
                        is_array($expected)
                        && in_array(
                            $actual,
                            $expected,
                            true
                        ),

                    default =>
                        false,
                };


            if (!$matches) {
                return false;
            }
        }


        return true;
    }
}
