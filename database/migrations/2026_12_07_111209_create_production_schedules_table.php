<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Schedule produksi (PPIC) per tanggal, mesin dan PRO, dari import Excel schedule atau input / edit admin.
     * Kolom mengikuti template schedule (TANGGAL s.d. PLANNING); kolom aktual tidak disimpan di sini, aktual tetap dari form karu.
     */
    public function up(): void
    {
        Schema::create('production_schedules', function (Blueprint $table) {
            $table->id();
            $table->date('schedule_date');
            $table->foreignId('machine_id')->constrained();
            $table->foreignId('area_id')->nullable()->constrained();
            $table->foreignId('customer_id')->nullable()->constrained();
            $table->string('order_no', 20);
            $table->string('material_code', 60)->nullable();
            $table->string('ps', 30)->nullable();
            $table->string('spec', 60)->nullable();
            $table->decimal('diameter_mm', 8, 2)->nullable();
            $table->decimal('thickness_mm', 6, 2)->nullable();
            $table->decimal('length_mm', 8, 2)->nullable();
            $table->dateTime('start_at')->nullable();
            $table->dateTime('finish_at')->nullable();
            $table->unsignedInteger('std_per_hour')->nullable();
            $table->string('material_lt', 60)->nullable();
            $table->unsignedInteger('planned_qty')->nullable();
            $table->string('source', 10)->default('import');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['schedule_date', 'machine_id']);
            $table->index('order_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_schedules');
    }
};
