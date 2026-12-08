<?php

namespace App\Filament\Resources\DataUpdates\Pages;

use App\Filament\Resources\DataUpdates\DataUpdateResource;
use App\Models\DataUpdate;
use App\Models\Family;
use App\Models\Member;
use App\Models\Region;
use App\Services\DuplicateFinder;
use App\Support\Opsi;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use App\Services\PemutakhiranService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListDataUpdates extends ListRecords
{
    protected static string $resource = DataUpdateResource::class;

    protected ?string $subheading = 'Kirim link ke tiap keluarga lewat WhatsApp. Keluarga melengkapi datanya sendiri, lalu sekretariat memeriksa dan menyetujui.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('jemaat_baru')->label('Jemaat baru')->icon(Heroicon::OutlinedUserPlus)->color('success')
                ->visible(fn () => auth()->user()->kelolaJemaat())
                ->modalHeading('Link update data untuk jemaat baru')
                ->modalDescription('Cari dulu apakah keluarganya sudah tercatat. Bila belum, isi nama kepala keluarga: KK baru dibuat (status simpatisan) dan keluarga melengkapi sisanya lewat link.')
                ->modalSubmitActionLabel('Buat link')
                ->schema([
                    Select::make('family_id')->label('1. Cari kepala keluarga / KK yang sudah tercatat')
                        ->placeholder('Ketik nama atau ID KK…')
                        ->helperText('Kosongkan bila belum tercatat, lalu isi nama di bawah.')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search) => self::cariKk($search))
                        ->getOptionLabelUsing(fn ($value) => ($f = Family::with('head')->find($value)) ? $f->code.' — '.($f->head?->name ?? '-') : null)
                        ->options(fn (Get $get) => self::mirip((string) $get('name'))->whereNotNull('family_id')
                            ->mapWithKeys(fn (Member $m) => [$m->family_id => $m->family->code.' — '.($m->family->head?->name ?? $m->name)])->all())
                        ->live(),
                    TextInput::make('name')->label('2. Nama kepala keluarga (jemaat baru)')->maxLength(255)
                        ->required(fn (Get $get) => blank($get('family_id')))
                        ->hidden(fn (Get $get) => filled($get('family_id')))
                        ->live(onBlur: true),
                    Placeholder::make('cek')->label('Cek data jemaat')
                        ->visible(fn (Get $get) => filled($get('name')) && blank($get('family_id')))
                        ->content(function (Get $get) {
                            $mirip = self::mirip((string) $get('name'));
                            if ($mirip->isEmpty()) {
                                return new HtmlString('<span style="color:#16a34a">✓ Nama ini belum ada di data jemaat.</span>');
                            }

                            return new HtmlString('<span style="color:#d97706">⚠ Mungkin sudah tercatat:</span><ul style="margin-top:4px">'
                                .$mirip->map(fn (Member $m) => '<li>• '.e($m->name).' — '.e($m->family?->code ?? 'tanpa KK')
                                    .($m->birth_date ? ', lahir '.$m->birth_date->format('d/m/Y') : '').'</li>')->implode('')
                                .'</ul><small>Bila orangnya sama, pilih KK-nya di kolom pencarian atas supaya tidak dobel.</small>');
                        }),
                    Grid::make(3)->hidden(fn (Get $get) => filled($get('family_id')))->schema([
                        Select::make('gender')->label('Kelamin')->options(Opsi::KELAMIN),
                        TextInput::make('phone')->label('No. HP / WA')->tel()->maxLength(20),
                        Select::make('region_id')->label('Wilayah')->options(fn () => Region::orderBy('name')->pluck('name', 'id')),
                    ]),
                ])
                ->action(function (array $data) {
                    $svc = app(PemutakhiranService::class);
                    if ($id = $data['family_id'] ?? null) {
                        $u = $svc->linkUntuk(Family::findOrFail($id));
                    } else {
                        $u = DB::transaction(function () use ($data, $svc) {
                            $f = Family::create(['phone' => $data['phone'] ?? null, 'region_id' => $data['region_id'] ?? null]);
                            $m = Member::create([
                                'name' => trim($data['name']), 'gender' => $data['gender'] ?? null, 'phone' => $data['phone'] ?? null,
                                'family_id' => $f->id, 'family_relation' => 'kepala',
                                'membership_status' => 'simpatisan', 'activity_status' => 'aktif', 'joined_at' => today(),
                                'notes' => 'Didaftarkan sebagai jemaat baru dari menu Pemutakhiran Data '.now()->format('d/m/Y').'.',
                            ]);
                            $f->update(['head_member_id' => $m->id]);

                            return $svc->linkUntuk($f);
                        });
                    }
                    Notification::make()->success()->title('Link siap — kirim lewat WA atau salin link')->send();
                    $this->redirect(DataUpdateResource::getUrl('view', ['record' => $u]));
                }),
            Action::make('buat_massal')->label('Buat link untuk banyak KK')->icon(Heroicon::OutlinedPlus)
                ->visible(fn () => auth()->user()->kelolaJemaat())
                ->modalDescription('Pilih jemaat/KK satu per satu, atau kosongkan untuk semua KK di wilayah. Link hanya dibuat untuk KK yang belum punya link aktif. Setelah itu kirim dengan tombol "Kirim WA".')
                ->modalSubmitActionLabel('Buat link')
                ->schema([
                    Select::make('family_ids')->label('Pilih jemaat / KK (boleh banyak)')
                        ->placeholder('Ketik nama jemaat atau ID KK…')
                        ->helperText('Kosongkan untuk membuat link bagi semua KK (di wilayah yang dipilih).')
                        ->multiple()->searchable()
                        ->getSearchResultsUsing(fn (string $search) => self::cariKk($search))
                        ->getOptionLabelsUsing(fn (array $values) => Family::with('head')->whereKey($values)->get()
                            ->mapWithKeys(fn (Family $f) => [$f->id => $f->code.' — '.($f->head?->name ?? '-')])->all())
                        ->live(),
                    Select::make('region_id')->label('Wilayah')->placeholder('Semua wilayah')
                        ->hidden(fn (Get $get) => filled($get('family_ids')))
                        ->options(fn () => Region::orderBy('name')->pluck('name', 'id')),
                ])
                ->action(function (array $data) {
                    $svc = app(PemutakhiranService::class);
                    $n = 0;
                    $pilih = array_filter((array) ($data['family_ids'] ?? []));
                    Family::query()->visibleTo(auth()->user())->has('members')
                        ->when($pilih, fn ($q) => $q->whereKey($pilih), fn ($q) => $q->when($data['region_id'] ?? null, fn ($q, $r) => $q->where('region_id', $r)))
                        ->whereDoesntHave('dataUpdates', fn ($q) => $q->aktif())
                        ->each(function (Family $f) use ($svc, &$n) {
                            $svc->linkUntuk($f);
                            $n++;
                        });
                    $sudah = $pilih ? count($pilih) - $n : 0;
                    Notification::make()->success()->title("{$n} link baru dibuat")
                        ->body($sudah > 0 ? "{$sudah} KK lain sudah punya link aktif (tidak dibuat ulang)." : null)->send();
                }),
        ];
    }

    /** Pencarian KK menurut ID KK atau nama/alias anggota (untuk kolom "Cari kepala keluarga"). */
    public static function cariKk(string $search): array
    {
        $s = trim($search);
        if (mb_strlen($s) < 2) {
            return [];
        }

        return Family::query()->visibleTo(auth()->user())->with('head')
            ->where(fn ($q) => $q->where('code', 'like', "%{$s}%")
                ->orWhereHas('members', fn ($m) => $m->where('name', 'like', "%{$s}%")->orWhere('alias', 'like', "%{$s}%")))
            ->orderBy('code')->limit(30)->get()
            ->mapWithKeys(function (Family $f) use ($s) {
                // Bila yang cocok anggota (bukan kepala), tampilkan namanya supaya jelas.
                $anggota = $f->members()->where('name', 'like', "%{$s}%")->whereKeyNot($f->head_member_id)->value('name');

                return [$f->id => $f->code.' — '.($f->head?->name ?? '-').($anggota ? " (anggota: {$anggota})" : '')];
            })->all();
    }

    /** Jemaat yang namanya mirip (cek sebelum membuat KK baru). */
    public static function mirip(string $nama): Collection
    {
        $norm = DuplicateFinder::normalize($nama);
        $kata = collect(explode(' ', $norm))->filter(fn ($k) => strlen($k) >= 3);
        if ($kata->isEmpty()) {
            return collect();
        }

        return Member::query()->with('family.head')
            ->where(fn ($q) => $kata->each(fn ($k) => $q->orWhere('name', 'like', "%{$k}%")))
            ->limit(300)->get()
            ->filter(function (Member $m) use ($norm) {
                $n = DuplicateFinder::normalize($m->name);

                return DuplicateFinder::similar($n, $norm) || str_contains($n, $norm) || str_contains($norm, $n);
            })->take(8)->values();
    }

    /** Dipanggil saat tombol "Kirim WA" diklik (WA terbuka di tab baru). */
    public function tandaiTerkirim(int $id): void
    {
        DataUpdateResource::getEloquentQuery()->whereKey($id)->update(['sent_at' => now()]);
    }
}
