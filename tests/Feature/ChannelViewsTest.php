<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductTelegramId;
use App\Models\User;
use App\Services\Bot\TelegramChannelScraperService;
use App\Services\ProductResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function channelPost(int $id, string $views): string
{
    return '<div class="tgme_widget_message_wrap"><div class="tgme_widget_message" data-post="testkanal/' . $id . '">'
        . '<span class="tgme_widget_message_views">' . $views . '</span></div></div>';
}

function postedProduct(User $owner, int $messageId, array $attributes = []): Product
{
    $category = Category::firstOrCreate(['name' => 'Avto']);
    $product = Product::create([
        'title' => "E'lon {$messageId}", 'category_id' => $category->id, 'user_id' => $owner->id,
        'expires_at' => now()->addDays(5), ...$attributes,
    ]);
    ProductTelegramId::create(['product_id' => $product->id, 'channel_id' => '-100500', 'message_id' => $messageId]);

    return $product;
}

function contactClick(Product $product, string $type, string $visitor, ?int $userId = null): void
{
    DB::table('contact_clicks')->insert([
        'target' => (string) $product->id, 'type' => $type, 'visitor' => $visitor, 'user_id' => $userId, 'created_at' => now(),
    ]);
}

test('channel view counts are read from the public channel page', function () {
    expect(TelegramChannelScraperService::parseViews(
        channelPost(10, '278') . channelPost(11, '1.2K') . channelPost(12, '3M')
        // Ko'rishlar soni yo'q post (masalan xizmat xabari) keyingi postnikini olib qo'ymaydi
        . '<div data-post="testkanal/13"></div>' . channelPost(14, '5'),
    ))->toBe([10 => 278, 11 => 1200, 12 => 3_000_000, 14 => 5]);
});

test('sync command pages back through the channel and never lowers a count', function () {
    config(['services.telegram.channels' => ['-100500'], 'telegraph.bots' => []]);
    $owner = User::create(['name' => 'Sotuvchi']);
    $new = postedProduct($owner, 40);
    $old = postedProduct($owner, 15);
    $expired = postedProduct($owner, 41, ['expires_at' => now()->subDay()]);
    // Telegram "1.2K" deb yaxlitlaydi — avvalgi aniqroq son saqlanadi
    $rounded = postedProduct($owner, 39);
    ProductTelegramId::where('product_id', $rounded->id)->update(['views' => 1240]);

    $this->mock(App\Services\ChannelMembershipService::class)
        ->shouldReceive('channels')->andReturn([['id' => '-100500', 'title' => 'Test', 'username' => 'testkanal']]);
    Http::fake([
        't.me/s/testkanal?before=39' => Http::response(channelPost(15, '90')),
        't.me/s/testkanal' => Http::response(channelPost(39, '1.2K') . channelPost(40, '278') . channelPost(41, '300')),
    ]);

    $this->artisan('channel:sync-views')->assertSuccessful();

    $views = ProductTelegramId::pluck('views', 'product_id');
    expect($views[$new->id])->toBe(278)
        ->and($views[$old->id])->toBe(90)
        ->and($views[$rounded->id])->toBe(1240)
        ->and($views[$expired->id])->toBe(0);
});

test('views collected by a replaced channel post are kept', function () {
    $product = postedProduct(User::create(['name' => 'Sotuvchi']), 40);
    $post = ProductTelegramId::firstWhere('product_id', $product->id);
    $post->forceFill(['views' => 200])->save();

    $post->update(['message_id' => 55]);
    $post->refresh()->forceFill(['views' => 30])->save();

    expect(ProductResults::attach(collect([$product]))->first()->channel_views)->toBe(230);
});

test('seller sees app views, channel views and people who contacted', function () {
    Sanctum::actingAs($owner = User::create(['name' => 'Sotuvchi']));
    $product = postedProduct($owner, 40, ['views_count' => 12]);
    ProductTelegramId::where('product_id', $product->id)->update(['views' => 278]);
    $offChannel = Product::create([
        'title' => 'Kanalsiz', 'category_id' => $product->category_id, 'user_id' => $owner->id, 'expires_at' => now()->addDays(5),
    ]);

    // Bir kishi ham qo'ng'iroq qildi, ham yozdi — bitta; egasining o'zi sanalmaydi
    contactClick($product, 'phone', 's-mehmon-1');
    contactClick($product, 'telegram', 's-mehmon-1');
    contactClick($product, 'phone', 's-mehmon-2');
    contactClick($product, 'phone', "u{$owner->id}", $owner->id);

    $ads = collect($this->getJson('/api/products/custom/my_ads/all')->assertOk()->json())->keyBy('id');

    expect($ads[$product->id])->toMatchArray(['views_count' => 12, 'channel_views' => 278, 'contacts_count' => 2])
        ->and($ads[$offChannel->id]['channel_views'])->toBeNull()
        ->and($ads[$offChannel->id]['contacts_count'])->toBe(0);
});

test('expiry reminder tells the seller how the ad performed and is sent once', function () {
    Cache::flush();
    $owner = User::create(['name' => 'Sotuvchi', 'notify_expiry' => true]);
    $owner->forceFill(['bot_can_message' => true])->save();
    $product = postedProduct($owner, 40, ['views_count' => 12, 'expires_at' => now()->addDay()]);
    ProductTelegramId::where('product_id', $product->id)->update(['views' => 278]);

    $texts = [];
    $this->mock(App\Services\TelegramNotifier::class)->shouldReceive('toUser')
        ->andReturnUsing(function ($user, string $text) use (&$texts) {
            $texts[] = $text;

            return true;
        });

    $this->artisan('notifications:expiring')->assertSuccessful();
    $this->artisan('notifications:expiring')->assertSuccessful();

    expect($texts)->toHaveCount(1)
        ->and($texts[0])->toContain("Ilovada ko'rildi: 12 · Kanalda ko'rildi: 278")
        ->not->toContain("Bog'landi");
});
