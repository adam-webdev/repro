<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EvaluationFormController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\MasterCustomerController;
use App\Http\Controllers\MasterMachineController;
use App\Http\Controllers\MasterMaterialController;
use App\Http\Controllers\MasterOperatorController;
use App\Http\Controllers\MasterOptionController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PackingFormController;
use App\Http\Controllers\PackingVerificationController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\ProductionFormController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RepairReportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScheduleController;
use Illuminate\Support\Facades\Route;

// Form Packing / Repair: {kind} = packing | repair
Route::pattern('kind', 'packing|repair');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware(['auth', 'role'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Semua role
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/qir', [DashboardController::class, 'qir'])->name('dashboard.qir');
    Route::redirect('/dashboard/quality', '/');
    Route::get('/dashboard/downtime', [DashboardController::class, 'downtime'])->name('dashboard.downtime');
    Route::get('/dashboard/performance', [PerformanceController::class, 'index'])->name('performance.index');
    Route::get('/dashboard/performance/{process}', [PerformanceController::class, 'show'])->name('performance.show');
    Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');
    Route::get('/dashboard/downtime-detail', [DashboardController::class, 'downtimeDetail'])->name('dashboard.downtime-detail');
    Route::get('/dashboard/downtime-type', [DashboardController::class, 'downtimeType'])->name('dashboard.downtime-type');
    Route::get('/dashboard/downtime-top', [DashboardController::class, 'downtimeTop'])->name('dashboard.downtime-top');
    Route::get('/dashboard/trend', [DashboardController::class, 'trend'])->name('dashboard.trend');
    Route::get('/dashboard/kpi', [DashboardController::class, 'kpi'])->middleware('role:produksi')->name('dashboard.kpi');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::get('/employees/{employee}/card', [EmployeeController::class, 'card'])->name('employees.card')->withTrashed();

    // Supervisor: import, export, tabel data
    Route::middleware('role:produksi')->group(function () {
        Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
        Route::get('/imports/template', [ImportController::class, 'template'])->name('imports.template');
        Route::post('/imports/delete-group', [ImportController::class, 'destroyGroup'])->name('imports.destroy-group');
        Route::post('/imports', [ImportController::class, 'store'])->name('imports.store');
        Route::get('/imports/{import}', [ImportController::class, 'show'])->name('imports.show');
        Route::post('/imports/{import}/commit', [ImportController::class, 'commit'])->name('imports.commit');
        Route::post('/imports/{import}/cancel', [ImportController::class, 'cancel'])->name('imports.cancel');
        Route::post('/imports/{import}/rollback', [ImportController::class, 'rollback'])->name('imports.rollback');

        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('/orders/{orderNo}', [OrderController::class, 'show'])->name('orders.show');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    });

    // Schedule produksi: dipantau Supervisor & Karu (karu juga mencari PRO di form); import / tambah / edit / hapus hanya Supervisor & Admin Master
    Route::middleware('role:karu,produksi')->group(function () {
        Route::get('/schedules', [ScheduleController::class, 'index'])->name('schedules.index');
        Route::get('/schedules/search', [ScheduleController::class, 'search'])->name('schedules.search');
    });
    Route::middleware('role:produksi')->group(function () {
        Route::get('/schedules/export', [ScheduleController::class, 'export'])->name('schedules.export');
        Route::post('/schedules/import', [ScheduleController::class, 'import'])->name('schedules.import');
        Route::get('/schedules/imports', [ScheduleController::class, 'imports'])->name('schedules.imports');
        Route::get('/schedules/imports/{scheduleImport}/file', [ScheduleController::class, 'importFile'])->name('schedules.imports.file');
        Route::post('/schedules', [ScheduleController::class, 'store'])->name('schedules.store');
        Route::post('/schedules/status', [ScheduleController::class, 'status'])->name('schedules.status');
        Route::put('/schedules/{schedule}', [ScheduleController::class, 'update'])->name('schedules.update');
        Route::delete('/schedules/{schedule}', [ScheduleController::class, 'destroy'])->name('schedules.destroy');
    });

    // Monitoring Karu (pindahan dari dashboard): Supervisor & Admin Master; Karu ikut melihat (tanpa export)
    Route::middleware('role:karu,produksi')->group(function () {
        Route::get('/forms/monitoring', [DashboardController::class, 'karu'])->name('forms.monitoring');
        Route::get('/forms/monitoring/data', [DashboardController::class, 'karuData'])->name('forms.monitoring.data');
    });

    // Export form karu: hanya Supervisor & Admin Master (Karu tidak bisa export)
    Route::middleware('role:produksi')->group(function () {
        Route::get('/forms/produksi/export', [ProductionFormController::class, 'export'])->name('forms.production.export');
        Route::get('/forms/evaluasi/hari/{date}/{area}/export', [EvaluationFormController::class, 'areaExport'])->name('forms.evaluation.area-export');
        Route::get('/forms/evaluasi/{form}/export', [EvaluationFormController::class, 'export'])->name('forms.evaluation.export')->withTrashed();
        Route::get('/forms/evaluasi/hari/{date}/{area}/export-cs', [EvaluationFormController::class, 'areaCsExport'])->name('forms.evaluation.area-cs-export');
        Route::get('/forms/evaluasi/{form}/export-cs', [EvaluationFormController::class, 'csExport'])->name('forms.evaluation.cs-export')->withTrashed();
        Route::get('/forms/packing/{kind}/hari/{date}/export/{area?}', [PackingFormController::class, 'sheetExport'])->whereIn('area', ['eksisting', 'ekspansi'])->name('forms.packing.sheet-export');
        Route::get('/forms/packing/form/{form}/export', [PackingFormController::class, 'export'])->name('forms.packing.export')->withTrashed();
        Route::get('/forms/repair/hari/{date}/export', [RepairReportController::class, 'dayExport'])->name('forms.repair.day-export');
        Route::get('/forms/repair/{report}/export', [RepairReportController::class, 'export'])->name('forms.repair.export')->withTrashed();
        Route::get('/forms/verifikasi-packing/hari/{date}/export', [PackingVerificationController::class, 'dayExport'])->name('forms.packing-verification.day-export');
        Route::get('/forms/verifikasi-packing/{form}/export', [PackingVerificationController::class, 'export'])->name('forms.packing-verification.export')->withTrashed();
    });

    // Form Karu: Karu mengisi; Supervisor melihat
    Route::middleware('role:karu,produksi')->group(function () {
        Route::get('/forms/produksi', [ProductionFormController::class, 'index'])->name('forms.production.index');
        Route::get('/forms/produksi/hari/{date}', [ProductionFormController::class, 'day'])->name('forms.production.day');
        Route::get('/forms/produksi/hari/{date}/{area}', [ProductionFormController::class, 'area'])->name('forms.production.area');
        Route::get('/forms/evaluasi', [EvaluationFormController::class, 'index'])->name('forms.evaluation.index');
        Route::get('/forms/evaluasi/hari/{date}', [EvaluationFormController::class, 'day'])->name('forms.evaluation.day');
        Route::get('/forms/evaluasi/hari/{date}/{area}', [EvaluationFormController::class, 'area'])->name('forms.evaluation.area');
        Route::get('/forms/packing/{kind}/hari/{date}/{area?}', [PackingFormController::class, 'sheet'])->whereIn('area', ['eksisting', 'ekspansi'])->name('forms.packing.sheet');
        Route::get('/forms/repair/hari/{date}', [RepairReportController::class, 'day'])->name('forms.repair.day');
        Route::get('/forms/verifikasi-packing/hari/{date}', [PackingVerificationController::class, 'day'])->name('forms.packing-verification.day');
        Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
    });
    Route::middleware('role:karu')->group(function () {
        Route::get('/forms/produksi/create', [ProductionFormController::class, 'create'])->name('forms.production.create');
        Route::post('/forms/produksi', [ProductionFormController::class, 'store'])->name('forms.production.store');
        Route::get('/forms/produksi/{form}/edit', [ProductionFormController::class, 'edit'])->name('forms.production.edit');
        Route::put('/forms/produksi/{form}', [ProductionFormController::class, 'update'])->name('forms.production.update');
        Route::delete('/forms/produksi/{form}', [ProductionFormController::class, 'destroy'])->name('forms.production.destroy');
        Route::post('/forms/produksi/hapus', [ProductionFormController::class, 'destroyMany'])->name('forms.production.destroy-many');

        Route::get('/forms/evaluasi/create', [EvaluationFormController::class, 'create'])->name('forms.evaluation.create');
        Route::post('/forms/evaluasi', [EvaluationFormController::class, 'store'])->name('forms.evaluation.store');
        Route::get('/forms/evaluasi/{form}/edit', [EvaluationFormController::class, 'edit'])->name('forms.evaluation.edit');
        Route::put('/forms/evaluasi/{form}', [EvaluationFormController::class, 'update'])->name('forms.evaluation.update');
        Route::delete('/forms/evaluasi/{form}', [EvaluationFormController::class, 'destroy'])->name('forms.evaluation.destroy');
        Route::delete('/forms/evaluasi/cek/{check}', [EvaluationFormController::class, 'destroyCheck'])->name('forms.evaluation.check.destroy');

        // Form Packing & Repair (PDR/PP/14)
        Route::get('/forms/packing/{kind}/create', [PackingFormController::class, 'create'])->name('forms.packing.create');
        Route::post('/forms/packing/{kind}', [PackingFormController::class, 'store'])->name('forms.packing.store');
        Route::get('/forms/packing/form/{form}/edit', [PackingFormController::class, 'edit'])->name('forms.packing.edit');
        Route::put('/forms/packing/form/{form}', [PackingFormController::class, 'update'])->name('forms.packing.update');
        Route::delete('/forms/packing/form/{form}', [PackingFormController::class, 'destroy'])->name('forms.packing.destroy');
        Route::delete('/forms/packing/cek/{check}', [PackingFormController::class, 'destroyCheck'])->name('forms.packing.check.destroy');

        // Laporan Hasil Sortir / Rework / Repair (QCC/QM/29), kartu "Repair" di Form Rekapan
        Route::get('/forms/repair/create', [RepairReportController::class, 'create'])->name('forms.repair.create');
        Route::post('/forms/repair', [RepairReportController::class, 'store'])->name('forms.repair.store');
        Route::get('/forms/repair/{report}/edit', [RepairReportController::class, 'edit'])->name('forms.repair.edit');
        Route::put('/forms/repair/{report}', [RepairReportController::class, 'update'])->name('forms.repair.update');
        Route::delete('/forms/repair/{report}', [RepairReportController::class, 'destroy'])->name('forms.repair.destroy');
        Route::post('/forms/repair/hapus', [RepairReportController::class, 'destroyMany'])->name('forms.repair.destroy-many');

        // Verifikasi Quantity Hasil Packing (PRD/PP/27), kartu "Packing" di Form Rekapan
        Route::get('/forms/verifikasi-packing/create', [PackingVerificationController::class, 'create'])->name('forms.packing-verification.create');
        Route::post('/forms/verifikasi-packing', [PackingVerificationController::class, 'store'])->name('forms.packing-verification.store');
        Route::get('/forms/verifikasi-packing/{form}/edit', [PackingVerificationController::class, 'edit'])->name('forms.packing-verification.edit');
        Route::put('/forms/verifikasi-packing/{form}', [PackingVerificationController::class, 'update'])->name('forms.packing-verification.update');
        Route::delete('/forms/verifikasi-packing/{form}', [PackingVerificationController::class, 'destroy'])->name('forms.packing-verification.destroy');
        Route::post('/forms/verifikasi-packing/hapus', [PackingVerificationController::class, 'destroyMany'])->name('forms.packing-verification.destroy-many');

        Route::post('/attachments', [AttachmentController::class, 'store'])->name('attachments.store');
    });
    Route::middleware('role:karu,produksi')->group(function () {
        Route::get('/forms/produksi/{form}', [ProductionFormController::class, 'show'])->name('forms.production.show')->withTrashed();
        Route::get('/forms/evaluasi/{form}', [EvaluationFormController::class, 'show'])->name('forms.evaluation.show')->withTrashed();
        Route::get('/forms/packing/form/{form}', [PackingFormController::class, 'show'])->name('forms.packing.show')->withTrashed();
        Route::get('/forms/repair/{report}', [RepairReportController::class, 'show'])->name('forms.repair.show')->withTrashed();
        Route::get('/forms/verifikasi-packing/{form}', [PackingVerificationController::class, 'show'])->name('forms.packing-verification.show')->withTrashed();
    });

    // Admin Master
    Route::middleware('role:master')->group(function () {
        Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
        Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit')->withTrashed();
        Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
        Route::post('/employees/{employee}/toggle-active', [EmployeeController::class, 'toggleActive'])->name('employees.toggle-active');
        Route::post('/employees/{employee}/restore', [EmployeeController::class, 'restore'])->name('employees.restore')->withTrashed();

        Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');

        // Data master: tambah & ubah, aktif / nonaktif. Sengaja tanpa route hapus (data master dipakai transaksi lama).
        Route::prefix('master')->name('master.')->group(function () {
            Route::get('/mesin', [MasterMachineController::class, 'index'])->name('machines.index');
            Route::post('/mesin', [MasterMachineController::class, 'store'])->name('machines.store');
            Route::put('/mesin/{machine}', [MasterMachineController::class, 'update'])->name('machines.update');
            Route::post('/mesin/{machine}/toggle', [MasterMachineController::class, 'toggle'])->name('machines.toggle');

            Route::get('/material', [MasterMaterialController::class, 'index'])->name('materials.index');
            Route::post('/material', [MasterMaterialController::class, 'store'])->name('materials.store');
            Route::put('/material/{material}', [MasterMaterialController::class, 'update'])->name('materials.update');

            Route::get('/customer', [MasterCustomerController::class, 'index'])->name('customers.index');
            Route::post('/customer', [MasterCustomerController::class, 'store'])->name('customers.store');
            Route::put('/customer/{customer}', [MasterCustomerController::class, 'update'])->name('customers.update');
            Route::post('/customer/{customer}/toggle', [MasterCustomerController::class, 'toggle'])->name('customers.toggle');

            Route::get('/operator', [MasterOperatorController::class, 'index'])->name('operators.index');
            Route::post('/operator', [MasterOperatorController::class, 'store'])->name('operators.store');
            Route::put('/operator/{operator}', [MasterOperatorController::class, 'update'])->name('operators.update');
            Route::post('/operator/{operator}/toggle', [MasterOperatorController::class, 'toggle'])->name('operators.toggle');

            Route::get('/downtime', [MasterOptionController::class, 'downtimes'])->name('downtimes.index');
            Route::get('/pilihan-form', [MasterOptionController::class, 'index'])->name('options.index');
            Route::post('/pilihan-form', [MasterOptionController::class, 'store'])->name('options.store');
            Route::put('/pilihan-form/{option}', [MasterOptionController::class, 'update'])->name('options.update');
            Route::post('/pilihan-form/{option}/toggle', [MasterOptionController::class, 'toggle'])->name('options.toggle');
        });

        Route::post('/imports/reset', [ImportController::class, 'reset'])->name('imports.reset');
    });
});
