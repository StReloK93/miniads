<?php

namespace App\Console\Commands;

use App\Services\CurrencyRates;
use Illuminate\Console\Command;

/** Markaziy bank kursini oladi; o'zgargan bo'lsa e'lonlarning so'mdagi narxi (saralash uchun) qayta hisoblanadi */
class RefreshCurrencyRates extends Command
{
    protected $signature = 'currency:refresh';

    protected $description = "Valyuta kurslarini Markaziy bankdan yangilash";

    public function handle(CurrencyRates $rates): int
    {
        $updated = $rates->refresh();

        if (! $updated) {
            $this->warn('Kurs olinmadi — oxirgi saqlangan kurs qoldi');

            return self::FAILURE;
        }

        foreach ($updated as $code => $rate) {
            $this->line("{$code}: {$rate} so'm");
        }

        return self::SUCCESS;
    }
}
