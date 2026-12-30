<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\ProductReport;
use App\Services\ModerationService;
use Illuminate\Validation\Rule;
use App\Services\ProductService;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use App\Services\ProductViewService;
use App\Services\ProductSearchService;
use App\Models\Vitrina;
use App\Services\ProductFilters;
use App\Services\ProductResults;
use App\Http\Requests\SaveProductRequest;
use App\Jobs\SyncProductToTelegram;
class ProductController extends Controller
{
    public function __construct(
        protected ProductService $productService,
    ) {
    }

    public function index()
    {
        return Product::withExists([
            'favorites as is_favorite' => fn($q) => $q->where('user_id', auth()->id())
        ])
            ->active()
            ->get();
    }

    public function store(SaveProductRequest $request)
    {
        $this->abortIfBlocked($request);
        $product = $this->productService->store($request);

        // Birinchi e'londagi raqam profilga yoziladi — keyingi e'lonlarda forma o'zi to'ldiradi
        $user = $request->user();
        if (! $user->phone && filled($request->input('phone'))) {
            $user->forceFill(['phone' => $request->input('phone')])->save();
        }
        $this->scanAfterResponse($product);

        // Kanalga fonda chiqadi: foydalanuvchi Telegram javobini kutmaydi, xato bo'lsa job qayta urinadi
        SyncProductToTelegram::dispatch($product->id, SyncProductToTelegram::PUBLISH);

        return response()->json([
            'message' => __('messages.ad_created'),
            'id' => $product->id,
            // Sarlavha so'ralmaydigan kategoriyada server yasagan sarlavha (muvaffaqiyat oynasi uchun)
            'title' => $product->title,
        ], 201);
    }

    public function update(SaveProductRequest $request, int $id)
    {
        $product = Product::with('images')->findOrFail($id);

        // Admin ham tahrirlay oladi (admin paneldagi "Tahrirlash" — ilovaning tahrirlash sahifasi)
        $isAdmin = $request->user()->role === 'admin';
        if (!$isAdmin && !$this->productService->isOwner($product, $request->user()->id)) {
            return response()->json([
                'message' => 'Unauthorized',
            ], 403);
        }
        if (!$isAdmin) {
            $this->abortIfBlocked($request);
        }

        $previouslyHadImage = $product->images->isNotEmpty();
        $this->productService->update($request, $product);
        if (!$isAdmin) {
            $this->scanAfterResponse($product);
        }

        SyncProductToTelegram::dispatch($product->id, SyncProductToTelegram::UPDATE, $previouslyHadImage);

        return response()->json([
            'message' => __('messages.ad_updated'),
        ]);
    }

    public function show($id, ProductViewService $viewService)
    {
        $product = Product::withExists([
            'favorites as is_favorite' => fn($q) => $q->where('user_id', auth()->id())
        ])
            ->with(['user', 'category.parent.parent'])
            ->find($id);

        if (!$product) {
            return $this->unavailable(Product::onlyTrashed()->find($id));
        }

        $user = auth()->user();
        $isOwnerOrAdmin = $user && ($user->id === $product->user_id || $user->role === 'admin');
        $isExpired = $product->expires_at && $product->expires_at < now();
        // Sevimliga qo'shgan odam muddati o'tgan e'lonni ham ochadi: raqami kerak bo'lib qolishi mumkin
        if ($isExpired && !$isOwnerOrAdmin && !$product->is_favorite) {
            return $this->unavailable($product);
        }
        $product->setAttribute('is_expired', (bool) $isExpired);

        // Egasi va adminlarning ko'rishi sanalmaydi
        if (auth()->id() !== $product->user_id && $user?->role !== 'admin') {
            $viewService->record($product, auth()->id());
        }

        $product->setRelation('similar_products', $this->similarProducts($product));

        // Sotuvchining boshqa e'lonlari — ishonch uchun. Bot e'lonlari turli odamlarniki, ularda ma'nosiz
        $sellerProducts = $product->is_bot ? collect() : Product::withExists([
            'favorites as is_favorite' => fn($q) => $q->where('user_id', auth()->id())
        ])
            ->active()
            ->where('user_id', $product->user_id)
            ->where('id', '!=', $product->id)
            ->latest('published_at')
            ->latest('id')
            ->take(6)
            ->get();

        $product->setRelation('seller_products', $sellerProducts);
        // "Hammasi · N": sotuvchining jami faol e'lonlari (shu e'londan tashqari)
        $product->setAttribute('seller_products_count', $product->is_bot ? 0 : Product::query()->setEagerLoads([])
            ->active()->where('user_id', $product->user_id)->whereKeyNot($product->id)->count());

        // "Sotuvchining vitrinalari" — faqat tasdiqlanganlari; bot e'lonlari turli odamlarniki
        $product->setRelation('seller_vitrinas', $product->is_bot ? collect() : Vitrina::approved()
            ->without('district')
            ->withCount('items')
            ->where('user_id', $product->user_id)
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'logo', 'type', 'is_verified']));

        return response()->json($product);
    }


    public function edit(Request $request, int $id)
    {
        $product = Product::withExists([
            'favorites as is_favorite' => fn($q) => $q->where('user_id', auth()->id())
        ])
            ->with(['user'])
            ->findOrFail($id);

        if (!$this->productService->isOwner($product, $request->user()->id) && $request->user()->role !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return $product;
    }

    public function feed(Request $request)
    {
        $perPage = min(max($request->integer('per_page', 12), 4), 50);

        return Product::withExists([
            'favorites as is_favorite' => fn($q) => $q->where('user_id', auth()->id())
        ])
            ->when(auth()->user()?->active_district_id, fn ($q, int $cityId) => ProductFilters::inCity($q, $cityId))
            // "E'lonlar" sahifasidagi bo'lim chiplari: root_category_id (va boshqa ro'yxat filtrlari)
            ->tap(fn ($q) => ProductFilters::apply($q, $request))
            ->active()
            ->latest('published_at')
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * Bosh sahifadagi qatnovlar qatori: oxirgi 24 soatda joylangan faol yo'lovchi/haydovchi e'lonlari soni
     * va eng yangisi (qayerdan → qayerga, jo'nash vaqti). Kategoriya bo'lmasa — null.
     */
    public function trips(Request $request)
    {
        $categoryId = Category::tripsCategoryId();
        if (!$categoryId) {
            return response()->json(null);
        }

        $query = Product::query()->setEagerLoads([])
            ->where('category_id', $categoryId)
            ->active()
            ->where('published_at', '>=', now()->subDay())
            ->when(auth()->user()?->active_district_id, fn ($q, int $cityId) => ProductFilters::inCity($q, $cityId));

        $latest = (clone $query)->with('parameter_values.parameter')->latest('published_at')->first();
        $value = fn (string $title) => $latest?->parameter_values
            ->first(fn ($item) => $item->parameter?->title === $title)?->display_value;

        return response()->json([
            'category_id' => $categoryId,
            'count' => (clone $query)->count(),
            'latest' => $latest ? [
                'id' => $latest->id,
                'from' => $value('Qayerdan'),
                'to' => $value('Qayerga'),
                'time' => $value("Jo'nash vaqti"),
            ] : null,
        ]);
    }

    public function latestTen(Request $request)
    {
        // Agar requestda paginate/page parametri bo'lsa yoki frontend scroll qilsa, feed chaqiriladi
        if ($request->has('page')) {
            return $this->feed($request);
        }

        return Product::withExists([
            'favorites as is_favorite' => fn($q) => $q->where('user_id', auth()->id())
        ])
            ->when(auth()->user()?->active_district_id, fn ($q, int $cityId) => ProductFilters::inCity($q, $cityId))
            ->active()
            ->latest('published_at')
            ->take(25)
            ->get();
    }

    /** Shunga yaqin (o'xshash) faol e'lonlar: shu bo'lim va uning yonidagi bo'limlardan */
    private function similarProducts(Product $product)
    {
        $categoryIds = [$product->category_id];
        if ($product->category && $product->category->parent_id) {
            $siblingIds = Category::where('parent_id', $product->category->parent_id)->pluck('id')->toArray();
            $categoryIds = array_unique(array_merge($categoryIds, $siblingIds));
        }

        return Product::withExists([
            'favorites as is_favorite' => fn($q) => $q->where('user_id', auth()->id())
        ])
            ->active()
            ->where('id', '!=', $product->id)
            ->whereIn('category_id', $categoryIds)
            // O'xshashlar — foydalanuvchi tanlagan shahardan (yoki butun viloyatga berilgan)
            ->when(auth()->user()?->active_district_id, fn ($q, int $cityId) => ProductFilters::inCity($q, $cityId))
            ->latest('published_at')
            ->latest('id')
            // Gorizontal lenta: bir nechta karta
            ->take(8)
            ->get();
    }

    /**
     * E'lon tugagan, sotilgan yoki o'chirilgan. Kanaldagi eski postlardan shu yerga ko'p kelinadi —
     * odam quruq "topilmadi"da qolmasin: bo'limi (kuzatish uchun) va o'xshash e'lonlar qaytadi.
     */
    private function unavailable(?Product $product)
    {
        return response()->json([
            'message' => __('messages.ad_not_found'),
            'is_expired' => $product !== null,
            'category' => $product?->category?->loadMissing('parent.parent'),
            'similar_products' => $product ? $this->similarProducts($product) : [],
        ], 404);
    }

    public function myAds(Request $request, $status)
    {
        // Admin Telegram assistent (bot) qo'ygan e'lonlarni ham ilovadan boshqaradi: ?owner=bot
        $userId = $request->query('owner') === 'bot' && $request->user()->role === 'admin'
            ? \App\Models\User::getBotUser()->id
            : $request->user()->id;

        $query = Product::where('user_id', $userId)
            ->latest();

        match ($status) {
            'active' => $query->active(),
            'expired' => $query->passive(),
            default => null,
        };

        return ProductResults::attach($query->get()->each->append('days'));
    }

    public function search(Request $request, ProductSearchService $searchService)
    {
        return $searchService->search($request);
    }

    /**
     * Filtr oynasi uchun: shu filtrlar bilan nechta faol e'lon qoladi ("12 ta e'lonni ko'rsatish").
     * search berilsa — qidiruv mantig'i bilan, aks holda kategoriya (category_id) + filtrlar bo'yicha.
     */
    public function count(Request $request, ProductSearchService $searchService)
    {
        if (filled($request->input('search'))) {
            return ['count' => count($searchService->matchingIds($request))];
        }

        return ['count' => $searchService->filtered($request)->count()];
    }


    public function activate(Request $request, int $id)
    {
        $product = Product::with('category')->findOrFail($id);

        if (!$this->canManage($request, $product)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        $this->abortIfBlocked($request);

        // "Ko'tarish" (faol e'lonni lenta boshiga chiqarish) — kuniga bir marta; tugagan e'lonni tiklash cheklanmaydi
        $isActive = $product->isPermanent() || ($product->expires_at && \Illuminate\Support\Carbon::parse($product->expires_at)->isFuture());
        if ($isActive && $product->published_at && $product->published_at->gt(now()->subDay())) {
            return response()->json(['message' => __('messages.bump_too_soon')], 429);
        }

        $this->productService->activate($product);

        return response()->json([
            'message' => __('messages.ad_activated'),
        ]);
    }

    public function deActivate(Request $request, int $id)
    {
        $product = Product::findOrFail($id);

        if (!$this->canManage($request, $product)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $this->productService->deActivate($product, $request->boolean('sold'));

        return response()->json([
            'message' => __('messages.ad_deactivated'),
        ]);
    }





    public function destroy(Request $request, int $id)
    {
        $product = Product::with('images')->findOrFail($id);

        if (!$this->canManage($request, $product)) {
            return response()->json([
                'message' => 'Unauthorized',
            ], 403);
        }

        $this->productService->delete($product);

        SyncProductToTelegram::dispatch($product->id, SyncProductToTelegram::DELETE);

        return response()->json([
            'message' => __('messages.ad_deleted'),
        ]);
    }

    /**
     * E'lon ustidan shikoyat. Bitta foydalanuvchi — bitta shikoyat: qayta yuborsa sababi yangilanadi
     * va (admin avval yopgan bo'lsa ham) yana ko'rib chiqishga tushadi.
     */
    public function report(Request $request, int $id)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', Rule::in(ProductReport::REASONS)],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $product = Product::findOrFail($id);
        abort_if((int) $product->user_id === (int) $request->user()->id, 422, __('messages.report_own'));

        ProductReport::updateOrCreate(
            ['product_id' => $product->id, 'user_id' => $request->user()->id],
            [...$validated, 'resolved_at' => null],
        );

        // Admin chatiga xabar javobdan keyin: foydalanuvchi Telegram API'ni kutib qolmasin
        app()->terminating(fn () => app(ModerationService::class)->reportAdded($product));

        return response()->json(['message' => __('messages.report_sent')]);
    }

    private function scanAfterResponse(Product $product): void
    {
        app()->terminating(function () use ($product): void {
            try {
                app(ModerationService::class)->scan($product->fresh());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Moderatsiya tekshiruvi xatosi: {$e->getMessage()}", ['product_id' => $product->id]);
            }
        });
    }

    public function reportReasons()
    {
        return collect(ProductReport::REASONS)
            ->map(fn (string $id) => ['id' => $id, 'label' => __("messages.reasons.{$id}")]);
    }

    /** E'lon egasi yoki admin (admin bot e'lonlarini ham ilovadan boshqaradi) */
    private function canManage(Request $request, Product $product): bool
    {
        return $request->user()->role === 'admin'
            || $this->productService->isOwner($product, $request->user()->id);
    }

    private function abortIfBlocked(Request $request): void
    {
        abort_if(
            $request->user()?->isBlocked(),
            403,
            __('messages.blocked'),
        );
    }
}