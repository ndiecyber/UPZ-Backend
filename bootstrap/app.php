<?php

use App\Http\Middleware\EnsureRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // HandleCors sudah otomatis diload oleh Laravel
        // Kita pakai Bearer token (Sanctum), bukan cookie/session
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        // Selalu kembalikan JSON untuk seluruh endpoint /api/* meski Accept header non-JSON (mis. export Excel)
        $exceptions->shouldRenderJsonWhen(function (Request $request, \Throwable $e) use ($isApi) {
            return $isApi($request);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json([
                    'message' => 'Sesi Anda telah berakhir atau belum login. Silakan masuk kembali.',
                ], 401);
            }
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                $msg = trim((string) $e->getMessage());
                if ($msg === '' || stripos($msg, 'unauthorized') !== false || stripos($msg, 'forbidden') !== false) {
                    $msg = 'Akses ditolak. Anda tidak memiliki izin untuk melakukan tindakan ini.';
                }
                return response()->json(['message' => $msg], 403);
            }
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json([
                    'message' => 'Data yang diminta tidak ditemukan.',
                ], 404);
            }
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json([
                    'message' => 'Metode permintaan tidak diizinkan untuk endpoint ini.',
                ], 405);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                $headers = $e->getHeaders();
                $retryAfter = isset($headers['Retry-After']) ? (int) $headers['Retry-After'] : null;
                $msg = $retryAfter && $retryAfter > 0
                    ? "Terlalu banyak permintaan. Silakan coba lagi dalam {$retryAfter} detik."
                    : 'Terlalu banyak permintaan. Silakan tunggu sebentar sebelum mencoba lagi.';

                return response()->json([
                    'message'     => $msg,
                    'retry_after' => $retryAfter,
                ], 429, $headers);
            }
        });

        $exceptions->render(function (UniqueConstraintViolationException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json([
                    'message' => 'Data yang dimasukkan sudah terdaftar di sistem.',
                ], 422);
            }
        });

        $exceptions->render(function (QueryException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
                if ($sqlState === '23505') {
                    return response()->json([
                        'message' => 'Data yang dimasukkan sudah terdaftar di sistem.',
                    ], 422);
                }
                if ($sqlState === '22P02') {
                    return response()->json([
                        'message' => 'Format parameter atau data yang diminta tidak valid.',
                    ], 404);
                }
                if (!config('app.debug')) {
                    return response()->json([
                        'message' => 'Terjadi gangguan pada basis data. Silakan coba beberapa saat lagi.',
                    ], 500);
                }
            }
        });
    })->create();
