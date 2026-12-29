<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias(['area' => 'acceso.area']); // acceso por sector (AppServiceProvider)
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $exception, \Illuminate\Http\Request $request) {
            if ($response->getStatusCode() !== 419 || $request->expectsJson() || !$request->hasSession()) {
                return $response;
            }

            // No reenviar el formulario rechazado ni conservar credenciales.
            \Illuminate\Support\Facades\Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login', [], 303)
                ->with('session_expired', 'La sesión o el formulario venció. Ingresá nuevamente. La última operación no se guardó; revisala antes de volver a enviarla.')
                ->header('Cache-Control', 'no-store, private');
        });
    })->create();
