<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AbsenController;
use App\Models\ActivitySession;
use App\Models\Attendance;
use App\Models\Guest;
use App\Models\User;
use App\Models\Member;
use App\Services\GuestCheckin;
use App\Services\GuestConverter;
use App\Support\Opsi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * API untuk aplikasi Android absensi (token Sanctum).
 * Logika sesi, sinkronisasi, dan KU I/KU II memakai AbsenController yang sama dengan /absen.
 */
class AbsenApiController extends AbsenController
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
            'device' => 'nullable|string|max:100',
        ]);
        $login = mb_strtolower(trim($data['username']));
        $kolom = (str_contains($login, '@') || ! Schema::hasColumn('users', 'username')) ? 'email' : 'username';
        $user = User::where($kolom, $login)->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['username' => 'Username atau password salah.']);
        }
        if (! $user->is_active || ! $user->kelolaKehadiran()) {
            throw ValidationException::withMessages(['username' => 'Akun ini tidak memiliki akses absensi.']);
        }

        $token = $user->createToken($data['device'] ?? 'android', ['absensi'])->plainTextToken;

        return response()->json(['token' => $token] + $this->profil($user));
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(['ok' => true]);
    }

    /** Ganti password akun sendiri. Token login di HP lain dicabut; HP ini tetap masuk. */
    public function gantiPassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ], [
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
            'password.different' => 'Password baru harus berbeda dari password lama.',
        ], ['password' => 'password baru']);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Password lama salah.']);
        }

        $user->forceFill(['password' => Hash::make($data['password'])])->save();

        $token = $user->currentAccessToken();
        $user->tokens()->when($token instanceof PersonalAccessToken, fn ($q) => $q->whereKeyNot($token->getKey()))->delete();

        return response()->json(['ok' => true]);
    }

    /** Profil + konfigurasi layar absensi (jenis ibadah, kebaktian). */
    public function me(Request $request)
    {
        $this->authorizeStaff();

        return response()->json($this->profil($request->user()));
    }

    public function openSession(Request $request)
    {
        $session = $this->bukaSesi($request);

        return response()->json([
            'id' => $session->id,
            'count_only' => $session->isCountOnly(),
            'manual_count' => $session->manual_count,
            'guest_url' => route('tamu.create', ['sesi' => $session->qr_token]),
        ]);
    }

    /** Versi ringan dari data(): hanya daftar hadir, untuk penyegaran berkala antar-petugas. */
    public function present(ActivitySession $session)
    {
        $this->authorizeSession($session);

        return response()->json([
            'present' => $session->attendances()->whereNotNull('member_id')->get(['member_id', 'checked_in_at'])
                ->mapWithKeys(fn (Attendance $a) => [$a->member_id => $a->checked_in_at?->toIso8601String()]),
            'guests' => $session->attendances()->whereNotNull('guest_id')->with('guest:id,name')->get()
                ->map(fn (Attendance $a) => ['id' => $a->id, 'name' => $a->guest?->name, 'at' => $a->checked_in_at?->toIso8601String()])->values(),
            'others' => $this->otherKebaktian($session),
            'manual_count' => $session->manual_count,
        ]);
    }

    /** Cari tamu lama (belum jadi jemaat) lewat nama atau nomor HP. */
    public function searchGuests(Request $request)
    {
        $this->authorizeStaff();
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $digits = preg_replace('/\D/', '', $q);

        return response()->json(Guest::query()->whereNull('converted_member_id')
            ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', '%'.ltrim($digits, '0').'%')))
            ->withCount('attendances')->orderByDesc('updated_at')->limit(15)->get()
            ->map(fn (Guest $g) => [
                'id' => $g->id, 'name' => $g->name, 'city' => $g->city,
                'phone' => $g->phone ? '…'.substr($g->phone, -4) : null,
                'visits' => $g->attendances_count,
            ]));
    }

    /** Tamu hadir: tamu lama (guest_id) atau tamu baru (isian form). */
    public function addGuest(Request $request, ActivitySession $session, GuestCheckin $checkin)
    {
        $this->authorizeSession($session);
        if ($request->filled('guest_id')) {
            $guest = Guest::whereNull('converted_member_id')->findOrFail($request->integer('guest_id'));
            $checkin->attend($guest, $session);

            return response()->json(['ok' => true, 'name' => $guest->name, 'baru' => false]);
        }
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'city' => 'nullable|string|max:255',
            'came_with' => 'nullable|string|max:255',
            'source' => 'nullable|in:'.implode(',', array_keys(Opsi::SUMBER_INFO)),
            'origin_church' => 'nullable|string|max:255',
            'consent_contact' => 'nullable|boolean',
            'jadikan_jemaat' => 'nullable|boolean',
        ]);
        $jadikan = (bool) ($data['jadikan_jemaat'] ?? false);
        abort_if($jadikan && ! $request->user()->can('create', Member::class), 403, 'Anda tidak boleh menambah jemaat.');
        unset($data['jadikan_jemaat']);
        [$guest, $baru] = $checkin->record($data, $session);

        // Centang "masukkan ke data jemaat": langsung jadi jemaat simpatisan dengan KK baru (dilengkapi nanti di web).
        $member = null;
        if ($jadikan && ! $guest->converted_member_id) {
            $member = app(GuestConverter::class)->convert($guest, ['new_family_address' => $guest->city, 'membership_status' => 'simpatisan']);
        }

        return response()->json(['ok' => true, 'name' => $guest->name, 'baru' => $baru, 'member_code' => $member?->code]);
    }

    private function profil(User $user): array
    {
        $types = $this->allowedTypes($user);

        return [
            'user' => ['id' => $user->id, 'name' => $user->name],
            'church' => config('sij.church_name'),
            'today' => today()->toDateString(),
            'kebaktian' => array_keys(config('sij.kebaktian', [])),
            'types' => $types->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'count_only' => (bool) $t->count_only, 'umum' => (bool) $t->is_general_worship,
            ])->values(),
            'akses' => JemaatApiController::akses($user),
            'opsi' => JemaatApiController::opsi(),
            'sumber' => collect(Opsi::SUMBER_INFO)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
        ];
    }
}
