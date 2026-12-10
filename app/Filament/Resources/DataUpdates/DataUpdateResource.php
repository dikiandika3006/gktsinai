<?php

namespace App\Filament\Resources\DataUpdates;

use App\Filament\Resources\DataUpdates\Pages\ListDataUpdates;
use App\Filament\Resources\DataUpdates\Pages\ViewDataUpdate;
use App\Models\DataUpdate;
use App\Models\Family;
use App\Services\PemutakhiranService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Checkbox;
use Illuminate\Support\Facades\DB;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Pemutakhiran data mandiri per KK: buat link, kirim WA, periksa & setujui isian keluarga. */
class DataUpdateResource extends Resource
{
    protected static ?string $model = DataUpdate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|\UnitEnum|null $navigationGroup = 'Jemaat';

    protected static ?string $slug = 'pemutakhiran-data';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'pemutakhiran data';

    protected static ?string $pluralModelLabel = 'Pemutakhiran Data';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['family.head', 'family.region'])
            ->whereIn('family_id', Family::query()->visibleTo(auth()->user())->select('id'));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->where('status', 'masuk')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Isian keluarga yang perlu diperiksa';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("status = 'masuk' DESC")->latest('updated_at'))
            ->emptyStateHeading('Belum ada link pemutakhiran')
            ->emptyStateDescription('Buat link dari tombol di atas, atau dari halaman KK, lalu kirim lewat WhatsApp.')
            ->columns([
                TextColumn::make('family.code')->label('KK')->searchable()
                    ->description(fn (DataUpdate $r) => $r->family->head?->name),
                TextColumn::make('family.region.name')->label('Wilayah')->placeholder('-')->toggleable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state, DataUpdate $r) => $r->bisaDiisi() || $state !== 'menunggu' ? DataUpdate::STATUS[$state] : 'Kedaluwarsa')
                    ->color(fn ($state) => match ($state) { 'masuk' => 'warning', 'disetujui' => 'success', 'ditolak' => 'danger', default => 'gray' }),
                TextColumn::make('sent_at')->label('Dikirim WA')->since()->placeholder('Belum')
                    ->color(fn (DataUpdate $r) => app(PemutakhiranService::class)->perluDiingatkan($r) ? 'danger' : null)
                    ->description(fn (DataUpdate $r) => app(PemutakhiranService::class)->perluDiingatkan($r) ? 'Belum diisi — ingatkan' : null),
                TextColumn::make('filled_by')->label('Diisi oleh')->placeholder('-')
                    ->description(fn (DataUpdate $r) => $r->submitted_at?->format('d/m/Y H:i')),
                TextColumn::make('expires_at')->label('Berlaku s.d.')->date('d/m/Y')->toggleable(isToggledHiddenByDefault: true),
            ])
            // Bawaan: hanya yang belum selesai (belum diisi / perlu diperiksa); centang "Tampilkan semua" atau pilih status untuk melihat sisanya.
            ->modifyQueryUsing(fn (Builder $query, $livewire) => ($livewire->tableFilters['semua']['isActive'] ?? false) || filled($livewire->tableFilters['status']['value'] ?? null)
                ? $query : $query->whereIn('status', ['menunggu', 'masuk']))
            ->filters([
                SelectFilter::make('status')->modifyFormFieldUsing(fn ($field) => $field->hiddenLabel())->placeholder('Semua status')->options(DataUpdate::STATUS),
                SelectFilter::make('region')->modifyFormFieldUsing(fn ($field) => $field->hiddenLabel())->placeholder('Semua wilayah')->relationship('family.region', 'name'),
                Filter::make('ingatkan')->label('Perlu diingatkan')->checkbox()
                    ->query(fn (Builder $query) => $query->where('status', 'menunggu')->where('sent_at', '<=', now()->subDays(DataUpdate::INGATKAN_HARI))),
                Filter::make('semua')->label('Tampilkan juga yang selesai')->checkbox()->query(fn (Builder $query) => $query),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 4])
            ->deferFilters(false)
            ->recordActions([
                ViewAction::make()->label(fn (DataUpdate $r) => $r->status === 'masuk' ? 'Periksa' : 'Lihat'),
                self::kirimWa(),
                self::perpanjang(),
                self::salinLink(),
                self::hapus(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    /** KK yang dibuat lewat tombol "Jemaat baru" dan belum berisi data lain (boleh ikut dihapus bila salah ketik). */
    public static function kkJemaatBaru(DataUpdate $u): ?Family
    {
        $f = $u->family;
        if (! $f || $u->status === 'disetujui' || $f->members()->count() > 1) {
            return null;
        }
        $m = $f->members()->first();

        return $m && str_contains((string) $m->notes, 'jemaat baru dari menu Pemutakhiran') ? $f : null;
    }

    /** Hapus link (mis. salah ketik). Untuk KK dari "Jemaat baru", KK & jemaatnya bisa ikut dihapus. */
    public static function hapus(): DeleteAction
    {
        return DeleteAction::make()->label('Hapus')
            ->modalHeading('Hapus link pemutakhiran?')
            ->modalDescription(fn (DataUpdate $record) => 'Link untuk '.$record->family->code.' ('.($record->family->head?->name ?? '-').') tidak bisa dipakai lagi.')
            ->schema(fn (DataUpdate $record) => self::kkJemaatBaru($record) ? [
                Checkbox::make('hapus_kk')->label('Hapus juga KK '.$record->family->code.' & jemaat "'.$record->family->head?->name.'" (baru dibuat, mis. salah ketik)')
                    ->default(true),
            ] : [])
            ->using(function (DataUpdate $record, array $data) {
                $kk = ($data['hapus_kk'] ?? false) ? self::kkJemaatBaru($record) : null;
                DB::transaction(function () use ($record, $kk) {
                    $record->delete();
                    if ($kk) {
                        $kk->update(['head_member_id' => null]);
                        $kk->members()->get()->each->delete();
                        $kk->delete();
                    }
                });

                return true;
            })
            ->successRedirectUrl(fn () => self::getUrl('index'));
    }

    /** Buka WhatsApp berisi pesan + link, dan tandai sudah dikirim. */
    public static function kirimWa(): Action
    {
        return Action::make('wa')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('success')
            ->label(fn (DataUpdate $record) => app(PemutakhiranService::class)->perluDiingatkan($record) ? 'Ingatkan WA' : 'Kirim WA')
            ->visible(fn (DataUpdate $record) => $record->bisaDiisi())
            ->url(fn (DataUpdate $record) => app(PemutakhiranService::class)->waUrl($record), shouldOpenInNewTab: true)
            ->extraAttributes(fn (DataUpdate $record) => ['x-on:click' => '$wire.call(\'tandaiTerkirim\', '.$record->id.')']);
    }

    /** Link belum diisi tapi masa berlakunya habis: perpanjang supaya bisa dikirim ulang. */
    public static function perpanjang(): Action
    {
        return Action::make('perpanjang')->label('Perpanjang')->icon(Heroicon::OutlinedClock)->color('warning')
            ->visible(fn (DataUpdate $record) => $record->status === 'menunggu' && $record->expires_at->isPast())
            ->action(function (DataUpdate $record) {
                $record->update(['expires_at' => now()->addDays(DataUpdate::BERLAKU_HARI)]);
                \Filament\Notifications\Notification::make()->success()->title('Link diperpanjang '.DataUpdate::BERLAKU_HARI.' hari — kirim ulang lewat WA')->send();
            });
    }

    public static function salinLink(): Action
    {
        return Action::make('salin')->label('Salin link')->icon(Heroicon::OutlinedLink)->color('gray')
            ->visible(fn (DataUpdate $record) => $record->bisaDiisi())
            ->alpineClickHandler(fn (DataUpdate $record) => 'navigator.clipboard.writeText('.json_encode(app(PemutakhiranService::class)->pesanWa($record)).');'
                .'new FilamentNotification().title(\'Pesan & link disalin\').body(\'Tempel di WhatsApp atau grup.\').success().send()');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDataUpdates::route('/'),
            'view' => ViewDataUpdate::route('/{record}'),
        ];
    }
}
