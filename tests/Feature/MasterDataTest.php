<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Area;
use App\Models\Customer;
use App\Models\FormOption;
use App\Models\Machine;
use App\Models\Material;
use App\Models\User;
use App\Services\KaruFormService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::firstOrCreate(['username' => $role.'1'], ['name' => ucfirst($role), 'password' => 'rahasia123', 'role' => $role, 'is_active' => true]);
    }

    public function test_only_admin_master_can_open_and_change_master_data_and_nothing_can_be_deleted(): void
    {
        $machine = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP']);
        $customer = Customer::create(['name' => 'RINNAI INDONESIA']);
        $material = Material::create(['code' => 'X1B13AIA0100+08620']);
        $option = FormOption::create(['group' => 'dt', 'label' => 'Briefing', 'sort' => 1]);
        $pages = ['master.machines.index', 'master.materials.index', 'master.customers.index', 'master.options.index'];

        foreach (['produksi', 'karu', 'viewer'] as $role) {
            $user = $this->user($role);
            foreach ($pages as $page) {
                $this->actingAs($user)->get(route($page))->assertForbidden();
            }
            $this->actingAs($user)->postJson(route('master.machines.store'), ['code' => 'CUTP-599', 'operator_count' => 1])->assertForbidden();
            $this->actingAs($user)->putJson(route('master.customers.update', $customer), ['name' => 'X'])->assertForbidden();
            $this->actingAs($user)->post(route('master.options.toggle', $option))->assertForbidden();
        }

        $admin = $this->user('master');
        foreach ($pages as $page) {
            $this->actingAs($admin)->get(route($page))->assertOk()->assertSee('tidak bisa dihapus');
        }
        $this->actingAs($admin)->get('/')->assertSee(route('master.machines.index'))->assertSee('Data Master');
        $this->actingAs($this->user('produksi'))->get('/')->assertDontSee(route('master.machines.index'));

        // tidak ada route hapus untuk data master
        $counts = [Machine::count(), Material::count(), Customer::count(), FormOption::count()];
        $this->actingAs($admin)->deleteJson("/master/mesin/{$machine->id}")->assertStatus(405);
        $this->actingAs($admin)->deleteJson("/master/material/{$material->id}")->assertStatus(405);
        $this->actingAs($admin)->deleteJson("/master/customer/{$customer->id}")->assertStatus(405);
        $this->actingAs($admin)->deleteJson("/master/pilihan-form/{$option->id}")->assertStatus(405);
        $this->assertSame($counts, [Machine::count(), Material::count(), Customer::count(), FormOption::count()]);
    }

    public function test_admin_adds_and_edits_a_machine_with_the_code_locked_and_deactivates_it_out_of_the_karu_forms(): void
    {
        $admin = $this->user('master');
        $area2 = Area::create(['name' => 'Area 02']);
        $area3 = Area::create(['name' => 'Area 03']);
        Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP']);

        $this->actingAs($admin)->postJson(route('master.machines.store'), ['code' => 'cutp 513', 'operator_count' => 0, 'area_id' => 99])
            ->assertStatus(422)->assertJsonValidationErrors([
                'code' => 'Format kode mesin: awalan huruf, tanda minus, lalu nomor. Contoh CUTP-513 atau M&P-503.',
                'operator_count' => 'Jumlah operator minimal 1.',
                'area_id' => 'Area tidak ditemukan.',
            ]);
        $this->actingAs($admin)->postJson(route('master.machines.store'), ['code' => 'cutp-501', 'operator_count' => 1])
            ->assertStatus(422)->assertJsonValidationErrors(['code' => 'Kode mesin ini sudah ada.']);

        $this->actingAs($admin)->postJson(route('master.machines.store'), [
            'code' => ' m&p-503 ', 'area_id' => $area2->id, 'building' => 'Gd Ekspansi', 'operator_count' => 2,
        ])->assertOk();
        $machine = Machine::where('code', 'M&P-503')->sole();
        $this->assertSame(['M&P', $area2->id, 'Gd Ekspansi', 2, true], [$machine->type, $machine->area_id, $machine->building, $machine->operator_count, $machine->is_active]);

        $this->actingAs($admin)->putJson(route('master.machines.update', $machine), [
            'code' => 'M&P-999', 'area_id' => $area3->id, 'building' => null, 'operator_count' => 3,
        ])->assertOk();
        $machine->refresh();
        $this->assertSame(['M&P-503', $area3->id, null, 3], [$machine->code, $machine->area_id, $machine->building, $machine->operator_count], 'kode tidak ikut berubah');

        $log = ActivityLog::where('subject_type', 'machine')->where('action', 'update')->sole();
        $this->assertSame(['Area' => 'Area 02', 'Gedung' => 'Gd Ekspansi', 'Jumlah operator' => '2'], $log->getAttribute('changes')['old']);
        $this->assertSame(['Area' => 'Area 03', 'Gedung' => null, 'Jumlah operator' => '3'], $log->getAttribute('changes')['new']);
        $this->assertSame('Master mesin', $log->typeLabel());

        $cutp = Machine::where('code', 'CUTP-501')->sole();
        $this->actingAs($admin)->post(route('master.machines.toggle', $cutp))->assertRedirect();
        $this->assertFalse($cutp->fresh()->is_active);
        $this->assertNotContains('CUTP-501', collect(app(KaruFormService::class)->formConfig()['machines'])->pluck('code')->all());
        $this->actingAs($admin)->get(route('master.machines.index', ['status' => 'nonaktif']))
            ->assertViewHas('machines', fn ($machines) => $machines->pluck('code')->all() === ['CUTP-501']);

        $this->actingAs($admin)->post(route('master.machines.toggle', $cutp));
        $this->assertTrue($cutp->fresh()->is_active);
    }

    public function test_admin_adds_a_material_with_sizes_read_from_the_code_and_edits_only_the_sizes(): void
    {
        $admin = $this->user('master');

        $this->actingAs($admin)->postJson(route('master.materials.store'), ['code' => 'x1b13aia0100+08620', 'od_mm' => '10.5'])->assertOk();
        $material = Material::sole();
        $this->assertSame(['X1B13AIA0100+08620', 10.5, 1.3, 862.0], [$material->code, $material->od_mm, $material->thickness_mm, $material->length_mm],
            'ukuran yang dikosongkan diisi dari kode');

        $this->actingAs($admin)->postJson(route('master.materials.store'), ['code' => 'X1B13AIA0100+08620'])
            ->assertStatus(422)->assertJsonValidationErrors(['code' => 'Kode material ini sudah ada.']);
        $this->actingAs($admin)->putJson(route('master.materials.update', $material), ['code' => 'LAIN', 'od_mm' => 'abc', 'thickness_mm' => '0'])
            ->assertStatus(422)->assertJsonValidationErrors(['od_mm', 'thickness_mm' => 'Harus lebih dari 0.']);

        $this->actingAs($admin)->putJson(route('master.materials.update', $material), ['code' => 'LAIN', 'od_mm' => '10', 'thickness_mm' => '1.25', 'length_mm' => null])->assertOk();
        $material->refresh();
        $this->assertSame(['X1B13AIA0100+08620', 10.0, 1.25, null], [$material->code, $material->od_mm, $material->thickness_mm, $material->length_mm]);
        $this->assertSame(['OD (mm)' => '10', 'Tebal (mm)' => '1,25', 'Panjang (mm)' => null],
            ActivityLog::where('subject_type', 'material')->where('action', 'update')->sole()->getAttribute('changes')['new']);
    }

    public function test_admin_adds_and_renames_customers_in_the_import_name_format_and_inactive_ones_leave_the_pick_list(): void
    {
        $admin = $this->user('master');
        Customer::create(['name' => 'RINNAI INDONESIA']);

        $this->actingAs($admin)->postJson(route('master.customers.store'), ['name' => 'PT. Rinnai Indonesia'])
            ->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->actingAs($admin)->postJson(route('master.customers.store'), ['name' => 'PT. Maju, Jaya Tbk'])->assertOk();
        $customer = Customer::where('name', 'MAJU JAYA')->sole();

        $this->actingAs($admin)->putJson(route('master.customers.update', $customer), ['name' => 'maju jaya abadi'])->assertOk();
        $this->assertSame('MAJU JAYA ABADI', $customer->fresh()->name);
        $this->actingAs($admin)->putJson(route('master.customers.update', $customer), ['name' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['name' => 'Nama customer wajib diisi.']);

        $this->actingAs($admin)->post(route('master.customers.toggle', $customer))->assertRedirect();
        $this->assertSame(['RINNAI INDONESIA'], Customer::pickList()->all());
        $this->assertSame(1, Customer::where('name', 'MAJU JAYA ABADI')->count(), 'customer nonaktif tetap ada');
    }

    public function test_admin_manages_karu_form_options_with_dt_column_link_while_system_options_stay_locked(): void
    {
        $admin = $this->user('master');
        $downtime = DB::table('downtime_categories')->insertGetId(['key' => 'downtime', 'name' => 'Downtime']);
        $reason = DB::table('downtime_reasons')->insertGetId(['downtime_category_id' => $downtime, 'key' => 'tunggu bahan', 'name' => 'Tunggu Bahan']);
        $briefing = FormOption::create(['group' => 'dt', 'label' => 'Briefing', 'sort' => 4]);
        $jigIn = FormOption::create(['group' => 'jig', 'label' => 'JIG In', 'sort' => 1]);
        // satu jawaban form rekapan lama yang memakai "Briefing"
        $formId = DB::table('production_forms')->insertGetId(['form_date' => '2026-12-01', 'shift' => 1, 'user_id' => $admin->id]);
        $itemId = DB::table('production_form_items')->insertGetId(['production_form_id' => $formId, 'machine_id' => Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP'])->id]);
        $problem = DB::table('production_form_problems')->insertGetId(['production_form_item_id' => $itemId, 'kind' => 'dt', 'form_option_id' => $briefing->id, 'minutes' => 10]);

        $this->actingAs($admin)->postJson(route('master.options.store'), ['group' => 'dt', 'label' => '  Tunggu   bahan ', 'machine_type' => 'laser', 'downtime_reason_id' => $reason])->assertOk();
        $option = FormOption::where('label', 'Tunggu bahan')->sole();
        $this->assertSame(['dt', 'laser', $reason, 5, true], [$option->group, $option->machine_type, $option->downtime_reason_id, $option->sort, $option->is_active],
            'urutan kosong = paling bawah');

        $this->actingAs($admin)->postJson(route('master.options.store'), ['group' => 'dt', 'label' => 'BRIEFING'])
            ->assertStatus(422)->assertJsonValidationErrors(['label' => 'Pilihan dengan label ini sudah ada di kelompok yang sama.']);
        $this->actingAs($admin)->postJson(route('master.options.store'), ['group' => 'jig', 'label' => 'JIG Baru', 'downtime_reason_id' => $reason, 'machine_type' => 'laser'])
            ->assertStatus(422)->assertJsonValidationErrors(['downtime_reason_id' => 'Kolom DT hanya untuk Set Up, Bongkar & Downtime.', 'machine_type']);
        $this->actingAs($admin)->postJson(route('master.options.store'), ['group' => 'hapus', 'label' => 'X'])
            ->assertStatus(422)->assertJsonValidationErrors(['group']);

        $this->actingAs($admin)->putJson(route('master.options.update', $briefing), ['label' => 'Briefing pagi', 'sort' => 2])->assertOk();
        $this->assertSame(['Briefing pagi', 2], [$briefing->fresh()->label, $briefing->fresh()->sort]);
        $this->assertSame($briefing->id, DB::table('production_form_problems')->where('id', $problem)->value('form_option_id'), 'form lama tetap menunjuk pilihan yang sama');

        // pilihan sistem: label dikunci & tidak bisa dinonaktifkan, urutan tetap bisa diubah
        $this->actingAs($admin)->putJson(route('master.options.update', $jigIn), ['label' => 'JIG Masuk', 'sort' => 7])->assertOk();
        $this->assertSame(['JIG In', 7], [$jigIn->fresh()->label, $jigIn->fresh()->sort]);
        $this->actingAs($admin)->post(route('master.options.toggle', $jigIn))->assertSessionHas('error');
        $this->assertTrue($jigIn->fresh()->is_active);

        $this->actingAs($admin)->post(route('master.options.toggle', $briefing))->assertSessionHas('success');
        $this->assertFalse($briefing->fresh()->is_active);
        $this->assertNotContains('Briefing pagi', collect(app(KaruFormService::class)->formConfig()['options']['dt'])->pluck('label')->all());

        $this->actingAs($admin)->get(route('master.options.index', ['group' => 'dt']))->assertOk()
            ->assertSeeInOrder(['Briefing pagi', '1×', 'Nonaktif'])->assertSee('Tunggu Bahan');
        $this->assertSame(4, ActivityLog::where('subject_type', 'form_option')->count(), 'tambah, edit Briefing, urutan JIG In, nonaktifkan');
    }

    public function test_master_pages_rank_the_top_10_most_used_machines_customers_and_materials_per_period(): void
    {
        $admin = $this->user('master');
        $cutp = Machine::create(['code' => 'CUTP-591', 'type' => 'CUTP']);
        $cutc = Machine::create(['code' => 'CUTC-592', 'type' => 'CUTC']);
        $rinnai = Customer::create(['name' => 'RINNAI INDONESIA']);
        $yamaha = Customer::create(['name' => 'YAMAHA INDONESIA']);
        $thin = Material::create(['code' => 'MAT-TIPIS']);
        $thick = Material::create(['code' => 'MAT-TEBAL']);
        $report = fn (string $date, Customer $customer, Material $material, string $pro, int $ok, ?string $deletedAt = null) => DB::table('production_reports')->insert([
            'production_date' => $date, 'shift' => 1, 'machine_id' => $cutp->id, 'customer_id' => $customer->id, 'material_id' => $material->id,
            'order_no' => $pro, 'ok_qty' => $ok, 'deleted_at' => $deletedAt,
        ]);
        // data terbaru 30/11: Rinnai & material tipis; data lama September: Yamaha & material tebal lebih besar
        $report('2026-11-30', $rinnai, $thin, 'PRO-1', 100);
        $report('2026-11-29', $rinnai, $thin, 'PRO-2', 100);
        foreach (['PRO-3', 'PRO-4', 'PRO-5'] as $pro) {
            $report('2026-09-01', $yamaha, $thick, $pro, 500);
        }
        $report('2026-11-30', $yamaha, $thick, 'PRO-6', 9000, '2026-12-01 08:00:00'); // laporan dihapus tidak dihitung
        $summary = fn (string $date, Machine $machine, int $minutes) => DB::table('daily_machine_summaries')->insert([
            'production_date' => $date, 'shift' => 1, 'machine_id' => $machine->id, 'working_minutes' => $minutes, 'ok_qty' => 50,
        ]);
        $summary('2026-11-30', $cutp, 600);
        $summary('2026-11-29', $cutp, 600);
        $summary('2026-09-01', $cutc, 3000);

        $labels = fn (string $route, array $query = []) => array_column($this->actingAs($admin)->get(route($route, $query))->assertOk()->viewData('top')['rows'], 'label');

        $this->assertSame(['CUTC-592', 'CUTP-591'], $labels('master.machines.index'), 'urut jam kerja: 50 jam lalu 20 jam');
        $this->assertSame(['YAMAHA INDONESIA', 'RINNAI INDONESIA'], $labels('master.customers.index'), 'urut pcs baik: 1.500 lalu 200');
        $this->assertSame(['MAT-TEBAL', 'MAT-TIPIS'], $labels('master.materials.index'), 'urut jumlah PRO: 3 lalu 2');
        // 30 hari dihitung mundur dari data terakhir (30/11), bukan dari hari ini
        $this->assertSame(['CUTP-591'], $labels('master.machines.index', ['top' => '30']));
        $this->assertSame(['RINNAI INDONESIA'], $labels('master.customers.index', ['top' => '30']));
        $this->assertSame(['MAT-TIPIS'], $labels('master.materials.index', ['top' => '30']));

        $this->actingAs($admin)->get(route('master.machines.index'))
            ->assertSeeInOrder(['Mesin paling banyak dipakai', 'CUTC-592', '50 jam', '1 hari produksi', 'CUTP-591', '20 jam']);
    }
}
