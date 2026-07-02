<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(\App\Http\Middleware\SetLocaleFromRequest::class);

        $middleware->alias([
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'super_admin' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'active_company' => \App\Http\Middleware\EnsureActiveCompany::class,
            'company_owner_or_permission' => \App\Http\Middleware\CompanyOwnerOrPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Spatie\Permission\Exceptions\UnauthorizedException $exception, $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => __('messages.unauthorized')], 403);
            }
        });

        $exceptions->render(function (\Throwable $exception, $request) {
            if ($request->is('api/*')) {
                $status = method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500;
                $message = $exception->getMessage() ?: __('messages.server_error');

                return response()->json([
                    'message' => __($message),
                ], $status);
            }
        });
    })->create();
