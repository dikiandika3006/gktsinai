<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Bersihkan sesi Ibadah Umum kosong yang sudah lewat (sisa uji coba): tanpa kehadiran & tanpa jumlah manual. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('activity_sessions')
            ->where('date', '<', now()->toDateString())
            ->whereNull('manual_count')
            ->whereIn('activity_type_id', DB::table('activity_types')->where('is_general_worship', true)->select('id'))
            ->whereNotExists(fn ($q) => $q->from('attendances')->whereColumn('attendances.activity_session_id', 'activity_sessions.id'))
            ->delete();
    }

    public function down(): void
    {
        // Data yang dihapus tidak dikembalikan.
    }
};
