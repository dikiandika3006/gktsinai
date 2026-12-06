<?php

namespace App\Filament\Resources\AppReleases\Pages;

use App\Filament\Resources\AppReleases\AppReleaseResource;
use App\Models\AppRelease;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageAppReleases extends ManageRecords
{
    protected static string $resource = AppReleaseResource::class;

    public function getSubheading(): ?string
    {
        $last = AppRelease::latestActive();

        return 'APK yang diunggah di sini ditawarkan lewat tombol "Periksa pembaruan" di halaman About aplikasi Android. '
            .($last ? "Versi aktif terbaru: {$last->version_name} (kode {$last->version_code})." : 'Belum ada versi yang diunggah.');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Unggah versi baru')->icon(Heroicon::OutlinedArrowUpTray)
                ->mutateDataUsing(function (array $data): array {
                    $r = new AppRelease(['path' => $data['path']]);
                    $r->fillFileInfo();

                    return $data + ['size' => $r->size, 'sha256' => $r->sha256, 'uploaded_by' => auth()->id()];
                }),
        ];
    }
}
