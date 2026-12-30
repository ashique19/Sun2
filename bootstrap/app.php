<?php

use App\Http\Middleware\SetStorefrontLocale;
use App\Services\Admin\AdminAttentionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Livewire\Exceptions\CorruptComponentPayloadException;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            SetStorefrontLocale::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('livewire/*'),
        );

        $exceptions->reportable(function (Throwable $e): void {
            if (request()?->is('livewire/*')) {
                logger()->error('Livewire request failed', [
                    'message' => $e->getMessage(),
                    'url' => request()?->fullUrl(),
                    'exception' => $e::class,
                ]);
            }

            if (app()->runningUnitTests()) {
                return;
            }

            if (
                $e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof AuthorizationException
                || $e instanceof ModelNotFoundException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500)
                || $e instanceof PublicPropertyNotFoundException
                || $e instanceof CorruptComponentPayloadException
                || $e instanceof MethodNotFoundException
                || str_contains($e->getMessage(), 'is not allowed to be instantiated')
            ) {
                return;
            }

            app(AdminAttentionService::class)->recordSystemAlert(
                fingerprint: 'site_error:'.sha1($e::class.'|'.$e->getFile().'|'.$e->getLine()),
                title: 'Site error: '.class_basename($e),
                description: mb_strimwidth($e->getMessage() ?: $e::class, 0, 1000, '…'),
                data: [
                    'source' => 'site_error',
                    'url' => request()?->fullUrl(),
                    'exception' => $e::class,
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ],
            );
        });
    })->create();
