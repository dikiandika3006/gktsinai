<?php

namespace App\Filament\Resources\Families\Pages;

use App\Filament\Actions\KeluargaActions;
use App\Filament\Resources\Families\FamilyResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewFamily extends ViewRecord
{
    protected static string $resource = FamilyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            KeluargaActions::pecah()->after(fn () => $this->redirect(FamilyResource::getUrl('view', ['record' => $this->record]))),
            ActionGroup::make([KeluargaActions::gabung()])->label('Lainnya')->button()->color('gray'),
        ];
    }
}
