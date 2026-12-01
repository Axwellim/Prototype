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
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO | \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT | \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR,
        );
        $middleware->appendToGroup('web', \App\Http\Middleware\CuentaActiva::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\CargarCatalogos::class);
        $middleware->alias(['administrador'=>\App\Http\Middleware\Administrador::class, 'lectura.documental'=>\App\Http\Middleware\LecturaDocumental::class]);
        $middleware->trimStrings(except: ['texto_referencia', 'observaciones']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['gemini_api_key']);
        // Formulario de ingreso con un token vencido (pestaña abierta mucho tiempo en el móvil):
        // volver al formulario con un token nuevo y el usuario escrito, en lugar de la página 419.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson() || ! $request->routeIs('login.store')) return null;

            return redirect()->route('login')->withInput($request->only('username'))
                ->with('status', 'La página de ingreso estuvo abierta demasiado tiempo y su sesión caducó. Escribe tu contraseña de nuevo para ingresar.');
        });
    })->create();
