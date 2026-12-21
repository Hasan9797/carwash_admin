<?php

use App\Http\Middleware\CameraIpWhitelist;
use App\Http\Middleware\EnsureSingleSession;
use App\Http\Middleware\EnsureUserRole;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SetLocale::class,
            EnsureSingleSession::class,
        ]);

        $middleware->alias([
            'role' => EnsureUserRole::class,
            'camera.ip' => CameraIpWhitelist::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // API javobida trace chiqmaydi (APP_DEBUG yoniq bo'lsa ham), to'liq xato logda qoladi
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') || $e instanceof HttpResponseException || $e instanceof ValidationException) {
                return null;
            }

            [$status, $headers] = $e instanceof HttpExceptionInterface
                ? [$e->getStatusCode(), $e->getHeaders()]
                : [500, []];

            return response()->json([
                'status' => 'error',
                'message' => $status >= 500 ? 'Serverda xatolik yuz berdi.' : $e->getMessage(),
            ], $status, $headers);
        });
    })->create();
