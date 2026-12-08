<?php

namespace App\Filament\Resources\Members\RelationManagers;

use App\Filament\Resources\Families\FamilyResource;
use App\Models\FamilyChange;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Riwayat KK jemaat (otomatis dari Pindah/Pecah/Gabung KK dan Jadikan kepala). Hanya dibaca. */
class FamilyChangesRelationManager extends RelationManager
{
    protected static string $relationship = 'familyChanges';

    protected static ?string $title = 'Riwayat KK';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?string $modelLabel = 'riwayat KK';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $kk = fn (string $kolom) => TextColumn::make("{$kolom}_code")->placeholder('-')
            ->url(fn (FamilyChange $r) => $r->{$kolom.'Family'} ? FamilyResource::getUrl('view', ['record' => $r->{$kolom.'_family_id'}]) : null)
            ->color(fn (FamilyChange $r) => $r->{$kolom.'Family'} ? 'primary' : null);

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['user:id,name', 'fromFamily:id', 'toFamily:id']))
            ->emptyStateHeading('Belum ada perubahan KK')
            ->columns([
                TextColumn::make('created_at')->label('Tanggal')->dateTime('d/m/Y H:i'),
                TextColumn::make('type')->label('Jenis')->badge()
                    ->formatStateUsing(fn ($state) => FamilyChange::JENIS[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'pecah' => 'warning', 'gabung' => 'info', 'kepala' => 'success', default => 'gray'
                    }),
                $kk('from')->label('Dari KK'),
                $kk('to')->label('Ke KK'),
                TextColumn::make('notes')->label('Keterangan')->placeholder('-')->wrap(),
                TextColumn::make('user.name')->label('Oleh')->placeholder('-'),
            ])
            ->paginated([10, 25]);
    }
}
