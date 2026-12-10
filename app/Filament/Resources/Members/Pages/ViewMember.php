<?php

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Actions\HapusJemaatActions;
use App\Filament\Actions\KeluargaActions;
use App\Filament\Resources\Families\FamilyResource;
use App\Filament\Resources\Members\MemberResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ViewMember extends ViewRecord
{
    protected static string $resource = MemberResource::class;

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
            Action::make('buka_kk')->label('Buka KK')->icon(Heroicon::OutlinedHome)->color('gray')
                ->visible(fn () => (bool) $this->record->family_id)
                ->url(fn () => FamilyResource::getUrl('view', ['record' => $this->record->family_id])),
            EditAction::make(),
            ActionGroup::make([
                KeluargaActions::pindah()->after(fn () => $this->muatUlang()),
                KeluargaActions::jadikanKepala()->after(fn () => $this->muatUlang()),
            ])->label('Keluarga')->button()->color('gray'),
            ActionGroup::make([
                HapusJemaatActions::gabungkan(),
                HapusJemaatActions::hapus(),
            ])->label('Lainnya')->button()->color('gray')
                ->visible(fn () => auth()->user()->peran('super_admin', 'sekretariat')),
        ];
    }

    private function muatUlang(): void
    {
        $this->redirect(static::getUrl(['record' => $this->record]));
    }
}
