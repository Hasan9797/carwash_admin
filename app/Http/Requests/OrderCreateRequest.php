<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\DTO\OrderCreateDTO;
use App\Enums\OrderStatus;
use App\Models\Car;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class OrderCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->isOperator();
    }

    public function rules(): array
    {
        return [
            'plate_mode' => ['required', 'string', 'in:camera,manual'],
            'car_id' => ['nullable', 'required_if:plate_mode,camera', 'exists:cars,id'],
            'plate_number' => ['nullable', 'required_if:plate_mode,manual', 'string', 'max:32'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'washer_id' => ['required', 'integer', 'exists:users,id'],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $mode = $this->input('plate_mode');
            $normalizedPlate = '';

            if ($mode === 'camera') {
                $carId = $this->input('car_id');
                if (empty($carId)) {
                    $validator->errors()->add('car_id', 'Kameradan o\'tgan mashinani tanlang.');
                } else {
                    $car = Car::find($carId);
                    if ($car) {
                        $normalizedPlate = $car->plate_number;
                        if (Order::query()->where('car_id', $car->id)->exists()) {
                            $validator->errors()->add('car_id', 'Ushbu kamera yozuvi bo\'yicha allaqachon zakaz ochilgan.');
                        }
                    }
                }
            }

            if ($mode === 'manual') {
                $rawPlate = trim((string) $this->input('plate_number'));
                if ($rawPlate === '') {
                    $validator->errors()->add('plate_number', 'Avtomobil davlat raqamini qo\'lda kiriting.');
                } else {
                    $normalizedPlate = Car::normalizePlateNumber($rawPlate);
                }
            }

            if ($normalizedPlate !== '') {
                $hasActiveOrder = Order::query()
                    ->where('plate_number', $normalizedPlate)
                    ->whereIn('status', [OrderStatus::NEW->value, OrderStatus::IN_PROGRESS->value])
                    ->exists();

                if ($hasActiveOrder) {
                    $errorField = $mode === 'camera' ? 'car_id' : 'plate_number';
                    $validator->errors()->add($errorField, "Ushbu avtomobil ({$normalizedPlate}) uchun allaqachon faol zakaz mavjud.");
                }
            }

            $user = $this->user();
            if (empty($user?->region_id)) {
                $validator->errors()->add('region_id', 'Foydalanuvchiga filial biriktirilmagan.');
            }
        });
    }

    public function toDto(): OrderCreateDTO
    {
        $mode = $this->input('plate_mode');
        $carId = null;
        $plateNumber = '';

        if ($mode === 'camera') {
            $car = Car::find($this->input('car_id'));
            $carId = $car?->id;
            $plateNumber = (string) $car?->plate_number;
        } else {
            $plateNumber = (string) $this->input('plate_number');
            $normalizedPlate = Car::normalizePlateNumber($plateNumber);
            if ($normalizedPlate !== '') {
                $carId = Car::query()
                    ->where('plate_number', $normalizedPlate)
                    ->whereDoesntHave('orders')
                    ->orderByDesc('detected_at')
                    ->orderByDesc('id')
                    ->value('id');
                $carId = $carId ? (int) $carId : null;
            }
        }

        // Zakas yaratuvchining region_id si har doim o'zining region_id siga teng bo'ladi
        $user = $this->user();
        $regionId = (int) $user->region_id;

        return new OrderCreateDTO(
            plateNumber: $plateNumber,
            categoryId: (int) $this->input('category_id'),
            operatorId: (int) $user->id,
            washerId: (int) $this->input('washer_id'),
            regionId: $regionId,
            carId: $carId,
        );
    }
}
