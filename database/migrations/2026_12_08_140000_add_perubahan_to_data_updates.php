<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Riwayat: daftar perubahan (lama → baru) disimpan saat disetujui, karena setelah itu data sudah sama dengan isian. */
    public function up(): void
    {
        Schema::table('data_updates', function (Blueprint $table) {
            $table->json('perubahan')->nullable()->after('payload');
        });
    }

    public function down(): void
    {
        Schema::table('data_updates', function (Blueprint $table) {
            $table->dropColumn('perubahan');
        });
    }
};
