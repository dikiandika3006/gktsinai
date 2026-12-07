<?php

namespace App\Keuangan\Models;

use App\Models\Member;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ejaan nama pemberi/pihak yang sudah dikonfirmasi: milik jemaat tertentu, atau diabaikan (bukan nama orang). */
#[Fillable(['name', 'example', 'member_id', 'ignored', 'created_by'])]
class GiverAlias extends Model
{
    protected function casts(): array
    {
        return ['ignored' => 'boolean'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
