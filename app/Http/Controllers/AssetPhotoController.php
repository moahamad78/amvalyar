<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Models\User;
use App\Services\AssetPhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AssetPhotoController extends Controller
{
    public function store(
        Request $request,
        Asset $asset,
        AssetPhotoService $photoService
    ): RedirectResponse {

        $this->ensureAssetIsVisible(
            $this->currentUser($request),
            $asset
        );

        $data = $request->validate([
            'photos' => [
                'required',
                'array',
                'max:8',
            ],
            'photos.*' => [
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ]);

        $photoService->storeUploadedPhotos(
            $asset,
            array_values($data['photos']),
            $this->currentUser($request)
        );

        return back()
            ->with(
                'success',
                'تصویر دارایی بارگذاری شد.'
            );
    }

    public function update(
        Request $request,
        Asset $asset,
        AssetPhoto $photo,
        AssetPhotoService $photoService
    ): RedirectResponse {

        $this->ensurePhotoBelongsToAsset(
            $this->currentUser($request),
            $asset,
            $photo
        );

        $data = $request->validate([
            'caption' => [
                'nullable',
                'string',
                'max:255',
            ],
            'is_primary' => [
                'sometimes',
                'boolean',
            ],
        ]);

        if ($request->has('is_primary')) {

            $photoService->makePrimary($photo);
        }

        /*
         * فیلد خالی توسط ConvertEmptyStringsToNull به null تبدیل می‌شود؛ برای همین
         * وجود کلید را جدا بررسی می‌کنیم تا پاک‌کردن عنوان با ارسال فیلد خالی انجام شود.
         */
        $photoService->updateCaption(
            $photo,
            array_key_exists('caption', $request->all())
                ? $data['caption']
                : $photo->caption
        );

        return back()
            ->with(
                'success',
                'تصویر دارایی به‌روزرسانی شد.'
            );
    }

    public function destroy(
        Request $request,
        Asset $asset,
        AssetPhoto $photo,
        AssetPhotoService $photoService
    ): RedirectResponse {

        $this->ensurePhotoBelongsToAsset(
            $this->currentUser($request),
            $asset,
            $photo
        );

        $photoService->delete($photo);

        return back()
            ->with(
                'success',
                'تصویر دارایی حذف شد.'
            );
    }

    private function currentUser(Request $request): User
    {
        $user = $request->user();

        abort_if($user === null, 401);

        return $user;
    }

    private function ensurePhotoBelongsToAsset(
        User $currentUser,
        Asset $asset,
        AssetPhoto $photo
    ): void {

        $this->ensureAssetIsVisible($currentUser, $asset);

        abort_unless(
            (int) $photo->asset_id === (int) $asset->id,
            404
        );
    }

    private function ensureAssetIsVisible(
        User $currentUser,
        Asset $asset
    ): void {

        if ($currentUser->isSuperAdmin()) {
            return;
        }

        if (
            $asset->company_id === null
            || (int) $asset->company_id !== (int) $currentUser->company_id
        ) {
            abort(404);
        }
    }
}
