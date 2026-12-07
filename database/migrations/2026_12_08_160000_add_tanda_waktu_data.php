<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kapan data terakhir diubah (oleh siapa) dan kapan terakhir dimutakhirkan keluarga (formulir pemutakhiran disetujui).
     * updated_at tidak dipakai karena ikut berubah oleh proses sistem (geocoding, sinkron status).
     */
    public function up(): void
    {
        foreach (['members', 'families'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->timestamp('data_diubah_at')->nullable();
                $table->foreignId('data_diubah_oleh')->nullable()->constrained('users')->nullOnDelete();
            });
        }
        Schema::table('families', function (Blueprint $table) {
            $table->timestamp('dimutakhirkan_at')->nullable();
            $table->foreignId('dimutakhirkan_oleh')->nullable()->constrained('users')->nullOnDelete();
        });

        // Data lama: dari log audit (perubahan terakhir & siapa); bila tidak ada log, perkiraan dari updated_at.
        $users = DB::table('users')->pluck('id')->flip();
        foreach (['members' => 'App\Models\Member', 'families' => 'App\Models\Family'] as $tabel => $kelas) {
            DB::table($tabel)->update(['data_diubah_at' => DB::raw('updated_at')]);
            $terakhir = DB::table('audit_logs')->where('auditable_type', $kelas)
                ->selectRaw('auditable_id, MAX(id) as id')->groupBy('auditable_id');
            DB::table('audit_logs')->joinSub($terakhir, 't', 't.id', '=', 'audit_logs.id')
                ->get(['audit_logs.auditable_id', 'audit_logs.user_id', 'audit_logs.created_at'])
                ->each(fn ($l) => DB::table($tabel)->where('id', $l->auditable_id)
                    ->update(['data_diubah_at' => $l->created_at, 'data_diubah_oleh' => isset($users[$l->user_id]) ? $l->user_id : null]));
        }
        DB::table('data_updates')->where('status', 'disetujui')->orderBy('reviewed_at')->get()
            ->each(fn ($u) => DB::table('families')->where('id', $u->family_id)
                ->update(['dimutakhirkan_at' => $u->reviewed_at, 'dimutakhirkan_oleh' => $u->reviewed_by]));
    }

    public function down(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dimutakhirkan_oleh');
            $table->dropColumn('dimutakhirkan_at');
        });
        foreach (['members', 'families'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->dropConstrainedForeignId('data_diubah_oleh');
                $table->dropColumn('data_diubah_at');
            });
        }
    }
};
