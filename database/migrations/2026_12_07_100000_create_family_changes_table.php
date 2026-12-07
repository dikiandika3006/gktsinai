<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Riwayat perubahan KK jemaat: pindah, pecah, gabung, ganti kepala. Kode KK disimpan karena KK bisa terhapus. */
    public function up(): void
    {
        Schema::create('family_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('type', 20); // pindah, pecah, gabung, kepala
            $table->foreignId('from_family_id')->nullable()->constrained('families')->nullOnDelete();
            $table->string('from_code', 20)->nullable();
            $table->foreignId('to_family_id')->nullable()->constrained('families')->nullOnDelete();
            $table->string('to_code', 20)->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_changes');
    }
};
