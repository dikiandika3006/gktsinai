<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_sessions', function (Blueprint $table) {
            // Sesi dibuat otomatis saat layar absen dibuka (bukan direncanakan admin).
            // Bila sampai lewat harinya tetap kosong, sesi ini dihapus otomatis (ActivitySession::bersihkanKosong).
            $table->boolean('dibuat_absen')->default(false)->after('manual_count');
        });
    }

    public function down(): void
    {
        Schema::table('activity_sessions', function (Blueprint $table) {
            $table->dropColumn('dibuat_absen');
        });
    }
};
