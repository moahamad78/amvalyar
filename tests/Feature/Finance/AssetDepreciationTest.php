<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Http\Middleware\EnsureActiveLoginSession;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetTransaction;
use App\Models\AssetType;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AssetDepreciationService;
use App\Services\PermissionRegistryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

final class AssetDepreciationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_straight_line_depreciation_uses_life_and_first_delivery_date(): void
    {
        [$user, $asset] = $this->fixture(['assets.financial', 'assets.financial_edit']);
        $asset->forceFill([
            'purchase_price' => 12000000,
            'salvage_value' => 0,
            'useful_life_years' => 4,
        ])->save();

        $service = app(AssetDepreciationService::class);
        $result = $service->calculate($asset, '2025-11-01', Carbon::parse('2026-12-01'));

        $this->assertSame(AssetDepreciationService::STATUS_ACTIVE, $result['status']);
        $this->assertSame('2025-11-01', $result['start_date']);
        $this->assertSame('delivery', $result['start_source']);
        $this->assertEquals(3000000, $result['annual_depreciation']);
        $this->assertEquals(3250000, $result['accumulated_depreciation']);
        $this->assertEquals(8750000, $result['book_value']);
        $this->assertSame(13, $result['elapsed_months']);
        $this->assertSame(35, $result['remaining_months']);
        $this->assertSame(27, $result['depreciation_percentage']);
    }

    public function test_depreciation_stops_at_salvage_value_and_full_life(): void
    {
        [$user, $asset] = $this->fixture(['assets.financial']);
        $asset->forceFill([
            'purchase_price' => 1200000,
            'salvage_value' => 200000,
            'useful_life_years' => 1,
            'depreciation_start_date' => '2025-01-01',
        ])->save();

        $result = app(AssetDepreciationService::class)->calculate(
            $asset,
            '2026-01-01',
            Carbon::parse('2026-06-01')
        );

        $this->assertSame(AssetDepreciationService::STATUS_FULLY_DEPRECIATED, $result['status']);
        $this->assertSame('manual', $result['start_source']);
        $this->assertEquals(1000000, $result['accumulated_depreciation']);
        $this->assertEquals(200000, $result['book_value']);
        $this->assertSame(0, $result['remaining_months']);
        $this->assertSame(100, $result['depreciation_percentage']);
    }

    public function test_first_delivery_to_person_sets_depreciation_start_date(): void
    {
        [$user, $asset] = $this->fixture(['assets.financial']);
        $asset->forceFill([
            'purchase_price' => 2400000,
            'useful_life_years' => 2,
        ])->save();

        $transaction = AssetTransaction::withoutGlobalScopes()->create([
            'company_id' => $asset->company_id,
            'asset_id' => $asset->id,
            'to_user_id' => $user->id,
            'type' => 'delivery',
            'description' => 'تحویل آزمایشی',
            'created_by' => $user->id,
        ]);
        \Illuminate\Support\Facades\DB::table('asset_transactions')
            ->where('id', $transaction->id)
            ->update(['created_at' => '2025-06-10 08:00:00']);

        $service = app(AssetDepreciationService::class);
        $deliveryDate = $service->firstDeliveryDate($asset);
        $this->assertSame('2025-06-10', $deliveryDate);

        $result = $service->calculate($asset, $deliveryDate, Carbon::parse('2026-06-10'));
        $this->assertSame('2025-06-10', $result['start_date']);
        $this->assertSame('delivery', $result['start_source']);
        $this->assertEquals(1200000, $result['accumulated_depreciation']);
        $this->assertEquals(1200000, $result['book_value']);
        $this->assertSame(12, $result['elapsed_months']);
    }

    public function test_depreciation_page_and_export_are_limited_to_financial_users(): void
    {
        [$user, $asset] = $this->fixture(['assets.financial', 'assets.financial_edit']);

        $this->actingAs($user)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('assets.depreciation.index'))
            ->assertOk()
            ->assertSee('استهلاک اموال')
            ->assertSee($asset->title)
            ->assertSee('بدون محاسبه');

        $this->get(route('assets.depreciation.export'))->assertOk();

        [$plainUser] = $this->fixture(['assets.view']);

        $this->actingAs($plainUser)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('assets.depreciation.index'))
            ->assertForbidden();
    }

    public function test_financial_edit_saves_useful_life_and_salvage_with_audit_trail(): void
    {
        [$user, $asset] = $this->fixture(['assets.financial', 'assets.financial_edit']);

        $this->actingAs($user)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patch(route('assets.financial.update', $asset), [
                'purchase_date' => '1405/06/15',
                'purchase_price' => '125000000',
                'supplier_name' => 'تأمین‌کننده آزمون',
                'acquisition_document_number' => 'INV-1405-001',
                'useful_life_years' => 5,
                'salvage_value' => 5000000,
                'depreciation_start_date' => '1405/11/01',
                'change_reason' => 'تکمیل عمر مفید و ارزش اسقاط طبق سیاست شرکت',
            ])
            ->assertRedirect(route('assets.show', $asset));

        $asset->refresh();
        $this->assertSame(5, (int) $asset->getRawOriginal('useful_life_years'));
        $this->assertEquals(5000000, (float) $asset->getRawOriginal('salvage_value'));
        $this->assertStringStartsWith('2027-01-21', (string) $asset->getRawOriginal('depreciation_start_date'));

        $log = AuditLog::withoutGlobalScopes()
            ->where('action', 'asset.financial_updated')
            ->where('subject_id', $asset->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(5, (int) $log->new_values['useful_life_years']);
        $this->assertEquals(5000000, (float) $log->new_values['salvage_value']);

        $this->actingAs($user)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->from(route('assets.financial.edit', $asset))
            ->patch(route('assets.financial.update', $asset), [
                'purchase_price' => 1000,
                'salvage_value' => 2000,
                'change_reason' => 'آزمایش اعتبارسنجی ارزش اسقاط',
            ])
            ->assertRedirect(route('assets.financial.edit', $asset))
            ->assertSessionHasErrors('salvage_value');
    }

    public function test_excel_import_completes_useful_life_salvage_and_start_date(): void
    {
        [$user, $asset] = $this->fixture(['assets.financial', 'assets.financial_edit']);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $headers = [
            'کد اموال',
            'کد انبار',
            'تاریخ خرید/تحصیل',
            'بهای تحصیل (ریال)',
            'تأمین‌کننده',
            'شماره سند تحصیل',
            'عمر مفید (سال)',
            'ارزش اسقاط (ریال)',
            'تاریخ شروع استهلاک',
        ];
        foreach ($headers as $index => $header) {
            $sheet->setCellValue([$index + 1, 1], $header);
        }
        $values = [
            $asset->asset_code,
            '',
            '1405/06/15',
            '120000000',
            'تأمین‌کننده اکسل',
            'INV-1405-009',
            '4',
            '12000000',
            '1405/06/16',
        ];
        foreach ($values as $column => $value) {
            $sheet->setCellValue([$column + 1, 2], $value);
        }
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'depreciation-import-'.Str::random(12).'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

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
                    'change_reason' => 'تکمیل گروهی اطلاعات استهلاک از اکسل',
                ])
                ->assertOk()
                ->assertSee('با موفقیت تکمیل شد');
        } finally {
            @unlink($path);
        }

        $asset->refresh();
        $this->assertSame(4, (int) $asset->getRawOriginal('useful_life_years'));
        $this->assertEquals(12000000, (float) $asset->getRawOriginal('salvage_value'));
        $this->assertStringStartsWith('2026-09-07', (string) $asset->getRawOriginal('depreciation_start_date'));

        $log = AuditLog::withoutGlobalScopes()
            ->where('action', 'asset.financial_updated')
            ->where('subject_id', $asset->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(4, (int) $log->new_values['useful_life_years']);
        $this->assertSame('excel_import', $log->new_values['source']);
    }

    private function fixture(array $permissionNames): array
    {
        app(PermissionRegistryService::class)->sync();

        $key = Str::lower(Str::random(10));
        $company = Company::withoutGlobalScopes()->create([
            'name' => 'Depreciation '.$key,
            'code' => 'DP-'.strtoupper($key),
            'status' => 'active',
            'plan' => 'basic',
            'max_users' => 20,
            'max_assets' => 50,
        ]);
        $role = Role::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'depreciation_test_'.$key,
            'display_name' => 'نقش آزمون استهلاک',
            'is_active' => true,
            'is_system' => false,
        ]);
        $role->permissions()->sync(
            Permission::query()->whereIn('name', $permissionNames)->pluck('id')->all()
        );
        $user = User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'role_id' => $role->id,
            'name' => 'کاربر استهلاک',
            'username' => 'depreciation-'.$key,
            'email' => 'depreciation-'.$key.'@example.test',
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
        $asset = Asset::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'asset_type_id' => $type->id,
            'inventory_code' => 'INV-'.strtoupper($key),
            'asset_code' => 'PERM-'.strtoupper($key),
            'title' => 'دارایی استهلاک '.$key,
            'purchase_price' => 0,
            'status' => 'assigned',
            'custody_type' => 'user',
            'custody_user_id' => $user->id,
            'is_active' => true,
        ]);

        return [$user, $asset, $category, $type];
    }
}
