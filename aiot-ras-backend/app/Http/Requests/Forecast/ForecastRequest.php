<?php

namespace App\Http\Requests\Forecast;

use App\Support\SensorParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ForecastRequest extends FormRequest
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
        $maxHorizon = max(1, (int) config('forecast.horizon_hours', 6));

        return [
            'horizon_hours' => ['nullable', 'integer', 'min:1', "max:{$maxHorizon}"],
            'parameters' => ['nullable', 'array', 'min:1', 'max:'.count(SensorParameter::all())],
            'parameters.*' => ['string', 'distinct', Rule::in(SensorParameter::all())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'horizon_hours.integer' => 'Horizon prediksi harus berupa bilangan bulat.',
            'horizon_hours.min' => 'Horizon prediksi minimal 1 jam.',
            'horizon_hours.max' => 'Horizon prediksi melebihi batas yang diizinkan.',
            'parameters.array' => 'Daftar parameter harus berupa larik.',
            'parameters.min' => 'Pilih minimal satu parameter.',
            'parameters.*.in' => 'Parameter sensor tidak valid.',
            'parameters.*.distinct' => 'Parameter tidak boleh dipilih lebih dari sekali.',
        ];
    }
}
