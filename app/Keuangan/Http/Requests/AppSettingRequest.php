<?php

namespace App\Keuangan\Http\Requests;

use App\Keuangan\Services\AppSettingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppSettingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            ...collect(AppSettingService::CASH_KEYS)
                ->mapWithKeys(fn (string $key) => [$key => ['sometimes', 'nullable', 'integer', Rule::exists('cash_accounts', 'id')]])
                ->all(),
            ...collect(AppSettingService::TEXT_KEYS)
                ->mapWithKeys(fn (string $key) => [$key => ['sometimes', 'nullable', 'string', 'max:100']])
                ->all(),
        ];
    }

    public function messages(): array
    {
        return collect(AppSettingService::CASH_KEYS)
            ->mapWithKeys(fn (string $key) => ["{$key}.exists" => 'Kas/rekening yang dipilih tidak ditemukan.'])
            ->all();
    }
}
