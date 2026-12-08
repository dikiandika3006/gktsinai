<?php

namespace App\Filament\Resources\Families\Pages;

use App\Filament\Resources\Families\FamilyResource;
use App\Models\Family;
use App\Models\Member;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateFamily extends CreateRecord
{
    protected static string $resource = FamilyResource::class;

    /** KK dibuat bersama anggota yang diisi di tabel "Anggota keluarga". */
    protected function handleRecordCreation(array $data): Model
    {
        $anggota = collect($data['anggota_baru'] ?? [])->filter(fn ($a) => filled($a['name'] ?? null));
        unset($data['anggota_baru']);

        return DB::transaction(function () use ($data, $anggota) {
            /** @var Family $kk */
            $kk = parent::handleRecordCreation($data);

            $kepala = null;
            foreach ($anggota as $a) {
                $m = Member::create([
                    'family_id' => $kk->id,
                    'name' => trim($a['name']),
                    'family_relation' => $a['family_relation'] ?? null,
                    'gender' => $a['gender'] ?? null,
                    'birth_date' => $a['birth_date'] ?? null,
                    'phone' => $a['phone'] ?? null,
                    'membership_status' => $a['membership_status'] ?? 'simpatisan',
                    'activity_status' => 'aktif',
                ]);
                if (! $kepala && $m->family_relation === 'kepala') {
                    $kepala = $m;
                }
            }

            if ($kepala) {
                $kk->update(['head_member_id' => $kepala->id]);
            }

            return $kk;
        });
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        $n = $this->record->members()->count();

        return 'KK '.$this->record->code.' dibuat'.($n ? " dengan {$n} anggota" : '');
    }
}
