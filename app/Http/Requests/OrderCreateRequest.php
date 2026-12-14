<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\DTO\OrderCreateDTO;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Car;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->isOperator();
    }

    protected function prepareForValidation(): void
    {
        $plate = $this->input('plate_number');

        if (is_string($plate)) {
            $this->merge(['plate_number' => Car::normalizePlateNumber($plate)]);
        }
    }

    public function rules(): array
    {
        return [
            'plate_number' => ['required', 'string', 'max:32', 'regex:'.Car::PLATE_PATTERN],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'washer_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->where('role', UserRole::WASHER->value)
                    ->where('region_id', (int) $this->user()->region_id)
                    ->where('is_active', true),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'plate_number.required' => 'Avtomobil davlat raqamini tanlang yoki kiriting.',
            'plate_number.regex' => 'Davlat raqami faqat lotin harflari va raqamlardan iborat bo\'lishi kerak.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $plate = $this->input('plate_number');

            if (is_string($plate) && $plate !== '') {
                $hasActiveOrder = Order::query()
                    ->where('plate_number', $plate)
                    ->whereIn('status', [OrderStatus::NEW->value, OrderStatus::IN_PROGRESS->value])
                    ->exists();

                if ($hasActiveOrder) {
                    $validator->errors()->add('plate_number', "Ushbu avtomobil ({$plate}) uchun allaqachon faol zakaz mavjud.");
                }
            }

            if (empty($this->user()?->region_id)) {
                $validator->errors()->add('region_id', 'Foydalanuvchiga filial biriktirilmagan.');
            }
        });
    }

    public function toDto(): OrderCreateDTO
    {
        // Zakas yaratuvchining region_id si har doim o'zining region_id siga teng bo'ladi
        $user = $this->user();

        return new OrderCreateDTO(
            plateNumber: (string) $this->validated('plate_number'),
            categoryId: (int) $this->validated('category_id'),
            operatorId: (int) $user->id,
            washerId: (int) $this->validated('washer_id'),
            regionId: (int) $user->region_id,
        );
    }
}
