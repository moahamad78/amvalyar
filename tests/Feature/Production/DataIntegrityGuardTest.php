<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use App\Http\Middleware\EnsureActiveLoginSession;
use App\Models\Asset;
use App\Models\AssetAttributeDefinition;
use App\Models\AssetCategory;
use App\Models\AssetPhoto;
use App\Models\AssetRepairRequest;
use App\Models\AssetType;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DataIntegrityGuardTest extends TestCase
{
    use DatabaseTransactions;

    private function company(string $key): Company
    {
        return Company::create([
            'name' => 'Integrity '.$key,
            'code' => 'INT-'.strtoupper($key),
            'status' => 'active',
            'plan' => 'internal',
            'license_end' => now()->addYear(),
            'max_users' => 1000,
            'max_assets' => 10000,
        ]);
    }

    private function user(Company $company, string $key, array $permissions = [], string $roleName = 'company_admin'): User
    {
        $role = Role::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => $roleName,
            'display_name' => $roleName,
            'is_active' => true,
        ]);

        $ids = [];
        foreach ($permissions as $name) {
            $ids[] = Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => $name, 'is_active' => true]
            )->id;
        }
        $role->permissions()->sync($ids);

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

    public function test_workspace_history_user_filter_is_scoped_to_company(): void
    {
        $key = Str::lower(Str::random(8));
        $companyA = $this->company($key.'a');
        $companyB = $this->company($key.'b');
        $adminA = $this->user($companyA, $key.'a');
        $foreign = $this->user($companyB, $key.'b');

        $this->actingAs($adminA)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get('/workspace/history')
            ->assertOk()
            ->assertSee($adminA->name)
            ->assertDontSee($foreign->name);
    }

    public function test_employee_create_user_list_is_scoped_to_company(): void
    {
        $key = Str::lower(Str::random(8));
        $companyA = $this->company($key.'a');
        $companyB = $this->company($key.'b');
        $adminA = $this->user($companyA, $key.'a', ['employees.create']);
        $foreign = $this->user($companyB, $key.'b');

        $this->actingAs($adminA)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('employees.create'))
            ->assertOk()
            ->assertSee($adminA->name)
            ->assertDontSee($foreign->name);
    }

    public function test_asset_with_linked_records_cannot_be_deleted_and_photo_files_are_removed(): void
    {
        Storage::fake('public');

        $key = Str::lower(Str::random(8));
        $company = $this->company($key);
        $admin = $this->user($company, $key, ['assets.delete']);
        $category = $this->category($key);

        $asset = Asset::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'title' => 'Draft Asset',
            'inventory_code' => 'DRAFT-'.$key,
            'status' => 'warehouse',
            'custody_type' => 'warehouse',
            'is_active' => true,
        ]);

        $repair = AssetRepairRequest::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_id' => $asset->id,
            'requested_by_user_id' => $admin->id,
            'status' => 'draft',
            'priority' => 'normal',
            'title' => 'Repair',
            'problem_description' => 'Problem',
        ]);

        $this->actingAs($admin)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->from(route('assets.show', $asset))
            ->delete(route('assets.destroy', $asset))
            ->assertRedirect(route('assets.show', $asset))
            ->assertSessionHasErrors('asset');

        $this->assertDatabaseHas('assets', ['id' => $asset->id]);

        $repair->delete();

        Storage::disk('public')->put('asset-photos/'.$key.'.jpg', 'binary');
        AssetPhoto::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_id' => $asset->id,
            'storage_driver' => 'local',
            'path' => 'asset-photos/'.$key.'.jpg',
            'original_name' => 'photo.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 6,
            'uploaded_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->delete(route('assets.destroy', $asset))
            ->assertRedirect(route('assets.index'));

        $this->assertDatabaseMissing('assets', ['id' => $asset->id]);
        $this->assertDatabaseMissing('asset_photos', ['asset_id' => $asset->id]);
        Storage::disk('public')->assertMissing('asset-photos/'.$key.'.jpg');
    }

    public function test_user_with_operational_history_cannot_be_deleted(): void
    {
        $key = Str::lower(Str::random(8));
        $company = $this->company($key);
        $admin = $this->user($company, $key, ['users.delete']);
        $target = $this->user($company, $key.'t', [], 'employee');

        DB::table('audit_logs')->insert([
            'company_id' => $company->id,
            'user_id' => $target->id,
            'action' => 'test.history',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->delete(route('users.destroy', $target))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_organization_nodes_with_linked_assets_cannot_be_deleted(): void
    {
        $key = Str::lower(Str::random(8));
        $company = $this->company($key);
        $admin = $this->user($company, $key, [
            'employees.delete',
            'departments.delete',
            'locations.delete',
            'sites.delete',
        ]);
        $category = $this->category($key);

        $site = Site::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Site '.$key,
            'code' => 'S-'.strtoupper($key),
            'is_active' => true,
        ]);
        $location = Location::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_id' => $site->id,
            'name' => 'Location '.$key,
            'code' => 'L-'.strtoupper($key),
            'is_active' => true,
        ]);
        $department = Department::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'Department '.$key,
            'code' => 'D-'.strtoupper($key),
            'is_active' => true,
        ]);
        $employee = Employee::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'department_id' => $department->id,
            'site_id' => $site->id,
            'location_id' => $location->id,
            'personnel_code' => 'EMP-'.strtoupper($key),
            'display_name' => 'Employee '.$key,
            'is_active' => true,
        ]);

        Asset::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'title' => 'Custody Asset',
            'inventory_code' => 'CUST-'.$key,
            'status' => 'assigned',
            'custody_type' => 'user',
            'custody_employee_id' => $employee->id,
            'custody_department_id' => $department->id,
            'current_site_id' => $site->id,
            'current_location_id' => $location->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)->withoutMiddleware(EnsureActiveLoginSession::class);

        $this->delete(route('employees.destroy', $employee))->assertSessionHasErrors('employee');
        $this->delete(route('departments.destroy', $department))->assertSessionHasErrors('department');
        $this->delete(route('locations.destroy', $location))->assertSessionHasErrors('location');
        $this->delete(route('sites.destroy', $site))->assertSessionHasErrors('site');

        $this->assertDatabaseHas('employees', ['id' => $employee->id]);
        $this->assertDatabaseHas('departments', ['id' => $department->id]);
        $this->assertDatabaseHas('locations', ['id' => $location->id]);
        $this->assertDatabaseHas('sites', ['id' => $site->id]);
    }

    public function test_asset_type_with_attribute_definitions_cannot_be_deleted(): void
    {
        $key = Str::lower(Str::random(8));
        $company = $this->company($key);
        $admin = $this->user($company, $key, ['asset_types.manage']);
        $category = $this->category($key);

        $type = AssetType::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'name' => 'Type '.$key,
            'code' => 'T-'.strtoupper($key),
            'coding_code' => '01',
            'is_active' => true,
        ]);

        AssetAttributeDefinition::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'asset_type_id' => $type->id,
            'name' => 'Serial',
            'code' => 'serial_'.$key,
            'data_type' => 'text',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->delete(route('asset-reference.types.destroy', $type))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('asset_types', ['id' => $type->id]);
    }
}
