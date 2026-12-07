<?php

namespace App\Http\Requests\Pond;

use App\Models\Pond;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePondRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'control_mode' => ['nullable', 'string', Rule::in([Pond::MODE_AUTO, Pond::MODE_MANUAL])],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama kolam wajib diisi.',
            'name.string' => 'Nama kolam harus berupa teks.',
            'name.max' => 'Nama kolam maksimal 255 karakter.',
            'location.string' => 'Lokasi harus berupa teks.',
            'location.max' => 'Lokasi maksimal 255 karakter.',
            'latitude.numeric' => 'Latitude harus berupa angka.',
            'latitude.between' => 'Latitude harus berada di antara -90 dan 90.',
            'latitude.required_with' => 'Latitude dan longitude harus diisi bersama atau dikosongkan bersama.',
            'longitude.numeric' => 'Longitude harus berupa angka.',
            'longitude.between' => 'Longitude harus berada di antara -180 dan 180.',
            'longitude.required_with' => 'Latitude dan longitude harus diisi bersama atau dikosongkan bersama.',
            'control_mode.in' => 'Mode kontrol tidak valid.',
            'is_active.boolean' => 'Status aktif tidak valid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama kolam',
            'location' => 'lokasi',
            'latitude' => 'latitude',
            'longitude' => 'longitude',
            'control_mode' => 'mode kontrol',
            'is_active' => 'status aktif',
        ];
    }
}
