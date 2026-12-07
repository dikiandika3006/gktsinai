<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Pembaruan aplikasi Android (publik: APK bukan data rahasia, dan aplikasi lama mungkin belum login). */
class AppReleaseController extends Controller
{
    /** ?current=<versionCode terpasang>. "mandatory" = ada versi wajib yang lebih baru dari versi terpasang. */
    public function latest(Request $request)
    {
        $current = $request->integer('current');
        $r = AppRelease::latestActive();
        if (! $r) {
            return response()->json(['available' => false]);
        }

        return response()->json([
            'available' => $r->version_code > $current,
            'version_code' => $r->version_code,
            'version_name' => $r->version_name,
            'notes' => $r->notes,
            'size' => $r->size,
            'sha256' => $r->sha256,
            'mandatory' => AppRelease::active()->where('is_mandatory', true)->where('version_code', '>', $current)->exists(),
            'url' => route('app.download', $r),
            'date' => $r->created_at?->toDateString(),
            'time' => $r->created_at?->format('H:i'),
        ]);
    }

    public function download(AppRelease $release)
    {
        abort_unless($release->is_active || auth()->user()?->peran('super_admin'), 404);
        abort_unless(Storage::disk(AppRelease::DISK)->exists($release->path), 404, 'File APK tidak ditemukan.');

        return Storage::disk(AppRelease::DISK)->download(
            $release->path,
            "gktsinai-absensi-{$release->version_name}.apk",
            ['Content-Type' => 'application/vnd.android.package-archive'],
        );
    }
}
