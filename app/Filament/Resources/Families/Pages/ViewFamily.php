<?php

namespace App\Filament\Resources\Families\Pages;

use App\Filament\Actions\KeluargaActions;
use App\Filament\Resources\DataUpdates\DataUpdateResource;
use App\Filament\Resources\Families\FamilyResource;
use App\Services\PemutakhiranService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ViewFamily extends ViewRecord
{
    protected static string $resource = FamilyResource::class;

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Data';
    }

    public function getContentTabIcon(): string|\BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedIdentification;
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            // Link formulir untuk keluarga (dikirim lewat WA dari halaman pemutakhiran).
            Action::make('pemutakhiran')->label('Minta update data')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('success')
                ->visible(fn () => auth()->user()->can('update', $this->record))
                ->action(fn () => $this->redirect(DataUpdateResource::getUrl('view', [
                    'record' => app(PemutakhiranService::class)->linkUntuk($this->record),
                ]))),
            KeluargaActions::pecah()->after(fn () => $this->redirect(FamilyResource::getUrl('view', ['record' => $this->record]))),
            ActionGroup::make([KeluargaActions::gabung(), FamilyResource::hapusAction(DeleteAction::make())])->label('Lainnya')->button()->color('gray'),
        ];
    }
}
