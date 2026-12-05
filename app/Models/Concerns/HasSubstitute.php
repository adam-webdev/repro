<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Form karu: nama operator dan (data lama) karu pengganti (kolom operator_name, by_substitute & substitute_for_id). */
trait HasSubstitute
{
    public function substituteFor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'substitute_for_id')->withTrashed();
    }

    /** Keterangan pengganti, mis. "Pengganti Kurniawan" atau "Pengganti"; null jika diisi karu tetap. */
    public function substituteLabel(): ?string
    {
        if (! $this->by_substitute) {
            return null;
        }

        return trim('Pengganti '.($this->substituteFor?->name ?? ''));
    }

    /** Nama karu pengisi + keterangan pengganti, mis. "Budi (Pengganti Kurniawan)". */
    public function karuLabel(): string
    {
        $name = $this->user?->name ?? '–';

        return ($label = $this->substituteLabel()) ? $name.' ('.$label.')' : $name;
    }

    /** Baris snapshot audit trail untuk nama operator dan keterangan pengganti (form lama). */
    protected function substituteSnapshot(): array
    {
        return ($this->operator_name ? ['Nama operator' => $this->operator_name] : [])
            + ($this->by_substitute ? ['Karu pengganti' => $this->substituteFor?->name ?? 'Ya'] : []);
    }
}
