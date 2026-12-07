<?php

namespace App\Keuangan\Models;

use App\Keuangan\Enums\Module;
use App\Keuangan\Enums\PermissionLevel;
use App\Keuangan\Enums\UserRole;
use App\Keuangan\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['role', 'module', 'level'])]
class RolePermission extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'module' => Module::class,
            'level' => PermissionLevel::class,
        ];
    }
}
