<?php

declare(strict_types=1);

namespace Tests\Feature\AssetOperations;

use App\Http\Middleware\EnsureActiveLoginSession;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetPhoto;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class AssetPhotoManagementTest extends TestCase
{
    use DatabaseTransactions;

    private function superAdmin(): User
    {
        return User::query()
            ->where('is_super_admin', true)
            ->firstOrFail();
    }

    private function assetFor(Company $company): Asset
    {
        $category = AssetCategory::withoutGlobalScopes()
            ->where('is_active', true)
            ->orderBy('id')
            ->firstOrFail();

        return Asset::query()->create([
            'company_id' => $company->id,
            'asset_category_id' => $category->id,
            'inventory_code' => 'PHOTO-'.uniqid(),
            'title' => 'Photo Asset',
            'status' => 'warehouse',
            'custody_type' => 'warehouse',
            'is_active' => true,
        ]);
    }

    /**
     * @return array{0: Asset, 1: AssetPhoto}
     */
    private function assetWithPhoto(): array
    {
        Storage::fake('public');

        $asset = $this->assetFor(
            Company::query()->firstOrFail()
        );

        $this->actingAs($this->superAdmin())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('assets.photos.store', $asset), [
                'photos' => [
                    UploadedFile::fake()->image('first.jpg'),
                ],
            ])
            ->assertRedirect();

        return [$asset, $asset->photos()->firstOrFail()];
    }

    public function test_photo_routes_require_asset_edit_permission(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->keyBy(fn ($route) => $route->getName());

        foreach ([
            'assets.photos.store',
            'assets.photos.update',
            'assets.photos.destroy',
        ] as $name) {

            $this->assertTrue($routes->has($name));
            $this->assertContains(
                'permission:assets.edit',
                $routes[$name]->gatherMiddleware()
            );
        }
    }

    public function test_uploaded_photo_is_stored_and_rendered_on_the_asset_page(): void
    {
        [$asset, $photo] = $this->assetWithPhoto();

        Storage::disk('public')->assertExists($photo->path);

        $this->assertSame('public', $photo->storage_driver);
        $this->assertTrue($photo->is_primary);
        $this->assertStringContainsString(
            '/storage/'.ltrim($photo->path, '/'),
            $photo->displayUrl()
        );

        $this->actingAs($this->superAdmin())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->get(route('assets.show', $asset))
            ->assertOk()
            ->assertSee($photo->path)
            ->assertSee(route('assets.photos.destroy', [$asset, $photo]), false);
    }

    public function test_photo_can_become_primary_and_get_a_caption(): void
    {
        [$asset, $first] = $this->assetWithPhoto();

        $this->actingAs($this->superAdmin())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('assets.photos.store', $asset), [
                'photos' => [
                    UploadedFile::fake()->image('second.jpg'),
                ],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $second = $asset->photos()->reorder('id', 'desc')->firstOrFail();
        $this->assertFalse($second->is_primary);

        $this->actingAs($this->superAdmin())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patch(route('assets.photos.update', [$asset, $second]), [
                'is_primary' => '1',
                'caption' => 'تصویر پشت دستگاه',
            ])
            ->assertRedirect();

        $this->assertTrue($second->fresh()->is_primary);
        $this->assertFalse($first->fresh()->is_primary);
        $this->assertSame('تصویر پشت دستگاه', $second->fresh()->caption);

        $this->actingAs($this->superAdmin())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->patch(route('assets.photos.update', [$asset, $second]), [
                'caption' => '',
            ])
            ->assertRedirect();

        $this->assertNull($second->fresh()->caption);
        $this->assertTrue($second->fresh()->is_primary);
    }

    public function test_deleting_a_photo_removes_the_file_and_promotes_the_next_photo(): void
    {
        [$asset, $first] = $this->assetWithPhoto();

        $this->actingAs($this->superAdmin())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->post(route('assets.photos.store', $asset), [
                'photos' => [
                    UploadedFile::fake()->image('next.jpg'),
                ],
            ]);

        $next = $asset->photos()->reorder('id', 'desc')->firstOrFail();
        $this->assertFalse($next->is_primary);

        $this->actingAs($this->superAdmin())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->delete(route('assets.photos.destroy', [$asset, $first]))
            ->assertRedirect();

        $this->assertNull(AssetPhoto::withoutGlobalScopes()->find($first->id));
        Storage::disk('public')->assertMissing($first->path);
        $this->assertTrue($next->fresh()->is_primary);
    }

    public function test_photo_of_another_asset_is_not_resolved(): void
    {
        [$asset, $photo] = $this->assetWithPhoto();

        $other = $this->assetFor(
            Company::query()->firstOrFail()
        );

        $this->actingAs($this->superAdmin())
            ->withoutMiddleware(EnsureActiveLoginSession::class)
            ->delete(route('assets.photos.destroy', [$other, $photo]))
            ->assertNotFound();

        $this->assertNotNull(
            AssetPhoto::withoutGlobalScopes()->find($photo->id)
        );
    }
}
