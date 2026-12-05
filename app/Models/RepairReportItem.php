<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu baris pipa di Laporan Hasil Sortir / Rework / Repair. */
class RepairReportItem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function report()
    {
        return $this->belongsTo(RepairReport::class, 'repair_report_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
