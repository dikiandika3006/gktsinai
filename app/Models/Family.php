<?php

namespace App\Models;

use App\Jobs\GeocodeFamily;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\TandaDataDiubah;
use App\Support\HakAkses;
use App\Support\Telepon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Family extends Model
{
    use Auditable, TandaDataDiubah;

    /** Kolom sistem (geocoding, usulan wilayah, pemutakhiran): tidak dihitung sebagai "data diubah". */
    public const KOLOM_SISTEM = ['code', 'latitude', 'longitude', 'geocode_status', 'geocoded_at', 'suggested_region_id', 'dimutakhirkan_at', 'dimutakhirkan_oleh'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'geocoded_at' => 'datetime',
            'data_diubah_at' => 'datetime',
            'dimutakhirkan_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Family $f) {
            $f->code ??= static::nextCode();
        });

        // KK hanya boleh dihapus bila kosong (database juga menolak lewat foreign key RESTRICT).
        static::deleting(function (Family $f) {
            if ($alasan = $f->alasanTidakBisaDihapus()) {
                throw new \DomainException($alasan);
            }
        });

        static::saving(function (Family $f) {
            if ($f->address !== null) {
                $f->address = trim(preg_replace('/\s+/u', ' ', $f->address));
            }
            $f->phone = Telepon::e164($f->phone);

            // Pin digeser manual: tandai "manual" dan hitung ulang usulan wilayah (DJ-15).
            if ($f->isDirty(['latitude', 'longitude'])) {
                if ($f->latitude !== null && ! $f->isDirty('geocode_status')) {
                    $f->geocode_status = 'manual';
                    $f->geocoded_at = now();
                }
                $f->suggested_region_id = Region::suggestFor($f->latitude, $f->longitude)?->id;
            }
        });

        // Kepala diganti (mis. lewat form edit KK): samakan kolom "Hubungan" agar tidak ada dua kepala.
        static::saved(function (Family $f) {
            if (! $f->wasChanged('head_member_id')) {
                return;
            }
            if ($lama = $f->getOriginal('head_member_id')) {
                Member::whereKey($lama)->where('family_id', $f->id)->where('family_relation', 'kepala')->first()
                    ?->update(['family_relation' => 'lainnya']);
            }
            Member::whereKey($f->head_member_id)->where('family_id', $f->id)
                ->where(fn ($q) => $q->whereNull('family_relation')->orWhere('family_relation', '!=', 'kepala'))->first()
                ?->update(['family_relation' => 'kepala']);
        });

        // Geocoding otomatis saat alamat berubah (lewat antrean).
        static::saved(function (Family $f) {
            if ($f->wasChanged('address') || ($f->wasRecentlyCreated && $f->address)) {
                if ($f->geocode_status !== 'manual' && config('sij.geocode_on_save', true)) {
                    GeocodeFamily::dispatch($f->id);
                }
            }
        });
    }

    public static function nextCode(): string
    {
        $last = static::query()->where('code', 'like', 'KK-%')
            ->orderByRaw('CAST(SUBSTRING(code, 4) AS UNSIGNED) DESC')->value('code');
        $n = $last ? ((int) substr($last, 3)) + 1 : 1;

        return 'KK-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function suggestedRegion(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'suggested_region_id');
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'head_member_id');
    }

    public function dimutakhirkanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dimutakhirkan_oleh');
    }

    /**
     * Null bila KK boleh dihapus. KK hanya boleh dihapus bila tidak punya anggota sama sekali
     * (termasuk yang pindah/meninggal) dan tidak punya riwayat visitasi.
     */
    public function alasanTidakBisaDihapus(): ?string
    {
        $anggota = $this->members()->count();
        if ($anggota > 0) {
            return "KK {$this->code} masih punya {$anggota} anggota (termasuk yang pindah/meninggal). Pindahkan dulu anggotanya ke KK lain.";
        }
        $visitasi = $this->visits()->count();
        if ($visitasi > 0) {
            return "KK {$this->code} punya {$visitasi} riwayat visitasi. Riwayat itu ikut terhapus bila KK dihapus, jadi KK tidak bisa dihapus.";
        }

        return null;
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function dataUpdates(): HasMany
    {
        return $this->hasMany(DataUpdate::class);
    }

    public function lastVisit(): HasOne
    {
        return $this->hasOne(Visit::class)->where('status', 'selesai')->latestOfMany('realized_date');
    }

    /** Link Google Maps: titik pin bila sudah ada, kalau belum cari berdasarkan alamat. */
    public function getGoogleMapsUrlAttribute(): ?string
    {
        if ($this->latitude !== null && $this->longitude !== null) {
            return 'https://www.google.com/maps/search/?api=1&query='.$this->latitude.','.$this->longitude;
        }
        if (! $this->address || preg_match('/belum ada alamat/i', $this->address)) {
            return null;
        }

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($this->address.', '.config('sij.geocode_suffix'));
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->code.' - '.($this->head?->name ?? $this->members()->orderBy('id')->value('name') ?? 'Tanpa kepala keluarga');
    }

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->lihatSemuaJemaat() || HakAkses::lihatSemua($user, 'kk')) {
            return $q;
        }
        if ($user->hasRole('koordinator_wilayah') && $user->region_id) {
            return $q->where('region_id', $user->region_id);
        }
        if ($user->hasRole('tim_visitasi')) {
            return $q->whereIn('id', $user->kkDitugaskan());
        }
        if ($user->hasRole('koordinator_komisi')) {
            return $q->whereHas('members.commissions', fn ($c) => $c->whereIn('commissions.id', $user->komisiDikoordinasi()));
        }

        return $q->whereRaw('1 = 0');
    }
}
