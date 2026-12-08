<?php

namespace App\Filament\Resources\Visits\Pages;

use App\Filament\Resources\Visits\VisitResource;
use App\Models\Family;
use App\Models\Member;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitReport;
use App\Support\Opsi;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class ListVisits extends ListRecords
{
    protected static string $resource = VisitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->catatLangsung(),
            CreateAction::make()->label('Jadwalkan kunjungan'),
        ];
    }

    /** Kunjungan yang sudah terjadi tanpa dijadwalkan: buat jadwal (selesai) + laporannya sekaligus. */
    protected function catatLangsung(): Action
    {
        return Action::make('catat')->label('Catat kunjungan')->icon(Heroicon::OutlinedPencilSquare)->color('success')
            ->visible(fn () => auth()->user()->can('create', Visit::class))
            ->modalHeading('Catat kunjungan yang sudah dilakukan')
            ->modalDescription('Jadwal langsung berstatus selesai beserta laporannya.')
            ->modalWidth('3xl')
            ->schema([
                Grid::make(3)->schema([
                    Select::make('family_id')->label('KK yang dikunjungi')->required()->columnSpan(2)
                        ->options(fn () => Family::visibleTo(auth()->user())->with('head')->get()
                            ->mapWithKeys(fn ($f) => [$f->id => $f->display_name]))
                        ->searchable()->live(),
                    Select::make('type')->label('Jenis')->options(Opsi::JENIS_VISITASI)->default('rutin')->required(),
                    DatePicker::make('realized_date')->label('Tanggal kunjungan')->default(today())->maxDate(today())->required(),
                    Select::make('team')->label('Tim yang berkunjung')->multiple()->columnSpan(2)
                        ->options(fn () => User::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                        ->default([auth()->id()])->searchable(),
                ]),
                CheckboxList::make('attendee_member_ids')->label('Anggota KK yang hadir')
                    ->options(fn (Get $get) => $get('family_id')
                        ? Member::query()->tercatat()->where('family_id', $get('family_id'))->kepalaDulu()->pluck('name', 'id')->all() : [])
                    ->visible(fn (Get $get) => (bool) $get('family_id'))
                    ->columns(3)->bulkToggleable(),
                Textarea::make('attendees')->label('Yang hadir lainnya (kerabat, tamu)')->rows(2),
                Textarea::make('conversation')->label('Pokok percakapan')->rows(3),
                Grid::make(2)->schema([
                    Textarea::make('prayer_points')->label('Pokok doa')->rows(2),
                    Textarea::make('follow_up')->label('Tindak lanjut')->rows(2),
                ]),
                Toggle::make('is_confidential')->label('Rahasia (hanya pendeta & penulis)'),
            ])
            ->action(function (array $data) {
                DB::transaction(function () use ($data) {
                    $v = Visit::create([
                        'family_id' => $data['family_id'],
                        'type' => $data['type'],
                        'planned_date' => $data['realized_date'],
                        'realized_date' => $data['realized_date'],
                        'status' => 'selesai',
                    ]);
                    $v->team()->sync($data['team'] ?: [auth()->id()]);
                    VisitReport::create([
                        'visit_id' => $v->id,
                        'user_id' => auth()->id(),
                        'attendee_member_ids' => $data['attendee_member_ids'] ?? [],
                        'attendees' => $data['attendees'] ?? null,
                        'conversation' => $data['conversation'] ?? null,
                        'prayer_points' => $data['prayer_points'] ?? null,
                        'follow_up' => $data['follow_up'] ?? null,
                        'is_confidential' => (bool) ($data['is_confidential'] ?? false),
                    ]);
                });
                Notification::make()->success()->title('Kunjungan dan laporannya tersimpan')->send();
            });
    }
}
