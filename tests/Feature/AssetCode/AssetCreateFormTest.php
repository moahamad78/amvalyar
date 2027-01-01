<?php

declare(strict_types=1);

namespace Tests\Feature\AssetCode;

use App\Models\AssetCategory;
use App\Models\AssetType;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Models\WarehouseSiteAccess;
use App\Services\PermissionRegistryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Modules\Core\Application\Security\Repositories\LoginSessionRepositoryInterface;
use Modules\Core\Domain\Security\Entities\LoginSession;
use Modules\Core\Domain\Security\ValueObjects\SessionId;
use Modules\Core\Domain\Security\ValueObjects\UserId;
use Tests\TestCase;

final class AssetCreateFormTest extends TestCase
{
    use DatabaseTransactions;

    public function test_create_form_lists_only_warehouses_with_receive_access(): void
    {
        app(PermissionRegistryService::class)->sync();

        [$company, $allowedSite, $deniedSite] = $this->companyWithTwoSites();

        $this->createCategoryAndType($company);

        $user = $this->user($company, 'warehouse_supervisor');
        WarehouseSiteAccess::query()->create([
            'company_id' => $company->id,
            'site_id' => $allowedSite->id,
            'user_id' => $user->id,
            'can_view' => true,
            'can_receive' => true,
        ]);

        $this->login($user);

        $response = $this->get(route('assets.create'));

        $response->assertOk();
        $response->assertSee('پیش‌نمایش پرونده');
        $response->assertSee($allowedSite->name);
        $response->assertDontSee($deniedSite->name);
        $response->assertDontSee('به هیچ سایت فعالی دسترسی «دریافت» ندارید');
    }

    public function test_create_form_shows_notice_when_user_has_no_receive_access(): void
    {
        app(PermissionRegistryService::class)->sync();

        [$company, $allowedSite, $deniedSite] = $this->companyWithTwoSites();

        $user = $this->user($company, 'warehouse_supervisor');
        $this->login($user);

        $response = $this->get(route('assets.create'));

        $response->assertOk();
        $response->assertSee('هیچ انبار مجازی در دسترس نیست');
        $response->assertSee('به هیچ سایت فعالی دسترسی «دریافت» ندارید');
        $response->assertDontSee($allowedSite->name);
        $response->assertDontSee($deniedSite->name);
    }

    public function test_company_wide_asset_manager_sees_all_company_warehouses(): void
    {
        app(PermissionRegistryService::class)->sync();

        [$company, $allowedSite, $deniedSite] = $this->companyWithTwoSites();

        $user = $this->user($company, 'asset_manager');
        $this->login($user);

        $response = $this->get(route('assets.create'));

        $response->assertOk();
        $response->assertSee($allowedSite->name);
        $response->assertSee($deniedSite->name);
    }

    /**
     * @return array{0: Company, 1: Site, 2: Site}
     */
    private function companyWithTwoSites(): array
    {
        $key = Str::lower(Str::random(8));

        $company = Company::withoutGlobalScopes()->create([
            'name' => 'Create form '.$key,
            'code' => 'CF-'.strtoupper($key),
            'status' => 'active',
            'plan' => 'professional',
            'is_active' => true,
            'max_users' => 20,
            'max_assets' => 50,
        ]);

        $allowedSite = Site::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'انبار مجاز '.$key,
            'code' => 'OK'.strtoupper(substr($key, 0, 5)),
            'type' => 'warehouse',
            'is_active' => true,
        ]);

        $deniedSite = Site::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'انبار غیرمجاز '.$key,
            'code' => 'NO'.strtoupper(substr($key, 0, 5)),
            'type' => 'warehouse',
            'is_active' => true,
        ]);

        return [$company, $allowedSite, $deniedSite];
    }

    private function createCategoryAndType(Company $company): void
    {
        $key = Str::lower(Str::random(6));

        $category = AssetCategory::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'دسته '.$key,
            'code' => 'CAT-'.strtoupper($key),
            'is_active' => true,
        ]);

        AssetType::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'name' => 'نوع '.$key,
            'code' => 'TYPE-'.strtoupper($key),
            'is_active' => true,
        ]);
    }

    private function user(Company $company, string $roleName): User
    {
        $role = Role::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => $roleName,
            'display_name' => $roleName,
            'is_active' => true,
            'is_system' => false,
        ]);

        $role->permissions()->sync([
            Permission::query()->where('name', 'assets.create')->value('id'),
        ]);

        return User::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'role_id' => $role->id,
            'name' => 'کاربر فرم '.uniqid(),
            'username' => 'create-form-'.uniqid(),
            'email' => uniqid().'@create-form.test',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
    }

    private function login(User $user): void
    {
        $sessionId = SessionId::generate();

        app(LoginSessionRepositoryInterface::class)->save(LoginSession::start(
            sessionId: $sessionId,
            userId: UserId::fromInt((int) $user->id),
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit asset create form test',
            computerName: 'PHPUNIT',
        ));

        $this->actingAs($user)->withSession([
            'domain_session_id' => $sessionId->value(),
            'domain_user_id' => (int) $user->id,
        ]);
    }
}
