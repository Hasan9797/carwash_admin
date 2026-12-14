<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTO\OrderFilterDTO;
use App\Enums\OrderStatus;
use App\Http\Controllers\Concerns\NormalizesPlateSearch;
use App\Http\Requests\OrderCreateRequest;
use App\Http\Requests\OrderStatusUpdateRequest;
use App\Models\Car;
use App\Models\Order;
use App\Models\User;
use App\Services\CarService;
use App\Services\CategoryService;
use App\Services\OrderService;
use App\Services\RegionService;
use App\Services\UserService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    use NormalizesPlateSearch;

    public function __construct(
        protected OrderService $orderService,
        protected CategoryService $categoryService,
        protected UserService $userService,
        protected CarService $carService,
        protected RegionService $regionService,
    ) {}

    public function index(Request $request): View
    {
        $statusInput = $request->input('status');
        $status = null;
        if ($statusInput !== null && $statusInput !== '') {
            if (is_numeric($statusInput)) {
                $status = OrderStatus::tryFrom((int) $statusInput);
            } else {
                $status = OrderStatus::fromName((string) $statusInput);
            }
        }

        $actor = $this->currentActor($request);
        $isOperator = $actor?->isOperator() ?? false;
        $regionId = $isOperator
            ? ($actor->region_id ? (int) $actor->region_id : null)
            : ($request->filled('region_id') ? (int) $request->input('region_id') : null);
        $forceEmpty = $isOperator && empty($actor->region_id);

        $filter = new OrderFilterDTO(
            search: $this->normalizePlateSearch($request),
            status: $status,
            dateFrom: $request->input('date_from'),
            dateTo: $request->input('date_to'),
            categoryId: $request->filled('category_id') ? (int) $request->input('category_id') : null,
            washerId: $request->filled('washer_id') ? (int) $request->input('washer_id') : null,
            regionId: $regionId,
            perPage: 15,
            forceEmpty: $forceEmpty,
        );

        $orders = $this->orderService->paginate($filter);
        $categories = $this->categoryService->listActive();
        $washers = $isOperator
            ? ($actor->region_id ? $this->userService->getActiveWashers((int) $actor->region_id) : new Collection)
            : $this->userService->getActiveWashers();
        $regions = $this->regionService->listActive();

        return view('orders.index', [
            'orders' => $orders,
            'categories' => $categories,
            'washers' => $washers,
            'regions' => $regions,
            'statuses' => OrderStatus::cases(),
            'filter' => $filter,
        ]);
    }

    public function create(Request $request): View
    {
        $creator = $this->currentActor($request);
        if (! $creator?->isOperator()) {
            abort(403, 'Faqat operatorlar zakas yaratishi mumkin.');
        }

        $categories = $this->categoryService->listActive();
        $washers = $creator?->region_id
            ? $this->userService->getActiveWashers((int) $creator->region_id)
            : new Collection;
        $recentCars = $this->carService->getRecentUnordered((int) $creator->region_id, 20);

        $selectedPlate = null;
        if ($request->filled('car_id')) {
            $selectedCar = Car::query()
                ->where('region_id', (int) $creator->region_id)
                ->whereNull('order_id')
                ->find((int) $request->query('car_id'));
            $hasActiveForPlate = $selectedCar && Order::query()
                ->where('plate_number', $selectedCar->plate_number)
                ->whereIn('status', [OrderStatus::NEW->value, OrderStatus::IN_PROGRESS->value])
                ->exists();

            if ($selectedCar && ! $hasActiveForPlate) {
                $selectedPlate = $selectedCar->plate_number;
                if (! $recentCars->contains('plate_number', $selectedPlate)) {
                    $recentCars->prepend($selectedCar);
                }
            }
        }

        $categoriesPrices = $categories->pluck('price', 'id')->map(fn ($p) => (float) $p)->all();
        $recentCarsData = $recentCars->map(fn ($car) => [
            'id' => $car->id,
            'plate_number' => $car->plate_number,
            'camera_id' => $car->camera_id ?? 'Kamera',
            'time' => $car->detected_at?->format('H:i') ?? '',
        ])->values()->all();

        return view('orders.create', [
            'categories' => $categories,
            'washers' => $washers,
            'recentCars' => $recentCars,
            'recentCarsData' => $recentCarsData,
            'categoriesPrices' => $categoriesPrices,
            'operatorRegion' => $creator?->region,
            'selectedPlate' => $selectedPlate,
        ]);
    }

    public function store(OrderCreateRequest $request): RedirectResponse
    {
        $dto = $request->toDto();

        try {
            $order = $this->orderService->create($dto);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('orders.index')->with('success', __('common.order_created', ['id' => $order->id]));
    }

    public function updateStatus(OrderStatusUpdateRequest $request, int $id): RedirectResponse
    {
        $actor = $this->currentActor($request);
        if (! $actor?->isOperator()) {
            abort(403, "Faqat operatorlar zakas holatini o'zgartirishi mumkin.");
        }

        $order = $this->orderService->getById($id);
        if ($order && (! $actor->region_id || $order->region_id !== $actor->region_id)) {
            abort(403, "Operator faqat o'z filialidagi zakaslar holatini o'zgartirishi mumkin.");
        }

        $updated = $this->orderService->updateStatus($id, $request->getStatus());

        if (! $updated) {
            return back()->with('error', __('common.order_status_failed'));
        }

        return back()->with('success', __('common.order_status_updated'));
    }

    protected function currentActor(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
    }
}
