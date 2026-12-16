<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\OrderCreateDTO;
use App\DTO\OrderFilterDTO;
use App\Enums\OrderStatus;
use App\Models\Car;
use App\Models\Order;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class OrderService
{
    public function __construct(
        protected OrderRepositoryInterface $orderRepository,
        protected CategoryRepositoryInterface $categoryRepository,
        protected DashboardService $dashboardService,
        protected UserRepositoryInterface $userRepository,
        protected CarService $carService,
    ) {}

    public function paginate(OrderFilterDTO $filter): LengthAwarePaginator
    {
        return $this->orderRepository->paginate($filter);
    }

    public function getById(int $id): ?Order
    {
        return $this->orderRepository->findById($id);
    }

    public function create(OrderCreateDTO $dto): Order
    {
        $category = $this->categoryRepository->findById($dto->categoryId);
        if (! $category) {
            throw new InvalidArgumentException('Tanlangan yuvish kategoriyasi topilmadi.');
        }

        $normalizedPlate = Car::normalizePlateNumber($dto->plateNumber);
        $washer = $this->userRepository->findById($dto->washerId);

        // Lock: ikki operator bitta mashinaga bir vaqtda zakaz ochib qo'ymasligi uchun
        return Cache::lock("order_plate:{$normalizedPlate}", 10)->block(5, function () use ($dto, $category, $washer, $normalizedPlate): Order {
            $order = DB::transaction(function () use ($dto, $category, $washer, $normalizedPlate): Order {
                $blockingOrder = Order::query()->blocking()->where('plate_number', $normalizedPlate)->first();

                if ($blockingOrder) {
                    throw new InvalidArgumentException($blockingOrder->blockingMessage());
                }

                $order = $this->orderRepository->create([
                    'plate_number' => $normalizedPlate,
                    'category_id' => $category->id,
                    'operator_id' => $dto->operatorId,
                    'washer_id' => $dto->washerId,
                    'washer_name' => $washer?->name,
                    'washer_phone' => $washer?->phone,
                    'region_id' => $dto->regionId,
                    'price' => $category->price,
                    'status' => OrderStatus::NEW,
                    'started_at' => null,
                    'finished_at' => null,
                ]);

                $this->carService->createForOrder($order);

                return $order;
            });

            $this->carService->markOrdered($order->plate_number, $order->region_id);
            $this->dashboardService->clearCache($order->region_id);

            return $order;
        });
    }

    /**
     * Kategoriyadagi `order_end_date` (daqiqa) o'tgan jarayondagi zakazlarni yakunlaydi.
     */
    public function completeExpired(): int
    {
        return $this->orderRepository->getStartedInProgress()
            ->filter(fn (Order $order): bool => $order->started_at->copy()->addMinutes($order->category->order_end_date)->lte(now()))
            ->filter(fn (Order $order): bool => $this->updateStatus($order->id, OrderStatus::DONE))
            ->count();
    }

    public function updateStatus(int $id, OrderStatus $status): bool
    {
        $order = $this->orderRepository->findById($id);
        if (! $order) {
            return false;
        }

        if (! $order->status->canTransitionTo($status)) {
            Log::warning('Noto\'g\'ri status o\'tishi rad etildi', [
                'order_id' => $id,
                'current_status' => $order->status->value,
                'attempted_status' => $status->value,
            ]);

            return false;
        }

        return DB::transaction(function () use ($id, $status, $order) {
            $updated = $this->orderRepository->updateStatus($id, $status);
            if ($updated) {
                $this->dashboardService->clearCache($order->region_id);
            }

            return $updated;
        });
    }
}
