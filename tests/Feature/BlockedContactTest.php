<?php

use App\Jobs\SyncProductToTelegram;
use App\Models\BlockedContact;
use App\Models\BotSetting;
use App\Models\Category;
use App\Models\PriceType;
use App\Models\Product;
use App\Models\ProductReport;
use App\Models\User;
use App\Services\Bot\BotAdImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    PriceType::create(['name' => 'UZS', 'type' => "so'm", 'position' => 'right']);
    $this->category = Category::create(['name' => 'Boshqa', 'is_page' => true, 'with_title' => true, 'listing_duration_days' => 30]);
    $this->admin = User::create(['name' => 'Admin', 'role' => 'admin']);
    $this->user = User::create(['name' => 'Ali']);
});

function blockContact($test, string $contact, array $data = [])
{
    return $test->actingAs($test->admin)->postJson('/api/admin/blocked-contacts', ['contact' => $contact, ...$data]);
}

function adBy(User $user, array $data = []): Product
{
    return Product::create([
        'title' => 'Divan', 'description' => 'Yaxshi', 'category_id' => Category::first()->id, 'price_type_id' => 1,
        'user_id' => $user->id, 'expires_at' => now()->addDays(5), ...$data,
    ]);
}

test('a phone is stored once whatever way it is written, and only admins can do it', function () {
    blockContact($this, '+998 93 123 45 67', ['reason' => 'Firibgar'])->assertOk();
    blockContact($this, '931234567', ['reason' => "E'lonini olib tashlashni so'ragan"])->assertOk();
    blockContact($this, 't.me/Savdo_Uz')->assertOk();
    blockContact($this, 'salom')->assertStatus(422);

    $this->getJson('/api/admin/blocked-contacts')->assertOk()->assertJsonCount(2)
        ->assertJsonPath('0.contact', '@savdo_uz')
        ->assertJsonPath('1.contact', '93-123-45-67')
        ->assertJsonPath('1.reason', "E'lonini olib tashlashni so'ragan")
        ->assertJsonPath('1.author', 'Admin');

    $this->actingAs($this->user)->getJson('/api/admin/blocked-contacts')->assertForbidden();
});

test('blocking can archive the ads with that phone, closes their reports and removes channel posts', function () {
    $byPhone = adBy($this->user, ['phone' => '93-123-45-67']);
    $inText = adBy($this->user, ['description' => 'Tel: 93-123-45-67']);
    $other = adBy($this->user, ['phone' => '93-123-45-68']);
    ProductReport::create(['product_id' => $byPhone->id, 'user_id' => $this->admin->id, 'reason' => 'fraud']);

    blockContact($this, '93 123 45 67', ['archive_products' => true])
        ->assertOk()->assertJsonPath('message', "93-123-45-67 taqiqlandi, 2 ta e'lon arxivlandi.");

    expect($byPhone->fresh()->trashed())->toBeTrue()
        ->and($inText->fresh()->trashed())->toBeTrue()
        ->and($other->fresh()->trashed())->toBeFalse()
        ->and($byPhone->openReports()->count())->toBe(0);
    Queue::assertPushed(SyncProductToTelegram::class, fn ($job) => $job->action === SyncProductToTelegram::DELETE && $job->productId === $byPhone->id);
});

test('users cannot post with a blocked phone, neither in the phone field nor in the text', function () {
    blockContact($this, '93-123-45-67');
    blockContact($this, '@savdo_uz');
    $ad = ['title' => 'Divan', 'description' => 'Yaxshi', 'category_id' => $this->category->id, 'price_type_id' => 1];

    $this->actingAs($this->user);
    $this->postJson('/api/products', [...$ad, 'phone' => '+998 93 123 45 67'])->assertJsonValidationErrors('phone');
    $this->postJson('/api/products', [...$ad, 'description' => 'Yozing: t.me/savdo_uz'])->assertJsonValidationErrors('description');
    $this->postJson('/api/products', [...$ad, 'phone' => '93-123-45-68'])->assertSuccessful();

    // Vitrina orqali ham aylanib o'tib bo'lmaydi
    $this->postJson('/api/my-vitrinas', ['name' => 'Mebel', 'type' => 'shop', 'telegram' => 'savdo_uz'])->assertJsonValidationErrors('telegram');
});

test('AI import skips a blocked phone before spending tokens', function () {
    Http::fake();
    blockContact($this, '91-234-56-78', ['reason' => 'Firibgar']);
    BotSetting::current()->update(['ai_provider' => 'gemini', 'ai_api_key' => 'test-key']);
    $service = app(BotAdImportService::class);

    $process = new ReflectionMethod($service, 'processPost');
    [$status, $reason] = $process->invoke($service, ['text' => 'Divan sotiladi, holati yaxshi, narxi 500 ming. Tel: 91 234 56 78', 'message_id' => 5], 'navoiy_bozor', BotSetting::current(), User::getBotUser());
    expect([$status, $reason])->toBe(['filtered', 'taqiqlangan raqam']);

    // Admin o'zi tanlagan matn ham: sababi aytiladi
    $result = $service->importText('Divan sotiladi, holati yaxshi. Tel: 91 234 56 78');
    expect($result['status'])->toBe('invalid')->and($result['message'])->toContain('91-234-56-78 taqiqlangan (Firibgar)');
    Http::assertNothingSent();
});

test('removing a contact from the list allows it again', function () {
    blockContact($this, '93-123-45-67');
    $id = BlockedContact::sole()->id;
    $this->actingAs($this->admin)->deleteJson("/api/admin/blocked-contacts/{$id}")->assertOk();

    $this->actingAs($this->user)->postJson('/api/products', [
        'title' => 'Divan', 'category_id' => $this->category->id, 'price_type_id' => 1, 'phone' => '93-123-45-67',
    ])->assertSuccessful();
});

test('blocking a user with their ads also removes the channel posts', function () {
    $ad = adBy($this->user);
    $this->actingAs($this->admin)->postJson("/api/admin/users/{$this->user->id}/block", ['archive_products' => true])->assertOk();

    expect($ad->fresh()->trashed())->toBeTrue();
    Queue::assertPushed(SyncProductToTelegram::class, fn ($job) => $job->action === SyncProductToTelegram::DELETE && $job->productId === $ad->id);
});
