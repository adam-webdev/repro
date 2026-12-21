<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\FormOption;
use App\Models\Machine;
use App\Models\ProductionForm;
use App\Models\ProductionFormProblem;
use App\Models\User;
use App\Services\KaruFormService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DowntimeFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $name): User
    {
        return User::create(['username' => strtolower($name), 'name' => $name, 'password' => 'rahasia123', 'role' => $role, 'is_active' => true]);
    }

    /**
     * @param  list<array<string, mixed>>  $problems
     * @return array<string, mixed>
     */
    private function payload(Machine $machine, array $problems, int $working = 460): array
    {
        return [
            'form_date' => now()->subDay()->toDateString(), 'operator_name' => 'Budi Operator', 'shift' => 1,
            'items' => [[
                'machine_id' => $machine->id, 'order_no' => '408894', 'dimension' => 'Ø10', 'planned_start' => '07:30', 'planned_qty' => 1000,
                'working_minutes' => $working, 'cutting_minutes' => $working - collect($problems)->sum('minutes'),
                'std_output' => 200, 'ok_qty' => 900, 'note' => 'Lancar', 'problems' => $problems,
            ]],
        ];
    }

    private function photo(User $by): int
    {
        $path = 'evidence/'.uniqid().'.jpg';
        Storage::disk('local')->put($path, 'foto');

        return DB::table('attachments')->insertGetId(['user_id' => $by->id, 'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_laser_and_swaging_machines_only_offer_their_own_downtime_list_and_old_forms_keep_their_choice(): void
    {
        $karu = $this->user('karu', 'Kurniawan');
        $laser = Machine::create(['code' => 'CUTL-501', 'type' => 'CUTL']);
        $haven = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP']);
        $general = FormOption::create(['group' => 'dt', 'label' => 'Seting Cuting Baret', 'dt_type' => 'unplanned']);
        $gas = FormOption::create(['group' => 'dt', 'machine_type' => 'laser', 'label' => 'Ganti Gas', 'dt_type' => 'planned']);

        $this->assertContains(['id' => $gas->id, 'type' => 'laser', 'dt_type' => 'planned', 'label' => 'Ganti Gas'],
            app(KaruFormService::class)->formConfig()['options']['dt']->all());

        // pilihan "Mesin lainnya" tidak berlaku di mesin Laser, pilihan Laser tidak berlaku di mesin lain
        $this->actingAs($karu)->postJson(route('forms.production.store'), $this->payload($laser, [['kind' => 'dt', 'option_id' => $general->id, 'minutes' => 10]]))
            ->assertStatus(422)->assertJsonValidationErrors(['items.0.problems.0.option_id' => 'Keterangan tidak sesuai jenis problem / jenis mesin.']);
        $this->actingAs($karu)->postJson(route('forms.production.store'), $this->payload($haven, [['kind' => 'dt', 'option_id' => $gas->id, 'minutes' => 10]]))
            ->assertStatus(422)->assertJsonValidationErrors('items.0.problems.0.option_id');
        $this->actingAs($karu)->postJson(route('forms.production.store'), $this->payload($laser, [['kind' => 'dt', 'option_id' => $gas->id, 'minutes' => 10]]))->assertOk();

        // form Laser lama yang sudah memakai pilihan umum tetap bisa dibuka & disimpan ulang dengan pilihan itu
        $form = ProductionForm::sole();
        ProductionFormProblem::where('form_option_id', $gas->id)->update(['form_option_id' => $general->id]);
        $item = $this->actingAs($karu)->get(route('forms.production.edit', $form))->assertOk()->viewData('payload')['items'][0];
        $this->assertSame([['id' => $general->id, 'group' => 'dt', 'label' => 'Seting Cuting Baret']], $item['kept_options']->all());
        $this->actingAs($karu)->putJson(route('forms.production.update', $form), $this->payload($laser, [['kind' => 'dt', 'option_id' => $general->id, 'minutes' => 10]]))->assertOk();
        $this->assertSame($general->id, ProductionFormProblem::sole()->form_option_id);
    }

    public function test_downtime_of_30_minutes_or_more_needs_root_cause_action_pic_and_status_and_shows_in_monitoring(): void
    {
        Storage::fake('local');
        $karu = $this->user('karu', 'Kurniawan');
        $other = $this->user('karu', 'Purwadi');
        $supervisor = $this->user('produksi', 'Supervisor');
        $haven = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP']);
        $cekam = FormOption::create(['group' => 'dt', 'label' => 'Seting Cekam Ngecap', 'dt_type' => 'unplanned']);
        $setup = FormOption::create(['group' => 'setup', 'label' => 'Setting Awal']);
        $followUp = ['root_cause' => ' Ganjel cekam lepas ', 'corrective_action' => 'Pasang ganjel cekam', 'pic' => 'Opr', 'status' => 'close'];

        // DT 30 menit tanpa tindak lanjut ditolak; Set Up 45 menit & DT 29 menit tidak perlu
        $this->actingAs($karu)->postJson(route('forms.production.store'), $this->payload($haven, [['kind' => 'dt', 'option_id' => $cekam->id, 'minutes' => 30]]))
            ->assertStatus(422)->assertJsonValidationErrors([
                'items.0.problems.0.root_cause' => 'Problem / root cause wajib diisi untuk downtime 30 menit ke atas.',
                'items.0.problems.0.corrective_action', 'items.0.problems.0.pic', 'items.0.problems.0.status',
            ]);
        $this->actingAs($karu)->postJson(route('forms.production.store'), $this->payload($haven, [['kind' => 'dt', 'option_id' => $cekam->id, 'minutes' => 30, 'status' => 'pending'] + $followUp]))
            ->assertStatus(422)->assertJsonValidationErrors('items.0.problems.0.status');
        // foto milik karu lain tidak bisa ditempel
        $this->actingAs($karu)->postJson(route('forms.production.store'), $this->payload($haven, [['kind' => 'dt', 'option_id' => $cekam->id, 'minutes' => 30, 'attachments' => [$this->photo($other)]] + $followUp]))
            ->assertStatus(422)->assertJsonValidationErrors('items');
        $this->actingAs($karu)->postJson(route('forms.production.store'), $this->payload($haven, [
            ['kind' => 'setup', 'option_id' => $setup->id, 'minutes' => 45],
            ['kind' => 'dt', 'option_id' => $cekam->id, 'minutes' => 29, 'root_cause' => 'diabaikan'],
        ]))->assertOk();
        $this->assertSame(0, ProductionFormProblem::whereNotNull('root_cause')->count(), 'menit di bawah 30 tidak menyimpan tindak lanjut');

        $photo = $this->photo($karu);
        $form = ProductionForm::sole();
        $this->actingAs($karu)->putJson(route('forms.production.update', $form), $this->payload($haven, [
            ['kind' => 'dt', 'option_id' => $cekam->id, 'minutes' => 45, 'attachments' => [$photo]] + $followUp,
        ]))->assertOk();
        $problem = ProductionFormProblem::sole();
        $this->assertSame(['Ganjel cekam lepas', 'Pasang ganjel cekam', 'Opr', 'close'], [$problem->root_cause, $problem->corrective_action, $problem->pic, $problem->status]);
        $this->assertSame([$photo], $problem->attachments()->pluck('id')->all());

        $this->actingAs($karu)->get(route('forms.production.show', $form))->assertOk()
            ->assertSeeInOrder(['Seting Cekam Ngecap', 'Unplanned DT', 'Ganjel cekam lepas', 'Pasang ganjel cekam', 'Opr', 'CLOSE']);

        // Monitoring Karu: kartu mesin menampilkan downtime panjang beserta tindak lanjut & fotonya (juga untuk karu lain)
        $date = now()->subDay()->toDateString();
        $this->assertSame([[
            'name' => 'Seting Cekam Ngecap', 'dt_type' => 'unplanned', 'minutes' => 45, 'shift' => 1, 'order_no' => '408894',
            'root_cause' => 'Ganjel cekam lepas', 'corrective_action' => 'Pasang ganjel cekam', 'pic' => 'Opr', 'status' => 'close',
            'photos' => [Attachment::find($photo)->url()],
        ]], $this->actingAs($supervisor)->getJson(route('forms.monitoring.data', ['date' => $date]))->assertOk()->json('machines.0.follow_ups'));
        $this->actingAs($other)->get(Attachment::find($photo)->url())->assertOk();

        // menit diturunkan di bawah 30: tindak lanjut dikosongkan dan fotonya dihapus beserta filenya
        $path = Attachment::find($photo)->path;
        $this->actingAs($karu)->putJson(route('forms.production.update', $form), $this->payload($haven, [
            ['kind' => 'dt', 'option_id' => $cekam->id, 'minutes' => 20, 'attachments' => [$photo]] + $followUp,
        ]))->assertOk();
        $this->assertNull(ProductionFormProblem::sole()->status);
        $this->assertNull(Attachment::find($photo));
        Storage::disk('local')->assertMissing($path);
    }
}
