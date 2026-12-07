<?php

namespace App\Policies;

use App\Models\DataUpdate;
use App\Models\Family;
use App\Models\User;

/** Pemutakhiran data: dikelola peran yang boleh mengubah data jemaat, terbatas pada KK yang terlihat. */
class DataUpdatePolicy
{
    public function viewAny(User $u): bool
    {
        return $u->kelolaJemaat();
    }

    public function view(User $u, DataUpdate $record): bool
    {
        return $u->kelolaJemaat() && Family::query()->visibleTo($u)->whereKey($record->family_id)->exists();
    }

    public function create(User $u): bool
    {
        return $u->kelolaJemaat();
    }

    public function update(User $u, DataUpdate $record): bool
    {
        return $this->view($u, $record);
    }

    public function delete(User $u, DataUpdate $record): bool
    {
        return $u->peran('super_admin', 'sekretariat');
    }

    public function deleteAny(User $u): bool
    {
        return $u->peran('super_admin', 'sekretariat');
    }
}
