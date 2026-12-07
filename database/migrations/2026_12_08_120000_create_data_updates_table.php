<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Pemutakhiran data mandiri: link per KK yang diisi keluarga lalu diperiksa sekretariat. */
    public function up(): void
    {
        Schema::create('data_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained('families')->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('status', 12)->default('menunggu'); // menunggu, masuk, disetujui, ditolak
            $table->timestamp('expires_at');
            $table->timestamp('sent_at')->nullable();
            $table->json('payload')->nullable();
            $table->string('filled_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_updates');
    }
};
