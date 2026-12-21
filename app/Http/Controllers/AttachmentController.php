<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\EvaluationCheck;
use App\Models\PackingCheck;
use App\Models\ProductionFormProblem;
use App\Models\RepairReport;
use Illuminate\Http\Request;

/**
 * Foto bukti. Diunggah langsung saat dipilih (sudah diperkecil di HP), lalu ditautkan
 * ke mesin / pengecekan saat form disimpan.
 */
class AttachmentController extends Controller
{
    public function store(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:jpg,jpeg,png,webp|max:8192'], [
            'file.mimes' => 'Foto harus JPG, PNG, atau WEBP.',
            'file.max' => 'Ukuran foto maksimal 8 MB.',
        ]);
        $file = $request->file('file');
        $path = Attachment::disk()->putFile('evidence/'.now()->format('Y/m'), $file);
        abort_unless($path, 503, 'Foto gagal disimpan, coba lagi.');

        $a = Attachment::create([
            'user_id' => $request->user()->id,
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 250),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
        ]);

        return response()->json(['id' => $a->id, 'url' => $a->url()]);
    }

    public function show(Request $request, Attachment $attachment)
    {
        $user = $request->user();
        // Karu: foto miliknya sendiri, foto form miliknya, atau foto Form Daily Supervisor / Packing / Repair (lembar digabung semua karu).
        // Foto downtime panjang Form Rekapan tampil di Monitoring Karu, jadi boleh dibuka semua karu.
        // Foto MP Laporan Repair (Form Rekapan) hanya untuk karu pembuat laporan.
        if ($user->role === 'karu' && $attachment->user_id !== $user->id) {
            $parent = $attachment->attachable;
            $ownsParent = $parent instanceof RepairReport ? $parent->user_id === $user->id : $parent?->form?->user_id === $user->id;
            abort_unless($parent instanceof EvaluationCheck || $parent instanceof PackingCheck || $parent instanceof ProductionFormProblem || $ownsParent, 403);
        }
        $disk = $attachment->storedOn();
        abort_unless($disk, 404);

        return $disk->response($attachment->path, null, ['Cache-Control' => 'private, max-age=604800']);
    }
}
