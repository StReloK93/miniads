<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;


Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');



// Yurak urishi: to'xtab qolsa, ilovaga kelgan so'rovlar buni payqab adminga xabar beradi (SchedulerHealth)
Schedule::call(fn () => \App\Services\SchedulerHealth::beat())
    ->everyMinute()
    ->name('scheduler-beat');

// Rejalashtirilgan postlar: og'ir vazifalardan (import, bildirishnomalar) oldin turadi — vaqtida chiqsin
Schedule::command('posts:send-due')
    ->everyMinute()
    ->withoutOverlapping(10);

Schedule::command('products:flush-views')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('activity:aggregate')
    ->everyTenMinutes()
    ->withoutOverlapping();

Schedule::command('ads:import-telegram')
    ->hourly()
    ->withoutOverlapping(60);

// Bot bildirishnomalari
Schedule::command('notifications:saved-searches')
    ->everyFifteenMinutes()
    ->withoutOverlapping(30);

Schedule::command('notifications:expiring')
    ->dailyAt('10:00')
    ->withoutOverlapping();

// Kanaldagi qadalgan "jonli" post: tahrirlanadi (bildirishnomasiz), raqamlar o'zgarmasa so'rov ketmaydi
Schedule::command('channel:live-post')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10);

// Kanaldagi postlar necha marta ko'rilgani — sotuvchiga "E'lonlarim"da ko'rsatiladi
Schedule::command('channel:sync-views')
    ->hourlyAt(25)
    ->withoutOverlapping(30);

// Foydalanuvchilar kanalga a'zomi (admin panel: kanal / bot / ikkalasi). Har safar 300 nafar, eng eskisi birinchi
Schedule::command('users:check-channels --limit=300')
    ->everyTenMinutes()
    ->withoutOverlapping(15);

// Fon vazifalari (e'lonni kanalga chiqarish, narx tushgani haqida xabar...): har daqiqa ~55 soniya ishlaydigan ishchi.
// Alohida supervisor kerak emas — scheduler o'zi ishga tushiradi; withoutOverlapping ikkinchisini ochmaydi
Schedule::command('queue:work --sleep=1 --tries=3 --max-time=55')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->runInBackground();

// Instagram Story: har 5 daqiqada tekshiriladi, chiqarish vaqti/limitlarini buyruqning o'zi hal qiladi
Schedule::command('instagram:story')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Long-lived token muddati tugashidan oldin yangilanadi
Schedule::command('instagram:refresh-token')
    ->dailyAt('03:30')
    ->withoutOverlapping();

// Bazaning kunlik nusxasi (config/backup.php): eski e'lonlar tozalanishidan (04:00) oldin
Schedule::command('backup:database')
    ->dailyAt('03:00')
    ->withoutOverlapping(60);

// Valyuta kursi (Markaziy bank): har soat tekshiriladi, o'zgarganda e'lonlarning so'mdagi narxi qayta hisoblanadi
Schedule::command('currency:refresh')
    ->hourly()
    ->withoutOverlapping(10);

// Eski arxiv va muddati ancha o'tgan e'lonlar rasmlari bilan o'chiriladi (disk to'lmasin) — tunda
Schedule::command('products:prune')
    ->dailyAt('04:00')
    ->withoutOverlapping(60);
