<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Link pemutakhiran data satu KK: dibagikan lewat WA, diisi keluarga, diperiksa sekretariat. */
class DataUpdate extends Model
{
    public const STATUS = [
        'menunggu' => 'Belum diisi',
        'masuk' => 'Perlu diperiksa',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
    ];

    /** Masa berlaku link (hari). */
    public const BERLAKU_HARI = 30;

    /** Sudah dikirim sekian hari tapi belum diisi: perlu diingatkan. */
    public const INGATKAN_HARI = 7;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'perubahan' => 'array',
            'expires_at' => 'datetime',
            'sent_at' => 'datetime',
            'submitted_at' => 'datetime',
            'consent_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DataUpdate $u) {
            $u->token ??= Str::random(40);
            $u->status ??= 'menunggu';
            $u->expires_at ??= now()->addDays(self::BERLAKU_HARI);
            $u->created_by ??= auth()->id();
        });
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Link masih bisa diisi/diubah keluarga. */
    public function bisaDiisi(): bool
    {
        return in_array($this->status, ['menunggu', 'masuk'], true) && $this->expires_at->isFuture();
    }

    public function getUrlAttribute(): string
    {
        return route('perbarui.show', $this->token);
    }

    public function scopeAktif(Builder $q): Builder
    {
        return $q->whereIn('status', ['menunggu', 'masuk'])->where('expires_at', '>', now());
    }
}
