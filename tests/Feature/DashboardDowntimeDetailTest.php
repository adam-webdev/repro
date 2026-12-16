<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardDowntimeDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_clicking_set_up_or_downtime_shows_reasons_machines_and_notes(): void
    {
        $user = User::create(['name' => 'Admin', 'username' => 'adm1', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
        $m1 = Machine::create(['code' => 'CUTP-508', 'type' => 'CUTP']);
        $m2 = Machine::create(['code' => 'CUTP-505', 'type' => 'CUTP']);
        $cat = fn (string $key, string $name) => DB::table('downtime_categories')->insertGetId(['key' => $key, 'name' => $name]);
        $setup = $cat('setup', 'Set Up');
        $downtime = $cat('downtime', 'Downtime');
        $reason = fn (int $catId, string $key, string $name) => DB::table('downtime_reasons')->insertGetId(['downtime_category_id' => $catId, 'key' => $key, 'name' => $name]);
        $awal = $reason($setup, 'seting awal', 'Seting Awal');
        $panjang = $reason($setup, 'ganti panjang', 'Ganti Panjang');
        $bahan = $reason($downtime, 'tunggu bahan', 'Tunggu Bahan');

        $summary = fn (string $date, int $machine, int $reasonId, int $catId, int $minutes) => DB::table('daily_downtime_summaries')->insert([
            'production_date' => $date, 'shift' => 1, 'machine_id' => $machine, 'downtime_reason_id' => $reasonId,
            'downtime_category_id' => $catId, 'minutes' => $minutes, 'occurrences' => 1,
        ]);
        $summary('2026-11-05', $m1->id, $awal, $setup, 90);
        $summary('2026-11-05', $m2->id, $panjang, $setup, 30);
        $summary('2026-11-06', $m1->id, $awal, $setup, 60);
        $summary('2026-11-05', $m1->id, $bahan, $downtime, 120);
        DB::table('daily_machine_summaries')->insert(['production_date' => '2026-11-06', 'shift' => 1, 'machine_id' => $m1->id]);

        $reportId = DB::table('production_reports')->insertGetId([
            'production_date' => '2026-11-05', 'shift' => 1, 'machine_id' => $m1->id, 'order_no' => '408894', 'downtime_note' => 'Ganti PRO, setting ulang cekam',
        ]);
        DB::table('production_downtimes')->insert(['production_report_id' => $reportId, 'downtime_reason_id' => $awal, 'minutes' => 90]);

        // klik batang Set Up tanggal 5 Nov
        $d = $this->actingAs($user)->getJson('/dashboard/downtime-detail?from=2026-11-01&to=2026-11-06&period=day&category=setup&bucket=2026-11-05')
            ->assertOk()->json();
        $this->assertSame(['Set Up', '2026-11-05', '2026-11-05', 2], [$d['category'], $d['from'], $d['to'], $d['total_hours']]);
        $this->assertSame([['Seting Awal', 1.5, 75], ['Ganti Panjang', 0.5, 25]], array_map(fn ($r) => [$r['name'], $r['hours'], $r['share']], $d['reasons']));
        $this->assertSame('CUTP-508', $d['machines'][0]['code']);
        $this->assertSame(['machine' => 'CUTP-508', 'order_no' => '408894', 'note' => 'Ganti PRO, setting ulang cekam', 'minutes' => 90],
            array_intersect_key($d['notes'][0], array_flip(['machine', 'order_no', 'note', 'minutes'])));

        // klik donat Downtime: seluruh periode filter, hanya penyebab kelompok Downtime
        $d = $this->actingAs($user)->getJson('/dashboard/downtime-detail?from=2026-11-01&to=2026-11-06&category=downtime')->assertOk()->json();
        $this->assertSame(['Tunggu Bahan'], array_column($d['reasons'], 'name'));
        $this->assertSame([], $d['notes']); // catatan baris itu hanya punya menit Set Up

        $this->actingAs($user)->getJson('/dashboard/downtime-detail?category=menunggu')->assertStatus(422);

        // klik batang pareto "Seting Awal": hanya kolom itu, semua mesinnya
        $d = $this->actingAs($user)->getJson('/dashboard/downtime-detail?from=2026-11-01&to=2026-11-06&category=setup&reason=Seting%20Awal')->assertOk()->json();
        $this->assertSame(['Seting Awal'], array_column($d['reasons'], 'name'));
        $this->assertSame([['CUTP-508', 2.5, 100]], array_map(fn ($m) => [$m['code'], $m['hours'], $m['share']], $d['machines']));

        // klik batang cutting time mesin CUTP-505: penyebab Set Up mesin itu saja
        $d = $this->actingAs($user)->getJson("/dashboard/downtime-detail?from=2026-11-01&to=2026-11-06&category=setup&machine_id={$m2->id}")->assertOk()->json();
        $this->assertSame(['Ganti Panjang'], array_column($d['reasons'], 'name'));
    }

    public function test_dashboard_is_split_into_production_quality_and_downtime_pages(): void
    {
        $user = User::create(['name' => 'Karu', 'username' => 'karu1', 'password' => 'rahasia123', 'role' => 'karu', 'is_active' => true]);

        $pages = [
            'production' => ['/', 'Dashboard · Production'],
            'quality' => ['/dashboard/quality', 'Dashboard · Quality'],
            'downtime' => ['/dashboard/downtime', 'Dashboard · Downtime'],
        ];
        $cards = [];
        foreach ($pages as $page => [$url, $title]) {
            $html = $this->actingAs($user)->get($url)->assertOk()->assertSee($title)->getContent();
            preg_match_all('/id="(ch-[a-z-]+)"/', $html, $charts);
            preg_match_all('/class="card-title[^"]*">([^<]+)/', $html, $titles);
            $cards[$page] = array_merge($charts[1], array_map('trim', $titles[1]));
        }

        $this->assertSame(['ch-production', 'ch-shift', 'ch-area', 'ch-customers'], array_values(array_filter($cards['production'], fn ($c) => str_starts_with($c, 'ch-'))));
        $this->assertContains('Produktivitas per mesin', $cards['production']);
        $this->assertSame(['ch-yield', 'ch-defect-pareto', 'ch-nc'], array_values(array_filter($cards['quality'], fn ($c) => str_starts_with($c, 'ch-'))));
        $this->assertContains('Tren kualitas', $cards['quality']);
        $this->assertContains('Kualitas per mesin', $cards['quality']);
        $this->assertContains('ch-downtime-freq', $cards['downtime']);
        $this->assertContains('ch-cutting-machine', $cards['downtime']);
        $this->assertContains('Evaluasi Set Up &amp; Downtime', $cards['downtime']);
        // tidak ada kartu yang tampil di dua halaman
        $this->assertSame([], array_values(array_intersect($cards['production'], $cards['quality'])));
        $this->assertSame([], array_values(array_intersect($cards['production'], $cards['downtime'])));
        $this->assertSame([], array_values(array_intersect($cards['quality'], $cards['downtime'])));
        // menu Dashboard punya 3 child
        $this->actingAs($user)->get('/')->assertSeeInOrder(['Dashboard', route('dashboard'), 'Production', route('dashboard.quality'), 'Quality', route('dashboard.downtime'), 'Downtime']);
    }

    public function test_downtime_evaluation_lists_every_reason_with_hours_frequency_average_share_and_top_machines(): void
    {
        $user = User::create(['name' => 'Admin', 'username' => 'adm1', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
        $m1 = Machine::create(['code' => 'CUTP-508', 'type' => 'CUTP']);
        $m2 = Machine::create(['code' => 'CUTP-505', 'type' => 'CUTP']);
        $setup = DB::table('downtime_categories')->insertGetId(['key' => 'setup', 'name' => 'Set Up']);
        $downtime = DB::table('downtime_categories')->insertGetId(['key' => 'downtime', 'name' => 'Downtime']);
        $reason = fn (int $catId, string $name) => DB::table('downtime_reasons')->insertGetId(['downtime_category_id' => $catId, 'key' => strtolower($name), 'name' => $name]);
        $awal = $reason($setup, 'Seting Awal');
        $bahan = $reason($downtime, 'Tunggu Bahan');
        $macet = $reason($downtime, 'Cutting Macet');
        $row = fn (string $date, int $machine, int $reasonId, int $catId, int $minutes, int $n) => DB::table('daily_downtime_summaries')->insert([
            'production_date' => $date, 'shift' => 1, 'machine_id' => $machine, 'downtime_reason_id' => $reasonId,
            'downtime_category_id' => $catId, 'minutes' => $minutes, 'occurrences' => $n,
        ]);
        $row('2026-11-05', $m1->id, $bahan, $downtime, 120, 1);  // jarang tapi lama
        $row('2026-11-06', $m2->id, $bahan, $downtime, 60, 1);
        $row('2026-11-05', $m1->id, $macet, $downtime, 60, 6);   // sering tapi singkat
        $row('2026-11-05', $m2->id, $awal, $setup, 30, 2);
        $row('2026-11-06', $m2->id, $awal, $setup, 0, 0);         // menit kosong tidak dihitung

        $d = $this->actingAs($user)->getJson('/dashboard/data?from=2026-11-01&to=2026-11-06')->assertOk()->json('downtime_evaluation');

        $this->assertSame(['Tunggu Bahan', 'Cutting Macet', 'Seting Awal'], array_column($d, 'name'), 'urut jam terbesar');
        $this->assertSame([
            'name' => 'Tunggu Bahan', 'category' => 'Downtime', 'category_key' => 'downtime', 'hours' => 3, 'occurrences' => 2,
            'avg_minutes' => 90, 'share' => 75, 'machines' => [['code' => 'CUTP-508', 'hours' => 2, 'occurrences' => 1], ['code' => 'CUTP-505', 'hours' => 1, 'occurrences' => 1]],
        ], $d[0]);
        $this->assertSame([6, 10, 25], [$d[1]['occurrences'], $d[1]['avg_minutes'], $d[1]['share']]);
        $this->assertSame([2, 15, 100, 'setup'], [$d[2]['occurrences'], $d[2]['avg_minutes'], $d[2]['share'], $d[2]['category_key']], 'share dihitung per kelompok');
    }

    public function test_dashboard_shows_cutting_time_composition_one_bar_per_area_and_reject_machines(): void
    {
        $user = User::create(['name' => 'Admin', 'username' => 'adm1', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
        $area = Area::create(['name' => 'Area 03']);
        $eksisting = Machine::create(['code' => 'CUTC-504', 'type' => 'CUTC', 'area_id' => $area->id, 'building' => 'Gd Eksisting']);
        $ekspansi = Machine::create(['code' => 'EXSW-501', 'type' => 'EXSW', 'area_id' => $area->id, 'building' => 'Gd Ekspansi']);
        $setup = DB::table('downtime_categories')->insertGetId(['key' => 'setup', 'name' => 'Set Up']);
        $awal = DB::table('downtime_reasons')->insertGetId(['downtime_category_id' => $setup, 'key' => 'seting awal', 'name' => 'Seting Awal']);

        foreach ([[$eksisting, 'Gd Eksisting', 100], [$ekspansi, 'Gd Ekspansi', 200]] as [$machine, $building, $ok]) {
            DB::table('daily_machine_summaries')->insert([
                'production_date' => '2026-11-05', 'shift' => 1, 'machine_id' => $machine->id, 'area_id' => $area->id, 'building' => $building,
                'ok_qty' => $ok, 'working_minutes' => 600, 'downtime_minutes' => 60, 'cutting_minutes' => 540,
            ]);
        }
        DB::table('daily_downtime_summaries')->insert([
            'production_date' => '2026-11-05', 'shift' => 1, 'machine_id' => $eksisting->id, 'downtime_reason_id' => $awal,
            'downtime_category_id' => $setup, 'minutes' => 120, 'occurrences' => 1,
        ]);
        $coaxial = DB::table('defect_types')->insertGetId(['key' => 'coaxial over', 'name' => 'Coaxial Over']);
        DB::table('daily_defect_summaries')->insert(['production_date' => '2026-11-05', 'shift' => 1, 'machine_id' => $ekspansi->id, 'defect_type_id' => $coaxial, 'qty' => 7]);

        $d = $this->actingAs($user)->getJson('/dashboard/data?from=2026-11-05&to=2026-11-05&period=day')->assertOk()->json();

        $this->assertSame(['setup' => 2, 'cutting' => 18], array_column($d['downtime_category'], 'hours', 'key'));
        $this->assertSame([18], $d['downtime_trend']['cutting']);
        $this->assertSame(['Area 03'], array_column($d['areas'], 'area'), 'Area 03 tidak dipecah per gudang');
        $this->assertSame(['CUTC-504', 'EXSW-501'], array_column($d['areas'][0]['machines'], 'code'));
        $this->assertSame([['code' => 'EXSW-501', 'qty' => 7]], $d['defect_pareto'][0]['machines']);

        $t = $this->actingAs($user)->getJson("/dashboard/trend?from=2026-11-05&to=2026-11-05&period=day&machine_id={$ekspansi->id}")->assertOk()->json();
        $this->assertSame(200, $t['trend'][0]['ok']);
    }

    public function test_dashboard_compares_only_the_ticked_machines(): void
    {
        $user = User::create(['name' => 'Admin', 'username' => 'adm1', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
        $machines = collect(['CUTP-501' => 100, 'CUTP-502' => 200, 'CUTP-503' => 400])->map(function (int $ok, string $code) {
            $m = Machine::create(['code' => $code, 'type' => 'CUTP']);
            DB::table('daily_machine_summaries')->insert([
                'production_date' => '2026-11-05', 'shift' => 1, 'machine_id' => $m->id, 'ok_qty' => $ok, 'working_minutes' => 600, 'cutting_minutes' => 540,
            ]);

            return $m;
        });
        $ticked = $machines['CUTP-501']->id.','.$machines['CUTP-503']->id;

        $d = $this->actingAs($user)->getJson("/dashboard/data?from=2026-11-05&to=2026-11-05&period=day&machine_ids={$ticked}")->assertOk()->json();
        $this->assertSame(['CUTP-501', 'CUTP-503'], array_column($d['machines'], 'code'));
        $this->assertSame(500, $d['kpi']['ok']);

        // klik batang satu mesin (machine_id) menggantikan pilihan ceklis
        $t = $this->actingAs($user)->getJson("/dashboard/trend?from=2026-11-05&to=2026-11-05&period=day&machine_ids={$ticked}&machine_id={$machines['CUTP-502']->id}")->json();
        $this->assertSame(200, $t['trend'][0]['ok']);
    }
}
