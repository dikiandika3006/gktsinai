<?php

namespace App\Filament\Resources\Guests\Pages;

use App\Filament\Resources\Guests\GuestResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateGuest extends CreateRecord
{
    protected static string $resource = GuestResource::class;

    /** Input beruntun (mis. hari Minggu): tanggal & tahap FU tetap, kolom data tamu dikosongkan. */
    protected function preserveFormDataWhenCreatingAnother(array $data): array
    {
        return array_intersect_key($data, array_flip(['first_visit_at', 'fu_stage', 'pic_id', 'source']));
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Simpan & tambah tamu lagi')->keyBindings(['mod+shift+s']);
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Simpan');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
