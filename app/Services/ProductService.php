<?php

namespace App\Services;

use Illuminate\Support\Carbon;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductParameterValue;
use App\Support\ProductThumbnail;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

class ProductService
{
    private const MAX_IMAGE_DIMENSION = 1024;

    public function isOwner(Product $product, int $userId): bool
    {
        return (int) $product->user_id === (int) $userId;
    }

    public function store(Request $request): Product
    {
        $productAttributes = $request->only([
            'title',
            'description',
            'category_id',
            'district_id',
            'phone',
            'price',
            'price_type_id',
            'back_color_id',
        ]);
        $productAttributes['district_id'] = ($productAttributes['district_id'] ?? null) != 0
            ? ($productAttributes['district_id'] ?? null)
            : null;

        // Xato bo'lsa bazada chala e'lon va diskda ortiqcha rasm qolmasligi uchun
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($request, $productAttributes, &$storedPaths) {
                $product = Product::create([
                    ...$productAttributes,
                    'user_id' => $request->user()->id,
                ]);

                // Vitrina mahsulotidan chiqarilgan e'lon — faqat o'z vitrinasiga bog'lanadi
                if ($vitrinaId = $request->integer('vitrina_id')) {
                    if ($request->user()->vitrinas()->whereKey($vitrinaId)->exists()) {
                        $product->forceFill(['vitrina_id' => $vitrinaId]);
                    }
                }

                $product->expires_at = $product->category->listingExpiresAt();
                $product->save();

                if ($request->has('parameters')) {
                    $this->syncProductParameters($product->id, $request->parameters);
                }

                foreach ($request->file('images', []) as $index => $image) {
                    $uploadedFile = is_array($image) ? ($image['file'] ?? null) : $image;

                    if (!$uploadedFile instanceof UploadedFile) {
                        continue;
                    }

                    $crop = $this->normalizeCrop($request->input("images.{$index}", []));
                    $src = $this->storeProductImage($uploadedFile);
                    $thumb = ProductThumbnail::make($src);
                    $storedPaths[] = $src;
                    $storedPaths[] = $thumb;

                    ProductImage::create([
                        'product_id' => $product->id,
                        'src' => $src,
                        'thumb_src' => $thumb,
                        'sort' => (int) $index,
                        ...$crop,
                    ]);
                }

                return $product;
            });
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                $this->deleteProductImageFile($path);
            }

            throw $e;
        }
    }

    public function update(Request $request, Product $product): Product
    {
        $productAttributes = $request->only([
            'title',
            'description',
            'category_id',
            'district_id',
            'phone',
            'price',
            'price_type_id',
            'back_color_id',
        ]);
        $productAttributes['district_id'] = ($productAttributes['district_id'] ?? null) != 0
            ? ($productAttributes['district_id'] ?? null)
            : null;

        if (empty($productAttributes['category_id'])) {
            unset($productAttributes['category_id']);
        }

        $oldPrice = $product->price;
        $oldPriceType = $product->price_type_id;

        $product->update($productAttributes);

        // Arzonladi (o'sha valyutada) — sevimlilarga qo'shganlarga fonda xabar
        if ($oldPrice !== null && $product->price !== null
            && (int) $product->price < (int) $oldPrice
            && (int) $product->price_type_id === (int) $oldPriceType) {
            \App\Jobs\NotifyPriceDrop::dispatch($product->id, (int) $oldPrice);
        }

        $parameters = $request->input('parameters', []);

        // Frontend faqat to'ldirilgan parametrlarni yuboradi, shuning uchun
        // yuborilmaganlari foydalanuvchi tozalagan qiymatlar hisoblanadi
        ProductParameterValue::where('product_id', $product->id)
            ->whereNotIn('parameter_id', collect($parameters)->pluck('id')->filter()->all())
            ->delete();

        $this->syncProductParameters($product->id, $parameters);

        $this->syncProductImages(
            $product,
            $request->all()['images'] ?? []
        );

        return $product;
    }

    private function syncProductParameters(int $productId, array $parameters): void
    {
        foreach ($parameters as $param) {
            $parameterId = $param['id'] ?? null;
            $value = $param['value'] ?? null;

            if (!$parameterId) {
                continue;
            }

            if ($value === null || $value === '') {
                ProductParameterValue::where('product_id', $productId)
                    ->where('parameter_id', $parameterId)
                    ->delete();
                continue;
            }

            ProductParameterValue::updateOrCreate(
                [
                    'product_id' => $productId,
                    'parameter_id' => $parameterId,
                ],
                [
                    'value' => (string) $value,
                ]
            );
        }
    }

    private function syncProductImages(Product $product, array $images): void
    {
        $existingImageIds = collect($images)
            ->pluck('id')
            ->filter()
            ->map(fn($id) => (int) $id)
            ->values();

        $validKeptImageIds = $product->images()
            ->whereIn('id', $existingImageIds)
            ->pluck('id');

        $imagesToDelete = $product->images()
            ->whereNotIn('id', $validKeptImageIds)
            ->get();

        foreach ($imagesToDelete as $image) {
            $this->deleteProductImageFile($image->src);
            $this->deleteProductImageFile($image->thumb_src);
            $this->deleteProductImageFile($image->crop_src);
            $image->delete();
        }

        // Formadagi tartib saqlanadi: birinchi rasm — asosiy (kanal postida ham shu chiqadi)
        $sort = 0;
        foreach ($images as $image) {
            if (!empty($image['id'])) {
                $existingImage = $product->images()->find($image['id']);

                if ($existingImage && $existingImage->sort !== $sort) {
                    $existingImage->update(['sort' => $sort]);
                }
                if ($existingImage) {
                    $sort++;
                }

                if ($existingImage && $this->hasCropData($image)) {
                    $crop = $this->normalizeCrop($image);

                    if (
                        !empty($image['crop_changed'])
                        || $existingImage->crop_x !== $crop['crop_x']
                        || $existingImage->crop_y !== $crop['crop_y']
                        || (float) $existingImage->crop_scale !== $crop['crop_scale']
                    ) {
                        $this->deleteProductImageFile($existingImage->crop_src);
                        $existingImage->update([
                            'crop_src' => null,
                            ...$crop,
                        ]);
                    }
                }

                continue;
            }

            $uploadedFile = $image['file'] ?? null;

            if (!$uploadedFile instanceof UploadedFile) {
                continue;
            }

            $crop = $this->normalizeCrop($image);
            $path = $this->storeProductImage($uploadedFile);

            ProductImage::create([
                'product_id' => $product->id,
                'src' => $path,
                'thumb_src' => ProductThumbnail::make($path),
                'sort' => $sort++,
                ...$crop,
            ]);
        }
    }

    private function hasCropData(array $image): bool
    {
        return array_key_exists('crop_x', $image)
            || array_key_exists('crop_y', $image)
            || array_key_exists('crop_scale', $image);
    }

    private function normalizeCrop(array $crop): array
    {
        return \App\Support\ImageCrop::normalize($crop);
    }

    private function storeProductImage(UploadedFile $file): string
    {
        if (!$file->isValid()) {
            throw new \InvalidArgumentException("Faylni yuklashda xatolik yuz berdi: " . $file->getErrorMessage());
        }

        if (!in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \InvalidArgumentException("Rasm formati qo'llab-quvvatlanmaydi.");
        }

        $filename = Str::uuid() . '.webp';
        $path = 'products/' . $filename;
        $destination = public_path('storage/' . $path);

        File::ensureDirectoryExists(dirname($destination));

        $contents = $file->get();

        ImageManager::usingDriver(Driver::class)
            ->decode($contents)
            ->scaleDown(self::MAX_IMAGE_DIMENSION, self::MAX_IMAGE_DIMENSION)
            ->encode(new WebpEncoder(quality: 82, strip: true))
            ->save($destination);

        return $path;
    }

    private function deleteProductImageFile(?string $src): void
    {
        if (!$src) {
            return;
        }

        $fullPath = public_path('storage/' . ltrim($src, '/'));

        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }

    /** Egasi muddat tugashidan shuncha kun oldin uzaytira oladi (ilovadagi "Uzaytirish" tugmasi ham shu oraliqda) */
    public const EXTEND_WINDOW_DAYS = 3;

    /**
     * Faollashtirish (o'chiq e'lon) yoki uzaytirish (faol, muddati tugayotgan): muddat qolgan kunlar ustiga qo'shiladi —
     * aks holda qisqa muddatli kategoriyada "uzaytirish" muddatni qisqartirib qo'yardi.
     */
    public function activate(Product $product): Product
    {
        $expiresAt = $product->category->listingExpiresAt();
        $current = $product->isPermanent() || ! $product->expires_at ? null : Carbon::parse($product->expires_at);
        if ($expiresAt && $current?->isFuture()) {
            $remaining = now()->diffInSeconds($current);
            // Oldindan ko'p marta bosib cheksiz yig'ib bo'lmaydi: qolgan qismi ko'pi bilan EXTEND_WINDOW_DAYS kun
            $expiresAt = $expiresAt->copy()->addSeconds((int) min($remaining, self::EXTEND_WINDOW_DAYS * 86400));
        }
        $product->expires_at = $expiresAt;
        $product->published_at = now();
        // Qayta sotuvga chiqdi — "Sotildi" belgisi olinadi
        $product->sold_at = null;
        $product->save();

        return $product;
    }

    /** $sold — egasi "Sotildi" deb to'xtatdi (platforma orqali sotilganlar statistikasi) */
    public function deActivate(Product $product, bool $sold = false): Product
    {
        $product->expires_at = now()->subMinute();
        $product->sold_at = $sold ? now() : null;
        $product->save();

        return $product;
    }

    public function delete(Product $product): void
    {
        // Soft delete: admin tiklay olishi uchun rasmlar saqlanib qoladi
        $product->delete();
    }

    /** Butunlay o'chirish (admin, arxivdan): rasm fayllari ham diskdan o'chadi */
    public function forceDelete(Product $product): void
    {
        foreach ($product->images()->get() as $image) {
            $this->deleteProductImageFile($image->src);
            $this->deleteProductImageFile($image->thumb_src);
            $this->deleteProductImageFile($image->crop_src);
        }

        DB::transaction(function () use ($product): void {
            // favorites jadvalida cascade yo'q — avval o'zimiz tozalaymiz
            $product->favorites()->delete();
            // Kanal posti identifikatorlari (jadvalda foreign key yo'q — o'zimiz tozalaymiz)
            \App\Models\ProductTelegramId::where('product_id', $product->id)->delete();
            $product->forceDelete();
        });
    }
}
