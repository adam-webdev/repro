<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu No. NCR di Laporan Hasil Sortir / Rework / Repair, dengan waktu kerja & uraian pekerjaannya sendiri. */
class RepairReportNcr extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function report()
    {
        return $this->belongsTo(RepairReport::class, 'repair_report_id');
    }

    /** Waktu kerja, mis. "18:00 – 22:00". */
    public function workTimeText(string $separator = ' – '): string
    {
        return substr((string) $this->start_time, 0, 5).$separator.substr((string) $this->end_time, 0, 5);
    }
}
