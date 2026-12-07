<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris riwayat KK jemaat (pindah/pecah/gabung KK, jadi kepala). */
class FamilyChange extends Model
{
    public const JENIS = [
        'pindah' => 'Pindah KK',
        'pecah' => 'Pecah KK',
        'gabung' => 'Gabung KK',
        'kepala' => 'Jadi kepala KK',
    ];

    protected $guarded = ['id'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fromFamily(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'from_family_id');
    }

    public function toFamily(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'to_family_id');
    }

    /** Kalimat singkat, mis. "Pecah KK: KK-012 → KK-045". */
    public function getRingkasanAttribute(): string
    {
        $jenis = self::JENIS[$this->type] ?? $this->type;
        if ($this->type === 'kepala') {
            return "{$jenis} {$this->to_code}";
        }

        return $jenis.': '.($this->from_code ?? 'tanpa KK').' → '.($this->to_code ?? '-');
    }
}
