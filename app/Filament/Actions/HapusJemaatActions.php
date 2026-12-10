<?php

namespace App\Filament\Actions;

use App\Filament\Resources\Members\MemberResource;
use App\Models\Member;
use App\Services\DuplicateFinder;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/** Hapus jemaat & gabungkan data dobel. Hanya Super Admin dan Sekretariat. */
class HapusJemaatActions
{
    private static function boleh(): bool
    {
        return (bool) auth()->user()?->peran('super_admin', 'sekretariat');
    }

    /** Riwayat yang ikut hilang bila jemaat dihapus (bukan digabung). */
    public static function riwayat(Member $m): array
    {
        $hitung = [
            'kehadiran' => DB::table('attendances')->where('member_id', $m->id)->count(),
            'kunjungan' => DB::table('visits')->where('member_id', $m->id)->count(),
            'peristiwa (baptis/sidi/nikah)' => DB::table('member_events')->where('member_id', $m->id)->count(),
            'komisi' => DB::table('commission_members')->where('member_id', $m->id)->count(),
            'jadwal pelayanan' => DB::table('service_assignments')->where('member_id', $m->id)->count(),
        ];

        return array_filter($hitung);
    }

    /** Gabungkan jemaat ini ke jemaat lain (data dobel). Riwayat pindah, data kosong diisi, lalu yang ini dihapus. */
    public static function gabungkan(): Action
    {
        return Action::make('gabungkan')->label('Gabungkan (data dobel)')->icon(Heroicon::OutlinedArrowsPointingIn)->color('warning')
            ->visible(fn () => self::boleh())
            ->modalHeading(fn (Member $record) => 'Gabungkan '.$record->name.' ('.$record->code.')')
            ->modalDescription('Pilih data jemaat yang benar (yang disimpan). Riwayat kehadiran, kunjungan, peristiwa, komisi, dan pelayanan dari data ini dipindah ke sana; '
                .'kolom yang kosong di sana diisi dari data ini. Setelah itu data ini dihapus.')
            ->modalSubmitActionLabel('Gabungkan')
            ->schema([
                Select::make('simpan_id')->label('Simpan sebagai')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search, Member $record) => Member::query()->whereKeyNot($record->id)
                        ->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('alias', 'like', "%$search%")->orWhere('code', 'like', "%$search%"))
                        ->with('family:id,code')->limit(20)->get()
                        ->mapWithKeys(fn (Member $m) => [$m->id => self::labelPilihan($m)]))
                    ->getOptionLabelUsing(fn ($value) => ($m = Member::with('family:id,code')->find($value)) ? self::labelPilihan($m) : null)
                    ->options(fn (Member $record) => app(DuplicateFinder::class)->candidatesFor($record->name, $record->birth_date?->toDateString(), $record->id)
                        ->merge(Member::query()->whereKeyNot($record->id)->where('name', 'like', strtok(trim($record->name), ' ').'%')->with('family:id,code')->limit(10)->get())
                        ->unique('id')->mapWithKeys(fn (Member $m) => [$m->id => self::labelPilihan($m)]))
                    ->helperText('Kemungkinan dobel ditampilkan lebih dulu; ketik nama, alias, atau kode untuk mencari yang lain.'),
            ])
            ->action(function (Member $record, array $data, $livewire) {
                $simpan = Member::findOrFail($data['simpan_id']);
                abort_if($simpan->is($record), 422);
                $kode = $record->code;
                $simpan = app(DuplicateFinder::class)->merge($simpan, $record);
                Notification::make()->success()->title("$kode digabung ke {$simpan->code} ({$simpan->name})")->send();
                $livewire->redirect(MemberResource::getUrl('view', ['record' => $simpan]));
            });
    }

    private static function labelPilihan(Member $m): string
    {
        return $m->name.' · '.$m->code.' · '.($m->family?->code ?? 'tanpa KK').($m->birth_date ? ' · lahir '.$m->birth_date->format('d/m/Y') : '');
    }

    /** Hapus permanen, dengan peringatan riwayat yang ikut hilang. */
    public static function hapus(): DeleteAction
    {
        return DeleteAction::make()->label('Hapus jemaat')
            ->visible(fn () => self::boleh())
            ->modalHeading(fn (Member $record) => 'Hapus '.$record->name.' ('.$record->code.')?')
            ->modalDescription(function (Member $record) {
                $r = self::riwayat($record);
                $teks = $r ? 'Riwayat yang ikut terhapus: '.collect($r)->map(fn ($n, $k) => "$n $k")->join(', ').'. ' : 'Belum ada riwayat yang tercatat. ';

                return $teks.'Tidak bisa dibatalkan. Kalau ini data dobel, pakai "Gabungkan (data dobel)" agar riwayatnya tidak hilang. '
                    .'Kalau jemaat pindah atau meninggal, ubah status keanggotaannya saja.';
            })
            ->successRedirectUrl(MemberResource::getUrl());
    }
}
