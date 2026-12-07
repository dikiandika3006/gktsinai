<?php

namespace App\Keuangan\Http\Requests;

use App\Keuangan\Enums\CategoryNature;
use App\Keuangan\Enums\CategoryType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Kode dibuat otomatis oleh server (CategoryCodeGenerator) dan terkunci setelah dibuat.
            'name' => ['required', 'string', 'max:255'],
            'group' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(CategoryType::class)],
            'nature' => ['required', Rule::enum(CategoryNature::class)],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ];
    }
}
