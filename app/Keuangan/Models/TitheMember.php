<?php

namespace App\Keuangan\Models;

use App\Keuangan\Models\Concerns\LogsActivity;
use App\Keuangan\Services\PenandaNamaService;
use App\Models\Member;
use Database\Factories\Keuangan\Models\TitheMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nomor perpuluhan jemaat. Label tampil di mutasi/rekap: kode 3 digit + "/" + alias, mis. 001/SVN. */
#[Fillable(['code', 'name', 'alias', 'is_active'])]
class TitheMember extends Model
{
    /** @use HasFactory<TitheMemberFactory> */
    use HasFactory, LogsActivity;

    protected static function booted(): void
    {
        // Nomor berubah / dihapus: penanda Mutasi & Rekap yang memakai nomor ini ikut disesuaikan.
        $ulang = function (TitheMember $t) {
            if ($t->wasChanged('member_id') || ($t->member_id !== null && ($t->wasChanged('code') || ! $t->exists))) {
                app(PenandaNamaService::class)->terapkan();
            }
        };
        static::saved($ulang);
        static::deleted($ulang);
    }

    /** Jemaat pemilik nomor perpuluhan (diisi dari menu Penandaan Nama). */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    protected function casts(): array
    {
        return [
            'code' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public static function formatLabel(int $code, ?string $alias): string
    {
        $number = str_pad((string) $code, 3, '0', STR_PAD_LEFT);
        $alias = trim((string) $alias);

        return $alias === '' ? $number : "{$number}/{$alias}";
    }

    protected function label(): Attribute
    {
        return Attribute::get(fn () => static::formatLabel($this->code, $this->alias));
    }
}
