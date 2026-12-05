<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Foto bukti. File di storage/app/private/evidence, hanya bisa dibuka lewat route yang dicek login. */
class Attachment extends Model
{
    protected $guarded = [];

    /** attachments.purpose untuk foto pengecekan visual pipa (Form Daily Supervisor). */
    public const VISUAL_PIPE = 'visual_pipe';

    public function attachable()
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * Link foto. ?v= dari nama file unik di storage: foto disimpan di cache browser 7 hari, jadi bila id pernah terpakai foto lain
     * (mis. database dikosongkan / diimpor ulang) link-nya tetap beda dan HP tidak menampilkan foto lama dari cache.
     */
    public function url(): string
    {
        return route('attachments.show', [$this, 'v' => substr(md5((string) $this->path), 0, 10)]);
    }
}
