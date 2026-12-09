<?php

use App\Models\Category;
use App\Models\Favorite;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\User;
use App\Services\CurrencyRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->uzs = PriceType::create(['name' => 'UZS', 'type' => "So'm", 'position' => 'right']);
    $this->usd = PriceType::create(['name' => 'USD', 'type' => '$', 'position' => 'left']);
    $this->usd->forceFill(['rate' => 12000])->save();

    $this->user = User::create(['name' => 'Sotuvchi', 'role' => 'user']);
    $this->category = Category::create(['name' => 'Avto', 'is_page' => true]);

    $this->make = fn (?int $price, PriceType $type, $expires = null) => Product::create([
        'title' => "E'lon", 'category_id' => $this->category->id, 'user_id' => $this->user->id,
        'price' => $price, 'price_type_id' => $type->id, 'expires_at' => $expires ?? now()->addDay(),
    ]);
});

test('price in sum is stored using the currency rate', function () {
    $dollar = ($this->make)(500, $this->usd);
    $sum = ($this->make)(5_000_000, $this->uzs);
    $free = ($this->make)(null, $this->uzs);

    expect((float) $dollar->fresh()->price_uzs)->toBe(6_000_000.0)
        ->and((float) $sum->fresh()->price_uzs)->toBe(5_000_000.0)
        ->and($free->fresh()->price_uzs)->toBeNull();
});

test('cheap sort and price range compare dollars and sums by rate', function () {
    $dollar = ($this->make)(500, $this->usd);        // 6 000 000 so'm
    $sum = ($this->make)(5_000_000, $this->uzs);
    $free = ($this->make)(null, $this->uzs);         // kelishiladi — oxirida

    $ids = collect($this->getJson("/api/categories/{$this->category->id}/products?sort=cheap")->assertOk()->json('products'))->pluck('id');
    expect($ids->all())->toBe([$sum->id, $dollar->id, $free->id]);

    $ids = collect($this->getJson("/api/categories/{$this->category->id}/products?sort=expensive")->json('products'))->pluck('id');
    expect($ids->all())->toBe([$dollar->id, $sum->id, $free->id]);

    // 5 500 000 so'mgacha: 500 $ (6 mln) kirmaydi
    $ids = collect($this->getJson("/api/categories/{$this->category->id}/products?price_to=5500000")->json('products'))->pluck('id');
    expect($ids->all())->toBe([$sum->id]);
});

test('refreshing rates from the central bank recalculates prices', function () {
    Http::fake(['cbu.uz/*' => Http::response([['Ccy' => 'USD', 'Rate' => '12500.50', 'Nominal' => '1']])]);
    $dollar = ($this->make)(100, $this->usd);

    expect(app(CurrencyRates::class)->refresh())->toBe(['USD' => 12500.5])
        ->and((float) $this->usd->fresh()->rate)->toBe(12500.5)
        ->and((float) $dollar->fresh()->price_uzs)->toBe(1_250_050.0);
});

test('failed rate request keeps the last rate', function () {
    Http::fake(['cbu.uz/*' => Http::response('', 500)]);

    expect(app(CurrencyRates::class)->refresh())->toBe([])
        ->and((float) $this->usd->fresh()->rate)->toBe(12000.0);
});

test('expired favorites stay in the list, marked and placed last', function () {
    $active = ($this->make)(100, $this->uzs);
    $expired = ($this->make)(200, $this->uzs, now()->subDay());
    Favorite::create(['user_id' => $this->user->id, 'product_id' => $expired->id]);
    Favorite::create(['user_id' => $this->user->id, 'product_id' => $active->id]);

    Sanctum::actingAs($this->user);
    $list = $this->getJson('/api/favorites')->assertOk()->json();

    expect(collect($list)->pluck('id')->all())->toBe([$active->id, $expired->id])
        ->and($list[0]['is_expired'])->toBeFalse()
        ->and($list[1]['is_expired'])->toBeTrue();
});
