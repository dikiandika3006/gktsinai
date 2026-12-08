<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ActivitySessions\ActivitySessionResource;
use App\Filament\Resources\DataUpdates\DataUpdateResource;
use App\Filament\Resources\Families\FamilyResource;
use App\Filament\Resources\Guests\GuestResource;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Visits\VisitResource;
use App\Models\Visit;
use Filament\Widgets\Widget;

/** Tombol pintas input harian, sesuai peran (hanya yang boleh dibuat user ini). */
class AksiCepat extends Widget
{
    protected static ?int $sort = -9;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.aksi-cepat';

    public static function canView(): bool
    {
        return static::tombol() !== [];
    }

    /** @return list<array{label:string,icon:string,url:string,color:string,baru?:bool}> */
    public static function tombol(): array
    {
        $u = auth()->user();
        $t = [];

        if ($u->kelolaKehadiran()) {
            $t[] = ['label' => 'Absensi (HP)', 'icon' => 'heroicon-o-qr-code', 'url' => route('absen.index'), 'color' => 'primary', 'baru' => true];
        }
        if (GuestResource::canCreate()) {
            $t[] = ['label' => 'Tambah tamu', 'icon' => 'heroicon-o-user-plus', 'url' => GuestResource::getUrl('create'), 'color' => 'primary'];
        }
        if ($u->can('create', Visit::class)) {
            $t[] = ['label' => 'Catat kunjungan', 'icon' => 'heroicon-o-pencil-square', 'url' => VisitResource::getUrl('index', ['action' => 'catat']), 'color' => 'success'];
        }
        if (FamilyResource::canCreate()) {
            $t[] = ['label' => 'KK baru + anggota', 'icon' => 'heroicon-o-home', 'url' => FamilyResource::getUrl('create'), 'color' => 'gray'];
        }
        if (MemberResource::canCreate()) {
            $t[] = ['label' => 'Tambah jemaat', 'icon' => 'heroicon-o-user', 'url' => MemberResource::getUrl('create'), 'color' => 'gray'];
        }
        if (ActivitySessionResource::canCreate()) {
            $t[] = ['label' => 'Sesi kegiatan', 'icon' => 'heroicon-o-calendar', 'url' => ActivitySessionResource::getUrl('create'), 'color' => 'gray'];
        }
        if (DataUpdateResource::canViewAny()) {
            $t[] = ['label' => 'Pemutakhiran data', 'icon' => 'heroicon-o-arrow-path', 'url' => DataUpdateResource::getUrl('index'), 'color' => 'gray'];
        }

        return $t;
    }

    protected function getViewData(): array
    {
        return ['tombol' => static::tombol()];
    }
}
