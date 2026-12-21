<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_machine_performance_page_follows_the_grf_sheet_per_month_machine_and_area(): void
    {
        $user = User::create(['name' => 'Kadiv', 'username' => 'kadiv', 'password' => 'rahasia123', 'role' => 'produksi', 'is_active' => true]);
        $area1 = Area::create(['name' => 'Area 01']);
        $area2 = Area::create(['name' => 'Area 02']);
        $h501 = Machine::create(['code' => 'CUTP-501', 'type' => 'CUTP', 'area_id' => $area2->id]);
        $h503 = Machine::create(['code' => 'CUTP-503', 'type' => 'CUTP', 'area_id' => $area1->id]);
        $circle = Machine::create(['code' => 'CUTC-503', 'type' => 'CUTC', 'area_id' => $area1->id]);
        $row = fn (string $date, Machine $m, int $pc, int $kg, int $work, int $cut, int $setup, int $dt) => DB::table('daily_machine_summaries')->insert([
            'production_date' => $date, 'shift' => 1, 'machine_id' => $m->id, 'area_id' => $m->area_id,
            'total_cutting_qty' => $pc, 'total_kg' => $kg, 'working_minutes' => $work, 'cutting_minutes' => $cut,
            'setup_minutes' => $setup, 'downtime_minutes' => $dt, // downtime_minutes sudah termasuk set up
        ]);
        $row('2026-01-05', $h501, 1000, 500, 600, 480, 60, 120);
        $row('2026-01-06', $h503, 2000, 1000, 600, 540, 0, 60);
        $row('2026-02-02', $h501, 600, 240, 300, 270, 30, 30);
        $row('2025-03-10', $h501, 400, 200, 240, 216, 12, 24);
        $row('2026-01-05', $circle, 9999, 9999, 600, 600, 0, 0); // jenis mesin lain tidak ikut

        $data = $this->actingAs($user)->get('/dashboard/performance/haven?year=2026')
            ->assertOk()->assertSee('Performance Mesin · Haven')->assertSee(['PC/Jam per mesin Haven 2026', 'KG/Jam per mesin Haven 2026', 'PC/Jam (CT)', 'KG/Jam (JK)'])->viewData('data');

        $this->assertSame([2025, 2026], $data['years']);
        $this->assertSame(
            ['month' => 1, 'pc' => 3000, 'kg' => 1500.0, 'hours' => 20.0, 'ct_pct' => 85.0, 'su_pct' => 5.0, 'dt_pct' => 10.0, 'kg_per_pc' => 0.5, 'pc_per_hour' => 150.0,
                'cut_hours' => 17.0, 'kg_per_hour' => 75.0, 'pc_per_cut_hour' => 176.5, 'kg_per_cut_hour' => 88.2],
            $data['monthly'][2026]['months'][0],
            'CT = 1020 ÷ 1200 mnt, SU = 60 ÷ 1200, DT = (180 − 60) ÷ 1200; per jam net cutting time = ÷ 17 jam',
        );
        $this->assertSame(3600, $data['monthly'][2026]['total']['pc']);
        $this->assertSame([400, 90.0], [$data['monthly'][2025]['months'][2]['pc'], $data['monthly'][2025]['months'][2]['ct_pct']]);
        $this->assertSame(['CUTP-501', 'CUTP-503'], array_column($data['machines'][2026]['rows'], 'code'));
        $this->assertSame([1600, 2000], array_column($data['machines'][2026]['rows'], 'pc'));
        // produktivitas per mesin: per jam kerja (impact downtime) vs per jam net cutting time (speed potong)
        $this->assertSame(
            [['CUTP-501', 106.7, 128.0, 49.3, 59.2], ['CUTP-503', 200.0, 222.2, 100.0, 111.1]],
            array_map(fn ($r) => [$r['code'], $r['pc_per_hour'], $r['pc_per_cut_hour'], $r['kg_per_hour'], $r['kg_per_cut_hour']], $data['machines'][2026]['rows']),
            'CUTP-501: 1600 pcs & 740 kg dalam 15 jam kerja / 12,5 jam cutting; CUTP-503: 2000 pcs & 1000 kg dalam 10 / 9 jam',
        );
        $this->assertSame(
            [['Area 01', [], ['CUTP-503']], ['Area 02', ['CUTP-501'], ['CUTP-501']]],
            array_map(fn ($a) => [$a['name'], array_column($a['years'][2025]['rows'], 'code'), array_column($a['years'][2026]['rows'], 'code')], $data['areas']),
        );
        $this->assertSame([0.5, 150.0], [$data['trend'][12]['kg_per_pc'], $data['trend'][12]['pc_per_hour']], 'Jan 2026 = urutan ke-13 (Jan 2025 s.d. Des 2026)');

        // pilih bulan Februari: per mesin & per area hanya Februari, per bulan tetap setahun
        $feb = $this->actingAs($user)->get('/dashboard/performance/haven?year=2026&month=2')->assertOk()->viewData('data');
        $this->assertSame([['CUTP-501', 600]], array_map(fn ($r) => [$r['code'], $r['pc']], $feb['machines'][2026]['rows']));
        $this->assertSame(['Area 02'], array_column($feb['areas'], 'name'));
        $this->assertSame(3600, $feb['monthly'][2026]['total']['pc']);

        $this->actingAs($user)->get('/dashboard/performance')->assertRedirect(route('performance.show', 'haven'));
        $this->actingAs($user)->get('/dashboard/performance/horizon')->assertNotFound();
        $this->assertSame(2026, $this->actingAs($user)->get('/dashboard/performance/haven?year=1990')->viewData('data')['year'], 'tahun tak dikenal = tahun terbaru');
    }
}
