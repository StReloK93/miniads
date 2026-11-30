<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstagramConversation extends Model
{
    protected $fillable = [
        'igsid',
        'username',
        'last_inbound_at',
        'greeted_at',
        'muted_until',
    ];

    protected $casts = [
        'last_inbound_at' => 'datetime',
        'greeted_at' => 'datetime',
        'muted_until' => 'datetime',
    ];

    public function isMuted(): bool
    {
        return $this->muted_until !== null && $this->muted_until->isFuture();
    }

    /** Meta qoidasi: javob faqat foydalanuvchi oxirgi yozganidan keyingi 24 soat ichida */
    public function canReply(): bool
    {
        return $this->last_inbound_at !== null && $this->last_inbound_at->gt(now()->subDay());
    }
}
