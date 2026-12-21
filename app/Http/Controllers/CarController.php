<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\NormalizesPlateSearch;
use App\Services\CarService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CarController extends Controller
{
    use NormalizesPlateSearch;

    public function __construct(
        protected CarService $carService,
    ) {}

    public function index(Request $request): View
    {
        $search = $this->normalizePlateSearch($request);
        $regionId = $request->user()->scopedRegionId();
        $cars = $this->carService->paginate($search, 15, $regionId, $request->user()->isOperator());

        return view('cars.index', [
            'cars' => $cars,
            'pendingCars' => $cars->onFirstPage() ? $this->carService->getPendingForList($regionId, $search) : [],
            'search' => $search,
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $car = $this->carService->getById($id);
        $regionId = $request->user()->scopedRegionId();
        // Operator faqat bugungi mashinalarni ko'radi
        $isPastForOperator = $request->user()->isOperator() && $car?->detected_at?->lt(today());

        if (! $car || $isPastForOperator || ($regionId !== null && $car->region_id !== $regionId)) {
            abort(404, 'Avtomobil topilmadi.');
        }

        return view('cars.show', [
            'car' => $car,
        ]);
    }
}
