<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\RegionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CameraIpWhitelist
{
    public function __construct(
        protected RegionService $regionService,
    ) {}

    public function handle(Request $request, Closure $next)
    {
        $regionId = $this->regionService->regionsGetCameraIps()[(string) $request->ip()] ?? null;

        if ($regionId === null) {
            Log::channel('camera')->warning('camera.ip.denied', ['ip' => $request->ip()]);

            return response()->json([
                'status' => 'error',
                'message' => "Kamera IP manzili ({$request->ip()}) hech bir regionga biriktirilmagan.",
            ], Response::HTTP_FORBIDDEN);
        }

        $request->attributes->set('camera_region_id', (int) $regionId);

        return $next($request);
    }
}
