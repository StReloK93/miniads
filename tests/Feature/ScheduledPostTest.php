<?php

use App\Models\Broadcast;
use App\Models\Product;
use App\Models\ScheduledPost;
use App\Models\User;
use App\Services\PostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.telegram.channels' => ['-100111'], 'telegraph.bots' => []]);
    $this->travelTo('2026-12-30 09:00:00');
    $this->admin = User::create(['name' => 'Admin', 'telegram_user_id' => 1, 'role' => 'admin']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 10]])]);
});

function schedulePost($test, array $data = [])
{
    return $test->actingAs($test->admin)->post('/api/admin/channel-post', [
        'text' => '**Ertalabki** post', 'targets' => ['channel'], 'publish_at' => '2026-12-30T10:00', ...$data,
    ], ['Accept' => 'application/json']);
}

test('a scheduled post goes out at its time and only once', function () {
    schedulePost($this)->assertOk()->assertJsonPath('message', 'Post 30.12.2026 10:00 da yuboriladi.');
    Http::assertNothingSent();

    $this->travelTo('2026-12-30 09:59:59');
    expect(app(PostService::class)->sendDue())->toBe(0);

    $this->travelTo('2026-12-30 10:00:10');
    $this->artisan('posts:send-due')->assertSuccessful();
    $this->artisan('posts:send-due')->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains($request->data()['text'], '<b>Ertalabki</b>'));
    expect(ScheduledPost::sole())->status->toBe('sent')->result->toBe('Kanalga yuborildi.');
});

test('the photo waits on the server and is removed after sending', function () {
    schedulePost($this, ['photo' => UploadedFile::fake()->image('post.png', 800, 600)])->assertOk();
    $path = ScheduledPost::sole()->photo_path;
    expect(is_file($path))->toBeTrue();

    $this->travelTo('2026-12-30 10:01:00');
    app(PostService::class)->sendDue();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendPhoto'));
    expect(is_file($path))->toBeFalse()->and(ScheduledPost::sole()->photo_path)->toBeNull();
});

test('a post that is more than an hour late is not sent, the reason is shown', function () {
    schedulePost($this);
    $this->travelTo('2026-12-30 11:30:00');
    app(PostService::class)->sendDue();

    Http::assertNothingSent();
    $this->getJson('/api/admin/scheduled-posts')->assertOk()
        ->assertJsonPath('0.status', 'failed')
        ->assertJsonPath('0.result', "Belgilangan vaqtda server ishlamagan, post kech bo'lgani uchun yuborilmadi.");
});

test('an interrupted post is not sent again', function () {
    schedulePost($this);
    $post = ScheduledPost::sole();
    DB::table('scheduled_posts')->where('id', $post->id)->update(['status' => 'sending', 'updated_at' => now()]);

    $this->travelTo('2026-12-30 10:20:00');
    app(PostService::class)->sendDue();

    Http::assertNothingSent();
    expect($post->fresh())->status->toBe('failed')->result->toContain('uzilib qoldi');
});

test('telegram error is kept without the bot token', function () {
    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error for https://api.telegram.org/bot123456:ABC-def_1/sendMessage'));
    schedulePost($this);
    $this->travelTo('2026-12-30 10:00:00');
    app(PostService::class)->sendDue();

    expect(ScheduledPost::sole())->status->toBe('failed')->result->toContain('bot***')->result->not->toContain('ABC-def');
});

test('a waiting post can be cancelled, a sent one cannot', function () {
    schedulePost($this);
    $id = ScheduledPost::sole()->id;
    $this->deleteJson("/api/admin/scheduled-posts/{$id}")->assertOk();
    expect(ScheduledPost::count())->toBe(0);

    schedulePost($this);
    $this->travelTo('2026-12-30 10:00:00');
    app(PostService::class)->sendDue();
    $this->deleteJson('/api/admin/scheduled-posts/' . ScheduledPost::sole()->id)->assertStatus(422);
});

test('time must be in the future and in the expected form', function () {
    schedulePost($this, ['publish_at' => '2026-12-30T08:59'])->assertJsonValidationErrors('publish_at');
    schedulePost($this, ['publish_at' => '2027-06-01T08:59'])->assertJsonValidationErrors('publish_at');
    schedulePost($this, ['publish_at' => 'ertaga'])->assertJsonValidationErrors('publish_at');
    expect(ScheduledPost::count())->toBe(0);
});

test('a bot post can go to a chosen part of the audience', function () {
    Queue::fake();
    $person = function (string $name, int $telegramId, array $data = []) {
        $user = User::create(['name' => $name, 'telegram_user_id' => $telegramId]);
        $user->forceFill(['bot_can_message' => true, ...$data])->save();

        return $user;
    };
    $poster = $person('Sotuvchi', 11);
    $person('Yangi', 12);
    $person('Kanalsiz', 13, ['channels_checked_at' => now()]);
    $archived = Product::create(['title' => 'Divan', 'user_id' => $poster->id, 'category_id' => \App\Models\Category::create(['name' => 'Boshqa'])->id]);
    $archived->delete();
    DB::table('user_visits')->insert(['user_id' => $poster->id, 'date' => now()->subDays(3)->toDateString()]);

    $counts = collect($this->actingAs($this->admin)->getJson('/api/admin/channel-post')->assertOk()->json('audiences'))->pluck('count', 'value');
    // "Sotuvchi" e'loni arxivda bo'lsa ham e'lon qo'ygan hisoblanadi
    expect($counts->all())->toBe(['all' => 3, 'posters' => 1, 'no_ads' => 2, 'away' => 2, 'not_in_channel' => 1]);

    $this->postJson('/api/admin/channel-post', ['text' => "E'lon qo'ying", 'targets' => ['bot'], 'audience' => 'no_ads'])->assertOk();
    $broadcast = Broadcast::sole();
    expect($broadcast->total)->toBe(2)->and($broadcast->audience)->toBe('no_ads');
    $this->getJson('/api/admin/broadcasts')->assertJsonPath('0.audience', "E'lon qo'ymaganlar");

    $this->postJson('/api/admin/channel-post', ['text' => 'Salom', 'targets' => ['bot'], 'audience' => 'boshqa'])->assertJsonValidationErrors('audience');
});
