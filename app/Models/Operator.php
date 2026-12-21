<?php

namespace App\Models;

use Database\Factories\OperatorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Data master › Operator: nama operator yang muncul sebagai pilihan "Nama operator" di form karu. */
class Operator extends Model
{
    /** @use HasFactory<OperatorFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    /** Nama operator aktif (A–Z) untuk pilihan di form. */
    public static function pickList(): Collection
    {
        return static::where('is_active', true)->orderBy('name')->pluck('name');
    }

    /** Spasi berlebih dirapikan; huruf tetap seperti diketik. */
    public static function normalizeName(?string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) $name));
    }
}
