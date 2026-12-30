<?php

use App\Models\District;
use App\Models\PriceType;
use App\Models\User;
use App\Models\Vitrina;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function () {
    PriceType::create(['name' => 'UZS', 'type' => "so'm", 'position' => 'right']);
    $this->city = District::create(['name' => 'Uchquduq']);
    $this->otherCity = District::create(['name' => 'Zarafshon']);
    $this->owner = User::create(['name' => 'Rustam', 'username' => 'rustam', 'role' => 'user']);
    $this->admin = User::create(['name' => 'Admin', 'role' => 'admin']);
});

function createVitrina($test, array $data = []): Vitrina
{
    $id = $test->actingAs($test->owner)->postJson('/api/my-vitrinas', [
        'name' => 'Mebel Lux', 'type' => 'shop', 'district_id' => $test->city->id,
        'phone' => '+998 93 555 12 34', 'telegram' => 'https://t.me/mebel_lux', ...$data,
    ])->assertCreated()->json('id');

    return Vitrina::findOrFail($id);
}

/** O'z vitrinasining API yo'li: /api/my-vitrinas/{id}/... */
function mine(Vitrina $vitrina, string $path = ''): string
{
    return "/api/my-vitrinas/{$vitrina->id}{$path}";
}

test('a new vitrina waits for approval and is hidden from others until then', function () {
    $vitrina = createVitrina($this);

    expect($vitrina->status)->toBe('pending')
        ->and($vitrina->slug)->toBe('mebel-lux')
        ->and($vitrina->phone)->toBe('93-555-12-34')
        ->and($vitrina->telegram)->toBe('mebel_lux');

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/vitrinas')->assertExactJson([]);
    $this->getJson('/api/vitrinas/mebel-lux')->assertNotFound();

    // Egasi o'zinikini ko'radi
    $this->actingAs($this->owner)->getJson('/api/vitrinas/mebel-lux')->assertOk()->assertJsonPath('is_owner', true);

    $this->actingAs($this->admin)->patchJson("/api/admin/vitrinas/{$vitrina->id}", ['status' => 'approved'])->assertOk();

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/vitrinas')->assertJsonCount(1)->assertJsonPath('0.slug', 'mebel-lux');
});

test('only admins moderate vitrinas', function () {
    $vitrina = createVitrina($this);

    $this->actingAs($this->owner)->patchJson("/api/admin/vitrinas/{$vitrina->id}", ['status' => 'approved'])->assertForbidden();
});

test('catalog follows the city: own city and region-wide vitrinas only', function () {
    createVitrina($this);
    Vitrina::query()->update(['status' => 'approved']);

    $other = User::create(['name' => 'Boshqa', 'role' => 'user']);
    $this->actingAs($other)->postJson('/api/my-vitrinas', ['name' => 'Zarafshon Osh', 'type' => 'menu', 'district_id' => $this->otherCity->id]);
    $region = User::create(['name' => 'Viloyat', 'role' => 'user']);
    $this->actingAs($region)->postJson('/api/my-vitrinas', ['name' => 'Viloyat Usta', 'type' => 'portfolio']);
    Vitrina::query()->update(['status' => 'approved']);

    $this->getJson("/api/vitrinas?city_id={$this->city->id}")->assertJsonCount(2);
    $this->getJson('/api/vitrinas?type=menu')->assertJsonCount(1)->assertJsonPath('0.name', 'Zarafshon Osh');
});

test('items keep a price only when the mode needs one', function () {
    $vitrina = createVitrina($this);

    $this->postJson(mine($vitrina, '/items'), ['title' => 'Divan', 'price_mode' => 'fixed'])->assertUnprocessable();

    $this->postJson(mine($vitrina, '/items'), ['title' => 'Oshxona', 'price_mode' => 'from', 'price' => 6500000, 'unit' => 'metr'])
        ->assertCreated()
        ->assertJsonPath('price', 6500000)
        ->assertJsonPath('price_type_id', 1);

    $this->postJson(mine($vitrina, '/items'), ['title' => "Ta'mir ishi", 'price_mode' => 'none', 'price' => 100])
        ->assertCreated()
        ->assertJsonPath('price', null)
        ->assertJsonPath('price_type_id', null);
});

test('sections belong to their vitrina and deleting one keeps its items', function () {
    $vitrina = createVitrina($this);
    $section = $this->postJson(mine($vitrina, '/sections'), ['name' => 'Divanlar'])->assertCreated()->json();
    $item = $this->postJson(mine($vitrina, '/items'), [
        'title' => 'Divan', 'price_mode' => 'negotiable', 'vitrina_section_id' => $section['id'],
    ])->assertCreated()->json();

    // Boshqa odamning vitrinasi bo'limiga mahsulot qo'shib bo'lmaydi
    $stranger = User::create(['name' => 'Begona', 'role' => 'user']);
    $strangerVitrina = Vitrina::findOrFail(
        $this->actingAs($stranger)->postJson('/api/my-vitrinas', ['name' => 'Begona', 'type' => 'shop'])->json('id'),
    );
    $this->postJson(mine($strangerVitrina, '/items'), ['title' => 'X', 'price_mode' => 'none', 'vitrina_section_id' => $section['id']])
        ->assertUnprocessable();
    // Begona vitrinaning yo'li umuman ochilmaydi
    $this->deleteJson(mine($vitrina, "/items/{$item['id']}"))->assertNotFound();
    $this->deleteJson(mine($strangerVitrina, "/items/{$item['id']}"))->assertNotFound();

    $this->actingAs($this->owner)->deleteJson(mine($vitrina, "/sections/{$section['id']}"))->assertNoContent();
    $this->getJson(mine($vitrina))->assertJsonPath('items.0.vitrina_section_id', null);
});

test('item photos keep their crop; kept ones stay in order, removed ones are deleted from disk', function () {
    $vitrina = createVitrina($this);

    $item = $this->post(mine($vitrina, '/items'), [
        'title' => 'Divan', 'price_mode' => 'none',
        'images' => [
            ['file' => UploadedFile::fake()->image('a.jpg', 200, 200), 'crop_x' => 20, 'crop_y' => 80, 'crop_scale' => 1.5],
            ['file' => UploadedFile::fake()->image('b.jpg', 200, 200)],
        ],
    ], ['Accept' => 'application/json'])->assertCreated()->json();

    [$first, $second] = $item['images'];
    expect($first)->toMatchArray(['crop_x' => 20, 'crop_y' => 80, 'crop_scale' => 1.5])
        ->and($second)->toMatchArray(['crop_x' => 50, 'crop_y' => 50, 'crop_scale' => 1])
        ->and(File::exists(public_path("storage/{$first['src']}")))->toBeTrue();

    // Ikkinchisi qoladi (crop o'zgartirildi), birinchisi olib tashlandi; begona yo'l e'tiborsiz
    $this->post(mine($vitrina, "/items/{$item['id']}"), [
        'title' => 'Divan', 'price_mode' => 'none',
        'images' => [
            ['src' => $second['src'], 'crop_x' => 10, 'crop_y' => 50, 'crop_scale' => 2],
            ['src' => 'vitrinas/items/../../secret.webp'],
        ],
    ], ['Accept' => 'application/json'])->assertOk()
        ->assertJsonPath('images', [['src' => $second['src'], 'crop_x' => 10, 'crop_y' => 50, 'crop_scale' => 2]]);

    expect(File::exists(public_path("storage/{$first['src']}")))->toBeFalse();

    $this->deleteJson(mine($vitrina, "/items/{$item['id']}"))->assertNoContent();
    expect(File::exists(public_path("storage/{$second['src']}")))->toBeFalse();
});

test('old items saved as plain paths are read with a centered crop', function () {
    $vitrina = createVitrina($this);
    $item = $vitrina->items()->forceCreate(['title' => 'Eski', 'price_mode' => 'none', 'images' => null]);
    \Illuminate\Support\Facades\DB::table('vitrina_items')->where('id', $item->id)->update(['images' => json_encode(['vitrinas/items/old.webp'])]);

    expect($item->fresh()->images)->toEqual([['src' => 'vitrinas/items/old.webp', 'crop_x' => 50, 'crop_y' => 50, 'crop_scale' => 1.0]]);
});

test('the owner removes the logo and cover; files are deleted from disk', function () {
    createVitrina($this, [
        'logo' => UploadedFile::fake()->image('logo.jpg', 300, 300),
        'cover' => UploadedFile::fake()->image('cover.jpg', 1200, 500),
    ]);
    $vitrina = Vitrina::firstOrFail();
    [$logo, $cover] = [$vitrina->logo, $vitrina->cover];
    expect(File::exists(public_path("storage/{$logo}")))->toBeTrue();

    // Faqat logo olib tashlanadi — muqova qoladi
    $this->post(mine($vitrina), ['name' => 'Mebel Lux', 'type' => 'shop', 'remove_logo' => '1'], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('logo', null)->assertJsonPath('cover', $cover);
    expect(File::exists(public_path("storage/{$logo}")))->toBeFalse();

    $this->post(mine($vitrina), ['name' => 'Mebel Lux', 'type' => 'shop', 'remove_cover' => '1'], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('cover', null);
    expect(File::exists(public_path("storage/{$cover}")))->toBeFalse();
});

test('the owner picks how items are shown; empty means "by type"', function () {
    $vitrina = createVitrina($this);
    $save = fn (array $extra) => $this->post(mine($vitrina), ['name' => 'Mebel Lux', 'type' => 'shop', ...$extra], ['Accept' => 'application/json']);

    expect(Vitrina::firstOrFail()->layout)->toBeNull();
    $save(['layout' => 'list'])->assertOk()->assertJsonPath('layout', 'list');
    $save(['layout' => 'mosaic'])->assertUnprocessable()->assertJsonValidationErrors('layout');
    $save(['layout' => ''])->assertOk()->assertJsonPath('layout', null);
});

test('the owner deletes the vitrina with all its photos; linked ads stay and a new one can be made', function () {
    $vitrina = createVitrina($this, ['logo' => UploadedFile::fake()->image('logo.jpg', 200, 200)]);
    $item = $this->post(mine($vitrina, '/items'), [
        'title' => 'Divan', 'price_mode' => 'none',
        'images' => [['file' => UploadedFile::fake()->image('a.jpg', 200, 200)]],
    ], ['Accept' => 'application/json'])->assertCreated()->json();
    $category = \App\Models\Category::create(['name' => 'Mebel', 'is_page' => true]);
    $this->postJson('/api/products', ['title' => 'Divan', 'category_id' => $category->id, 'phone' => '931234567', 'price' => 100, 'vitrina_id' => $vitrina->id])
        ->assertSuccessful();
    $files = [$vitrina->logo, $item['images'][0]['src']];

    $this->deleteJson(mine($vitrina))->assertNoContent();

    expect(Vitrina::count())->toBe(0)
        ->and(\App\Models\VitrinaItem::count())->toBe(0)
        ->and(\App\Models\Product::whereNull('vitrina_id')->count())->toBe(1);
    foreach ($files as $path) {
        expect(File::exists(public_path("storage/{$path}")))->toBeFalse();
    }
    $this->getJson('/api/my-vitrinas')->assertJsonPath('vitrinas', []);
    $this->getJson(mine($vitrina))->assertNotFound();
    createVitrina($this);
    expect(Vitrina::count())->toBe(1);
});

test("only an admin deletes someone else's vitrina", function () {
    $vitrina = createVitrina($this, ['cover' => UploadedFile::fake()->image('cover.jpg', 600, 300)]);
    $cover = $vitrina->cover;

    $this->actingAs($this->owner)->deleteJson("/api/admin/vitrinas/{$vitrina->id}")->assertForbidden();
    $this->actingAs($this->admin)->deleteJson("/api/admin/vitrinas/{$vitrina->id}")->assertNoContent();

    expect(Vitrina::count())->toBe(0)->and(File::exists(public_path("storage/{$cover}")))->toBeFalse();
});

test('"all cities" (0) saves the vitrina for the whole region', function () {
    $this->actingAs($this->owner)->postJson('/api/my-vitrinas', ['name' => 'Viloyat Usta', 'type' => 'portfolio', 'district_id' => 0])
        ->assertCreated()->assertJsonPath('district_id', null);
});

test('a rejected vitrina goes back to review after the owner edits it', function () {
    $vitrina = createVitrina($this);
    $this->actingAs($this->admin)->patchJson("/api/admin/vitrinas/{$vitrina->id}", ['status' => 'rejected', 'reject_reason' => 'Rasm yomon'])
        ->assertJsonPath('reject_reason', 'Rasm yomon');

    $this->actingAs($this->owner)->postJson(mine($vitrina), ['name' => 'Mebel Lux', 'type' => 'shop'])->assertOk();

    expect($vitrina->fresh())->status->toBe('pending')->reject_reason->toBeNull();
});

test('a user without a vitrina gets an empty list with the limit', function () {
    $this->actingAs($this->owner)->getJson('/api/my-vitrinas')->assertExactJson(['vitrinas' => [], 'max' => 3]);
});

test('a user opens up to three vitrinas and edits each one separately', function () {
    $first = createVitrina($this);
    $second = createVitrina($this, ['name' => 'Osh Markazi', 'type' => 'menu']);
    $third = createVitrina($this, ['name' => 'Usta Rustam', 'type' => 'portfolio']);

    $this->postJson('/api/my-vitrinas', ['name' => "To'rtinchi", 'type' => 'shop'])
        ->assertUnprocessable()->assertJsonPath('message', __('messages.vitrina_limit', ['max' => 3]));

    $this->getJson('/api/my-vitrinas')->assertJsonCount(3, 'vitrinas')
        ->assertJsonPath('vitrinas.0.slug', 'mebel-lux')
        ->assertJsonPath('vitrinas.1.slug', 'osh-markazi');

    // Mahsulot faqat tanlangan vitrinaga tushadi
    $this->postJson(mine($second, '/items'), ['title' => 'Palov', 'price_mode' => 'none'])->assertCreated();
    expect($first->items()->count())->toBe(0)->and($second->items()->count())->toBe(1);

    // Bittasi o'chsa — o'rniga yangisini ochish mumkin, qolganlari tegilmaydi
    $this->deleteJson(mine($third))->assertNoContent();
    createVitrina($this, ['name' => 'Yangi', 'type' => 'shop']);
    expect($this->owner->vitrinas()->pluck('name')->all())->toBe(['Mebel Lux', 'Osh Markazi', 'Yangi']);
});

test('a product page lists all approved vitrinas of the seller', function () {
    $first = approvedVitrina($this);
    createVitrina($this, ['name' => 'Kutilmoqda']);
    $third = approvedVitrina($this, ['name' => 'Osh Markazi', 'type' => 'menu']);
    $category = \App\Models\Category::create(['name' => 'Mebel', 'is_page' => true]);
    $this->postJson('/api/products', ['title' => 'Divan', 'category_id' => $category->id, 'phone' => '931234567', 'price' => 100])
        ->assertSuccessful();
    $id = \App\Models\Product::value('id');

    $this->getJson("/api/products/{$id}")
        ->assertJsonCount(2, 'seller_vitrinas')
        ->assertJsonPath('seller_vitrinas.0.slug', $first->slug)
        ->assertJsonPath('seller_vitrinas.1.slug', $third->slug);
});

/* ---------- Qidiruv, tartib, statistika, e'lon, xabar ---------- */

function approvedVitrina($test, array $data = []): Vitrina
{
    $vitrina = createVitrina($test, $data);
    $vitrina->forceFill(['status' => 'approved'])->save();

    return $vitrina;
}

test('search finds available items of approved vitrinas in the chosen city', function () {
    $vitrina = approvedVitrina($this);
    $this->actingAs($this->owner);
    $this->postJson(mine($vitrina, '/items'), ['title' => 'Burchak divan', 'price_mode' => 'none'])->assertCreated();
    $this->postJson(mine($vitrina, '/items'), ['title' => 'Divan yotoqxona', 'price_mode' => 'none', 'is_available' => false]);
    $this->postJson(mine($vitrina, '/items'), ['title' => 'Stol', 'price_mode' => 'none']);

    $this->getJson('/api/vitrina-items/search?search=divan')
        ->assertOk()->assertJsonCount(1)
        ->assertJsonPath('0.title', 'Burchak divan')
        ->assertJsonPath('0.vitrina.slug', $vitrina->slug);

    // Boshqa shaharda qidirilsa — chiqmaydi; vitrina nomi bo'yicha ham topiladi
    $this->getJson("/api/vitrina-items/search?search=divan&city_id={$this->otherCity->id}")->assertJsonCount(0);
    $this->getJson('/api/vitrina-items/search?search=mebel stol')->assertJsonCount(1)->assertJsonPath('0.title', 'Stol');

    $vitrina->forceFill(['status' => 'pending'])->save();
    $this->getJson('/api/vitrina-items/search?search=divan')->assertJsonCount(0);
});

test('the owner reorders items; foreign ids are ignored', function () {
    $vitrina = approvedVitrina($this);
    $this->actingAs($this->owner);
    $a = $this->postJson(mine($vitrina, '/items'), ['title' => 'A', 'price_mode' => 'none'])->json('id');
    $b = $this->postJson(mine($vitrina, '/items'), ['title' => 'B', 'price_mode' => 'none'])->json('id');

    $this->postJson(mine($vitrina, '/items/order'), ['ids' => [$b, $a, 99999]])->assertOk();

    $this->getJson(mine($vitrina))->assertJsonPath('items.0.title', 'B')->assertJsonPath('items.1.title', 'A');
});

test('stats count contact clicks of the last 30 days and ads made from the vitrina', function () {
    $vitrina = approvedVitrina($this);
    $vitrina->forceFill(['views_count' => 42])->save();
    // Bosgan odamlar: 30 kundan eskisi hisobga kirmaydi
    $click = fn (string $type, string $visitor, $at) => ['target' => "v{$vitrina->id}", 'type' => $type, 'visitor' => $visitor, 'created_at' => $at];
    \Illuminate\Support\Facades\DB::table('contact_clicks')->insert([
        $click('phone', 'u1', now()), $click('phone', 'u2', now()), $click('phone', 'u3', now()),
        $click('phone', 'u9', now()->subDays(40)),
        ...array_map(fn ($i) => $click('telegram', "s{$i}", now()), range(1, 5)),
    ]);

    $this->actingAs($this->owner)->getJson(mine($vitrina, '/stats'))
        ->assertOk()
        ->assertJson(['views' => 42, 'phone' => 3, 'telegram' => 5, 'ads' => 0]);
});

test('an ad links to the vitrina only when it belongs to the author', function () {
    $vitrina = approvedVitrina($this);
    $category = \App\Models\Category::create(['name' => 'Mebel', 'is_page' => true]);
    $payload = ['title' => 'Burchak divan', 'category_id' => $category->id, 'phone' => '931234567', 'price' => 100];

    $this->actingAs($this->owner)->postJson('/api/products', [...$payload, 'vitrina_id' => $vitrina->id])->assertSuccessful();
    $stranger = User::create(['name' => 'Begona', 'role' => 'user']);
    $this->actingAs($stranger)->postJson('/api/products', [...$payload, 'vitrina_id' => $vitrina->id])->assertSuccessful();

    expect(\App\Models\Product::where('vitrina_id', $vitrina->id)->count())->toBe(1);

    // E'lon sahifasida: kartadagi belgi va "Sotuvchining vitrinasi"
    $product = \App\Models\Product::where('user_id', $this->owner->id)->first();
    $this->getJson("/api/products/{$product->id}")
        ->assertJsonPath('vitrina.slug', $vitrina->slug)
        ->assertJsonPath('seller_vitrinas.0.slug', $vitrina->slug);
});

test('the owner gets a bot message when the vitrina is approved or rejected', function () {
    config(['telegraph.bots' => []]);
    \Illuminate\Support\Facades\Http::fake(['api.telegram.org/*' => \Illuminate\Support\Facades\Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    $this->owner->forceFill(['telegram_user_id' => 777, 'bot_can_message' => true])->save();
    $vitrina = createVitrina($this);

    $this->actingAs($this->admin)->patchJson("/api/admin/vitrinas/{$vitrina->id}", ['status' => 'rejected', 'reject_reason' => 'Logo kerak'])->assertOk();
    $this->patchJson("/api/admin/vitrinas/{$vitrina->id}", ['is_verified' => true])->assertOk();
    $this->patchJson("/api/admin/vitrinas/{$vitrina->id}", ['status' => 'approved'])->assertOk();

    // Faqat holat o'zgarganda: rad etildi + tasdiqlandi (belgi qo'yish xabar yubormaydi)
    \Illuminate\Support\Facades\Http::assertSentCount(2);
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => (string) $request->data()['chat_id'] === '777'
        && str_contains($request->data()['text'] ?? '', 'Logo kerak'));
});

test('every admin personally hears about a vitrina waiting for approval, and the home page shows it', function () {
    config(['telegraph.bots' => []]);
    \Illuminate\Support\Facades\Http::fake(['api.telegram.org/*' => \Illuminate\Support\Facades\Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    $this->admin->forceFill(['telegram_user_id' => 555])->save();
    $alerts = fn () => \Illuminate\Support\Facades\Http::recorded(fn ($request) => (string) $request->data()['chat_id'] === '555')->count();

    $vitrina = createVitrina($this);
    expect($alerts())->toBe(1);
    $this->actingAs($this->admin)->getJson('/api/admin/day')->assertJsonPath('attention.pending_vitrinas', 1);

    // Tasdiq kutayotganini yana tahrirlash qayta xabar yubormaydi, rad etilganini tuzatish esa yuboradi
    $data = ['name' => 'Mebel Lux', 'type' => 'shop'];
    $this->actingAs($this->owner)->postJson(mine($vitrina), $data)->assertOk();
    expect($alerts())->toBe(1);
    $this->actingAs($this->admin)->patchJson("/api/admin/vitrinas/{$vitrina->id}", ['status' => 'rejected'])->assertOk();
    $this->actingAs($this->owner)->postJson(mine($vitrina), $data)->assertOk();
    expect($alerts())->toBe(2);

    $this->actingAs($this->admin)->patchJson("/api/admin/vitrinas/{$vitrina->id}", ['status' => 'approved'])->assertOk();
    $this->getJson('/api/admin/day')->assertJsonPath('attention.pending_vitrinas', 0);
});

test('the home strip shows at most 12, verified first, in a stable daily order', function () {
    foreach (range(1, 15) as $i) {
        $user = User::create(['name' => "U{$i}", 'role' => 'user']);
        Vitrina::forceCreate([
            'user_id' => $user->id, 'name' => "V{$i}", 'slug' => "v-{$i}", 'type' => 'shop',
            'status' => 'approved', 'is_verified' => $i === 15,
        ]);
    }

    $first = $this->getJson('/api/vitrinas?strip=1')->assertOk()->assertJsonCount(12)->json();
    expect($first[0]['slug'])->toBe('v-15');

    // Shu kuni qayta so'ralsa — xuddi shu tartib
    expect(collect($this->getJson('/api/vitrinas?strip=1')->json())->pluck('id')->all())
        ->toBe(collect($first)->pluck('id')->all());

    // Katalog: hammasi, tasdiqlangan oldinda, keyin yangilari
    $this->getJson('/api/vitrinas')->assertJsonCount(15)
        ->assertJsonPath('0.slug', 'v-15')
        ->assertJsonPath('1.slug', 'v-14');
});
