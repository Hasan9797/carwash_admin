<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\OrderCreateDTO;
use App\DTO\OrderFilterDTO;
use App\Models\Car;
use App\Models\Order;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\Telegram\TelegramOrderNotificationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderService
{
    public function __construct(
        protected OrderRepositoryInterface $orderRepository,
        protected CategoryRepositoryInterface $categoryRepository,
        protected DashboardService $dashboardService,
        protected UserRepositoryInterface $userRepository,
        protected CarService $carService,
        protected TelegramOrderNotificationService $orderNotifications,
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
        $order = Cache::lock("order_plate:{$normalizedPlate}", 10)->block(5, function () use ($dto, $category, $washer, $normalizedPlate): Order {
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
                ]);

                $this->carService->createForOrder($order);

                return $order;
            });

            $this->carService->markOrdered($order->plate_number, $order->region_id);
            $this->dashboardService->clearCache($order->region_id);

            return $order;
        });

        // Javob foydalanuvchiga qaytgandan keyin yuboriladi: Telegram sekin bo'lsa ham forma kechikmaydi
        dispatch(fn () => rescue(fn () => $this->orderNotifications->notifyCreated($order)))->afterResponse();

        return $order;
    }
}
