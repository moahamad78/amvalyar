<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Http\Middleware\EnsureActiveLoginSession;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionRegistryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

final class AssetFinancialExcelImportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_financial_control_menu_page_lists_assets_and_asset_detail_has_no_financial_section(): void
    {
        [$user, $asset] = $this->fixture(['assets.view', 'assets.edit', 'assets.financial_edit']);

        $this->actingAs($user)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('assets.financial.index'))
            ->assertOk()
            ->assertSee('کنترل مالی اموال')
            ->assertSee($asset->title);

        $this->get(route('assets.show', $asset))
            ->assertOk()
            ->assertDontSee('اطلاعات مالی و مستند تحصیل')
            ->assertDontSee(route('assets.financial.edit', $asset));

        $this->get(route('assets.financial.template'))->assertOk();
    }

    public function test_financial_control_page_requires_financial_edit_permission(): void
    {
        [$user] = $this->fixture(['assets.view', 'assets.edit']);

        $this->actingAs($user)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('assets.financial.index'))
            ->assertForbidden();
    }

    public function test_excel_import_completes_financial_fields_by_asset_code_and_inventory_code(): void
    {
        [$user, $first, $second] = $this->fixture(['assets.view', 'assets.financial_edit']);

        $path = $this->makeXlsx([
            [$first->asset_code, '', '1405/06/15', '125000000', 'تأمین‌کننده آزمون', 'INV-1405-001'],
            ['', $second->inventory_code, '1405/06/16', '5000000', '', 'INV-1405-002'],
        ]);

        try {
            $this->actingAs($user)
                ->withoutMiddleware(EnsureActiveLoginSession::class)
                ->post(route('assets.financial.import'), [
                    'file' => new UploadedFile(
                        $path,
                        'financial.xlsx',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        null,
                        true
                    ),
                    'change_reason' => 'تکمیل اطلاعات مالی طبق اسناد خرید',
                ])
                ->assertOk()
                ->assertSee('با موفقیت تکمیل شد');
        } finally {
            @unlink($path);
        }

        $first->refresh();
        $second->refresh();

        $this->assertStringStartsWith('2026-09-06', (string) $first->getRawOriginal('purchase_date'));
        $this->assertEquals(125000000, (float) $first->getRawOriginal('purchase_price'));
        $this->assertSame('تأمین‌کننده آزمون', $first->getRawOriginal('supplier_name'));
        $this->assertSame('INV-1405-001', $first->getRawOriginal('acquisition_document_number'));

        $this->assertStringStartsWith('2026-09-07', (string) $second->getRawOriginal('purchase_date'));
        $this->assertEquals(5000000, (float) $second->getRawOriginal('purchase_price'));
        $this->assertSame('INV-1405-002', $second->getRawOriginal('acquisition_document_number'));

        $log = AuditLog::withoutGlobalScopes()
            ->where('action', 'asset.financial_updated')
            ->where('subject_id', $first->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('excel_import', $log->new_values['source']);
        $this->assertSame('تکمیل اطلاعات مالی طبق اسناد خرید', $log->new_values['change_reason']);
    }

    public function test_excel_import_rejects_the_whole_file_when_one_row_is_invalid(): void
    {
        [$user, $first] = $this->fixture(['assets.financial_edit']);

        $path = $this->makeXlsx([
            [$first->asset_code, '', '1405/06/15', '125000000', 'تأمین‌کننده', 'INV-1405-001'],
            ['UNKNOWN-CODE-999', '', '1405/06/15', '1000', '', 'INV-1405-002'],
        ]);

        try {
            $this->actingAs($user)
                ->withoutMiddleware(EnsureActiveLoginSession::class)
                ->post(route('assets.financial.import'), [
                    'file' => new UploadedFile(
                        $path,
                        'financial.xlsx',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        null,
                        true
                    ),
                    'change_reason' => 'تکمیل اطلاعات مالی طبق اسناد خرید',
                ])
                ->assertOk()
                ->assertSee('هیچ ردیفی ذخیره نشد')
                ->assertSee('UNKNOWN-CODE-999');
        } finally {
            @unlink($path);
        }

        $first->refresh();
        $this->assertEquals(0, (float) $first->getRawOriginal('purchase_price'));
        $this->assertNull($first->getRawOriginal('purchase_date'));
    }

    private function makeXlsx(array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $headers = [
            'کد اموال',
            'کد انبار',
            'تاریخ خرید/تحصیل',
            'بهای تحصیل (ریال)',
            'تأمین‌کننده',
            'شماره سند تحصیل',
        ];

        foreach ($headers as $index => $header) {
            $sheet->setCellValue([$index + 1, 1], $header);
        }

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $sheet->setCellValue([$columnIndex + 1, $rowIndex + 2], $value);
            }
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'financial-import-'.Str::random(12).'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    private function fixture(array $permissionNames): array
    {
        app(PermissionRegistryService::class)->sync();

        $key = Str::lower(Str::random(10));
        $company = Company::withoutGlobalScopes()->create([
            'name' => 'Financial Excel '.$key,
            'code' => 'FX-'.strtoupper($key),
            'status' => 'active',
            'plan' => 'basic',
            'max_users' => 20,
            'max_assets' => 50,
        ]);
        $role = Role::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'financial_excel_'.$key,
            'display_name' => 'نقش آزمون اکسل مالی',
            'is_active' => true,
            'is_system' => false,
        ]);
        $role->permissions()->sync(
            Permission::query()->whereIn('name', $permissionNames)->pluck('id')->all()
        );
        $user = User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'role_id' => $role->id,
            'name' => 'کاربر اکسل مالی',
            'username' => 'financial-excel-'.$key,
            'email' => 'financial-excel-'.$key.'@example.test',
            'password' => 'test-password',
            'is_active' => true,
            'is_super_admin' => false,
        ]);
        $category = AssetCategory::withoutGlobalScopes()->create([
            'name' => 'دسته '.$key,
            'code' => 'CAT-'.strtoupper($key),
            'is_active' => true,
        ]);
        $type = AssetType::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'name' => 'نوع '.$key,
            'code' => 'TYPE-'.strtoupper($key),
            'coding_code' => '001',
            'is_active' => true,
            'sort_order' => 10,
        ]);

        $makeAsset = function (string $suffix) use ($company, $category, $type, $user): Asset {
            return Asset::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'asset_category_id' => $category->id,
                'asset_type_id' => $type->id,
                'inventory_code' => 'INV-'.strtoupper($suffix),
                'asset_code' => 'PERM-'.strtoupper($suffix),
                'title' => 'دارایی کنترل مالی '.$suffix,
                'purchase_price' => 0,
                'status' => 'assigned',
                'custody_type' => 'user',
                'custody_user_id' => $user->id,
                'is_active' => true,
            ]);
        };

        $first = $makeAsset($key.'1');
        $second = $makeAsset($key.'2');

        return [$user, $first, $second, $category, $type];
    }
}
