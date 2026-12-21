<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Machine;
use App\Models\PackingVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PackingVerificationTest extends TestCase
{
    use RefreshDatabase;

    private Machine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->machine = Machine::where('code', 'M&P-502')->sole(); // dibuat migrasi mesin packing & repair
    }

    private function user(string $role, string $name): User
    {
        return User::create(['name' => $name, 'username' => strtolower(str_replace(' ', '', $name)), 'password' => 'rahasia123', 'role' => $role, 'is_active' => true]);
    }

    /** Foto box yang baru diunggah karu (belum ditempel ke form). */
    private function photo(User $by): int
    {
        $path = 'evidence/'.uniqid().'.jpg';
        Storage::disk('local')->put($path, 'foto');

        return DB::table('attachments')->insertGetId(['user_id' => $by->id, 'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Satu box seperti baris 5 di lembar contoh PRD/PP/27: 14 row, column selang-seling 29/28 (= 399 per shaft),
     * shaft A & B penuh, unset 2 → qty 800.
     *
     * @return array<string, mixed>
     */
    private function payload(User $karu, array $item = [], array $overrides = []): array
    {
        return array_merge([
            'form_date' => now()->subDay()->toDateString(), 'shift' => 1, 'machine_id' => $this->machine->id,
            'items' => [array_merge([
                'customer' => 'ASTEMO', 'order_no' => '500000453485', 'dia' => '28,6', 'thickness_mm' => '1,6', 'length_mm' => '520',
                'rows' => '14', 'columns' => '29/28', 'shaft_a' => '399', 'shaft_b' => '399', 'unset_qty' => '2',
                'box_no' => '821', 'operator' => 'Ridwan, Ilham', 'checker' => 'Sugeng', 'attachments' => [$this->photo($karu)],
            ], $item)],
        ], $overrides);
    }

    public function test_karu_fills_a_packing_verification_from_the_packing_card_and_qty_is_calculated(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $date = now()->subDay()->toDateString();

        $this->actingAs($karu)->get(route('forms.production.day', $date))->assertOk()
            ->assertSee('Packing')->assertSee('Belum ada verifikasi')->assertSee(route('forms.packing-verification.create', ['date' => $date]));
        $this->actingAs($karu)->get(route('forms.packing-verification.create', ['date' => $date]))->assertOk()->assertSee('PRD/PP/27')->assertSee('Pola susunan')->assertSee('Visual susunan')
            ->assertDontSee('Nama operator *')->assertDontSee('wajib diisi.</p>', false)->assertDontSee('@if')->assertDontSee('@endif');
        // form lain tetap menampilkan keterangan isian wajib di kartu atas, tanpa kode Blade mentah
        $this->actingAs($karu)->get(route('forms.repair.create'))->assertOk()
            ->assertSee('mesin; <b>Nama operator</b> wajib diisi.</p>', false)->assertDontSee('@if')->assertDontSee('@endif');

        // qty yang dikirim diabaikan: selalu dihitung dari shaft + unset + pinggir
        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu, ['qty' => 5]))->assertOk()
            ->assertJsonPath('redirect', route('forms.packing-verification.day', $date));

        $item = PackingVerification::sole()->items->sole();
        $this->assertSame([399, 800, '29/28', '28,6 × 1,6 × 520', 'ASTEMO'], [$item->per_shaft, $item->qty, $item->columns, $item->sizeText(), $item->customer->name]);
        $this->assertCount(1, $item->attachments);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'packing_verification', 'action' => 'create']);
        $this->actingAs($karu)->get(route('forms.production.day', $date))->assertSee('1 form · 1 box')->assertSee('Qty 800 pcs');
    }

    public function test_square_pipe_size_single_column_and_edge_pipes(): void
    {
        $karu = $this->user('karu', 'Kurniawan');

        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu, [
            'order_no' => null, 'dia' => '40 x 20', 'rows' => '6', 'columns' => '16', 'shaft_a' => '96', 'shaft_b' => null, 'unset_qty' => '4', 'edge_qty' => '3',
        ]))->assertOk();

        $item = PackingVerification::sole()->items->sole();
        $this->assertSame(['40/20', 96, 103, null], [$item->dia, $item->per_shaft, $item->qty, $item->order_no]);
    }

    public function test_arrangement_rules_are_enforced(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $store = fn (array $item) => $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu, $item));

        $store(['shaft_a' => null, 'shaft_b' => '399'])->assertStatus(422)->assertJsonValidationErrors(['items.0.shaft_a', 'items.0.shaft_b']);
        $store(['shaft_a' => '400'])->assertStatus(422)->assertJsonValidationErrors(['items.0.shaft_a' => 'Shaft A maksimal 399 pcs (row × column).']);
        $store(['unset_qty' => '399'])->assertStatus(422)->assertJsonValidationErrors('items.0.unset_qty');
        // pola ganjil-genap dengan column genap belum diisi ("24/") ditolak
        $store(['columns' => '24/'])->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.columns' => 'Column harus angka 1–200. Pola ganjil-genap: column ganjil & genap, mis. 24/23.']);
        $store(['columns' => '29/abc'])->assertStatus(422)->assertJsonValidationErrors('items.0.columns');
        $store(['columns' => '0'])->assertStatus(422)->assertJsonValidationErrors('items.0.columns');
        $store(['rows' => '0'])->assertStatus(422)->assertJsonValidationErrors('items.0.rows');
        $store(['dia' => 'kotak'])->assertStatus(422)->assertJsonValidationErrors('items.0.dia');
        $store(['box_no' => '', 'operator' => '', 'checker' => '', 'customer' => ''])->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.box_no', 'items.0.operator', 'items.0.checker', 'items.0.customer']);
        $store(['attachments' => []])->assertStatus(422)->assertJsonValidationErrors(['items.0.attachments' => 'Foto box wajib (kondisi packaging, label & susunan packing).']);
        $store(['order_no' => '12A'])->assertStatus(422)->assertJsonValidationErrors('items.0.order_no');

        $row = $this->payload($karu)['items'][0];
        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu, [], ['items' => array_fill(0, PackingVerification::MAX_ITEMS + 1, $row)]))
            ->assertStatus(422)->assertJsonValidationErrors('items');
        $this->assertSame(0, PackingVerification::count());
    }

    public function test_photos_must_belong_to_the_karu_and_removed_photos_are_deleted_on_edit(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $other = $this->user('karu', 'Purwadi');

        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu, ['attachments' => [$this->photo($other)]]))
            ->assertStatus(422)->assertJsonValidationErrors('items');

        [$kept, $removed] = [$this->photo($karu), $this->photo($karu)];
        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu, ['attachments' => [$kept, $removed]]))->assertOk();
        $form = PackingVerification::sole();
        $removedPath = Attachment::find($removed)->path;

        $this->actingAs($karu)->get(route('forms.packing-verification.edit', $form))->assertOk();
        $this->actingAs($karu)->putJson(route('forms.packing-verification.update', $form), $this->payload($karu, ['attachments' => [$kept], 'box_no' => '822']))->assertOk();

        $item = $form->items()->sole();
        $this->assertSame(['822', [$kept]], [$item->box_no, $item->attachments()->pluck('id')->all()]);
        $this->assertNull(Attachment::find($removed));
        Storage::disk('local')->assertMissing($removedPath);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'packing_verification', 'action' => 'update']);

        $photo = Attachment::find($kept);
        $this->actingAs($karu)->get($photo->url())->assertOk();
        $this->actingAs($other)->get($photo->url())->assertForbidden();
    }

    public function test_only_the_owner_edits_and_other_karus_cannot_see_the_form(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $other = $this->user('karu', 'Purwadi');
        $supervisor = $this->user('produksi', 'Supervisor');
        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu))->assertOk();
        $form = PackingVerification::sole();
        $date = $form->form_date->toDateString();

        $this->actingAs($other)->get(route('forms.packing-verification.show', $form))->assertForbidden();
        $this->actingAs($other)->putJson(route('forms.packing-verification.update', $form), $this->payload($other))->assertForbidden();
        $this->actingAs($other)->get(route('forms.packing-verification.day', $date))->assertOk()->assertDontSee('ASTEMO');

        $this->actingAs($supervisor)->get(route('forms.packing-verification.day', $date))->assertOk()->assertSee('ASTEMO')->assertSee('Kurniawan');
        $this->actingAs($supervisor)->get(route('forms.packing-verification.show', $form))->assertOk()->assertDontSee(route('forms.packing-verification.edit', $form))
            ->assertSee('Visual susunan')->assertSee('window.pipeSvg(14, 29, 28, 399, 11)', false); // shaft A penuh: 14 row × 29/28
        $this->actingAs($supervisor)->get(route('forms.packing-verification.edit', $form))->assertForbidden();

        $this->actingAs($karu)->delete(route('forms.packing-verification.destroy', $form))->assertRedirect(route('forms.packing-verification.day', $date));
        $this->assertSoftDeleted('packing_verifications', ['id' => $form->id, 'deleted_by' => $karu->id]);
        $this->assertSame(1, ActivityLog::where('subject_type', 'packing_verification')->where('action', 'delete')->count());
    }

    public function test_supervisor_exports_into_the_prd_pp_27_template(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $supervisor = $this->user('produksi', 'Supervisor');
        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu))->assertOk();
        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu, ['customer' => 'YAMAHA', 'columns' => '16', 'rows' => '6', 'shaft_a' => '96', 'shaft_b' => null, 'unset_qty' => '4'], ['shift' => 2]))->assertOk();
        $form = PackingVerification::orderBy('id')->first();
        $date = $form->form_date->toDateString();

        $this->actingAs($karu)->get(route('forms.packing-verification.export', $form))->assertForbidden();
        $this->actingAs($supervisor)->get(route('forms.packing-verification.show', $form))->assertSee(route('forms.packing-verification.export', $form));

        $load = function ($response) {
            $path = tempnam(sys_get_temp_dir(), 'prd');
            file_put_contents($path, $response->streamedContent());

            return IOFactory::load($path);
        };
        $ws = $load($this->actingAs($supervisor)->get(route('forms.packing-verification.export', $form))->assertOk())->getActiveSheet();
        $this->assertSame('FORM VERIFIKASI QUANTITY HASIL PACKING', (string) $ws->getCell('B6')->getValue());
        $this->assertSame(': PRD/PP/27', (string) $ws->getCell('BD2')->getValue());
        $this->assertSame(
            [$form->form_date->format('d/m/Y'), 'ASTEMO', '28,6 X 1,6 X 520', 14, '29/28', 399, 399, null, 2, null, 800, '821', 'Ridwan, Ilham', 'Sugeng'],
            array_map(fn ($c) => $ws->getCell($c.'11')->getValue(), ['D', 'G', 'J', 'P', 'S', 'V', 'Y', 'AB', 'AK', 'AN', 'AQ', 'AT', 'AW', 'BB']),
        );
        $this->assertNull($ws->getCell('G12')->getValue());

        $book = $load($this->actingAs($supervisor)->get(route('forms.packing-verification.day-export', $date))->assertOk()->assertDownload("verifikasi-packing_{$date}.xlsx"));
        $this->assertSame(2, $book->getSheetCount());
        $this->assertSame(['ASTEMO', 'YAMAHA', null], [$book->getSheet(0)->getCell('G11')->getValue(), $book->getSheet(1)->getCell('G11')->getValue(), $book->getSheet(1)->getCell('G12')->getValue()]);
    }

    public function test_karu_deletes_several_own_forms_at_once_and_their_date_is_listed(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $other = $this->user('karu', 'Purwadi');
        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu))->assertOk();
        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu, [], ['shift' => 2]))->assertOk();
        $this->actingAs($other)->postJson(route('forms.packing-verification.store'), $this->payload($other, [], ['shift' => 3]))->assertOk();
        [$first, $second, $foreign] = PackingVerification::orderBy('id')->get()->all();
        $date = $first->form_date->toDateString();

        $this->actingAs($karu)->get(route('forms.production.index'))->assertOk()
            ->assertSee(route('forms.production.day', $date))->assertSee('Belum ada form rekapan mesin · 2 verifikasi packing');
        $this->actingAs($karu)->get(route('forms.packing-verification.day', $date))->assertOk()->assertSee(route('forms.packing-verification.destroy-many'));
        $this->actingAs($karu)->post(route('forms.packing-verification.destroy-many'), ['ids' => [$foreign->id]])->assertForbidden();

        $this->actingAs($karu)->post(route('forms.packing-verification.destroy-many'), ['ids' => [$first->id, $second->id]])
            ->assertRedirect(route('forms.packing-verification.day', $date));
        $this->assertSoftDeleted($first);
        $this->assertSoftDeleted($second);
        $this->assertNotSoftDeleted($foreign);
        $this->assertSame(1, Attachment::count(), 'foto box form yang dihapus ikut terhapus, foto form karu lain tetap');
    }

    public function test_supervisor_filters_the_day_by_karu_name(): void
    {
        $supervisor = $this->user('produksi', 'Supervisor');
        $friyono = $this->user('karu', 'Friyono');
        $other = $this->user('karu', 'Purwadi');
        $this->actingAs($friyono)->postJson(route('forms.packing-verification.store'), $this->payload($friyono, ['box_no' => 'BOX-FRIYONO']))->assertOk();
        $this->actingAs($other)->postJson(route('forms.packing-verification.store'), $this->payload($other, ['box_no' => 'BOX-PURWADI'], ['shift' => 2]))->assertOk();
        $date = now()->subDay()->toDateString();

        $this->actingAs($supervisor)->get(route('forms.packing-verification.day', $date))->assertOk()
            ->assertSee('BOX-FRIYONO')->assertSee('BOX-PURWADI')->assertDontSee('karu-filter-btn is-active');
        $this->actingAs($supervisor)->get(route('forms.packing-verification.day', [$date, 'karu' => 'Friyono']))->assertOk()
            ->assertSee('BOX-FRIYONO')->assertDontSee('BOX-PURWADI')->assertSee('karu-filter-btn is-active');
    }

    public function test_packing_machine_is_required_and_must_be_a_packing_machine(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $repair = Machine::where('code', 'REP-501')->sole();

        $this->actingAs($karu)->get(route('forms.packing-verification.create'))->assertOk()
            ->assertSee('Mesin packing *')->assertSee('M&amp;P-502', false)->assertDontSee('REP-501');
        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu, [], ['machine_id' => $repair->id]))
            ->assertStatus(422)->assertJsonValidationErrors('machine_id');

        $this->actingAs($karu)->postJson(route('forms.packing-verification.store'), $this->payload($karu))->assertOk();
        $form = PackingVerification::sole();
        $this->assertSame($this->machine->id, $form->machine_id);
        $this->actingAs($karu)->get(route('forms.packing-verification.show', $form))->assertOk()->assertSee('Packing · M&amp;P-502', false);
    }
}
