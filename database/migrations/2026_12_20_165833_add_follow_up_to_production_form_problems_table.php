<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Downtime Form Rekapan yang lamanya >= production.downtime_follow_up_minutes (30 mnt) wajib disertai
 * root cause, tindakan perbaikan, PIC & status (open / close); foto opsional (tabel attachments, tipe production_problem).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_form_problems', function (Blueprint $table) {
            $table->string('root_cause', 500)->nullable()->after('minutes');
            $table->string('corrective_action', 500)->nullable()->after('root_cause');
            $table->string('pic', 100)->nullable()->after('corrective_action');
            $table->string('status', 10)->nullable()->after('pic');
        });
    }

    public function down(): void
    {
        Schema::table('production_form_problems', function (Blueprint $table) {
            $table->dropColumn(['root_cause', 'corrective_action', 'pic', 'status']);
        });
    }
};
