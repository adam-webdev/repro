<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EvidenceStorageTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'produksi'): User
    {
        return User::create(['name' => 'Admin', 'username' => 'admin', 'password' => 'rahasia123', 'role' => $role, 'is_active' => true]);
    }

    public function test_photos_are_uploaded_to_the_configured_evidence_disk(): void
    {
        Storage::fake('local');
        Storage::fake('r2');
        config(['filesystems.evidence_disk' => 'r2']);

        $this->actingAs($this->user('karu'))->post(route('attachments.store'), ['file' => UploadedFile::fake()->image('pipa.jpg')])->assertOk();

        $path = Attachment::sole()->path;
        $this->assertStringStartsWith('evidence/'.now()->format('Y/m').'/', $path);
        Storage::disk('r2')->assertExists($path);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_photos_not_yet_copied_are_still_served_from_local_after_switching_disk(): void
    {
        Storage::fake('local');
        Storage::fake('r2');
        Storage::disk('local')->put('evidence/2026/11/lama.jpg', 'foto-lama');
        Storage::disk('r2')->put('evidence/2026/12/baru.jpg', 'foto-baru');
        config(['filesystems.evidence_disk' => 'r2']);
        $admin = $this->user();
        $old = Attachment::create(['user_id' => $admin->id, 'path' => 'evidence/2026/11/lama.jpg']);
        $new = Attachment::create(['user_id' => $admin->id, 'path' => 'evidence/2026/12/baru.jpg']);
        $gone = Attachment::create(['user_id' => $admin->id, 'path' => 'evidence/2026/12/hilang.jpg']);

        $this->assertSame('foto-lama', $this->actingAs($admin)->get($old->url())->assertOk()->streamedContent());
        $this->assertSame('foto-baru', $this->actingAs($admin)->get($new->url())->assertOk()->streamedContent());
        $this->actingAs($admin)->get($gone->url())->assertNotFound();
    }

    public function test_copy_command_moves_existing_photos_to_r2_and_can_be_rerun(): void
    {
        Storage::fake('local');
        Storage::fake('r2');
        $admin = $this->user();
        Storage::disk('local')->put('evidence/2026/11/a.jpg', 'A');
        Storage::disk('r2')->put('evidence/2026/11/b.jpg', 'B');
        Attachment::create(['user_id' => $admin->id, 'path' => 'evidence/2026/11/a.jpg']);
        Attachment::create(['user_id' => $admin->id, 'path' => 'evidence/2026/11/b.jpg']);
        Attachment::create(['user_id' => $admin->id, 'path' => 'evidence/2026/11/hilang.jpg']);

        $this->artisan('evidence:copy', ['disk' => 'r2'])
            ->expectsOutput('Tersalin 1, sudah ada 1, file asal tidak ada 1, gagal 0.')->assertSuccessful();
        $this->assertSame('A', Storage::disk('r2')->get('evidence/2026/11/a.jpg'));
        Storage::disk('local')->assertExists('evidence/2026/11/a.jpg');

        $this->artisan('evidence:copy', ['disk' => 'r2', '--delete' => true])
            ->expectsOutput('Tersalin 0, sudah ada 2, file asal tidak ada 1, gagal 0.')->assertSuccessful();
        Storage::disk('local')->assertMissing('evidence/2026/11/a.jpg');
    }

    public function test_prune_command_deletes_only_old_photos_not_attached_to_any_form(): void
    {
        Storage::fake('local');
        Storage::fake('r2');
        config(['filesystems.evidence_disk' => 'r2']);
        $admin = $this->user();
        $photo = function (string $path, int $hoursAgo, ?int $attachedTo = null) use ($admin): Attachment {
            Storage::disk('r2')->put($path, 'foto');
            $attachment = Attachment::create(['user_id' => $admin->id, 'path' => $path, 'attachable_type' => $attachedTo ? 'repair_report' : null, 'attachable_id' => $attachedTo]);
            $attachment->forceFill(['created_at' => now()->subHours($hoursAgo)])->save();

            return $attachment;
        };
        $orphan = $photo('evidence/2026/12/yatim.jpg', 25);
        $fresh = $photo('evidence/2026/12/baru.jpg', 2);
        $attached = $photo('evidence/2026/12/dipakai.jpg', 72, 1);

        $this->artisan('evidence:prune')->expectsOutput('1 foto yatim dihapus.')->assertSuccessful();

        $this->assertModelMissing($orphan);
        Storage::disk('r2')->assertMissing('evidence/2026/12/yatim.jpg');
        $this->assertModelExists($fresh);
        $this->assertModelExists($attached);
        Storage::disk('r2')->assertExists(['evidence/2026/12/baru.jpg', 'evidence/2026/12/dipakai.jpg']);
    }

    public function test_copy_command_rejects_unknown_or_same_disk(): void
    {
        $this->artisan('evidence:copy', ['disk' => 'local'])->assertFailed();
        $this->artisan('evidence:copy', ['disk' => 'gdrive'])->assertFailed();
    }
}
