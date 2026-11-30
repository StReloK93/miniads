<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstagramStory extends Model
{
    public const GENERATED = 'generated';
    // Chiqarish boshlandi: jarayon uzilib qolsa ham e'lon qayta olinmaydi (ikki marta chiqib ketmasin)
    public const PENDING = 'pending';
    public const PUBLISHED = 'published';
    public const FAILED = 'failed';

    protected $fillable = [
        'product_id',
        'category_key',
        'dry_run',
        'status',
        'image_path',
        'media_id',
        'error',
    ];

    protected $casts = [
        'dry_run' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
