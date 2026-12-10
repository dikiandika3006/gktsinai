<?php

namespace App\Filament\Resources\Families;

use App\Filament\Resources\Families\Pages\CreateFamily;
use App\Filament\Resources\Families\Pages\EditFamily;
use App\Filament\Resources\Families\Pages\ListFamilies;
use App\Filament\Resources\Families\Pages\ViewFamily;
use App\Filament\Resources\Families\RelationManagers\MembersRelationManager;
use App\Filament\Resources\Families\RelationManagers\VisitsRelationManager;
use App\Jobs\GeocodeFamily;
use App\Models\Family;
use App\Models\Region;
use App\Support\Opsi;
use App\Support\Telepon;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class FamilyResource extends Resource
{
    protected static ?string $model = Family::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static string|\UnitEnum|null $navigationGroup = 'Jemaat';

    protected static ?string $slug = 'kk';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Kepala Keluarga (KK)';

    protected static ?string $pluralModelLabel = 'Kepala Keluarga (KK)';

    protected static ?string $recordTitleAttribute = 'code';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->visibleTo(auth()->user())
            ->with(['region', 'head', 'lastVisit'])->withCount('members');
    }

    public static function form(Schema $schema): Schema
    {
        $pin = auth()->user()?->pinManual() || auth()->user()?->kelolaJemaat();

        return $schema->components([
            Section::make('Data KK')->columns(3)->schema([
                TextInput::make('code')->label('ID KK')->placeholder('Otomatis (KK-...)')
                    ->unique(ignoreRecord: true)->maxLength(20),
                Select::make('region_id')->label('Wilayah')->options(fn () => Region::orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->helperText(fn (?Family $record) => $record?->suggestedRegion && $record->suggested_region_id !== $record->region_id
                        ? 'Usulan dari koordinat: '.$record->suggestedRegion->name : null),
                TextInput::make('phone')->label('No. HP keluarga')->tel(),
                Textarea::make('address')->label('Alamat rumah')->rows(2)->columnSpan(2)
                    ->helperText('Perubahan alamat akan memicu geocoding ulang otomatis.'),
                Select::make('head_member_id')->label('Kepala keluarga')
                    ->relationship('head', 'name', fn (Builder $query, ?Family $record) => $query->where('family_id', $record?->id ?? 0))
                    ->visibleOn('edit'),
                Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
            ]),
            // Saat membuat KK: isi anggota sekaligus (baris pertama = kepala keluarga).
            Section::make('Anggota keluarga')->visibleOn('create')
                ->description('Baris dengan hubungan "Kepala Keluarga" otomatis menjadi kepala KK. Kosongkan bila anggota ditambahkan nanti.')
                ->schema([
                    Repeater::make('anggota_baru')->hiddenLabel()
                        ->table([
                            TableColumn::make('Nama lengkap')->markAsRequired(),
                            TableColumn::make('Hubungan'),
                            TableColumn::make('L/P'),
                            TableColumn::make('Tanggal lahir'),
                            TableColumn::make('No. HP'),
                            TableColumn::make('Status'),
                        ])
                        ->schema([
                            TextInput::make('name')->required()->maxLength(255),
                            Select::make('family_relation')->options(Opsi::HUBUNGAN)->default('anak'),
                            Select::make('gender')->options(['L' => 'L', 'P' => 'P']),
                            DatePicker::make('birth_date')->maxDate(today()),
                            TextInput::make('phone')->tel(),
                            Select::make('membership_status')->options(Opsi::KEANGGOTAAN)->default('simpatisan')->required(),
                        ])
                        ->default([['name' => null, 'family_relation' => 'kepala', 'gender' => null, 'birth_date' => null, 'phone' => null, 'membership_status' => 'simpatisan']])
                        ->addActionLabel('Tambah anggota')->reorderable(false)->compact(),
                ]),
            Section::make('Lokasi')->columns(3)->collapsible()->schema([
                TextInput::make('latitude')->numeric()->disabled(! $pin)->live(onBlur: true),
                TextInput::make('longitude')->numeric()->disabled(! $pin)->live(onBlur: true),
                Select::make('geocode_status')->label('Status geocoding')->options(Opsi::GEOCODE)->default('belum')->disabled(! $pin),
                ViewField::make('map')->view('filament.forms.map-picker')->viewData(['editable' => $pin])
                    ->dehydrated(false)->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $kontak = auth()->user()?->lihatKontak();

        return $schema->components([
            Section::make('Data KK')->columns(4)->schema([
                TextEntry::make('code')->label('ID KK'),
                TextEntry::make('head.name')->label('Kepala keluarga'),
                TextEntry::make('region.name')->label('Wilayah')
                    ->hint(fn (Family $r) => $r->suggestedRegion && $r->suggested_region_id !== $r->region_id ? 'Usulan: '.$r->suggestedRegion->name : null),
                TextEntry::make('members_count')->label('Jumlah anggota')->state(fn (Family $r) => $r->members()->tercatat()->count()),
                TextEntry::make('address')->label('Alamat')->columnSpan(2)->visible($kontak),
                TextEntry::make('phone')->label('No. HP')->visible($kontak)->url(fn (Family $r) => Telepon::waLink($r->phone), true),
                TextEntry::make('lastVisit.realized_date')->label('Terakhir dikunjungi')->date('d/m/Y')->placeholder('Belum pernah'),
                TextEntry::make('geocode_status')->label('Geocoding')->badge()->visible($kontak)
                    ->formatStateUsing(fn ($state) => Opsi::label(Opsi::GEOCODE, $state))
                    ->color(fn ($state) => match ($state) {
                        'tepat', 'manual' => 'success', 'perkiraan' => 'warning', 'gagal' => 'danger', default => 'gray'
                    }),
                TextEntry::make('google_maps_url')->label('Google Maps')->visible($kontak)
                    ->state(fn (Family $record) => $record->google_maps_url ? 'Buka di Google Maps' : null)->placeholder('-')
                    ->url(fn (Family $record) => $record->google_maps_url, true)->color('primary')->icon(Heroicon::OutlinedMapPin),
                TextEntry::make('dimutakhirkan_at')->label('Terakhir dimutakhirkan keluarga')
                    ->formatStateUsing(fn ($state, Family $r) => $state->translatedFormat('j M Y').' ('.$state->diffForHumans().')'
                        .($r->dimutakhirkanOleh ? ' · disetujui '.$r->dimutakhirkanOleh->name : ''))
                    ->placeholder('Belum pernah')
                    ->color(fn (Family $r) => $r->dimutakhirkan_at?->gt(now()->subYear()) ? 'success' : 'warning')
                    ->icon(Heroicon::OutlinedCheckBadge)->columnSpan(2),
                TextEntry::make('data_diubah_at')->label('Data KK terakhir diubah')
                    ->formatStateUsing(fn ($state, Family $r) => $state->translatedFormat('j M Y, H:i').($r->diubahOleh ? ' · '.$r->diubahOleh->name : ''))
                    ->placeholder('-')->icon(Heroicon::OutlinedClock)->columnSpan(2),
                TextEntry::make('notes')->label('Catatan')->columnSpanFull(),
            ]),
            Section::make('Lokasi')->collapsible()->visible($kontak)->schema([
                ViewEntry::make('map')->view('filament.infolists.map-view'),
            ]),
        ]);
    }

    /**
     * Tombol Hapus KK: hanya aktif bila KK kosong (tanpa anggota & riwayat visitasi). Alasan tampil di tooltip;
     * model & database tetap menolak bila keadaan berubah di antara (validasi berlapis).
     */
    public static function hapusAction(DeleteAction $action): DeleteAction
    {
        return $action->label('Hapus KK')
            ->visible(fn () => auth()->user()->peran('super_admin', 'sekretariat'))
            ->disabled(fn (Family $record) => $record->alasanTidakBisaDihapus() !== null)
            ->tooltip(fn (Family $record) => $record->alasanTidakBisaDihapus())
            ->modalDescription(fn (Family $record) => "KK {$record->code} kosong dan akan dihapus permanen.")
            ->using(function (Family $record, DeleteAction $action) {
                try {
                    return $record->delete();
                } catch (\DomainException $e) {
                    Notification::make()->danger()->title('KK tidak bisa dihapus')->body($e->getMessage())->send();
                    $action->halt();
                }
            });
    }

    public static function table(Table $table): Table
    {
        $kontak = auth()->user()?->lihatKontak();

        return $table
            ->defaultSort('code')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('members:id,family_id,name,alias,code'))
            ->searchPlaceholder('Cari ID KK, nama / alias anggota, alamat')
            ->columns([
                TextColumn::make('code')->label('ID KK')->sortable()->searchable(),
                // Cari lewat nama/alias/kode SIB semua anggota KK, bukan hanya kepala keluarga.
                TextColumn::make('head.name')->label('Kepala keluarga')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('members', fn ($m) => $m->search($search)))
                    ->description(function (Family $record, $livewire) {
                        $cari = mb_strtolower(trim((string) $livewire->getTableSearch()));
                        if ($cari === '') {
                            return null;
                        }
                        $cocok = $record->members->filter(fn ($m) => $m->id !== $record->head_member_id && (
                            str_contains(mb_strtolower($m->name), $cari) || str_contains(mb_strtolower((string) $m->alias), $cari)
                            || str_contains(mb_strtolower((string) $m->code), $cari)));

                        return $cocok->isEmpty() ? null : 'Anggota: '.$cocok->pluck('name')->join(', ');
                    }),
                TextColumn::make('address')->label('Alamat')->limit(40)->searchable()->visible($kontak)->wrap()->visibleFrom('md'),
                TextColumn::make('region.name')->label('Wilayah')->sortable(),
                TextColumn::make('members_count')->label('Anggota')->sortable()->visibleFrom('sm'),
                TextColumn::make('phone')->label('HP')->visible($kontak)->toggleable()->visibleFrom('lg'),
                TextColumn::make('geocode_status')->label('Lokasi')->badge()->visible($kontak)->visibleFrom('lg')
                    ->formatStateUsing(fn ($state) => Opsi::label(Opsi::GEOCODE, $state))
                    ->color(fn ($state) => match ($state) {
                        'tepat', 'manual' => 'success', 'perkiraan' => 'warning', 'gagal' => 'danger', default => 'gray'
                    }),
                TextColumn::make('lastVisit.realized_date')->label('Terakhir dikunjungi')->date('d/m/Y')->placeholder('Belum pernah')->visibleFrom('lg'),
                TextColumn::make('dimutakhirkan_at')->label('Dimutakhirkan')->date('d/m/Y')->sortable()->placeholder('Belum pernah')
                    ->color(fn (Family $r) => $r->dimutakhirkan_at?->gt(now()->subYear()) ? 'success' : 'warning')->toggleable(),
                TextColumn::make('data_diubah_at')->label('Data diubah')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('region_id')->label('Wilayah')->multiple()->relationship('region', 'name'),
                SelectFilter::make('geocode_status')->label('Status lokasi')->options(Opsi::GEOCODE),
                SelectFilter::make('wilayah_usulan')->label('Wilayah usulan berbeda')
                    ->options(['ya' => 'Ada usulan wilayah berbeda'])
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereNotNull('suggested_region_id')
                        ->where(fn ($w) => $w->whereNull('region_id')->orWhereColumn('suggested_region_id', '!=', 'region_id')) : $query),
                SelectFilter::make('rapikan')->label('Perlu dirapikan')
                    ->options([
                        'tanpa_kepala' => 'Belum ada kepala keluarga',
                        'kepala_di_kk_lain' => 'Kepala tercatat di KK lain',
                        'kepala_ganda' => 'Lebih dari satu "Kepala Keluarga"',
                        'hubungan_kosong' => 'Ada anggota tanpa hubungan',
                        'kosong' => 'KK tanpa anggota',
                    ])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'tanpa_kepala' => $query->whereNull('head_member_id')->has('members'),
                        'kepala_di_kk_lain' => $query->whereNotNull('head_member_id')
                            ->whereDoesntHave('members', fn ($m) => $m->whereColumn('members.id', 'families.head_member_id')),
                        'kepala_ganda' => $query->whereHas('members', fn ($m) => $m->where('family_relation', 'kepala'), '>', 1),
                        'hubungan_kosong' => $query->whereHas('members', fn ($m) => $m->whereNull('family_relation')),
                        'kosong' => $query->doesntHave('members'),
                        default => $query,
                    }),
                SelectFilter::make('kemutakhiran')->label('Pemutakhiran data')
                    ->options(['belum' => 'Belum pernah dimutakhirkan', 'lama' => 'Lebih dari 1 tahun / belum pernah', 'baru' => 'Dimutakhirkan dalam 1 tahun'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'belum' => $query->whereNull('dimutakhirkan_at'),
                        'lama' => $query->where(fn ($q) => $q->whereNull('dimutakhirkan_at')->orWhere('dimutakhirkan_at', '<', now()->subYear())),
                        'baru' => $query->where('dimutakhirkan_at', '>=', now()->subYear()),
                        default => $query,
                    }),
                SelectFilter::make('kunjungan')->label('Kunjungan')
                    ->options(['lebih12' => 'Belum dikunjungi > 12 bulan'])
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->whereDoesntHave('visits', fn ($v) => $v->where('status', 'selesai')
                        ->where('realized_date', '>=', today()->subMonths(12))) : $query),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('pdf')->label('Buku induk KK')->icon(Heroicon::OutlinedDocumentText)
                    ->url(fn (Family $r) => route('pdf.family', $r), true),
                Action::make('kartu_qr')->label('Kartu QR')->icon(Heroicon::OutlinedQrCode)
                    ->url(fn (Family $r) => route('kartu.qr', ['kk' => $r->id]), true),
                Action::make('gmaps')->label('Google Maps')->icon(Heroicon::OutlinedMapPin)
                    ->visible(fn (Family $record) => $kontak && $record->google_maps_url)
                    ->url(fn (Family $record) => $record->google_maps_url, true),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('geocode')->label('Geocoding ulang')->icon(Heroicon::OutlinedMapPin)
                        ->visible(fn () => auth()->user()->pinManual())
                        ->action(function (Collection $records) {
                            $records->each(fn (Family $f) => GeocodeFamily::dispatch($f->id));
                            Notification::make()->success()->title($records->count().' KK masuk antrean geocoding')
                                ->body('Diproses 1 alamat per detik oleh queue worker.')->send();
                        }),
                    BulkAction::make('terapkan_wilayah')->label('Terapkan wilayah usulan')->icon(Heroicon::OutlinedCheck)
                        ->visible(fn () => auth()->user()->kelolaJemaat())->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $n = 0;
                            $records->each(function (Family $f) use (&$n) {
                                if ($f->suggested_region_id) {
                                    $f->update(['region_id' => $f->suggested_region_id]);
                                    $n++;
                                }
                            });
                            Notification::make()->success()->title("Wilayah {$n} KK diperbarui")->send();
                        }),
                    // Hanya KK kosong (tanpa anggota & riwayat visitasi) yang dihapus; sisanya dilewati dengan alasan.
                    BulkAction::make('hapus_kk_kosong')->label('Hapus KK kosong')->icon(Heroicon::OutlinedTrash)->color('danger')
                        ->visible(fn () => auth()->user()->peran('super_admin', 'sekretariat'))
                        ->requiresConfirmation()
                        ->modalDescription('Hanya KK tanpa anggota (termasuk yang pindah/meninggal) dan tanpa riwayat visitasi yang dihapus. KK lain dilewati.')
                        ->action(function (Collection $records) {
                            $dihapus = 0;
                            $dilewati = [];
                            foreach ($records as $f) {
                                try {
                                    $f->delete();
                                    $dihapus++;
                                } catch (\DomainException $e) {
                                    $dilewati[] = $e->getMessage();
                                }
                            }
                            Notification::make()->title("{$dihapus} KK dihapus")
                                ->body($dilewati ? count($dilewati).' KK dilewati: '.implode(' ', array_slice($dilewati, 0, 5)).(count($dilewati) > 5 ? ' …' : '') : null)
                                ->{$dilewati ? 'warning' : 'success'}()->persistent($dilewati !== [])->send();
                        }),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            MembersRelationManager::class,
            VisitsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFamilies::route('/'),
            'create' => CreateFamily::route('/create'),
            'view' => ViewFamily::route('/{record}'),
            'edit' => EditFamily::route('/{record}/edit'),
        ];
    }
}
