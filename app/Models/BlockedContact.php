<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Taqiqlangan raqam yoki @username (firibgar yoki e'lonini olib tashlashni so'ragan odam).
 * Foydalanuvchini bloklash hisobga tegishli, bu esa raqamga: boshqa hisobdan yoki kanaldan ham o'tmaydi.
 */
class BlockedContact extends Model
{
    protected $fillable = ['contact', 'key', 'reason', 'created_by'];

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Bitta qiymatning kaliti: +998 93 123 45 67 → 931234567, t.me/Nick → @nick; tanilmasa — null */
    public static function keyFor(?string $contact): ?string
    {
        $contact = trim((string) $contact);
        if (preg_match('~^(?:@|(?:https?://)?(?:t|telegram)\.me/)(\w{4,32})/?$~i', $contact, $match)) {
            return '@' . strtolower($match[1]);
        }
        $phone = (string) Phone::format($contact);

        return preg_match('/^\d{2}-\d{3}-\d{2}-\d{2}$/', $phone) ? str_replace('-', '', $phone) : null;
    }

    /** Berilgan qiymat va matnlarda uchragan birinchi taqiqlangan raqam yoki @username */
    public static function firstIn(?string ...$texts): ?self
    {
        $keys = collect($texts)->filter()->flatMap(function (string $text) {
            preg_match_all('~(?:@|(?:t|telegram)\.me/)\w{4,32}~i', $text, $usernames);

            return [self::keyFor($text), ...array_map(self::keyFor(...), [...Phone::allInText($text), ...$usernames[0]])];
        })->filter()->unique()->values();

        return $keys->isEmpty() ? null : self::whereIn('key', $keys)->first();
    }

    /** Shu raqam (yoki @username) bilan turgan, arxivlanmagan e'lonlar */
    public function products(): Builder
    {
        if (str_starts_with($this->key, '@')) {
            return Product::query()->whereRaw('LOWER(phone) = ?', [$this->key]);
        }

        // Kanaldan olingan e'londa raqam tavsif ichida ham turishi mumkin (93-123-45-67 ko'rinishida)
        return Product::query()->where(fn (Builder $query) => $query
            ->whereRaw(Phone::KEY_SQL . ' = ?', [$this->key])
            ->orWhere('description', 'like', "%{$this->contact}%"));
    }
}
