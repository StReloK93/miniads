<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function metaProduct(array $attributes = []): Product
{
    $user = User::create(['name' => 'Sotuvchi', 'role' => 'user']);
    $category = Category::create(['name' => 'Avto', 'is_page' => true]);

    return Product::create(['title' => 'Cobalt 2020 oq', 'description' => "Holati a'lo", 'price' => 13500, 'category_id' => $category->id, 'user_id' => $user->id, ...$attributes]);
}

test('shared ad link has a card with title, price and photo', function () {
    $product = metaProduct();
    ProductImage::create(['product_id' => $product->id, 'src' => 'products/a.webp', 'thumb_src' => 'products/a_thumb.webp']);

    $this->get("/product/{$product->id}")
        ->assertOk()
        ->assertSee('<meta property="og:title" content="Cobalt 2020 oq — Navoiy e&#039;lonlari">', false)
        ->assertSee('13 500', false)
        ->assertSee('storage/products/a.webp', false);
});

test('expired ad link shows only the general site card', function () {
    $product = metaProduct(['expires_at' => now()->subDay()]);

    $this->get("/product/{$product->id}")
        ->assertOk()
        ->assertDontSee('Cobalt')
        ->assertSee('og:site_name', false);
});

function metaVitrina(array $attributes = []): \App\Models\Vitrina
{
    $vitrina = new \App\Models\Vitrina(['name' => 'Lola gullari', 'type' => 'shop', 'description' => 'Har kuni yangi gullar']);
    $vitrina->forceFill(['user_id' => User::create(['name' => 'Egasi', 'role' => 'user'])->id, 'slug' => 'lola-gullari', 'status' => 'approved', ...$attributes])->save();

    return $vitrina;
}

test('shared vitrina link has a card with its name and cover, not the app logo', function () {
    metaVitrina(['cover' => 'vitrinas/covers/c.webp', 'logo' => 'vitrinas/logos/l.webp']);

    $this->get('/v/lola-gullari')
        ->assertOk()
        ->assertSee('<meta property="og:title" content="Lola gullari — Do&#039;kon">', false)
        ->assertSee('Har kuni yangi gullar', false)
        ->assertSee('storage/vitrinas/covers/c.webp', false);
});

test('vitrina card falls back to the logo, then to an item photo; unapproved shows the site card', function () {
    $vitrina = metaVitrina(['logo' => 'vitrinas/logos/l.webp']);
    $this->get('/v/lola-gullari')->assertSee('storage/vitrinas/logos/l.webp', false);

    $vitrina->forceFill(['logo' => null])->save();
    (new \App\Models\VitrinaItem(['title' => 'Atirgul']))->forceFill(['vitrina_id' => $vitrina->id, 'images' => ['vitrinas/items/i.webp']])->save();
    $this->get('/v/lola-gullari')->assertSee('storage/vitrinas/items/i.webp', false)->assertSee('1 ta mahsulot', false);

    $vitrina->forceFill(['status' => 'pending'])->save();
    $this->get('/v/lola-gullari')->assertOk()->assertDontSee('Lola gullari')->assertSee('og:site_name', false);
});
