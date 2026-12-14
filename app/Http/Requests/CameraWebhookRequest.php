<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Car;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class CameraWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $plate = $this->input('plate_number')
            ?? $this->input('plate')
            ?? $this->input('license_plate')
            ?? $this->input('car_number');

        if (is_string($plate)) {
            $this->merge(['plate_number' => Car::normalizePlateNumber($plate)]);
        }
    }

    public function rules(): array
    {
        return [
            'plate_number' => ['required', 'string', 'max:32', 'regex:'.Car::PLATE_PATTERN],
            'camera_id' => ['nullable', 'string', 'max:64'],
            'detected_at' => ['nullable'],
        ];
    }

    public function messages(): array
    {
        return [
            'plate_number.required' => 'Avtomobil davlat raqami majburiy (plate_number yoki plate).',
            'plate_number.regex' => 'Davlat raqami faqat lotin harflari va raqamlardan iborat bo\'lishi kerak.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'status' => 'error',
            'message' => 'Validatsiya xatosi.',
            'errors' => $validator->errors(),
        ], Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
