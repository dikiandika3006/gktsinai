<?php

namespace App\Notifications;

use App\Filament\Resources\DataUpdates\DataUpdateResource;
use App\Models\DataUpdate;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/** Keluarga selesai mengisi formulir pemutakhiran data: perlu diperiksa. */
class DataUpdateMasukNotification extends Notification
{
    public function __construct(public DataUpdate $update) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toDatabase($notifiable): array
    {
        $f = $this->update->family;

        return FilamentNotification::make()
            ->title('Pemutakhiran data masuk: '.$f->display_name)
            ->body('Diisi oleh '.($this->update->filled_by ?: 'keluarga').'. Mohon periksa lalu setujui.')
            ->icon('heroicon-o-arrow-path')
            ->actions([Action::make('periksa')->label('Periksa')->url(DataUpdateResource::getUrl('view', ['record' => $this->update]))])
            ->getDatabaseMessage();
    }
}
