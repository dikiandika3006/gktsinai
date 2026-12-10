<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KK hanya boleh dihapus bila kosong: database ikut menolak penghapusan KK yang masih punya anggota
 * atau riwayat visitasi (sebelumnya anggota jadi tanpa KK & riwayat visitasi ikut terhapus).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropForeign(['family_id']);
            $table->foreign('family_id')->references('id')->on('families')->restrictOnDelete();
        });
        Schema::table('visits', function (Blueprint $table) {
            $table->dropForeign(['family_id']);
            $table->foreign('family_id')->references('id')->on('families')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropForeign(['family_id']);
            $table->foreign('family_id')->references('id')->on('families')->nullOnDelete();
        });
        Schema::table('visits', function (Blueprint $table) {
            $table->dropForeign(['family_id']);
            $table->foreign('family_id')->references('id')->on('families')->cascadeOnDelete();
        });
    }
};
