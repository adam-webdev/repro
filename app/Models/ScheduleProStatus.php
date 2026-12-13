<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** PRO yang ditutup manual oleh supervisor (selesai / cancel); dibuka lagi = barisnya dihapus. */
class ScheduleProStatus extends Model
{
    public const CLOSED = ['selesai' => 'Selesai', 'cancel' => 'Cancel'];

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
