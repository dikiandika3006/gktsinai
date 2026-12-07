<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mengisi data_diubah_at & data_diubah_oleh setiap kali kolom data (bukan kolom sistem) berubah.
 * Model memakai konstanta KOLOM_SISTEM untuk kolom yang tidak dihitung sebagai perubahan data.
 */
trait TandaDataDiubah
{
    protected static function bootTandaDataDiubah(): void
    {
        static::saving(function ($model) {
            $abai = array_merge(static::KOLOM_SISTEM, ['created_at', 'updated_at', 'data_diubah_at', 'data_diubah_oleh']);
            if (! $model->exists || array_diff(array_keys($model->getDirty()), $abai)) {
                $model->tandaiDiubah();
            }
        });
    }

    public function tandaiDiubah(): static
    {
        $this->data_diubah_at = now();
        $this->data_diubah_oleh = auth()->id();

        return $this;
    }

    public function diubahOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'data_diubah_oleh');
    }
}
