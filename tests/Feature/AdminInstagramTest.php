<?php

use App\Models\InstagramStory;
use App\Models\User;
use App\Services\Instagram\InstagramSettings;
use App\Services\Instagram\StoryScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config([
        'instagram.enabled' => true, 'instagram.dry_run' => true, 'instagram.user_id' => '1', 'instagram.access_token' => 'IGmaxfiy',
        'instagram.stories.daily_limit' => 8, 'instagram.stories.window_start' => '08:00', 'instagram.stories.window_end' => '22:00',
        'instagram.stories.interval_minutes' => 90, 'instagram.stories.jitter_minutes' => 0,
    ]);
    $this->travelTo('2026-12-30 12:00:00');
    $this->actingAs(User::create(['name' => 'Admin', 'role' => 'admin']));
    $this->form = ['stories_enabled' => true, 'bot_enabled' => true, 'daily_limit' => 3, 'window_start' => '10:00', 'window_end' => '20:00', 'interval_minutes' => 60];
});

test('the panel shows .env values until something is saved, and never the keys', function () {
    $response = $this->getJson('/api/admin/instagram')->assertOk()
        ->assertJsonPath('settings.daily_limit', 8)
        ->assertJsonPath('settings.window_start', '08:00')
        ->assertJsonPath('configured', true)
        ->assertJsonPath('dry_run', true);
    expect($response->getContent())->not->toContain('IGmaxfiy');

    $this->postJson('/api/admin/instagram', $this->form)->assertOk();
    $this->getJson('/api/admin/instagram')->assertJsonPath('settings', $this->form);
    expect(InstagramSettings::dailyLimit())->toBe(3);
});

test('new hours and limit are used by the story schedule', function () {
    $this->postJson('/api/admin/instagram', $this->form)->assertOk();
    $scheduler = new StoryScheduler(true);

    expect($scheduler->blockedReason())->toBeNull();
    $this->travelTo('2026-12-30 09:30:00');
    expect($scheduler->blockedReason())->toContain('10:00–20:00')
        ->and($scheduler->nextPossible()->format('d H:i'))->toBe('30 10:00');

    $this->travelTo('2026-12-30 12:00:00');
    foreach (range(1, 3) as $i) {
        InstagramStory::create(['category_key' => 'ish', 'dry_run' => true, 'status' => 'generated']);
    }
    expect($scheduler->blockedReason())->toContain('3/3')
        ->and($scheduler->nextPossible()->format('d H:i'))->toBe('31 10:00');
});

test('changing the interval moves the already planned story', function () {
    InstagramStory::create(['category_key' => 'ish', 'dry_run' => true, 'status' => 'generated']);
    $scheduler = new StoryScheduler(true);
    $scheduler->scheduleNext();
    expect($scheduler->nextAt()->format('H:i'))->toBe('13:30');

    $this->postJson('/api/admin/instagram', $this->form)->assertOk();
    expect($scheduler->nextAt()->format('H:i'))->toBe('13:00');
});

test('stories and the direct bot are switched separately; .env has the last word', function () {
    $this->postJson('/api/admin/instagram', [...$this->form, 'stories_enabled' => false])->assertOk();
    expect(InstagramSettings::storiesEnabled())->toBeFalse()->and(InstagramSettings::botEnabled())->toBeTrue();
    $this->artisan('instagram:story')->expectsOutputToContain("admin paneldan o'chirilgan")->assertSuccessful();
    expect(InstagramStory::count())->toBe(0);

    config(['instagram.enabled' => false]);
    $this->postJson('/api/admin/instagram', $this->form)->assertOk();
    expect(InstagramSettings::storiesEnabled())->toBeFalse()->and(InstagramSettings::botEnabled())->toBeFalse();
});

test('wrong hours and numbers are refused', function () {
    $this->postJson('/api/admin/instagram', [...$this->form, 'window_end' => '09:00'])->assertJsonValidationErrors('window_end');
    $this->postJson('/api/admin/instagram', [...$this->form, 'daily_limit' => 50])->assertJsonValidationErrors('daily_limit');
    $this->postJson('/api/admin/instagram', [...$this->form, 'interval_minutes' => 1])->assertJsonValidationErrors('interval_minutes');
});

test('history shows why a story failed, and an interrupted one', function () {
    InstagramStory::create(['category_key' => 'ish', 'dry_run' => false, 'status' => 'failed', 'error' => 'Token yaroqsiz']);
    InstagramStory::create(['category_key' => 'ijara', 'dry_run' => false, 'status' => 'pending']);

    $this->travel(1)->hours();
    $this->getJson('/api/admin/instagram')
        ->assertJsonPath('stories.0.status', 'failed')
        ->assertJsonPath('stories.0.category', 'Ijara')
        ->assertJsonPath('stories.1.error', 'Token yaroqsiz');
});
