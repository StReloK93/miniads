<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;

/** Vaqti belgilangan post. Navbatdan PostService::sendDue oladi (posts:send-due, har daqiqa) */
class ScheduledPost extends Model
{
    public const WAITING = 'waiting';
    // Yuborish boshlandi: jarayon uzilib qolsa ham ikkinchi marta chiqib ketmasin
    public const SENDING = 'sending';
    public const SENT = 'sent';
    public const FAILED = 'failed';

    protected $fillable = [
        'created_by',
        'text',
        'html',
        'photo_path',
        'button_text',
        'button_url',
        'targets',
        'audience',
        'publish_at',
        'status',
        'result',
    ];

    protected $casts = [
        'targets' => 'array',
        'publish_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleted(fn (ScheduledPost $post) => $post->photo_path && File::delete($post->photo_path));
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Tugadi: natija yoki sabab yoziladi, rasm endi kerak emas */
    public function finish(string $status, string $result): void
    {
        if ($this->photo_path) {
            File::delete($this->photo_path);
        }
        $this->update(['status' => $status, 'result' => mb_substr($result, 0, 500), 'photo_path' => null]);
    }
}
