<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\SavedSearch;
use App\Models\User;
use App\Services\TelegramNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->watcher = User::create(['name' => 'Xaridor', 'notify_saved_searches' => true]);
    $this->watcher->forceFill(['bot_can_message' => true])->save();
    $this->owner = User::create(['name' => 'Sotuvchi']);
    $this->flats = Category::create(['name' => 'Kvartira']);
    $this->cars = Category::create(['name' => 'Avto']);
    $this->texts = [];
    $this->mock(TelegramNotifier::class)->shouldReceive('toUser')
        ->andReturnUsing(function ($user, string $text) {
            $this->texts[] = $text;

            return true;
        });
    $this->post = fn (Category $category, string $title, array $extra = []) => Product::create([
        'title' => $title, 'category_id' => $category->id, 'user_id' => $this->owner->id, 'expires_at' => now()->addDays(5), ...$extra,
    ]);
});

test('a category can be watched without a query', function () {
    Sanctum::actingAs($this->watcher);

    $this->postJson('/api/saved-searches', [
        'query' => '', 'label' => 'Kvartira', 'params' => ['category_id' => $this->flats->id, 'price_to' => 500],
    ])->assertCreated()
        ->assertJsonPath('query', '')
        // Bo'limdan boshqa filtrlar ham saqlanadi
        ->assertJsonPath('params.price_to', 500);

    // So'z ham, bo'lim ham yo'q — har qanday e'lon mos kelib qolardi
    $this->postJson('/api/saved-searches', ['query' => '', 'label' => 'Hammasi'])->assertUnprocessable();
    $this->postJson('/api/saved-searches', ['label' => 'Hammasi', 'params' => ['with_image' => 1]])->assertUnprocessable();
    $this->postJson('/api/saved-searches', ['label' => "Yo'q", 'params' => ['category_id' => 9999]])->assertUnprocessable();
});

test('category watch reports only new ads of that category', function () {
    ($this->post)($this->flats, 'Eski kvartira');
    SavedSearch::create([
        'user_id' => $this->watcher->id, 'query' => '', 'label' => 'Kvartira',
        'params' => ['category_id' => $this->flats->id], 'last_product_id' => Product::max('id'),
    ]);
    ($this->post)($this->flats, 'Yangi kvartira');
    ($this->post)($this->cars, 'Nexia');

    $this->artisan('notifications:saved-searches')->assertSuccessful();

    expect($this->texts)->toHaveCount(1)
        ->and($this->texts[0])->toContain('Yangi kvartira')->not->toContain('Eski kvartira')->not->toContain('Nexia');
});

test('category watch gathers ads and writes at most once in the interval', function () {
    SavedSearch::create([
        'user_id' => $this->watcher->id, 'query' => '', 'label' => 'Kvartira',
        'params' => ['category_id' => $this->flats->id], 'last_product_id' => 0,
    ]);
    ($this->post)($this->flats, 'Birinchi');
    $this->artisan('notifications:saved-searches');
    ($this->post)($this->flats, 'Ikkinchi');
    $this->artisan('notifications:saved-searches');
    ($this->post)($this->flats, 'Uchinchi');
    $this->artisan('notifications:saved-searches');
    expect($this->texts)->toHaveCount(1);

    $this->travel(SavedSearch::CATEGORY_INTERVAL_HOURS)->hours();
    $this->artisan('notifications:saved-searches');

    // Oraliqda chiqqanlar yo'qolmaydi — bitta xabarda keladi
    expect($this->texts)->toHaveCount(2)
        ->and($this->texts[1])->toContain('Ikkinchi')->toContain('Uchinchi')->not->toContain('Birinchi');
});

test('query watch is still checked every run', function () {
    SavedSearch::create(['user_id' => $this->watcher->id, 'query' => 'nexia', 'label' => 'nexia', 'last_product_id' => 0]);
    ($this->post)($this->cars, 'Nexia oq');
    $this->artisan('notifications:saved-searches');
    ($this->post)($this->cars, 'Nexia qora');
    $this->artisan('notifications:saved-searches');

    expect($this->texts)->toHaveCount(2);
});

test('expired or deleted ad offers its category and similar ads', function () {
    $expired = ($this->post)($this->flats, 'Tugagan', ['expires_at' => now()->subDay(), 'phone' => '93-123-45-67']);
    $deleted = ($this->post)($this->flats, "O'chirilgan");
    $deleted->delete();
    $active = ($this->post)($this->flats, 'Faol kvartira');
    ($this->post)($this->cars, 'Nexia');

    foreach ([$expired, $deleted] as $product) {
        $response = $this->getJson("/api/products/{$product->id}")->assertNotFound()
            ->assertJsonPath('is_expired', true)
            ->assertJsonPath('category.id', $this->flats->id)
            ->assertJsonCount(1, 'similar_products')
            ->assertJsonPath('similar_products.0.id', $active->id);
        // Tugagan e'lonning raqami begonaga ko'rinmaydi
        expect($response->getContent())->not->toContain('93-123-45-67');
    }

    $this->getJson('/api/products/999999')->assertNotFound()
        ->assertJsonPath('is_expired', false)
        ->assertJsonPath('category', null)
        ->assertJsonPath('similar_products', []);
});
