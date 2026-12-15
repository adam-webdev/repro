<?php

namespace App\Console\Commands;

use App\Models\Attachment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Hapus foto bukti yang diunggah tapi tidak pernah tersimpan ke form (form batal disimpan / halaman ditutup),
 * beserta filenya di R2 / local, supaya storage tidak menumpuk. Foto yang baru diunggah (< --hours jam) dibiarkan
 * karena bisa jadi karu masih mengisi form.
 */
#[Signature('evidence:prune {--hours=24 : Umur minimal foto yatim yang dihapus (jam)}')]
#[Description('Hapus foto bukti yang tidak menempel di form mana pun')]
class PruneEvidence extends Command
{
    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $deleted = 0;

        Attachment::query()->whereNull('attachable_id')->where('created_at', '<', now()->subHours($hours))
            ->select(['id', 'path'])->chunkById(200, function ($attachments) use (&$deleted): void {
                Attachment::purge($attachments);
                $deleted += $attachments->count();
            });

        $this->info("{$deleted} foto yatim dihapus.");

        return self::SUCCESS;
    }
}
