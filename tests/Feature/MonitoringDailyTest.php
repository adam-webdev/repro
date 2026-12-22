<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\FormOption;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonitoringDailyTest extends TestCase
{
    use RefreshDatabase;

    private User $karu;

    private function form(string $date, int $shift, array $items, bool $deleted = false): void
    {
        $formId = DB::table('production_forms')->insertGetId([
            'form_date' => $date, 'shift' => $shift, 'user_id' => $this->karu->id,
            'created_at' => now(), 'updated_at' => now(), 'deleted_at' => $deleted ? now() : null,
        ]);
        foreach ($items as $item) {
            $problems = $item['problems'] ?? [];
            unset($item['problems']);
            $itemId = DB::table('production_form_items')->insertGetId($item + ['production_form_id' => $formId]);
            foreach ($problems as $p) {
                DB::table('production_form_problems')->insert($p + ['production_form_item_id' => $itemId]);
            }
        }
    }

    public function test_machine_card_breaks_down_setup_and_downtime_per_pro_across_shifts(): void
    {
        $this->karu = User::create(['name' => 'Karu', 'username' => 'karu1', 'password' => 'rahasia123', 'role' => 'karu', 'is_active' => true]);
        $admin = User::create(['name' => 'Admin', 'username' => 'adm1', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
        $m503 = Machine::create(['code' => 'CUTC-503', 'type' => 'CUTC']);
        $dt = FormOption::create(['group' => 'dt', 'label' => 'Ganti Mata Pisau']);
        $setup = FormOption::create(['group' => 'setup', 'label' => 'Ganti Panjang']);
        $bongkar = FormOption::create(['group' => 'bongkar', 'label' => 'Bongkar Pasang Cekam']);
        $customer = DB::table('customers')->insertGetId(['name' => 'RINNAI INDONESIA', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('production_schedules')->insert(['schedule_date' => '2026-11-20', 'order_no' => '500000451041', 'customer_id' => $customer, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);

        // PRO 451041 lanjut ke shift 2 (digabung), PRO 451529 tanpa problem, satu baris tanpa No. PRO
        $this->form('2026-11-20', 1, [
            ['machine_id' => $m503->id, 'order_no' => '500000451041', 'working_minutes' => 240, 'ok_qty' => 500, 'problems' => [
                ['kind' => 'setup', 'form_option_id' => $setup->id, 'minutes' => 20],
                ['kind' => 'dt', 'form_option_id' => $dt->id, 'minutes' => 15],
            ]],
            ['machine_id' => $m503->id, 'order_no' => '500000451529', 'working_minutes' => 240, 'ok_qty' => 900],
        ]);
        $this->form('2026-11-20', 2, [
            ['machine_id' => $m503->id, 'order_no' => '500000451041', 'working_minutes' => 240, 'ok_qty' => 300, 'second_grade_qty' => 10, 'problems' => [
                ['kind' => 'bongkar', 'form_option_id' => $bongkar->id, 'minutes' => 10],
                ['kind' => 'dt', 'form_option_id' => $dt->id, 'minutes' => 5],
            ]],
            ['machine_id' => $m503->id, 'order_no' => null, 'working_minutes' => 60, 'ok_qty' => 50, 'problems' => [['kind' => 'dt', 'form_option_id' => null, 'other_text' => 'Tunggu forklift', 'minutes' => 40]]],
        ]);

        $card = $this->actingAs($admin)->getJson('/forms/monitoring/data?date=2026-11-20')->assertOk()->json('machines.0');
        $pros = $card['pros'];

        // urut dari menit Set Up + DT terbesar: 451041 (20 + 10 SU, 15 + 5 DT = 50) > tanpa PRO (40) > 451529 (0)
        $this->assertSame(['500000451041', null, '500000451529'], array_column($pros, 'order_no'));
        $this->assertSame(['RINNAI INDONESIA', [1, 2], 810, 480, 30, 2, 20, 2, 10], [$pros[0]['customer'], $pros[0]['shifts'], $pros[0]['pcs'],
            $pros[0]['working_minutes'], $pros[0]['setup_minutes'], $pros[0]['setup_freq'], $pros[0]['dt_minutes'], $pros[0]['dt_freq'], $pros[0]['loss_pct']]); // % = 50 ÷ 480 mnt
        $this->assertSame(['kind' => 'dt', 'name' => 'Ganti Mata Pisau', 'minutes' => 20, 'freq' => 2], $pros[0]['reasons'][0]);
        $this->assertSame([0, 40, 'Lainnya: Tunggu forklift'], [$pros[1]['setup_minutes'], $pros[1]['dt_minutes'], $pros[1]['reasons'][0]['name']]);
        $this->assertSame([0, 0, null], [$pros[2]['setup_minutes'], $pros[2]['dt_minutes'], $pros[2]['customer']]);
        // jumlah per PRO = angka kartu mesin
        $this->assertSame([$card['setup_minutes'], $card['downtime_minutes'], $card['pcs']],
            [array_sum(array_column($pros, 'setup_minutes')), array_sum(array_column($pros, 'dt_minutes')), array_sum(array_column($pros, 'pcs'))]);

        // karu pengisi per shift tampil untuk supervisor; karu sendiri tidak menerima nama karu
        $this->assertSame([['shift' => 1, 'name' => 'Karu'], ['shift' => 2, 'name' => 'Karu']], $pros[0]['karus']);
        $forKaru = $this->actingAs($this->karu)->getJson('/forms/monitoring/data?date=2026-11-20')->assertOk()->json('machines.0.pros.0');
        $this->assertArrayNotHasKey('karus', $forKaru);
        $this->assertSame([1, 2], $forKaru['shifts']);

        // filter shift ikut: shift 1 saja → hanya isian shift 1
        $shift1 = $this->actingAs($admin)->getJson('/forms/monitoring/data?date=2026-11-20&shift=1')->json('machines.0.pros');
        $this->assertSame([['500000451041', 20, 15], ['500000451529', 0, 0]], array_map(fn ($r) => [$r['order_no'], $r['setup_minutes'], $r['dt_minutes']], $shift1));
    }

    public function test_same_pro_running_twice_in_a_day_counts_only_the_first_planning_qty(): void
    {
        $this->karu = User::create(['name' => 'Karu', 'username' => 'karu1', 'password' => 'rahasia123', 'role' => 'karu', 'is_active' => true]);
        $admin = User::create(['name' => 'Admin', 'username' => 'adm1', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
        $machine = Machine::create(['code' => 'CUTP-508', 'type' => 'CUTP']);
        $other = Machine::create(['code' => 'CUTP-509', 'type' => 'CUTP']);

        // PRO 451041 jalan di shift 1 lalu lanjut shift 2 (karu shift 2 mengisi ulang planning-nya), PRO 451529 sekali;
        // PRO 451041 juga jalan di mesin lain: planning mesin itu tetap dihitung sendiri
        $this->form('2026-11-20', 2, [
            ['machine_id' => $machine->id, 'order_no' => '500000451041', 'planned_qty' => 900, 'working_minutes' => 480, 'ok_qty' => 400],
        ]);
        $this->form('2026-11-20', 1, [
            ['machine_id' => $machine->id, 'order_no' => '500000451041', 'planned_qty' => 1000, 'planned_start' => '07:00', 'working_minutes' => 480, 'ok_qty' => 500],
            ['machine_id' => $machine->id, 'order_no' => '500000451529', 'planned_qty' => 300, 'working_minutes' => 60, 'ok_qty' => 100],
            ['machine_id' => $other->id, 'order_no' => '500000451041', 'planned_qty' => 1000, 'working_minutes' => 480, 'ok_qty' => 700],
        ]);

        $d = $this->actingAs($admin)->getJson('/forms/monitoring/data?date=2026-11-20')->assertOk()->json();
        // CUTP-508: 1000 (yang pertama, shift 1) + 300, bukan 1000 + 900 + 300; CUTP-509 punya planning sendiri 1000
        $this->assertSame([['CUTP-508', 1300], ['CUTP-509', 1000]], array_map(fn ($m) => [$m['code'], $m['planned_qty']], $d['machines']));
        $this->assertEquals([76.9, 70.0], [$d['machines'][0]['productivity'], $d['machines'][1]['productivity']]); // 1000 ÷ 1300, 700 ÷ 1000
        $this->assertSame([2300, 2300], [$d['kpi']['planned_qty'], $d['month']['days'][19]['target']]);
        // filter shift 2 saja: planning shift itu yang dipakai
        $this->assertSame(900, $this->actingAs($admin)->getJson('/forms/monitoring/data?date=2026-11-20&shift=2')->json('kpi.planned_qty'));
    }

    public function test_ppic_schedule_planning_shows_before_karu_input_and_gives_way_to_karu_planning(): void
    {
        $this->karu = User::create(['name' => 'Karu', 'username' => 'karu1', 'password' => 'rahasia123', 'role' => 'karu', 'is_active' => true]);
        $admin = User::create(['name' => 'Admin', 'username' => 'adm1', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
        $running = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP']);
        $notStarted = Machine::create(['code' => 'CUTP-502', 'type' => 'CUTP']);
        $schedule = fn (Machine $m, string $pro, ?int $daily, int $total, ?string $start = null) => DB::table('production_schedules')->insert([
            'schedule_date' => '2026-12-22', 'machine_id' => $m->id, 'order_no' => $pro, 'daily_planned_qty' => $daily, 'planned_qty' => $total,
            'start_at' => $start, 'source' => 'import', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $schedule($running, '500000454683', 5000, 20000);   // karu sudah input PRO ini (ditulis tanpa awalan 500000): planning karu yang dipakai
        $schedule($running, '500000454700', null, 1200);    // belum diinput karu: dari jadwal (planning pcs, tanpa qty hari)
        $schedule($notStarted, '500000454805', 8000, 34824, '2026-12-22 07:30:00'); // mesin belum mulai sama sekali
        $schedule($notStarted, '500000454999', 3000, 3000); // PRO di-Cancel supervisor: tidak dihitung
        DB::table('schedule_pro_statuses')->insert(['order_no' => '500000454999', 'status' => 'cancel', 'created_at' => now(), 'updated_at' => now()]);
        $this->form('2026-12-22', 1, [
            ['machine_id' => $running->id, 'order_no' => '454683', 'planned_qty' => 4000, 'working_minutes' => 240, 'ok_qty' => 1500],
        ]);

        $d = $this->actingAs($admin)->getJson('/forms/monitoring/data?date=2026-12-22')->assertOk()->json();

        $this->assertSame([['CUTP-501', 5200, 1500, null], ['CUTP-502', 8000, 0, '07:30']],
            array_map(fn ($m) => [$m['code'], $m['planned_qty'], $m['pcs'], $m['planned_start']], $d['machines']));
        $this->assertSame([13200, 13200], [$d['kpi']['planned_qty'], $d['month']['days'][21]['target']]);
        // jadwal tidak dibagi per shift: filter shift hanya memakai planning Form Rekapan
        $shift1 = $this->actingAs($admin)->getJson('/forms/monitoring/data?date=2026-12-22&shift=1')->json();
        $this->assertSame([['CUTP-501', 4000]], array_map(fn ($m) => [$m['code'], $m['planned_qty']], $shift1['machines']));
    }

    public function test_monitoring_daily_numbers_come_from_karu_production_forms(): void
    {
        $this->karu = User::create(['name' => 'Karu', 'username' => 'karu1', 'password' => 'rahasia123', 'role' => 'karu', 'is_active' => true]);
        $admin = User::create(['name' => 'Admin', 'username' => 'adm1', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
        $m508 = Machine::create(['code' => 'CUTP-508', 'type' => 'CUTP', 'target_efficiency' => 90]);
        $area2 = Area::create(['name' => 'Area 02']);
        $m505 = Machine::create(['code' => 'CUTP-505', 'type' => 'CUTP', 'area_id' => $area2->id]);
        $m509 = Machine::create(['code' => 'CUTP-509', 'type' => 'CUTP']);
        $laser = Machine::create(['code' => 'CUTL-502', 'type' => 'CUTL']);
        $briefing = FormOption::create(['group' => 'dt', 'label' => 'Briefing']);
        $setup = FormOption::create(['group' => 'setup', 'label' => 'Setting Awal']);
        $bongkar = FormOption::create(['group' => 'bongkar', 'label' => 'Bongkar Pasang Cekam']);

        $this->form('2026-11-20', 1, [
            ['machine_id' => $m508->id, 'planned_start' => '07:00', 'planned_qty' => 1000, 'working_minutes' => 480, 'cutting_minutes' => 400, 'std_output' => 100, 'act_output' => 90,
                'ok_qty' => 700, 'second_grade_qty' => 50, 'reject_reason' => 'Penyok ujung', 'nc_qty' => 50, 'problems' => [
                    ['kind' => 'dt', 'form_option_id' => $briefing->id, 'minutes' => 30],
                    ['kind' => 'dt', 'form_option_id' => $briefing->id, 'minutes' => 10],
                    ['kind' => 'dt', 'form_option_id' => null, 'other_text' => 'Tunggu forklift', 'minutes' => 15],
                    ['kind' => 'setup', 'form_option_id' => $setup->id, 'minutes' => 20],
                ]],
            ['machine_id' => $laser->id, 'planned_start' => '07:00', 'planned_qty' => 999, 'working_minutes' => 480, 'cutting_minutes' => 480, 'ok_qty' => 999],
            // planning sudah diisi di Form Rekapan, hasil produksi belum ada
            ['machine_id' => $m509->id, 'planned_start' => '08:00', 'planned_qty' => 300, 'working_minutes' => 0, 'cutting_minutes' => 0, 'ok_qty' => 0],
        ]);
        // planning per PRO di Form Rekapan: dua PRO di mesin yang sama dijumlah, start = paling awal
        $this->form('2026-11-20', 2, [
            ['machine_id' => $m505->id, 'planned_start' => '13:00', 'planned_qty' => 200, 'working_minutes' => 480, 'cutting_minutes' => 450, 'ok_qty' => 300, 'nc_qty' => 30,
                'problems' => [['kind' => 'bongkar', 'form_option_id' => $bongkar->id, 'minutes' => 30]]],
            ['machine_id' => $m505->id, 'planned_start' => '07:30', 'planned_qty' => 400, 'working_minutes' => 0, 'cutting_minutes' => 0, 'ok_qty' => 0],
        ]);
        $this->form('2026-11-19', 1, [
            ['machine_id' => $m508->id, 'working_minutes' => 480, 'cutting_minutes' => 480, 'std_output' => 100, 'ok_qty' => 400],
        ]);
        $this->form('2026-11-20', 3, [['machine_id' => $m508->id, 'working_minutes' => 480, 'ok_qty' => 5000]], deleted: true);

        $d = $this->actingAs($admin)->getJson('/forms/monitoring/data?group=CUTP&date=2026-11-20')->assertOk()->json();

        // KPI: total pc = OK + Reject + NC; cutting time = jam kerja − (DT + Set Up + Bongkar), bukan isian cutting time karu:
        // CUTP-508 480 − 75 = 405, CUTP-505 480 − 30 = 450 → 855 ÷ 960 jam kerja; PC/jam = 1130 ÷ 16 jam; NG = Reject
        // Act ÷ Std: std pcs = std output × cutting time = 100 × 405/60 = 675 → 800 ÷ 675
        $this->assertEquals(['total_pc' => 1130, 'planned_qty' => 1900, 'cutting_pct' => 89.1, 'work_minutes' => 960, 'efficiency' => 118.5, 'productivity' => 59.5,
            'pcs_per_hour' => 70.6, 'ng' => 50, 'ng_rate' => 4.42], $d['kpi']);
        $this->assertEquals(['total_pc' => 182.5, 'cutting_pct' => -10.9, 'pcs_per_hour' => 41.2], $d['kpi_change']);

        // Planning dari Form Evaluasi tidak lagi dipakai
        $evalId = DB::table('evaluation_forms')->insertGetId(['form_date' => '2026-11-20', 'shift' => 1, 'user_id' => $this->karu->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('evaluation_checks')->insert(['evaluation_form_id' => $evalId, 'seq' => 1, 'machine_id' => $m508->id, 'planned_start' => '06:00', 'planned_qty' => 5000]);
        $this->assertSame($d['kpi'], $this->actingAs($admin)->getJson('/forms/monitoring/data?group=CUTP&date=2026-11-20')->json('kpi'));

        // Bulanan: 30 hari November, target = std output × waktu kerja
        $this->assertCount(30, $d['month']['days']);
        $this->assertSame(1530, $d['month']['total_pcs']);
        $this->assertSame(['date' => '2026-11-20', 'day' => 20, 'pcs' => 1130, 'target' => 1900, 'setup' => 50, 'downtime' => 55], $d['month']['days'][19]);
        $this->assertSame(800, $d['month']['days'][18]['target']); // tanpa planning: std output × waktu kerja

        // Per mesin
        $this->assertSame(['CUTP-505', 'CUTP-508', 'CUTP-509'], array_column($d['machines'], 'code'));
        $this->assertSame([600, '07:30'], [$d['machines'][0]['planned_qty'], $d['machines'][0]['planned_start']]);
        $this->assertSame([0, 300, 0], [$d['machines'][2]['pcs'], $d['machines'][2]['planned_qty'], $d['machines'][2]['cutting_pct']]);
        $m = $d['machines'][1];
        $this->assertEquals([1000, '07:00', 80], [$m['planned_qty'], $m['planned_start'], $m['productivity']]);
        $this->assertEquals([84.4, 15.6, 118.5, 90, 6.25], [$m['cutting_pct'], $m['loss_pct'], $m['efficiency'], $m['target_efficiency'], $m['ng_rate']]);
        $this->assertSame(['minutes' => 405, 'pct' => 84], $m['table']['cutting']);
        // Actual / Standart = act 90 ÷ std 100 × 100 (tidak dikali cutting time); tanpa act / std output = null
        $this->assertEquals([90.0, 90.0, 100.0], [$m['actual_standard'], $m['act_output'], $m['std_output']]);
        $this->assertNull($d['machines'][0]['actual_standard']);
        $this->assertSame(['name' => 'Briefing', 'minutes' => 40, 'freq' => 2, 'pct' => 8], $m['table']['downtime'][0]);
        $this->assertSame('Lainnya: Tunggu forklift', $m['table']['downtime'][1]['name']);
        $this->assertSame(['minutes' => 75, 'pct' => 16], $m['table']['total']);
        $this->assertNull($d['machines'][0]['efficiency']); // tanpa std output
        $this->assertEquals(85, $d['machines'][0]['target_efficiency']); // bawaan config
        // Bongkar masuk kelompok Set Up
        $this->assertSame([['name' => 'Bongkar Pasang Cekam', 'minutes' => 30, 'freq' => 1, 'pct' => 6]], $d['machines'][0]['table']['setup']);
        $this->assertSame([], $d['machines'][0]['table']['downtime']);

        // NG tertinggi dari Reject: CUTP-505 hanya punya NC; klik batang → PRO yang NG + keterangan NG
        $this->assertSame(['CUTP-508'], array_column($d['ng_top'], 'code'));
        $this->assertSame([[null, 50, 800, 6.25, ['Penyok ujung'], [['shift' => 1, 'name' => 'Karu']]]],
            array_map(fn ($p) => [$p['order_no'], $p['ng'], $p['pcs'], $p['rate'], $p['reasons'], $p['karus']], $d['ng_top'][0]['pros']));
        $ngForKaru = $this->actingAs($this->karu)->getJson('/forms/monitoring/data?group=CUTP&date=2026-11-20')->json('ng_top.0.pros.0');
        $this->assertArrayNotHasKey('karus', $ngForKaru);
        $this->assertSame(['Penyok ujung'], $ngForKaru['reasons']);

        // Grup mesin bisa lebih dari satu (judul pakai nama proses); filter area dari area mesin
        $both = $this->actingAs($admin)->getJson('/forms/monitoring/data?groups[]=CUTP&groups[]=CUTL&date=2026-11-20')->assertOk()->json();
        $this->assertSame(['CUTL-502', 'CUTP-505', 'CUTP-508', 'CUTP-509'], array_column($both['machines'], 'code'));
        $this->assertSame('Haven & Laser', $both['group_label']);
        $this->assertSame('Haven', $d['group_label']);
        $inArea = $this->actingAs($admin)->getJson("/forms/monitoring/data?groups[]=CUTP&groups[]=CUTL&area_id={$area2->id}&date=2026-11-20")->json();
        $this->assertSame([['CUTP-505'], 'Area 02'], [array_column($inArea['machines'], 'code'), $inArea['area_label']]);

        // Tanggal tanpa form: tetap 0, tidak error
        $empty = $this->actingAs($admin)->getJson('/forms/monitoring/data?group=CUTP&date=2026-10-05')->assertOk()->json();
        $this->assertSame(0, $empty['kpi']['total_pc']);
        $this->assertSame([], $empty['machines']);
    }
}
