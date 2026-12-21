<?php

namespace App\Providers;

use App\Models\EvaluationCheck;
use App\Models\PackingCheck;
use App\Models\PackingVerificationItem;
use App\Models\ProductionFormItem;
use App\Models\ProductionFormProblem;
use App\Models\RepairReport;
use App\Services\Export\SafeTextValueBinder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // export Excel (PhpSpreadsheet): isian berawalan "=" ditulis sebagai teks, bukan rumus
        Cell::setValueBinder(new SafeTextValueBinder);

        Relation::morphMap([
            'production_item' => ProductionFormItem::class,
            'production_problem' => ProductionFormProblem::class,
            'evaluation_check' => EvaluationCheck::class,
            'packing_check' => PackingCheck::class,
            'repair_report' => RepairReport::class,
            'packing_verification_item' => PackingVerificationItem::class,
        ]);
    }
}
