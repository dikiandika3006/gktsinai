<?php

namespace App\Filament\Resources\DataUpdates\Pages;

use App\Filament\Resources\DataUpdates\DataUpdateResource;
use App\Models\DataUpdate;
use App\Models\Family;
use App\Models\Region;
use App\Services\PemutakhiranService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListDataUpdates extends ListRecords
{
    protected static string $resource = DataUpdateResource::class;

    protected ?string $subheading = 'Kirim link ke tiap keluarga lewat WhatsApp. Keluarga melengkapi datanya sendiri, lalu sekretariat memeriksa dan menyetujui.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('buat_massal')->label('Buat link untuk banyak KK')->icon(Heroicon::OutlinedPlus)
                ->visible(fn () => auth()->user()->kelolaJemaat())
                ->modalDescription('Link dibuat untuk setiap KK yang belum punya link aktif. Setelah itu kirim satu per satu dengan tombol "Kirim WA".')
                ->schema([
                    Select::make('region_id')->label('Wilayah')->placeholder('Semua wilayah')
                        ->options(fn () => Region::orderBy('name')->pluck('name', 'id')),
                ])
                ->action(function (array $data) {
                    $svc = app(PemutakhiranService::class);
                    $n = 0;
                    Family::query()->visibleTo(auth()->user())->has('members')
                        ->when($data['region_id'] ?? null, fn ($q, $r) => $q->where('region_id', $r))
                        ->whereDoesntHave('dataUpdates', fn ($q) => $q->aktif())
                        ->each(function (Family $f) use ($svc, &$n) {
                            $svc->linkUntuk($f);
                            $n++;
                        });
                    Notification::make()->success()->title("{$n} link baru dibuat")->send();
                }),
        ];
    }

    /** Dipanggil saat tombol "Kirim WA" diklik (WA terbuka di tab baru). */
    public function tandaiTerkirim(int $id): void
    {
        DataUpdateResource::getEloquentQuery()->whereKey($id)->update(['sent_at' => now()]);
    }
}
