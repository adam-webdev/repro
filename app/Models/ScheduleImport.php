<?php

namespace App\Models;

use Database\Factories\ScheduleImportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu kali upload file schedule PPIC: berhasil (done) atau ditolak (failed) beserta pesan error / peringatannya. */
class ScheduleImport extends Model
{
    /** @use HasFactory<ScheduleImportFactory> */
    use HasFactory;

    public const STATUSES = ['done' => 'Tersimpan', 'failed' => 'Ditolak'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['messages' => 'array', 'date_from' => 'date', 'date_to' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
