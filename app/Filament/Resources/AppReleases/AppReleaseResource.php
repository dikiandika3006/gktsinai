<?php

namespace App\Filament\Resources\AppReleases;

use App\Filament\Resources\AppReleases\Pages\ManageAppReleases;
use App\Models\AppRelease;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Versi APK aplikasi Android: diunggah di sini, diunduh dari menu About di aplikasi. */
class AppReleaseResource extends Resource
{
    protected static ?string $model = AppRelease::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static string|\UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $slug = 'aplikasi-android';

    protected static ?int $navigationSort = 90;

    protected static ?string $modelLabel = 'Versi Aplikasi Android';

    protected static ?string $pluralModelLabel = 'Aplikasi Android';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->peran('super_admin');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            FileUpload::make('path')->label('File APK (release)')->columnSpanFull()
                ->disk(AppRelease::DISK)->directory(AppRelease::DIR)->visibility('private')
                ->maxSize(153600)->required()->visibleOn('create')
                ->helperText('Pakai APK release (ditandatangani kunci release). Versi otomatis terisi dari nama file hasil build.')
                ->rule(fn () => function (string $attribute, $value, $fail) {
                    $name = $value instanceof TemporaryUploadedFile ? $value->getClientOriginalName() : (string) $value;
                    if (! str_ends_with(strtolower($name), '.apk')) {
                        $fail('File harus berformat .apk.');
                    }
                })
                ->live()
                ->afterStateUpdated(function ($state, Set $set) {
                    $file = is_array($state) ? reset($state) : $state;
                    if ($file instanceof TemporaryUploadedFile) {
                        [$code, $name] = AppRelease::guessFromFilename($file->getClientOriginalName());
                        if ($code) {
                            $set('version_code', $code);
                            $set('version_name', $name);
                        }
                    }
                }),
            TextInput::make('version_code')->label('Kode versi')->numeric()->required()
                ->unique(ignoreRecord: true)->disabledOn('edit')
                ->minValue(fn (string $operation) => $operation === 'create' ? (AppRelease::max('version_code') ?? 1) + 1 : null)
                ->helperText(fn () => 'Harus lebih besar dari versi terakhir ('.(AppRelease::max('version_code') ?? 1).').'),
            TextInput::make('version_name')->label('Nama versi')->required()->maxLength(50)->disabledOn('edit'),
            Textarea::make('notes')->label('Catatan perubahan')->rows(4)->columnSpanFull()
                ->helperText('Tampil di aplikasi saat ada pembaruan. Satu poin per baris.'),
            Toggle::make('is_mandatory')->label('Wajib update')
                ->helperText('Aplikasi versi lama tidak bisa dipakai sebelum diperbarui.'),
            Toggle::make('is_active')->label('Aktif (ditawarkan ke aplikasi)')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('version_code', 'desc')
            ->columns([
                TextColumn::make('version_name')->label('Versi')->weight('bold')
                    ->description(fn (AppRelease $r) => 'Kode '.$r->version_code),
                TextColumn::make('notes')->label('Catatan')->limit(80)->wrap()->placeholder('-'),
                IconColumn::make('is_mandatory')->label('Wajib')->boolean(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('size')->label('Ukuran')->formatStateUsing(fn ($state) => Number::fileSize((int) $state, 1)),
                TextColumn::make('uploader.name')->label('Diunggah oleh')->placeholder('-')
                    ->description(fn (AppRelease $r) => $r->created_at?->translatedFormat('d M Y H:i')),
            ])
            ->recordActions([
                Action::make('unduh')->label('Unduh')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->url(fn (AppRelease $r) => route('app.download', $r), true),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAppReleases::route('/')];
    }
}
