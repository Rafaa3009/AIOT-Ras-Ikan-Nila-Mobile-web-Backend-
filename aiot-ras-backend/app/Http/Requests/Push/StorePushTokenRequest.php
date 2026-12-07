<?php

namespace App\Http\Requests\Push;

use App\Models\PushToken;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePushTokenRequest extends FormRequest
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
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['required', 'string', Rule::in(PushToken::platforms())],
            'device_label' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'token.required' => 'Token perangkat wajib diisi.',
            'token.string' => 'Token perangkat harus berupa teks.',
            'token.max' => 'Token perangkat maksimal 512 karakter.',
            'platform.required' => 'Platform perangkat wajib diisi.',
            'platform.in' => 'Platform perangkat harus android, ios, atau web.',
            'device_label.string' => 'Label perangkat harus berupa teks.',
            'device_label.max' => 'Label perangkat maksimal 100 karakter.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'token' => 'token perangkat',
            'platform' => 'platform',
            'device_label' => 'label perangkat',
        ];
    }
}
