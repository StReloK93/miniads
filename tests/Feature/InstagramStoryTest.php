<?php

use App\Models\Category;
use App\Models\InstagramStory;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductReport;
use App\Models\User;
use App\Services\Instagram\InstagramClient;
use App\Services\Instagram\StoryImage;
use App\Services\Instagram\StoryPicker;
use App\Services\Instagram\StoryPublisher;
use App\Services\Instagram\StoryScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    Http::preventStrayRequests();
    config([
        'instagram.dry_run' => true,
        'instagram.user_id' => '17841400000000000',
        'instagram.access_token' => 'env-token',
        'instagram.graph_url' => '',
        'instagram.stories.status_check_delay' => 0,
    ]);
    // Toshkent vaqti bilan kunduzi — ish vaqti oynasi ichida
    $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00', 'Asia/Tashkent'));

    $this->owner = User::create(['name' => 'Sotuvchi', 'role' => 'user']);

    $tree = fn (string $root) => Category::firstOrCreate(['name' => $root, 'parent_id' => null]);
    $uyJoy = $tree('Uy-joy');
    $this->cat = [
        'ish' => Category::create(['name' => 'Doimiy ish', 'parent_id' => $tree('Ish')->id, 'is_page' => true]),
        'ijara' => Category::create(['name' => 'Kvartira', 'parent_id' => Category::create(['name' => 'Ijara', 'parent_id' => $uyJoy->id])->id, 'is_page' => true]),
        'sotuv' => Category::create(['name' => 'Telefon', 'parent_id' => $tree('Texnika')->id, 'is_page' => true]),
        'xizmatlar' => Category::create(['name' => 'Usta xizmatlari', 'parent_id' => $tree('Xizmatlar')->id, 'is_page' => true]),
    ];
    Category::create(['name' => 'Sotuv', 'parent_id' => $uyJoy->id]);

    $this->ad = fn (string $key, array $attributes = []) => Product::create([
        'title' => "E'lon {$key}",
        'category_id' => $this->cat[$key]->id,
        'user_id' => $this->owner->id,
        'price' => 1500000,
        ...$attributes,
    ]);
});

test('categories rotate in order and an empty category is skipped', function () {
    ($this->ad)('ish');
    ($this->ad)('ish');
    ($this->ad)('sotuv');
    ($this->ad)('xizmatlar');
    // ijara bo'sh — navbatda o'tkazib yuboriladi

    $publisher = app(StoryPublisher::class);
    foreach (range(1, 4) as $i) {
        $publisher->run(now: true);
    }

    expect(InstagramStory::orderBy('id')->pluck('category_key')->all())->toBe(['ish', 'sotuv', 'xizmatlar', 'ish'])
        ->and($publisher->run(now: true))->toBe("Mos e'lon yo'q")
        ->and(InstagramStory::count())->toBe(4);
});

test('the same ad is never taken twice and unsuitable ads are ignored', function () {
    $good = ($this->ad)('ish');
    ($this->ad)('ish')->forceFill(['published_at' => now()->subDays(4)])->save();
    ($this->ad)('ish', ['expires_at' => now()->subHour()]);
    ($this->ad)('ish')->forceFill(['sold_at' => now()])->save();
    ($this->ad)('ish')->delete();
    $reported = ($this->ad)('ish');
    ProductReport::create(['product_id' => $reported->id, 'user_id' => $this->owner->id, 'reason' => 'spam']);
    $blocked = User::create(['name' => 'Bloklangan', 'role' => 'user']);
    $blocked->forceFill(['blocked_at' => now()])->save();
    ($this->ad)('ish', ['user_id' => $blocked->id]);

    $picker = new StoryPicker(dryRun: true);
    expect($picker->eligible()->pluck('id')->all())->toBe([$good->id]);

    app(StoryPublisher::class)->run(now: true);
    expect($picker->eligible()->count())->toBe(0)
        // DRY_RUN sinovi haqiqiy chiqarishga xalaqit bermaydi
        ->and((new StoryPicker(dryRun: false))->eligible()->pluck('id')->all())->toBe([$good->id]);

    // Baza darajasida ham: bir rejimda bitta e'lon — bitta yozuv
    expect(fn () => InstagramStory::create([
        'product_id' => $good->id, 'category_key' => 'ish', 'dry_run' => true, 'status' => InstagramStory::GENERATED,
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

test('stories only go out inside the 08:00-22:00 window and within the daily limit', function () {
    $scheduler = new StoryScheduler(dryRun: true);
    $at = fn (string $time) => CarbonImmutable::parse("2026-11-30 {$time}", 'Asia/Tashkent');

    expect($scheduler->blockedReason($at('07:59')))->toContain('ish vaqti emas')
        ->and($scheduler->blockedReason($at('22:00')))->toContain('ish vaqti emas')
        ->and($scheduler->blockedReason($at('10:00')))->toBeNull();

    config(['instagram.stories.daily_limit' => 3]);
    foreach (range(1, 3) as $i) {
        InstagramStory::create(['product_id' => ($this->ad)('ish')->id, 'category_key' => 'ish', 'dry_run' => true, 'status' => 'generated']);
    }
    expect($scheduler->countToday())->toBe(3)
        ->and($scheduler->blockedReason())->toContain('kunlik limit')
        // Haqiqiy rejim hisobi alohida
        ->and((new StoryScheduler(dryRun: false))->countToday())->toBe(0);

    // Ertasi kuni limit yangilanadi
    $this->travelTo($at('10:00')->addDay());
    expect($scheduler->blockedReason())->toBeNull();
});

test('stories are spaced at least 90 minutes apart with random jitter', function () {
    $scheduler = new StoryScheduler(dryRun: true);
    $from = CarbonImmutable::parse('2026-11-30 10:00', 'Asia/Tashkent');

    foreach (range(1, 50) as $i) {
        $minutes = $from->diffInMinutes($scheduler->computeNext($from));
        expect($minutes)->toBeGreaterThanOrEqual(90)->toBeLessThanOrEqual(120);
    }

    // Oyna yopilgandan keyin — ertasi kuni 08:00–08:30
    $late = $scheduler->computeNext(CarbonImmutable::parse('2026-11-30 21:00', 'Asia/Tashkent'));
    expect($late->format('Y-m-d'))->toBe('2026-12-01')
        ->and($late->format('H:i') >= '08:00' && $late->format('H:i') <= '08:30')->toBeTrue();

    // Story chiqqach keyingisi vaqti kelguncha kutiladi
    ($this->ad)('ish');
    ($this->ad)('ish');
    $publisher = app(StoryPublisher::class);
    expect($publisher->run())->toStartWith('DRY_RUN')
        ->and($publisher->run())->toStartWith('Kutilmoqda');

    $this->travel(121)->minutes();
    expect($publisher->run())->toStartWith('DRY_RUN');
});

test('publishing stops when the 24h publishing quota is half used', function () {
    config(['instagram.dry_run' => false]);
    ($this->ad)('ish');
    Http::fake([
        '*/content_publishing_limit*' => Http::response(['data' => [['quota_usage' => 23, 'config' => ['quota_total' => 50]]]]),
    ]);

    $result = app(StoryPublisher::class)->run();

    expect($result)->toContain('limiti')
        ->and(InstagramStory::count())->toBe(0);
    Http::assertSentCount(1);
});

test('a story is published through the official API', function () {
    config(['instagram.dry_run' => false]);
    $ad = ($this->ad)('ish');
    Http::fake([
        '*/content_publishing_limit*' => Http::response(['data' => [['quota_usage' => 2, 'config' => ['quota_total' => 50]]]]),
        '*/media_publish' => Http::response(['id' => 'media-1']),
        '*/media' => Http::response(['id' => 'container-1']),
        '*/container-1?*' => Http::sequence()
            ->push(['status_code' => 'IN_PROGRESS'])
            ->push(['status_code' => 'FINISHED']),
    ]);

    $result = app(StoryPublisher::class)->run();

    $story = InstagramStory::sole();
    expect($result)->toStartWith('Chiqdi')
        ->and($story->product_id)->toBe($ad->id)
        ->and($story->status)->toBe(InstagramStory::PUBLISHED)
        ->and($story->media_id)->toBe('media-1');
    Storage::disk('public')->assertExists($story->image_path);

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/media')
        && $request['media_type'] === 'STORIES'
        && str_contains($request['image_url'], '/storage/instagram/stories/')
        && str_ends_with($request['image_url'], '.jpg'));
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/media_publish') && $request['creation_id'] === 'container-1');
});

test('an API error is not retried until the next slot and the ad is not reused', function () {
    config(['instagram.dry_run' => false]);
    $first = ($this->ad)('ish');
    $second = ($this->ad)('ish');
    Http::fake([
        '*/content_publishing_limit*' => Http::response(['data' => [['quota_usage' => 0]]]),
        '*/media' => Http::response(['error' => ['message' => 'Error validating access token', 'code' => 190]], 400),
    ]);

    $publisher = app(StoryPublisher::class);
    expect($publisher->run())->toContain('Xato');

    $story = InstagramStory::sole();
    expect($story->product_id)->toBe($first->id)
        ->and($story->status)->toBe(InstagramStory::FAILED)
        ->and($story->error)->toContain('access token');

    // Darhol qayta urinmaydi
    expect($publisher->run())->toStartWith('Kutilmoqda');
    Http::assertSentCount(2);

    // Qo'lda (--now) — navbatni kutmaydi, xato sababi ham qaytadi
    expect($publisher->run(now: true))->toContain('access token');
    InstagramStory::latest('id')->first()->delete();

    // Keyingi navbatda — boshqa e'lon
    $this->travel(121)->minutes();
    $publisher->run();
    expect(InstagramStory::latest('id')->first()->product_id)->toBe($second->id);
});

test('story image is a 1080x1920 jpeg with the ad photo', function () {
    $ad = ($this->ad)('sotuv', ['title' => "Oʻgʻil bolalar uchun do'kon 🔥 mas'uliyatli sotuvchi kerak"]);
    $photo = imagecreatetruecolor(800, 600);
    ob_start();
    imagewebp($photo);
    Storage::disk('public')->put('products/a.webp', ob_get_clean());
    ProductImage::create(['product_id' => $ad->id, 'src' => 'products/a.webp']);

    $path = app(StoryImage::class)->make($ad->fresh(), 'Sotuv', 'instagram/dry-run');

    $info = getimagesizefromstring(Storage::disk('public')->get($path));
    expect($path)->toStartWith('instagram/dry-run/')
        ->and([$info[0], $info[1], $info['mime']])->toBe([1080, 1920, 'image/jpeg']);
});

test('uzbek text is normalized and wrapped for the story', function () {
    expect(StoryImage::normalize("O'g'il   do`kon o‘qituvchi 🔥 mas'ul"))->toBe('Oʻgʻil doʻkon oʻqituvchi masʼul');

    $lines = StoryImage::wrap(str_repeat('juda uzun sarlavha ', 30), 'ExtraBold', 56, 900, 3);
    expect($lines)->toHaveCount(3)
        ->and(end($lines))->toEndWith('…');
    foreach ($lines as $line) {
        expect(StoryImage::measure($line, 'ExtraBold', 56))->toBeLessThanOrEqual(900);
    }

    $ad = ($this->ad)('sotuv', ['price' => 25000000]);
    expect(StoryImage::price($ad))->toBe('25 000 000');
    expect(StoryImage::price(($this->ad)('ish', ['price' => null])))->toBeNull();
});

test('long-lived token is refreshed and kept in the database', function () {
    Http::fake([
        '*/refresh_access_token*' => Http::response(['access_token' => 'fresh-token', 'expires_in' => 5184000]),
    ]);
    $client = app(InstagramClient::class);

    $this->artisan('instagram:refresh-token')->assertSuccessful();

    expect($client->token())->toBe('fresh-token')
        ->and(now()->diffInDays($client->tokenExpiresAt()))->toBeGreaterThan(55);
    Http::assertSent(fn (Request $request) => $request['access_token'] === 'env-token' && $request['grant_type'] === 'ig_refresh_token');

    // Muddati uzoq — qayta yangilanmaydi
    $this->artisan('instagram:refresh-token')->assertSuccessful();
    Http::assertSentCount(1);

    // .env da yangi token yozilsa — o'sha ishlatiladi
    config(['instagram.access_token' => 'new-env-token']);
    expect($client->token())->toBe('new-env-token');
});

test('an EAA token from the unified login goes to graph.facebook.com and is not auto refreshed', function () {
    config(['instagram.access_token' => 'EAAD-token', 'instagram.graph_url' => '']);
    Http::fake(['graph.facebook.com/*' => Http::response(['data' => [['quota_usage' => 3, 'config' => ['quota_total' => 100]]]])]);
    $client = app(InstagramClient::class);

    expect($client->graphUrl())->toBe('https://graph.facebook.com')
        ->and($client->refreshable())->toBeFalse()
        ->and($client->publishingLimit())->toBe(['usage' => 3, 'total' => 100]);

    $this->artisan('instagram:refresh-token')->assertSuccessful();
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'refresh_access_token'));

    // IG... token — graph.instagram.com; IG_GRAPH_URL berilsa — o'sha
    config(['instagram.access_token' => 'IGAA-token']);
    expect($client->graphUrl())->toBe('https://graph.instagram.com')->and($client->refreshable())->toBeTrue();
    config(['instagram.graph_url' => 'https://graph.facebook.com']);
    expect($client->graphUrl())->toBe('https://graph.facebook.com');
});

test('the story shows the seller phone, otherwise a telegram username', function () {
    $ad = ($this->ad)('sotuv', ['phone' => '+998 93 555 12 34']);
    expect(StoryImage::contact($ad))->toBe(['label' => config('instagram.stories.contact_phone_label'), 'value' => '+998 93 555 12 34']);

    $ad->phone = '@ali_sotuvchi';
    expect(StoryImage::contact($ad)['value'])->toBe('@ali_sotuvchi')
        ->and(StoryImage::contact($ad)['label'])->toBe(config('instagram.stories.contact_telegram_label'));

    // Telefon yo'q — e'lon egasining username'i, kanal botining akkaunti emas
    $ad->phone = null;
    $ad->setRelation('user', new User(['username' => 'navoiylik']));
    expect(StoryImage::contact($ad)['value'])->toBe('@navoiylik');
    $ad->setRelation('user', new User(['username' => 'telegramAssistent']));
    expect(StoryImage::contact($ad))->toBeNull();
});
