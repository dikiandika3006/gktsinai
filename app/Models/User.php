<?php

namespace App\Models;

use App\Keuangan\Enums\Module;
use App\Keuangan\Enums\PermissionLevel;
use App\Keuangan\Enums\UserRole as KeuanganRole;
use App\Keuangan\Services\PermissionService;
use App\Support\HakAkses;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, InteractsWithAppAuthentication, Notifiable;

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->roles()->exists();
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function commission(): BelongsTo
    {
        return $this->belongsTo(Commission::class);
    }

    public function visits(): BelongsToMany
    {
        return $this->belongsToMany(Visit::class, 'visit_user');
    }

    // ---- Hak akses (bagian 3 SRS) ----

    public function peran(string ...$peran): bool
    {
        return $this->hasAnyRole($peran);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /** Boleh melihat seluruh data jemaat (semua wilayah). */
    public function lihatSemuaJemaat(): bool
    {
        return $this->peran('super_admin', 'sekretariat', 'pendeta', 'majelis');
    }

    /** Boleh menambah/mengubah data jemaat. */
    public function kelolaJemaat(): bool
    {
        return $this->peran('super_admin', 'sekretariat', 'koordinator_wilayah');
    }

    /** Boleh melihat HP, alamat, dan koordinat. */
    public function lihatKontak(): bool
    {
        return $this->peran('super_admin', 'sekretariat', 'pendeta', 'majelis', 'koordinator_wilayah', 'tim_visitasi');
    }

    /** Ekspor Excel berisi HP & alamat. */
    public function eksporKontak(): bool
    {
        return $this->peran('super_admin', 'sekretariat', 'pendeta');
    }

    public function bacaCatatanRahasia(): bool
    {
        return $this->peran('pendeta');
    }

    /** Boleh mengisi/mengimport jadwal pelayanan dan menghubungkan nama pelayan. */
    public function kelolaJadwal(): bool
    {
        // Matriks Hak Akses (menu Jadwal Pelayanan = Kelola) bila diatur, selain itu aturan lama.
        $level = HakAkses::levelUser($this, 'jadwal-ibadah');

        return $level !== null ? $level >= HakAkses::KELOLA : $this->peran('super_admin', 'sekretariat');
    }

    public function kelolaKehadiran(): bool
    {
        if ($this->peran('petugas_absensi')) {
            return true;
        }
        $level = HakAkses::levelUser($this, 'absensi');

        return $level !== null ? $level >= HakAkses::LIHAT
            : $this->peran('super_admin', 'sekretariat', 'koordinator_wilayah', 'koordinator_komisi', 'penyambut');
    }

    /** Hanya berperan Petugas Absensi: cukup layar absensi, tanpa panel admin. */
    public function hanyaAbsensi(): bool
    {
        $peran = $this->getRoleNames();

        return $peran->count() === 1 && $peran->first() === 'petugas_absensi';
    }

    /**
     * Peran di modul Keuangan, diturunkan dari peran jemaat (satu peran saja, lihat docs/rencana-gabung-keuangan.md).
     * null = tidak punya akses Keuangan. Majelis & pendeta sengaja belum diberi akses.
     */
    public function financeRole(): ?string
    {
        return match (true) {
            $this->peran('super_admin') => 'admin',
            $this->peran('bendahara') => 'bendahara',
            $this->peran('sekretariat') => 'sekretariat',
            ($viewer = config('keuangan.peran_viewer', [])) !== [] && $this->peran(...$viewer) => 'viewer',
            default => null,
        };
    }

    public function aksesKeuangan(): bool
    {
        return $this->financeRole() !== null;
    }

    /** Peran Keuangan sebagai enum modul Keuangan (pengganti kolom users.role di aplikasi gkt lama). */
    public function keuanganRole(): ?KeuanganRole
    {
        return KeuanganRole::tryFrom((string) $this->financeRole());
    }

    /** Pengganti User::hasRole() gkt (nama hasRole sudah dipakai Spatie). */
    public function peranKeuangan(KeuanganRole|string ...$roles): bool
    {
        $mine = $this->keuanganRole();

        foreach ($roles as $role) {
            if ($mine !== null && $mine === ($role instanceof KeuanganRole ? $role : KeuanganRole::from($role))) {
                return true;
            }
        }

        return false;
    }

    /** Hak akses modul Keuangan sesuai matriks Hak Akses Keuangan (pengganti User::hasPermission() gkt). */
    public function keuanganBoleh(Module|string $module, PermissionLevel|string $level = PermissionLevel::View): bool
    {
        return app(PermissionService::class)->allows(
            $this,
            $module instanceof Module ? $module : Module::from($module),
            $level instanceof PermissionLevel ? $level : PermissionLevel::from($level),
        );
    }

    public function kelolaTamu(): bool
    {
        return $this->peran('super_admin', 'sekretariat');
    }

    public function kelolaVisitasi(): bool
    {
        return $this->peran('super_admin', 'pendeta');
    }

    public function pinManual(): bool
    {
        return $this->peran('super_admin', 'sekretariat');
    }

    /** ID komisi yang dikoordinasi user. */
    public function komisiDikoordinasi(): array
    {
        return Commission::query()
            ->where('coordinator_id', $this->id)
            ->when($this->commission_id, fn ($q) => $q->orWhere('id', $this->commission_id))
            ->pluck('id')->all();
    }

    /** ID KK yang ditugaskan ke user (tim visitasi). */
    public function kkDitugaskan(): array
    {
        return Visit::query()
            ->whereHas('team', fn ($q) => $q->whereKey($this->id))
            ->whereNotNull('family_id')
            ->pluck('family_id')->unique()->values()->all();
    }
}
