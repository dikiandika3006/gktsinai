<?php

namespace App\Filament\Resources\DataUpdates\Pages;

use App\Filament\Resources\DataUpdates\DataUpdateResource;
use App\Filament\Resources\Families\FamilyResource;
use App\Models\DataUpdate;
use App\Services\PemutakhiranService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Periksa isian keluarga: data lama vs baru, lalu setujui atau tolak. */
class ViewDataUpdate extends ViewRecord
{
    protected static string $resource = DataUpdateResource::class;

    public function getTitle(): string
    {
        return 'Pemutakhiran '.$this->record->family->display_name;
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pemutakhiran.periksa')->viewData([
                'u' => $this->record,
                'p' => $this->record->status === 'disetujui' && $this->record->perubahan
                    ? $this->record->perubahan
                    : app(PemutakhiranService::class)->perubahan($this->record),
            ])->columnSpanFull(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $boleh = fn () => auth()->user()->can('update', $this->record);

        return [
            Action::make('setujui')->label('Setujui & simpan')->icon(Heroicon::OutlinedCheck)->color('success')
                ->visible(fn () => $boleh() && $this->record->status === 'masuk')
                ->requiresConfirmation()
                ->modalDescription('Semua perubahan di halaman ini akan disimpan ke data jemaat. Laporan "pindah/meninggal" tidak diubah otomatis.')
                ->schema([TextInput::make('catatan')->label('Catatan (opsional)')->maxLength(255)])
                ->action(function (array $data) {
                    app(PemutakhiranService::class)->terapkan($this->record, auth()->user(), $data['catatan'] ?? null);
                    Notification::make()->success()->title('Data keluarga diperbarui')
                        ->actions([Action::make('kk')->label('Buka KK')->url(FamilyResource::getUrl('view', ['record' => $this->record->family_id]))])
                        ->send();
                    $this->redirect(DataUpdateResource::getUrl('view', ['record' => $this->record]));
                }),
            Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')
                ->visible(fn () => $boleh() && $this->record->status === 'masuk')
                ->requiresConfirmation()
                ->schema([TextInput::make('catatan')->label('Alasan')->maxLength(255)])
                ->action(function (array $data) {
                    app(PemutakhiranService::class)->tolak($this->record, auth()->user(), $data['catatan'] ?? null);
                    Notification::make()->title('Isian ditolak, data tidak diubah')->send();
                    $this->redirect(DataUpdateResource::getUrl('view', ['record' => $this->record]));
                }),
            DataUpdateResource::kirimWa(),
            DataUpdateResource::salinLink(),
            Action::make('kk')->label('Buka KK')->icon(Heroicon::OutlinedHome)->color('gray')
                ->url(fn () => FamilyResource::getUrl('view', ['record' => $this->record->family_id])),
            DataUpdateResource::hapus(),
        ];
    }

    public function tandaiTerkirim(int $id): void
    {
        DataUpdate::whereKey($this->record->id)->update(['sent_at' => now()]);
    }
}
