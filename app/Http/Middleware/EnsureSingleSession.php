<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SingleSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSingleSession
{
    public function __construct(
        protected SingleSessionService $singleSessionService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $this->singleSessionService->isActiveDevice($user, $request->session())) {
            return $next($request);
        }

        // logout() emas: u umumiy remember_token'ni almashtirib, yangi qurilmani ham chiqarib yuborardi
        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = __('auth.logged_in_elsewhere');
        $request->session()->flash('error', $message);

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], Response::HTTP_UNAUTHORIZED);
        }

        return redirect()->route('login');
    }
}
