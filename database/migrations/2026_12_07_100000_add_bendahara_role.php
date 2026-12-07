<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Peran Bendahara (penggabungan Keuangan, Tahap 1). Hak akses jemaat bawaannya ada di HakAkses::BAWAAN_PERAN. */
    public function up(): void
    {
        Role::findOrCreate('bendahara', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('name', 'bendahara')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
