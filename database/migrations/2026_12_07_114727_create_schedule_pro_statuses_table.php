<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Status PRO yang ditutup manual oleh supervisor: selesai | cancel (satu baris per No. PRO).
     * PRO tanpa baris di sini berstatus Open (belum ada hasil) atau Proses (sudah ada hasil OK di Form Rekapan).
     */
    public function up(): void
    {
        Schema::create('schedule_pro_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('order_no', 20)->unique();
            $table->string('status', 10);
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_pro_statuses');
    }
};
