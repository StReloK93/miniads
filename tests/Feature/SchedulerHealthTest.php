<?php

use App\Services\SchedulerHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $this->alerted = fn () => Cache::has('scheduler:alerted');
});

test('web requests notice that the scheduler has stopped', function () {
    SchedulerHealth::beat();
    $this->getJson('/api/products/custom/count')->assertOk();
    expect(($this->alerted)())->toBeFalse();

    $this->travel(SchedulerHealth::STALE_MINUTES + 1)->minutes();
    $this->getJson('/api/products/custom/count')->assertOk();
    expect(($this->alerted)())->toBeTrue();

    // Qayta ishga tushsa — keyingi uzilishda yana xabar beriladi
    SchedulerHealth::beat();
    expect(($this->alerted)())->toBeFalse();
});

test('a machine where the scheduler never ran is not reported', function () {
    $this->getJson('/api/products/custom/count')->assertOk();
    expect(($this->alerted)())->toBeFalse();
});
