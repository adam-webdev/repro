<?php

namespace App\Models;

use App\Services\KaruFormService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Set Up / Bongkar / Downtime satu baris PRO di Form Rekapan (1 baris = 1 kejadian).
 * Downtime panjang (lihat KaruFormService::needsFollowUp) menyimpan root cause, tindakan perbaikan, PIC, status & foto.
 */
class ProductionFormProblem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function option(): BelongsTo
    {
        return $this->belongsTo(FormOption::class, 'form_option_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ProductionFormItem::class, 'production_form_item_id');
    }

    /** Foto downtime panjang (opsional). */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function hasFollowUp(): bool
    {
        return $this->status !== null;
    }

    public function statusLabel(): ?string
    {
        return KaruFormService::FOLLOW_UP_STATUSES[$this->status] ?? null;
    }
}
