<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** Satu versi APK aplikasi Android. File disimpan di disk "local" (storage/app/private/apk), tidak bisa diakses langsung. */
class AppRelease extends Model
{
    public const DISK = 'local';

    public const DIR = 'apk';

    protected $fillable = ['version_code', 'version_name', 'notes', 'is_mandatory', 'is_active', 'path', 'size', 'sha256', 'uploaded_by'];

    protected function casts(): array
    {
        return ['version_code' => 'integer', 'is_mandatory' => 'boolean', 'is_active' => 'boolean', 'size' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (AppRelease $r) => Storage::disk(self::DISK)->delete($r->path));
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public static function latestActive(): ?self
    {
        return static::active()->orderByDesc('version_code')->first();
    }

    /** Hitung ukuran & sidik jari file (dipakai aplikasi untuk memastikan unduhan utuh). */
    public function fillFileInfo(): void
    {
        $disk = Storage::disk(self::DISK);
        $this->size = $disk->size($this->path);
        $this->sha256 = hash_file('sha256', $disk->path($this->path));
    }

    /** Nama file hasil build: "gktsinai-absensi-v1.57-c57-release.apk" → [57, "1.57"]. */
    public static function guessFromFilename(string $name): array
    {
        if (preg_match('/-v([\d.]+)-c(\d+)(?:-release)?(?: ?\(\d+\))?\.apk$/i', $name, $m)) {
            return [(int) $m[2], $m[1]];
        }

        return [null, null];
    }
}
