<?php

use App\Models\Category;
use App\Models\Favorite;
use App\Models\Product;
use App\Models\SavedSearch;
use App\Models\User;
use App\Services\ActivityLog;
use App\Support\AdIntent;
use App\Support\UzbekText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function writeActivity(string $date, array $rows): string
{
    $path = storage_path("app/activity/{$date}.log");
    File::ensureDirectoryExists(dirname($path));
    File::put($path, implode("\n", array_map('json_encode', $rows)) . "\n");

    return $path;
}

test('one person typing many searches counts as one searcher', function () {
    Sanctum::actingAs(User::create(['name' => 'Administrator', 'role' => 'admin']));
    $user = User::create(['name' => 'Qidiruvchi']);
    $now = now();
    foreach (['iphone', 'iphone 13', 'iphone 13 pro'] as $query) {
        DB::table('search_logs')->insert(['query' => $query, 'results_count' => 0, 'user_id' => $user->id, 'visitor' => "u{$user->id}", 'created_at' => $now]);
    }
    DB::table('search_logs')->insert(['query' => 'iphone', 'results_count' => 2, 'visitor' => 'sguest-session-1', 'created_at' => $now]);

    $response = $this->getJson('/api/admin/search-stats?days=7')->assertOk();

    expect($response->json('total'))->toBe(4)
        ->and($response->json('people'))->toBe(2)
        ->and($response->json('people_registered'))->toBe(1)
        ->and(collect($response->json('top'))->firstWhere('query', 'iphone')['people'])->toBe(2);

    $searcher = collect($response->json('searchers'))->firstWhere('visitor', "u{$user->id}");
    expect($searcher['user']['name'])->toBe('Qidiruvchi')
        ->and($searcher['queries'])->toBe(3)
        ->and(collect($searcher['recent'])->pluck('query')->all())->toContain('iphone 13 pro');
});

test('search log remembers who searched, including guests by session', function () {
    $this->withHeader('X-Session', 'guest-session-abc')
        ->postJson('/api/search-log', ['query' => 'Nexia', 'results_count' => 3])
        ->assertNoContent();

    expect(DB::table('search_logs')->value('visitor'))->toBe('sguest-session-abc');
});

test('ad-like searches are recognised', function (string $text, bool $expected) {
    expect(AdIntent::looksLikeAd(UzbekText::normalize($text)))->toBe($expected);
})->with([
    ['Nexia 2 sotiladi', true],
    ["e'lon berish", true],
    ['Продаю iPhone 12', true],
    ['iphone 93 123 45 67', true],
    ['kvartira 45 ming dollar', true],
    ['iphone 13', false],
    ['nexia', false],
    ['ishchi kerak', false],
]);

test('ad-like searches show up for the admin with the person', function () {
    Sanctum::actingAs(User::create(['name' => 'Administrator', 'role' => 'admin']));
    $user = User::create(['name' => 'Sotuvchi']);
    DB::table('search_logs')->insert([
        ['query' => 'nexia 2 sotiladi 93 123 45 67', 'results_count' => 0, 'user_id' => $user->id, 'visitor' => "u{$user->id}", 'created_at' => now()],
        ['query' => 'nexia', 'results_count' => 5, 'user_id' => $user->id, 'visitor' => "u{$user->id}", 'created_at' => now()],
    ]);

    $response = $this->getJson('/api/admin/search-stats?days=7')->assertOk();

    expect($response->json('ad_like_people'))->toBe(1)
        ->and($response->json('ad_like.0.query'))->toBe('nexia 2 sotiladi 93 123 45 67')
        ->and($response->json('ad_like.0.user.name'))->toBe('Sotuvchi');
});

test('a person tapping the phone many times counts once', function () {
    Sanctum::actingAs(User::create(['name' => 'Administrator', 'role' => 'admin']));
    $buyer = User::create(['name' => 'Xaridor']);
    $category = Category::create(['name' => 'Avto']);
    $product = Product::create(['title' => 'Nexia', 'category_id' => $category->id, 'user_id' => $buyer->id, 'expires_at' => now()->addDays(5)]);
    $date = now()->toDateString();
    $t = now()->timestamp;
    $path = writeActivity($date, [
        ['u' => $buyer->id, 'e' => 'contact_phone', 'r' => (string) $product->id, 't' => $t],
        ['u' => $buyer->id, 'e' => 'contact_phone', 'r' => (string) $product->id, 't' => $t + 5],
        ['u' => $buyer->id, 'e' => 'contact_phone', 'r' => (string) $product->id, 't' => $t + 9],
        ['s' => 'guest-session-1', 'e' => 'contact_phone', 'r' => (string) $product->id, 't' => $t],
    ]);

    try {
        ActivityLog::aggregate($date);
        ActivityLog::aggregate($date); // qayta yig'ilsa ham takrorlanmaydi
        $row = collect($this->getJson('/api/admin/products')->json('data'))->firstWhere('id', $product->id);
        $day = $this->getJson("/api/admin/day?date={$date}")->json('metrics.contacts');
    } finally {
        File::delete($path);
    }

    expect(DB::table('contact_clicks')->count())->toBe(2)
        ->and($row['phone_clicks'])->toBe(2)
        ->and($day)->toBe(2);
});

test('admin sees who watches which searches', function () {
    Sanctum::actingAs(User::create(['name' => 'Administrator', 'role' => 'admin']));
    $user = User::create(['name' => 'Kuzatuvchi']);
    $user->forceFill(['bot_can_message' => true])->save();
    SavedSearch::create(['user_id' => $user->id, 'query' => 'nexia', 'label' => 'nexia · Zarafshon']);
    SavedSearch::create(['user_id' => $user->id, 'query' => 'cobalt', 'label' => 'cobalt', 'is_paused' => true]);

    $response = $this->getJson('/api/admin/saved-searches')->assertOk();

    expect($response->json('summary'))->toMatchArray(['searches' => 2, 'people' => 1, 'active' => 1, 'paused' => 1])
        ->and($response->json('people.0.user.name'))->toBe('Kuzatuvchi')
        ->and($response->json('people.0.reachable'))->toBeTrue()
        ->and(collect($response->json('people.0.items'))->pluck('label')->all())->toContain('nexia · Zarafshon');
});

test('loyal users visited on more than two days and came today or yesterday', function () {
    Sanctum::actingAs($admin = User::create(['name' => 'Administrator', 'role' => 'admin']));
    $loyal = User::create(['name' => 'Sodiq']);
    $gone = User::create(['name' => 'Ketgan']);
    $visit = fn (User $user, int $ago) => DB::table('user_visits')->insert(['user_id' => $user->id, 'date' => now()->subDays($ago)->toDateString()]);
    foreach ([0, 3, 10] as $ago) {
        $visit($loyal, $ago);
    }
    foreach ([5, 6, 7, 8] as $ago) {
        $visit($gone, $ago);
    }

    $response = $this->getJson('/api/admin/audience')->assertOk();

    expect(collect($response->json('loyal'))->pluck('name')->all())->toBe(['Sodiq'])
        ->and($response->json('loyal.0.visit_days'))->toBe(3)
        ->and($response->json('summary.today'))->toBe(1)
        ->and(collect($response->json('daily'))->last())->toMatchArray(['returning' => 1, 'new' => 0])
        ->and(collect($this->getJson('/api/admin/users?segment=loyal')->json('data'))->pluck('id')->all())->toBe([$loyal->id]);
});

test('process funnel counts unique people per step', function () {
    Sanctum::actingAs(User::create(['name' => 'Administrator', 'role' => 'admin']));
    $date = now()->toDateString();
    $t = now()->startOfDay()->addHours(14)->timestamp;
    $path = writeActivity($date, [
        ['u' => 7, 'e' => 'app_open', 't' => $t],
        ['u' => 7, 'e' => 'product_view', 'r' => '1', 't' => $t],
        ['u' => 7, 'e' => 'product_view', 'r' => '2', 't' => $t],
        ['u' => 7, 'e' => 'search', 'r' => 'nexia', 't' => $t],
        ['s' => 'guest-session-1', 'e' => 'app_open', 't' => $t],
        ['s' => 'guest-session-1', 'e' => 'contact_phone', 'r' => '1', 't' => $t],
    ]);

    try {
        $response = $this->getJson('/api/admin/process?days=1')->assertOk();
    } finally {
        File::delete($path);
    }

    $weekday = (int) now()->format('N') - 1;
    expect($response->json('funnel'))->toMatchArray(['visited' => 2, 'viewed' => 1, 'searched' => 1, 'contacted' => 1])
        ->and($response->json('registered'))->toBe(1)
        ->and($response->json('guests'))->toBe(1)
        ->and($response->json("heatmap.{$weekday}.14"))->toBe(2);
});

test('expired ad opens for a person who saved it to favorites', function () {
    $owner = User::create(['name' => 'Sotuvchi']);
    $fan = User::create(['name' => 'Xaridor']);
    $stranger = User::create(['name' => 'Begona']);
    $category = Category::create(['name' => 'Avto']);
    $product = Product::create([
        'title' => 'Nexia', 'phone' => '93-123-45-67', 'category_id' => $category->id,
        'user_id' => $owner->id, 'expires_at' => now()->subDay(),
    ]);
    Favorite::create(['user_id' => $fan->id, 'product_id' => $product->id]);

    Sanctum::actingAs($stranger);
    $this->getJson("/api/products/{$product->id}")->assertNotFound();

    Sanctum::actingAs($fan);
    $this->getJson("/api/products/{$product->id}")->assertOk()
        ->assertJsonPath('is_expired', true)
        ->assertJsonPath('phone', '93-123-45-67');
});

test('admins are never counted in stats', function () {
    Sanctum::actingAs($admin = User::create(['name' => 'Administrator', 'role' => 'admin']));
    $user = User::create(['name' => 'Oddiy']);
    $category = Category::create(['name' => 'Avto']);
    $product = Product::create(['title' => 'Nexia', 'category_id' => $category->id, 'user_id' => $user->id, 'expires_at' => now()->addDays(5)]);
    $date = now()->toDateString();
    $t = now()->timestamp;
    $path = writeActivity($date, [
        ['u' => $admin->id, 'e' => 'app_open', 't' => $t],
        ['u' => $admin->id, 'e' => 'product_view', 'r' => (string) $product->id, 't' => $t],
        ['u' => $admin->id, 'e' => 'contact_phone', 'r' => (string) $product->id, 't' => $t],
        ['u' => $user->id, 'e' => 'app_open', 't' => $t],
    ]);

    // Admin qidirsa — yozilmaydi
    $this->postJson('/api/search-log', ['query' => 'nexia', 'results_count' => 1])->assertNoContent();

    try {
        $process = $this->getJson('/api/admin/process?days=1')->assertOk()->json();
        $audience = $this->getJson('/api/admin/audience')->assertOk()->json();
    } finally {
        File::delete($path);
    }

    expect(DB::table('search_logs')->count())->toBe(0)
        ->and(DB::table('contact_clicks')->count())->toBe(0)
        ->and(DB::table('user_visits')->pluck('user_id')->all())->toBe([$user->id])
        ->and($process['funnel']['visited'])->toBe(1)
        ->and($process['funnel']['viewed'])->toBe(0)
        ->and($audience['summary']['users'])->toBe(1)
        ->and((int) DB::table('activity_stats')->where('event', 'visitors')->sum('users'))->toBe(1);
});
