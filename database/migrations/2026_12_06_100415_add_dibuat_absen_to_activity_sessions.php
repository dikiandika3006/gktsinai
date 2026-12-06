<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_sessions', function (Blueprint $table) {
            // Sesi dibuat otomatis saat layar absen dibuka (bukan direncanakan admin).
            // Bila sampai lewat harinya tetap kosong, sesi ini dihapus otomatis.
            $table->boolean('dibuat_absen')->default(false)->after('manual_count');
        });

        // Bersihkan sesi Ibadah Umum kosong yang sudah lewat (sisa uji coba): tanpa kehadiran & tanpa jumlah manual.
        DB::table('activity_sessions')
            ->where('date', '<', now()->toDateString())
            ->whereNull('manual_count')
            ->whereIn('activity_type_id', DB::table('activity_types')->where('is_general_worship', true)->select('id'))
            ->whereNotExists(fn ($q) => $q->from('attendances')->whereColumn('attendances.activity_session_id', 'activity_sessions.id'))
            ->delete();
    }

    public function down(): void
    {
        Schema::table('activity_sessions', function (Blueprint $table) {
            $table->dropColumn('dibuat_absen');
        });
    }
};
