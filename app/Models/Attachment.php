<?php

namespace App\Models;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Foto bukti. File di disk filesystems.evidence_disk (storage/app/private atau Cloudflare R2) dengan key evidence/Y/m/...,
 * hanya bisa dibuka lewat route yang dicek login.
 */
class Attachment extends Model
{
    protected $guarded = [];

    /** attachments.purpose untuk foto pengecekan visual pipa (Form Daily Supervisor). */
    public const VISUAL_PIPE = 'visual_pipe';

    /** Disk penyimpanan foto bukti yang aktif (EVIDENCE_DISK). */
    public static function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.evidence_disk'));
    }

    /**
     * Disk tempat file foto ini berada: disk aktif, atau disk local bila foto lama belum dipindah
     * (masa peralihan sebelum `evidence:copy` selesai). Null bila file tidak ada di mana pun.
     */
    public function storedOn(): ?Filesystem
    {
        foreach (array_unique([config('filesystems.evidence_disk'), 'local']) as $name) {
            $disk = Storage::disk($name);
            if ($this->path && $disk->exists($this->path)) {
                return $disk;
            }
        }

        return null;
    }

    /**
     * Hapus foto beserta filenya di disk aktif (R2) dan local. File baru dihapus setelah transaksi berhasil,
     * jadi bila simpan / hapus form gagal, foto tetap utuh.
     *
     * @param  Collection<int, Attachment>  $attachments
     */
    public static function purge(Collection $attachments): void
    {
        if ($attachments->isEmpty()) {
            return;
        }
        static::whereIn('id', $attachments->pluck('id'))->delete();
        $paths = $attachments->pluck('path')->filter()->unique()->values()->all();
        DB::afterCommit(function () use ($paths): void {
            foreach (array_unique([config('filesystems.evidence_disk'), 'local']) as $disk) {
                Storage::disk($disk)->delete($paths);
            }
        });
    }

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
