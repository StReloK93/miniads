<?php

namespace App\Rules;

use App\Models\BlockedContact;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Maydonda (raqam, @username yoki matn ichida) taqiqlangan aloqa yo'qligini tekshiradi */
class ContactNotBlocked implements ValidationRule
{
    /** @param  bool  $username  maydonga @ belgisisiz nom ham yoziladi (vitrinadagi "telegram") */
    public function __construct(private bool $username = false)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = trim((string) $value);
        if (BlockedContact::firstIn($value, $this->username ? "@{$value}" : null)) {
            $fail(__('messages.contact_blocked'));
        }
    }
}
