<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penandaan nama pemberi/pihak di Keuangan ke jemaat (members).
 * Hanya MENAMBAH kolom penanda; teks nama, nominal, tanggal & saldo tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Ejaan nama yang sudah dikonfirmasi bendahara → jemaat (atau diabaikan, mis. "QRIS", "Ibadah Umum").
        Schema::create('giver_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('name', 191)->unique()->comment('Nama ternormalisasi (huruf kecil, tanpa tanda baca)');
            $table->string('example', 255)->comment('Contoh tulisan asli');
            $table->foreignId('member_id')->nullable()->constrained('members')->cascadeOnDelete();
            $table->boolean('ignored')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        foreach (['transactions', 'offering_report_lines', 'tithe_members'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['transactions', 'offering_report_lines', 'tithe_members'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropConstrainedForeignId('member_id');
            });
        }
        Schema::dropIfExists('giver_aliases');
    }
};
