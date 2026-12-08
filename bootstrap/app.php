<?php

use App\Http\Middleware\SetLocale;
use App\Models\ErrorLog;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Str;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SetLocale::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $e): void {
            try {
                if (! app()->bound('db')) {
                    return;
                }

                ErrorLog::create([
                    'level' => 'error',
                    'message' => Str::limit($e->getMessage(), 2000, ''),
                    'exception' => get_class($e),
                    'method' => request()->method(),
                    'url' => Str::limit((string) request()->fullUrl(), 2000, ''),
                    'user_id' => auth()->id(),
                    'context' => [
                        'file' => $e->getFile().':'.$e->getLine(),
                    ],
                ]);
            } catch (Throwable) {
                // Never let error logging break the request.
            }
        });
    })->create();
