<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductTelegramId extends Model
{
    //
    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'channel_id',
        'message_id',
    ];

    protected static function booted(): void
    {
        // Qayta joylandi: yangi post noldan boshlanadi, eskisida yig'ilgan ko'rishlar saqlanib qoladi
        static::updating(function (ProductTelegramId $post): void {
            if ($post->isDirty('message_id')) {
                $post->views_archived = (int) $post->views_archived + (int) $post->views;
                $post->views = 0;
            }
        });
    }
}
