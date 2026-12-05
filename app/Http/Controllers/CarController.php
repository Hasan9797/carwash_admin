<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\CarService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CarController extends Controller
{
    public function __construct(
        protected CarService $carService,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->input('search');
        $cars = $this->carService->paginate($search, 15);
        $activeOrdersByPlate = Order::query()
            ->whereIn('status', [OrderStatus::NEW->value, OrderStatus::IN_PROGRESS->value])
            ->orderByDesc('id')
            ->get()
            ->unique('plate_number')
            ->keyBy('plate_number');

        return view('cars.index', [
            'cars' => $cars,
            'search' => $search,
            'activeOrdersByPlate' => $activeOrdersByPlate,
        ]);
    }

    public function show(int $id): View
    {
        $car = $this->carService->getById($id);
        if (! $car) {
            abort(404, 'Avtomobil topilmadi.');
        }

        $hasActiveOrderForPlate = Order::query()
            ->where('plate_number', $car->plate_number)
            ->whereIn('status', [OrderStatus::NEW->value, OrderStatus::IN_PROGRESS->value])
            ->exists();

        return view('cars.show', [
            'car' => $car,
            'hasActiveOrderForPlate' => $hasActiveOrderForPlate,
        ]);
    }
}
