<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\RegionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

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
            abort(403);
        }

        $request->attributes->set('camera_region_id', (int) $regionId);

        return $next($request);
    }
}
