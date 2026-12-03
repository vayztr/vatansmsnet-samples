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
        // Örnek OTP uçları JSON API olarak çağrıldığı için CSRF kontrolü dışında tutulur.
        // Kendi uygulamanızda formdan çağırıyorsanız bu satırı kaldırın.
        $middleware->validateCsrfTokens(except: ['otp/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
