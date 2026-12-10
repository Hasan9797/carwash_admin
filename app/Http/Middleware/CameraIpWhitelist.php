<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;

class CameraIpWhitelist
{
    public function handle(Request $request, Closure $next)
    {
        $allowed = config('services.camera.allowed_ips', []);

        if (!IpUtils::checkIp($request->ip(), $allowed)) {
            Log::warning('camera.ip.denied', ['ip' => $request->ip()]);
            abort(403);
        }

        return $next($request);
    }
}
