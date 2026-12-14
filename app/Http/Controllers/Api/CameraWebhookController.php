<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CameraWebhookRequest;
use App\Services\CameraPayloadMapper;
use App\Services\CarService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CameraWebhookController extends Controller
{
    public function __construct(
        protected CameraPayloadMapper $mapper,
        protected CarService $carService,
    ) {}

    public function handle(CameraWebhookRequest $request): JsonResponse
    {
        $regionId = (int) $request->attributes->get('camera_region_id');

        try {
            $result = $this->carService->registerFromCamera($this->mapper->map($request->all()), $regionId);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'status' => 'error',
                'message' => 'Serverda xatolik yuz berdi.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'status' => 'success',
            'message' => $result['created']
                ? 'Avtomobil muvaffaqiyatli qabul qilindi.'
                : 'Avtomobil allaqachon so\'nggi daqiqalarda qayd etilgan (idempotent skip).',
            'data' => [
                'plate_number' => $result['plate_number'],
                'detected_at' => $result['detected_at']->toIso8601String(),
                'is_new' => $result['created'],
            ],
        ], $result['created'] ? Response::HTTP_CREATED : Response::HTTP_OK);
    }
}
