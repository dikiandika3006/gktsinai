<?php

namespace Tests\Feature\Keuangan;

use App\Keuangan\Enums\UserRole;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Tes Keuangan (pindahan gkt) memakai peran Keuangan; di gktsinai peran itu diturunkan dari peran jemaat
 * (User::financeRole): admin=super_admin, bendahara, sekretariat; viewer = peran di config keuangan.peran_viewer.
 */
trait PenggunaKeuangan
{
    protected function setUpPenggunaKeuangan(): void
    {
        config(['keuangan.peran_viewer' => ['viewer_keuangan']]);
    }

    protected function userKeuangan(UserRole|string $role, array $attr = []): User
    {
        $role = $role instanceof UserRole ? $role : UserRole::from($role);
        $peran = match ($role) {
            UserRole::Admin => 'super_admin',
            UserRole::Bendahara => 'bendahara',
            UserRole::Sekretariat => 'sekretariat',
            UserRole::Viewer => 'viewer_keuangan',
        };

        Role::findOrCreate($peran, 'web');

        return tap(User::factory()->create(['is_active' => true] + $attr))->assignRole($peran);
    }
}
