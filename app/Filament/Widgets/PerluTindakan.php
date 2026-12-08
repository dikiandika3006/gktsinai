<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\DuplikatJemaat;
use App\Filament\Resources\DataUpdates\DataUpdateResource;
use App\Filament\Resources\Families\FamilyResource;
use App\Filament\Resources\Guests\GuestResource;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Visits\VisitResource;
use App\Services\DuplicateFinder;
use Filament\Widgets\Widget;

/** Daftar pekerjaan yang menunggu, sesuai peran. Hanya butir yang jumlahnya > 0 yang ditampilkan. */
class PerluTindakan extends Widget
{
    protected static ?int $sort = -8;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.perlu-tindakan';

    /** @var list<array{teks:string,jumlah:int,url:string,warna:string,icon:string}>|null */
    private ?array $butir = null;

    public static function canView(): bool
    {
        $u = auth()->user();

        return $u->kelolaJemaat() || $u->kelolaTamu() || $u->kelolaVisitasi() || DataUpdateResource::canViewAny();
    }

    /** @return list<array{teks:string,jumlah:int,url:string,warna:string,icon:string}> */
    public function butir(): array
    {
        if ($this->butir !== null) {
            return $this->butir;
        }
        $u = auth()->user();
        $b = [];

        if (DataUpdateResource::canViewAny()) {
            $b[] = ['teks' => 'Isian pemutakhiran data dari keluarga menunggu diperiksa', 'icon' => 'heroicon-o-inbox-arrow-down', 'warna' => 'danger',
                'jumlah' => DataUpdateResource::getEloquentQuery()->where('status', 'masuk')->count(),
                'url' => DataUpdateResource::getUrl('index')];
        }
        if ($u->kelolaTamu() && GuestResource::canViewAny()) {
            $b[] = ['teks' => 'Tamu belum di-follow-up melewati batas waktu', 'icon' => 'heroicon-o-user-plus', 'warna' => 'danger',
                'jumlah' => GuestResource::getEloquentQuery()->where('fu_stage', 'baru')->where('fu_due_at', '<', now())->count(),
                'url' => GuestResource::getUrl('index', ['filters' => ['terlambat' => ['isActive' => true]]])];
        }
        if ($u->kelolaVisitasi()) {
            $b[] = ['teks' => 'Kunjungan lewat tanggal rencana, belum dilaporkan', 'icon' => 'heroicon-o-clock', 'warna' => 'warning',
                'jumlah' => VisitResource::getEloquentQuery()->where('status', 'rencana')->whereDate('planned_date', '<', today())->count(),
                'url' => VisitResource::getUrl('index', ['filters' => ['status' => ['value' => 'rencana']]])];
        }
        if ($u->kelolaJemaat()) {
            $b[] = ['teks' => 'Jemaat belum masuk KK', 'icon' => 'heroicon-o-user', 'warna' => 'warning',
                'jumlah' => MemberResource::getEloquentQuery()->tercatat()->whereNull('family_id')->count(),
                'url' => MemberResource::getUrl('index', ['filters' => ['kelengkapan' => ['value' => 'tanpa_kk']]])];
            $b[] = ['teks' => 'KK belum punya kepala keluarga', 'icon' => 'heroicon-o-home', 'warna' => 'warning',
                'jumlah' => FamilyResource::getEloquentQuery()->whereNull('head_member_id')->has('members')->count(),
                'url' => FamilyResource::getUrl('index', ['filters' => ['rapikan' => ['value' => 'tanpa_kepala']]])];
        }
        if (DuplikatJemaat::canAccess()) {
            $b[] = ['teks' => 'Pasangan data jemaat yang kemungkinan sama orangnya', 'icon' => 'heroicon-o-document-duplicate', 'warna' => 'gray',
                'jumlah' => app(DuplicateFinder::class)->jumlah(),
                'url' => DuplikatJemaat::getUrl()];
        }

        return $this->butir = array_values(array_filter($b, fn ($x) => $x['jumlah'] > 0));
    }

    protected function getViewData(): array
    {
        return ['butir' => $this->butir()];
    }
}
