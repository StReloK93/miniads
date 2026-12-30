<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\TelegramController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\TelegramAuth;
use App\Http\Middleware\OptionalSanctumAuth;

Route::get('/user', function (Request $request) {
    return $request->user()->load('activeDistrict');
})->middleware('auth:sanctum');

Route::post('/telegram/sign-in', [AuthController::class, 'telegramSignIn'])->middleware(TelegramAuth::class);
Route::post('/telegram/widget-sign-in', [AuthController::class, 'telegramWidgetAuth']);


// Nom Telegraph paketining "telegraph.webhook" route'idan farq qilishi shart — aks holda `php artisan optimize` (route:cache) xato beradi
Route::post('/telegram/webhook', [TelegramController::class, 'webhook'])->name('telegram.webhook');

// Instagram direkt bot (Meta webhook): GET — ulashda tekshirish, POST — xabarlar (imzo tekshiriladi)
Route::get('/instagram/webhook', [App\Http\Controllers\InstagramWebhookController::class, 'verify'])->name('instagram.webhook.verify');
Route::post('/instagram/webhook', [App\Http\Controllers\InstagramWebhookController::class, 'receive'])->name('instagram.webhook');

if (app()->environment('local')) {
    Route::post('/test-auth', [AuthController::class, 'testAuth']);
}


Route::controller(App\Http\Controllers\CategoryController::class)->group(function () {
    Route::get('/categories/parents/{id?}', 'parents');
    Route::get('/categories/counts', 'counts');
    Route::get('/categories/featured', 'featured');
    Route::get('categories/{id}/products', 'products')->middleware(OptionalSanctumAuth::class);
});

// E'lonlarni ko'rish ro'yxatdan o'tmagan foydalanuvchilar uchun ham ochiq
Route::middleware(OptionalSanctumAuth::class)->controller(App\Http\Controllers\ProductController::class)->group(function () {
    Route::get('/products/custom/feed', 'feed');
    Route::get('/products/custom/latest_ten', 'latestTen');
    Route::get('/products/custom/search', 'search');
    Route::get('/products/custom/count', 'count');
    Route::get('/products/custom/trips', 'trips');
    Route::get('/products/{id}', 'show')->whereNumber('id');
});
// Qidiruv statistikasi (mehmonlar ham): ilova so'rov "o'rnashgan"da bir marta yuboradi
Route::post('/search-log', [App\Http\Controllers\ProfileController::class, 'logSearch'])
    ->middleware([OptionalSanctumAuth::class, 'throttle:30,1']);
// Ilovadagi xatolar (forma yuborilmadi, JS xatosi) — admin chatiga ogohlantirish
Route::post('/client-errors', [App\Http\Controllers\ClientErrorController::class, 'store'])
    ->middleware([OptionalSanctumAuth::class, 'throttle:20,1']);
// Faollik statistikasi: ilova ~30 soniyada bir paket yuboradi (ilova ochilishi, sahifalar, aloqa tugmalari)
Route::post('/activity', [App\Http\Controllers\ActivityController::class, 'store'])
    ->middleware([OptionalSanctumAuth::class, 'throttle:30,1']);
Route::apiResource('categories', App\Http\Controllers\CategoryController::class)->only('index', 'show');
Route::apiResource('parameters', App\Http\Controllers\ParameterController::class)->only('index', 'show');
Route::get('categories/{category}/parameters', [App\Http\Controllers\CategoryParameterController::class, 'index']);
Route::get('districts', [App\Http\Controllers\DistrictController::class, 'index']);
Route::get('districts/counts', [App\Http\Controllers\DistrictController::class, 'counts']);
// Vitrinalar: katalog va sahifa hammaga ochiq (egasi o'zining tasdiqlanmaganini ham ko'radi)
Route::middleware(OptionalSanctumAuth::class)->controller(App\Http\Controllers\VitrinaController::class)->group(function () {
    Route::get('/vitrinas', 'index');
    // Qidiruvdagi "Vitrinalardan" bloki ({slug} dan oldin turishi shart emas — yo'li boshqa)
    Route::get('/vitrina-items/search', 'searchItems');
    Route::get('/vitrinas/{slug}', 'show');
});
Route::get('price-types', [App\Http\Controllers\PriceTypeController::class, 'index']);
Route::get('price-types/{id}', [App\Http\Controllers\PriceTypeController::class, 'show']);

Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::prefix('admin')->controller(App\Http\Controllers\AdminController::class)->group(function () {
        Route::get('dashboard', 'dashboard');
        // Bosh sahifa: tanlangan bitta kun bo'yicha hisobot (?date=YYYY-MM-DD)
        Route::get('day', App\Http\Controllers\AdminDayController::class);
        Route::get('products', 'products');
        Route::patch('products/{id}/status', 'updateProductStatus');
        Route::patch('products/{id}/expiry', 'updateProductExpiry');
        Route::delete('products/{id}', 'deleteProduct');
        Route::post('products/{id}/restore', 'restoreProduct');
        Route::delete('products/{id}/force', 'forceDeleteProduct');
        Route::post('products/{id}/reports/resolve', 'resolveReports');
        Route::post('products/bulk', 'bulkProducts');
        // Tahlil: "necha kishi" va "kim" bo'yicha
        Route::get('search-stats', [App\Http\Controllers\AdminInsightsController::class, 'searchStats']);
        Route::get('saved-searches', [App\Http\Controllers\AdminInsightsController::class, 'savedSearches']);
        Route::get('process', [App\Http\Controllers\AdminInsightsController::class, 'process']);
        // Kategoriyalar: qayerga kirishadi, odamlar va AI nima qo'yyapti (?scope=active|7|30|all)
        Route::get('category-stats', App\Http\Controllers\AdminCategoryStatsController::class);
        Route::get('audience', [App\Http\Controllers\AdminInsightsController::class, 'audience']);
        Route::get('activity', 'activity');
        Route::get('moderation', 'moderationSettings');
        Route::post('moderation', 'updateModerationSettings');
        Route::get('users', 'users');
        Route::patch('users/{id}/role', 'updateUserRole');
        Route::post('users/{id}/block', 'blockUser');
        Route::post('users/{id}/unblock', 'unblockUser');
        Route::post('users/{id}/check-channels', 'checkUserChannels');
        // Ogohlantirish/tushuntirish: e'lon muallifiga yoki foydalanuvchiga
        Route::get('users/{id}/messages', 'userMessages');
        // Ilovadagi yo'li: qaysi sahifalarga kirdi, nimani ko'rdi, qayerda xato oldi (kunlar bo'yicha)
        Route::get('users/{id}/journey', 'userJourney');
        Route::post('messages', 'sendUserMessage');
        Route::get('bot-settings', 'getBotSettings');
        Route::post('bot-settings', 'updateBotSettings');
        Route::post('bot-settings/run-now', 'runBotImport');
        Route::post('bot-import-url', 'importBotPost');
        Route::post('bot-import-text', 'importBotText');
        // Post: kanalga va/yoki bot obunachilariga, hozir yoki belgilangan vaqtda
        Route::controller(App\Http\Controllers\AdminPostController::class)->group(function () {
            Route::get('channel-post', 'defaults');
            Route::post('channel-post', 'store');
            Route::post('post-preview', 'preview');
            Route::get('scheduled-posts', 'scheduled');
            Route::delete('scheduled-posts/{id}', 'cancel');
            Route::get('broadcasts', 'broadcasts');
            Route::get('channel-live-post', 'live');
            Route::post('channel-live-post', 'updateLive');
        });
        // Taqiqlangan raqam va @username'lar
        Route::controller(App\Http\Controllers\AdminBlockedContactController::class)->prefix('blocked-contacts')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::delete('{id}', 'destroy');
        });
        // Instagram: sozlamalar va chiqqan storylar
        Route::get('instagram', [App\Http\Controllers\AdminInstagramController::class, 'show']);
        Route::post('instagram', [App\Http\Controllers\AdminInstagramController::class, 'update']);
        // Tizim holati va baza nusxasi
        Route::get('system', [App\Http\Controllers\AdminSystemController::class, 'show']);
        Route::post('system/backup', [App\Http\Controllers\AdminSystemController::class, 'backup']);
        Route::get('vitrinas', [App\Http\Controllers\VitrinaController::class, 'adminIndex']);
        Route::patch('vitrinas/{id}', [App\Http\Controllers\VitrinaController::class, 'adminUpdate']);
        Route::delete('vitrinas/{id}', [App\Http\Controllers\VitrinaController::class, 'adminDestroy']);
    });

    Route::controller(App\Http\Controllers\CategoryController::class)->group(function () {
        Route::post('/categories/change_parent/{id}', 'changeParent');
        Route::delete('categories/{id}/force', 'forceDelete');
        Route::post('categories/{id}', 'update');
        Route::post('categories', 'store');
        Route::delete('categories/{id}', 'destroy');
    });
    Route::apiResource('parameters', App\Http\Controllers\ParameterController::class)->only('store', 'update', 'destroy');
    Route::apiResource('categories.parameters', App\Http\Controllers\CategoryParameterController::class)->only('store');
    Route::apiResource('districts', App\Http\Controllers\DistrictController::class)->only('store', 'update', 'destroy');
    Route::apiResource('price-types', App\Http\Controllers\PriceTypeController::class)->except('index');
});



Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/back-colors', [App\Http\Controllers\BackColorController::class, 'index']);
    // Administratsiyadan kelgan xabarlar: Profil'da ro'yxat, o'qilmaganlari menyuda belgi
    Route::get('/messages', [App\Http\Controllers\AdminMessageController::class, 'index']);
    Route::post('/messages/read', [App\Http\Controllers\AdminMessageController::class, 'markRead']);

    Route::get('/products/custom/my_ads/{status}', [App\Http\Controllers\ProductController::class, 'myAds']);
    // "Matn bilan e'lon": AI formani to'ldiradi (kunlik limit controllerda). /products/{id} dan oldin turishi shart
    Route::get('/products/ai-draft/quota', [App\Http\Controllers\ProductDraftController::class, 'quota']);
    Route::post('/products/ai-draft', App\Http\Controllers\ProductDraftController::class)->middleware('throttle:10,1');
    Route::post('/products/{id}/deactivate', [App\Http\Controllers\ProductController::class, 'deactivate']);
    Route::post('/products/{id}/activate', [App\Http\Controllers\ProductController::class, 'activate']);
    Route::post('/products/{id}/report', [App\Http\Controllers\ProductController::class, 'report'])->middleware('throttle:10,1');
    Route::get('/report-reasons', [App\Http\Controllers\ProductController::class, 'reportReasons']);
    // O'z vitrinalarim (Vitrina::MAX_PER_USER tagacha): bo'limlar va mahsulotlar (multipart — POST bilan)
    Route::prefix('my-vitrinas')->controller(App\Http\Controllers\VitrinaController::class)->group(function () {
        Route::get('/', 'mineIndex');
        Route::post('/', 'store');
        Route::get('/{id}', 'mine')->whereNumber('id');
        Route::post('/{id}', 'update')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->whereNumber('id');
        Route::post('/{id}/sections', 'storeSection');
        Route::patch('/{id}/sections/{sectionId}', 'updateSection');
        Route::delete('/{id}/sections/{sectionId}', 'destroySection');
        Route::post('/{id}/items', 'storeItem');
        Route::post('/{id}/items/order', 'orderItems');
        Route::get('/{id}/stats', 'stats');
        Route::post('/{id}/items/{itemId}', 'updateItem')->whereNumber('itemId');
        Route::delete('/{id}/items/{itemId}', 'destroyItem');
    });

    Route::controller(App\Http\Controllers\ProfileController::class)->group(function () {
        Route::get('/profile', 'show');
        Route::patch('/profile', 'update');
        Route::post('/profile/write-access', 'writeAccess');
    });
    Route::apiResource('saved-searches', App\Http\Controllers\SavedSearchController::class)->except('update');
    Route::patch('saved-searches/{id}', [App\Http\Controllers\SavedSearchController::class, 'update']);
    Route::post('/products/{id}', [App\Http\Controllers\ProductController::class, 'update']);
    Route::get('/products/{id}/edit', [App\Http\Controllers\ProductController::class, 'edit']);


    Route::apiResource('favorites', App\Http\Controllers\FavoriteController::class)->only('index', 'store', 'destroy');
    Route::apiResource('products', App\Http\Controllers\ProductController::class)->except('update', 'show');
    Route::post('/user/change-district', [AuthController::class, 'changeDistrict']);
    Route::post('/logout', [AuthController::class, 'logout']);
});




