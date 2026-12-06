<?php

namespace App\Services;

use App\Models\ActivitySession;
use App\Models\Attendance;
use App\Models\Guest;
use App\Models\User;
use App\Notifications\NewGuestNotification;
use App\Support\Telepon;
use Illuminate\Support\Facades\Notification;

/** Catat tamu + kehadirannya. Dipakai form tamu web dan aplikasi Android. */
class GuestCheckin
{
    /** @return array{0: Guest, 1: bool} [tamu, apakah tamu baru] */
    public function record(array $data, ?ActivitySession $session): array
    {
        // Tamu yang sama (nomor HP sama) datang lagi: catat sebagai kunjungan berikutnya.
        $hp = Telepon::e164($data['phone'] ?? null);
        $guest = $hp ? Guest::where('phone', $hp)->whereNull('converted_member_id')->first() : null;
        $baru = ! $guest;
        if ($baru) {
            $guest = Guest::create(collect($data)->except('sesi')->all() + ['consent_contact' => (bool) ($data['consent_contact'] ?? false)]);
        }

        if ($session) {
            $this->attend($guest, $session);
        }

        if ($baru) {
            $penerima = User::role(['sekretariat', 'pendeta'])->where('is_active', true)->get();
            Notification::send($penerima, new NewGuestNotification($guest));
        }

        return [$guest, $baru];
    }

    public function attend(Guest $guest, ActivitySession $session): Attendance
    {
        return Attendance::firstOrCreate(['activity_session_id' => $session->id, 'guest_id' => $guest->id],
            ['checked_in_at' => now(), 'method' => auth()->check() ? 'petugas' : 'qr', 'user_id' => auth()->id()]);
    }
}
