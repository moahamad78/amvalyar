<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\WorkflowRuntimeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkflowActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }


    public function rules(): array
    {
        return [

            'action' => [
                'required',
                Rule::in([
                    'approve',
                    'reject',
                ]),
            ],

            'comment' => [
                'nullable',
                'string',
                'max:2000',
            ],

            /*
            |--------------------------------------------------------------------------
            | Canvas Branch
            |--------------------------------------------------------------------------
            |
            | تأییدکننده می‌تواند یکی از شاخه‌های نام‌دار یال‌های بوم را انتخاب
            | کند؛ کلید باید همان transition_key ذخیره‌شده در بوم باشد.
            */

            'transition_key' => [
                'nullable',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9_\-]+$/',
            ],

            /*
            |--------------------------------------------------------------------------
            | Rejection Behavior
            |--------------------------------------------------------------------------
            |
            | مرحله می‌تواند چند رفتار رد داشته باشد؛ تأییدکننده یکی را می‌فرستد.
            | مجاز بودن آن با تنظیمات همان مرحله در سرویس گردش بررسی می‌شود.
            */

            'rejection_action' => [
                'nullable',
                'string',
                Rule::in(array_keys(WorkflowRuntimeService::REJECTION_LABELS)),
            ],

            'return_step_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            /*
            |--------------------------------------------------------------------------
            | Inventory Request Item Decisions
            |--------------------------------------------------------------------------
            */

            'items' => [
                'nullable',
                'array',
            ],

            'items.*.approved_quantity' => [
                'nullable',
                'numeric',
                'min:0',
                'max:999999999999999',
            ],

            'items.*.decision_note' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }


    public function messages(): array
    {
        return [

            'action.required' =>
                'نوع اقدام مشخص نشده است.',

            'action.in' =>
                'نوع اقدام معتبر نیست.',

            'comment.max' =>
                'توضیحات بیش از حد مجاز است.',

            'transition_key.regex' =>
                'کلید شاخه فقط می‌تواند شامل حروف انگلیسی، رقم، خط تیره و زیرخط باشد.',

            'transition_key.max' =>
                'کلید شاخه بیش از حد مجاز است.',

            'rejection_action.in' =>
                'رفتار انتخاب‌شده برای رد درخواست معتبر نیست.',

            'return_step_id.integer' =>
                'مرحلهٔ بازگشت معتبر نیست.',

            'items.*.approved_quantity.numeric' =>
                'تعداد تأییدشده باید عدد باشد.',

            'items.*.approved_quantity.min' =>
                'تعداد تأییدشده نمی‌تواند منفی باشد.',

            'items.*.decision_note.max' =>
                'توضیح هر قلم بیش از حد مجاز است.',
        ];
    }
}