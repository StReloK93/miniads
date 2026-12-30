<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\User;
use App\Services\ProductResults;
use App\Services\TelegramNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Muddati 2 kun ichida tugaydigan e'lonlar egalariga bitta xabar (har bir muddat uchun bir marta).
 * E'lon uzaytirilsa expires_at o'zgaradi va keyingi muddat tugashida yana eslatiladi.
 */
class NotifyExpiringProducts extends Command
{
    protected $signature = 'notifications:expiring';

    protected $description = "Muddati tugayotgan e'lonlar haqida egalariga bot orqali eslatma yuboradi";

    public function handle(TelegramNotifier $notifier): int
    {
        $products = Product::query()
            ->setEagerLoads([])
            ->select(['id', 'user_id', 'title', 'expires_at', 'expiry_reminded_for', 'views_count'])
            ->where('is_bot', false)
            ->whereBetween('expires_at', [now(), now()->addDays(2)])
            ->where(fn ($query) => $query
                ->whereNull('expiry_reminded_for')
                ->orWhereColumn('expiry_reminded_for', '!=', 'expires_at'))
            ->whereHas('user', fn ($query) => $query
                ->where('notify_expiry', true)
                ->where('bot_can_message', true)
                ->whereNull('blocked_at'))
            ->get()
            ->groupBy('user_id');

        $sent = 0;
        foreach ($products as $userId => $items) {
            $user = User::find($userId);
            if (! $user) {
                continue;
            }

            app()->setLocale($user->language ?? 'uz');

            $lines = ProductResults::attach($items)
                ->map(fn (Product $product) => implode("\n", array_filter([
                    '• ' . e($product->title) . ' — ' . Carbon::parse($product->expires_at)->format('d.m H:i'),
                    $this->resultLine($product),
                ])))
                ->implode("\n");
            $count = $items->count();
            $heading = $count > 1
                ? trans_choice('bot.expiring_many', $count, ['count' => $count])
                : __('bot.expiring_one');

            $ok = $notifier->toUser(
                $user,
                "{$heading}\n\n{$lines}\n\n" . __('bot.expiring_hint'),
                [[__('bot.extend'), TelegramNotifier::appLink('my_ads')]],
            );

            if ($ok) {
                // save() emas: ProductResults qo'shgan sonlar jadval ustuni emas
                $items->each(fn (Product $product) => Product::whereKey($product->id)->toBase()
                    ->update(['expiry_reminded_for' => $product->getRawOriginal('expires_at')]));
                $sent++;
            }
        }

        $this->info("Yuborilgan eslatmalar: {$sent}");

        return self::SUCCESS;
    }

    /** "Ilovada 40 · Kanalda 270 · Bog'landi 3" — e'lon ishlayotganini ko'rgan egasi uni uzaytiradi */
    private function resultLine(Product $product): ?string
    {
        $parts = array_filter([
            $product->views_count ? __('bot.result_app', ['count' => $product->views_count]) : null,
            $product->channel_views ? __('bot.result_channel', ['count' => $product->channel_views]) : null,
            $product->contacts_count ? __('bot.result_contacts', ['count' => $product->contacts_count]) : null,
        ]);

        return $parts ? '   ' . implode(' · ', $parts) : null;
    }
}
