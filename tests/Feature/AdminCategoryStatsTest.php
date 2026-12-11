<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function statsAd(User $user, Category $category, array $attributes = []): Product
{
    $product = Product::withoutEvents(fn () => Product::create([
        'title' => 'Telefon',
        'description' => 'Yaxshi holatda',
        'price' => 100,
        'category_id' => $category->id,
        'user_id' => $user->id,
        'phone' => '+998901234567',
        'expires_at' => now()->addDays(10),
    ]));
    $product->forceFill($attributes)->saveQuietly();

    return $product;
}

test('category stats split ads by people and AI, active and all time', function () {
    Sanctum::actingAs($admin = User::create(['name' => 'Admin', 'role' => 'admin']));
    $electronics = Category::create(['name' => 'Elektronika']);
    $phones = Category::create(['name' => 'Telefonlar', 'parent_id' => $electronics->id]);
    $cars = Category::create(['name' => 'Avtomobillar']);

    $viewed = statsAd($admin, $phones);
    statsAd($admin, $phones, ['is_bot' => true]);
    statsAd($admin, $phones, ['is_bot' => true, 'expires_at' => now()->subDay()]);
    statsAd($admin, $cars)->delete();
    // 40 kun oldin qo'yilgan — "30 kun"ga kirmaydi
    statsAd($admin, $cars, ['created_at' => now()->subDays(40)]);

    DB::table('activity_stats')->insert([
        ['date' => now()->subDays(2)->toDateString(), 'event' => 'product_view', 'ref' => (string) $viewed->id, 'hits' => 7, 'users' => 3],
        ['date' => now()->subDays(60)->toDateString(), 'event' => 'product_view', 'ref' => (string) $viewed->id, 'hits' => 5, 'users' => 2],
        ['date' => now()->subDays(2)->toDateString(), 'event' => 'category_open', 'ref' => (string) $electronics->id, 'hits' => 4, 'users' => 4],
    ]);

    $active = $this->getJson('/api/admin/category-stats')->assertOk();
    $row = fn ($response, Category $category) => collect($response->json('categories'))->firstWhere('id', $category->id);

    expect($active->json('scope'))->toBe('active')
        ->and($row($active, $phones))->toMatchArray(['parent_id' => $electronics->id, 'views' => 7, 'people' => 1, 'ai' => 1])
        ->and($row($active, $electronics)['opens'])->toBe(4)
        ->and($row($active, $cars)['people'])->toBe(1)
        ->and($active->json('totals'))->toBe(['views' => 7, 'opens' => 4, 'people' => 2, 'ai' => 1]);

    $month = $this->getJson('/api/admin/category-stats?scope=30')->assertOk();
    // Muddati tugagan va o'chirilgan ham sanaladi, 40 kun oldingisi — yo'q
    expect($row($month, $phones))->toMatchArray(['people' => 1, 'ai' => 2])
        ->and($row($month, $cars)['people'])->toBe(1);

    $all = $this->getJson('/api/admin/category-stats?scope=all')->assertOk();
    expect($row($all, $phones)['views'])->toBe(12)
        ->and($row($all, $cars)['people'])->toBe(2)
        ->and($all->json('visits_since'))->toBeNull();

    $this->getJson('/api/admin/category-stats?scope=year')->assertUnprocessable();
});

test('category stats are admin only', function () {
    Sanctum::actingAs(User::create(['name' => 'Odam']));

    $this->getJson('/api/admin/category-stats')->assertForbidden();
});
