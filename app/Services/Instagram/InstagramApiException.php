<?php

namespace App\Services\Instagram;

use RuntimeException;

/** Instagram Graph API xatosi (code — Meta xato kodi: 190 token, 4/17/32/613 so'rov limiti...) */
class InstagramApiException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $apiCode = null, public readonly ?int $subcode = null)
    {
        parent::__construct($message);
    }

    public function isTokenError(): bool
    {
        return $this->apiCode === 190;
    }

    public function isRateLimit(): bool
    {
        return in_array($this->apiCode, [4, 9, 17, 32, 613], true) || $this->subcode === 2207042;
    }

    /** Admin uchun tushunarli sabab */
    public function reason(): string
    {
        return match (true) {
            $this->isTokenError() => "Token yaroqsiz yoki muddati tugagan — INSTAGRAM_SETUP.md dagi \"Token olish\" bo'limi bo'yicha yangisini .env ga yozing",
            $this->isRateLimit() => "Instagram so'rovlar limiti — keyingi navbatgacha kutiladi",
            default => 'Instagram API xatosi',
        };
    }
}
