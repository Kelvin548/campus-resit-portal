<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use App\Http\Middleware\EnsureStudentCycleIsOpen;
use App\Http\Middleware\EnsureUserHasRole;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->validateCsrfTokens(except: [
            'paystack/webhook',
        ]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'student.cycle' => EnsureStudentCycleIsOpen::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $handlePageExpired = function (Request $request) {
            if ($request->boolean('_iframe')) {
                $envelope = json_encode([
                    'type' => 'USTED_CHAT_RESULT',
                    'reqId' => (string) $request->input('_req_id', ''),
                    'ok' => false,
                    'status' => 419,
                    'data' => ['error' => 'Session expired (419). Refresh page'],
                ]);
                return response(
                    "<!doctype html><html><body><script>window.parent.postMessage({$envelope}, window.location.origin);</script></body></html>",
                    200,
                    ['Content-Type' => 'text/html; charset=UTF-8']
                );
            }

            if ($request->expectsJson() || $request->is('chat/*') || $request->is('portal-messages/*')) {
                return response()->json([
                    'error' => 'Session expired. Please refresh the page and sign in again.',
                ], 419);
            }

            if ($request->hasSession()) {
                $request->session()->regenerateToken();
            }

            $fallbackUrl = $request->is('staff/*') ? route('staff.login') : ($request->is('login') ? route('login') : url()->previous());

            return redirect($fallbackUrl)
                ->withInput($request->except(['password', 'password_confirmation', '_token']))
                ->with('warning', 'Your security token expired. Please submit the form again.');
        };

        $exceptions->render(function (TokenMismatchException $e, Request $request) use ($handlePageExpired) {
            return $handlePageExpired($request);
        });

        $exceptions->render(function (HttpException $e, Request $request) use ($handlePageExpired) {
            if ($e->getStatusCode() === 419) {
                return $handlePageExpired($request);
            }

            return null;
        });
    })->create();
