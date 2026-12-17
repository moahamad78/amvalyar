<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use App\Http\Middleware\EnsureActiveLoginSession;
use App\Models\Asset;
use App\Models\AssetAttributeDefinition;
use App\Models\AssetAttributeOption;
use App\Models\AssetAttributeValue;
use App\Models\AssetCategory;
use App\Models\AssetType;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AssetCompletenessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AssetCompletenessQueueTest extends TestCase
{
    use DatabaseTransactions;

    private function company(string $key): Company
    {
        return Company::create([
            'name' => 'Completeness '.$key,
            'code' => 'CMP-'.strtoupper($key),
            'status' => 'active',
            'plan' => 'internal',
            'license_end' => now()->addYear(),
            'max_users' => 1000,
            'max_assets' => 10000,
        ]);
    }

    private function user(Company $company, string $key): User
    {
        $role = Role::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'reviewer_'.$key,
            'display_name' => 'reviewer_'.$key,
            'is_active' => true,
        ]);

        $permission = Permission::firstOrCreate(
            ['name' => 'asset_completeness.view'],
            ['display_name' => 'asset_completeness.view', 'is_active' => true]
        );
        $role->permissions()->sync([$permission->id]);

        return User::create([
            'company_id' => $company->id,
            'role_id' => $role->id,
            'name' => 'User '.$key,
            'username' => 'user.'.$key,
            'email' => $key.'@example.test',
            'password' => 'test-password',
            'is_active' => true,
        ]);
    }

    private function category(string $key): AssetCategory
    {
        return AssetCategory::create([
            'name' => 'Category '.$key,
            'code' => 'CAT-'.strtoupper($key),
            'is_active' => true,
        ]);
    }

    private function type(Company $company, AssetCategory $category, string $key, string $suffix): AssetType
    {
        return AssetType::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'name' => 'Type '.$key.$suffix,
            'code' => 'T-'.strtoupper($key).$suffix,
            'coding_code' => '01',
            'is_active' => true,
        ]);
    }

    private function definition(Company $company, AssetType $type, string $key, string $code, string $dataType, string $stage = 'warehouse_entry'): AssetAttributeDefinition
    {
        return AssetAttributeDefinition::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_type_id' => $type->id,
            'name' => 'Field '.$code,
            'code' => $code.'_'.$key,
            'data_type' => $dataType,
            'required_stage' => $stage,
            'is_active' => true,
        ]);
    }

    private function asset(Company $company, AssetCategory $category, ?AssetType $type, string $key, string $title): Asset
    {
        return Asset::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'asset_type_id' => $type?->id,
            'title' => $title,
            'inventory_code' => 'INV-'.$key.'-'.$title,
            'status' => 'warehouse',
            'custody_type' => 'warehouse',
            'is_active' => true,
        ]);
    }

    private function value(Company $company, Asset $asset, AssetAttributeDefinition $definition, array $attributes): void
    {
        AssetAttributeValue::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_id' => $asset->id,
            'asset_attribute_definition_id' => $definition->id,
        ] + $attributes);
    }

    public function test_queue_filters_match_service_check_and_are_company_scoped(): void
    {
        $key = Str::lower(Str::random(8));
        $company = $this->company($key);
        $otherCompany = $this->company($key.'b');
        $user = $this->user($company, $key);
        $category = $this->category($key);
        $otherCategory = $this->category($key.'b');

        $textType = $this->type($company, $category, $key, 'A');
        $requiredText = $this->definition($company, $textType, $key, 'serial', 'text', 'warehouse_entry');
        $this->definition($company, $textType, $key, 'note', 'text', 'optional');

        $mixedType = $this->type($company, $category, $key, 'B');
        $number = $this->definition($company, $mixedType, $key, 'price', 'number', 'asset_manager_review');
        $date = $this->definition($company, $mixedType, $key, 'bought', 'date', 'asset_manager_review');
        $boolean = $this->definition($company, $mixedType, $key, 'active', 'boolean', 'asset_manager_review');
        $select = $this->definition($company, $mixedType, $key, 'color', 'select', 'asset_manager_review');
        $photo = $this->definition($company, $mixedType, $key, 'picture', 'photo', 'asset_manager_review');
        $option = AssetAttributeOption::create([
            'asset_attribute_definition_id' => $select->id,
            'label' => 'Red',
            'value' => 'red',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $optionalOnlyType = $this->type($company, $category, $key, 'C');
        $this->definition($company, $optionalOnlyType, $key, 'extra', 'text', 'optional');

        $completeText = $this->asset($company, $category, $textType, $key, 'CompleteText');
        $this->value($company, $completeText, $requiredText, ['value_text' => 'OK']);

        $missingText = $this->asset($company, $category, $textType, $key, 'MissingText');

        $blankText = $this->asset($company, $category, $textType, $key, 'BlankText');
        $this->value($company, $blankText, $requiredText, ['value_text' => '   ']);

        $completeMixed = $this->asset($company, $category, $mixedType, $key, 'CompleteMixed');
        $this->value($company, $completeMixed, $number, ['value_number' => 12.5]);
        $this->value($company, $completeMixed, $date, ['value_date' => '2026-01-01']);
        $this->value($company, $completeMixed, $boolean, ['value_boolean' => false]);
        $this->value($company, $completeMixed, $select, ['option_id' => $option->id]);
        $this->value($company, $completeMixed, $photo, ['file_path' => 'asset-photos/x.jpg']);

        $incompleteMixed = $this->asset($company, $category, $mixedType, $key, 'IncompleteMixed');
        $this->value($company, $incompleteMixed, $number, ['value_number' => 10]);
        $this->value($company, $incompleteMixed, $date, ['value_date' => '2026-01-01']);
        $this->value($company, $incompleteMixed, $boolean, ['value_boolean' => true]);
        $this->value($company, $incompleteMixed, $select, ['option_id' => $option->id]);

        $completeOptional = $this->asset($company, $category, $optionalOnlyType, $key, 'CompleteOptional');

        $foreign = $this->asset($otherCompany, $otherCategory, null, $key, 'ForeignHidden');

        $this->actingAs($user)
            ->withoutMiddleware(EnsureActiveLoginSession::class);

        $allResponse = $this->get(route('asset-completeness.index', ['status' => 'all']))->assertOk();
        $allResponse->assertViewHas('summary', [
            'all' => 6,
            'incomplete' => 3,
            'complete' => 3,
        ]);
        $allRows = $allResponse->viewData('rows');
        $this->assertSame(6, $allRows->total());
        $this->assertStringNotContainsString('ForeignHidden', $allResponse->getContent());

        $service = app(AssetCompletenessService::class);
        foreach ($allRows as $row) {
            $this->assertSame(
                $service->check($row['asset'], AssetCompletenessService::CONTEXT_ASSET_MANAGER_REVIEW)['complete'],
                $row['complete']
            );
        }

        $completeTitles = $allResponse->viewData('rows')
            ->getCollection()->filter(fn (array $row): bool => $row['complete'])
            ->map(fn (array $row): string => $row['asset']->title)->sort()->values()->all();
        $this->assertSame(['CompleteMixed', 'CompleteOptional', 'CompleteText'], $completeTitles);

        $completeResponse = $this->get(route('asset-completeness.index', ['status' => 'complete']))->assertOk();
        $this->assertSame(3, $completeResponse->viewData('rows')->total());

        $incompleteResponse = $this->get(route('asset-completeness.index', ['status' => 'incomplete']))->assertOk();
        $this->assertSame(3, $incompleteResponse->viewData('rows')->total());
        $incompleteTitles = $incompleteResponse->viewData('rows')
            ->getCollection()->map(fn (array $row): string => $row['asset']->title)->sort()->values()->all();
        $this->assertSame(['BlankText', 'IncompleteMixed', 'MissingText'], $incompleteTitles);

        $searchResponse = $this->get(route('asset-completeness.index', ['status' => 'all', 'q' => 'CompleteText']))->assertOk();
        $this->assertSame(1, $searchResponse->viewData('rows')->total());
        $searchResponse->assertSee('CompleteText');

        $this->assertDatabaseHas('assets', ['id' => $foreign->id]);
    }

    public function test_queue_paginates_in_database(): void
    {
        $key = Str::lower(Str::random(8));
        $company = $this->company($key);
        $user = $this->user($company, $key);
        $category = $this->category($key);
        $type = $this->type($company, $category, $key, 'P');
        $this->definition($company, $type, $key, 'serial', 'text', 'warehouse_entry');

        for ($index = 1; $index <= 25; $index++) {
            $this->asset($company, $category, $type, $key, 'Asset '.$index);
        }

        $this->actingAs($user)
            ->withoutMiddleware(EnsureActiveLoginSession::class);

        $pageTwo = $this->get(route('asset-completeness.index', ['status' => 'incomplete', 'page' => 2]))
            ->assertOk();
        $rows = $pageTwo->viewData('rows');
        $this->assertSame(25, $rows->total());
        $this->assertSame(20, $rows->perPage());
        $this->assertCount(5, $rows->items());
        $this->assertSame(2, $rows->currentPage());

        $complete = $this->get(route('asset-completeness.index', ['status' => 'complete']))->assertOk();
        $this->assertSame(0, $complete->viewData('rows')->total());
    }

    public function test_filter_matches_context_rules(): void
    {
        $key = Str::lower(Str::random(8));
        $company = $this->company($key);
        $category = $this->category($key);
        $type = $this->type($company, $category, $key, 'D');
        $deliveryText = $this->definition($company, $type, $key, 'plate', 'text', 'before_delivery');

        $asset = $this->asset($company, $category, $type, $key, 'ContextAsset');

        $service = app(AssetCompletenessService::class);
        $base = Asset::withoutGlobalScopes()->whereKey($asset->id);

        $this->assertSame(
            1,
            $service->applyCompletenessFilter(clone $base, AssetCompletenessService::CONTEXT_ASSET_MANAGER_REVIEW, true)->count()
        );
        $this->assertSame(
            1,
            $service->applyCompletenessFilter(clone $base, AssetCompletenessService::CONTEXT_BEFORE_DELIVERY, false)->count()
        );

        $this->value($company, $asset, $deliveryText, ['value_text' => 'Plate 1']);
        DB::table('assets')->where('id', $asset->id)->update(['asset_code' => 'PLATE-'.$key]);

        $this->assertSame(
            1,
            $service->applyCompletenessFilter(clone $base, AssetCompletenessService::CONTEXT_BEFORE_DELIVERY, true)->count()
        );
    }
}
