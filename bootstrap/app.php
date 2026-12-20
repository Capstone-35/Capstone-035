<?php

use App\Http\Middleware\EnsureSessionIdleTimeout;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/payments/*',
        ]);

        $middleware->web(append: [
            EnsureSessionIdleTimeout::class,
            SecurityHeadersMiddleware::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('pos*') || $request->is('kds*') || $request->is('manager*') || $request->is('owner*') || $request->is('sandbox*')) {
                return route('staff.login');
            }

            return route('login');
        });

        $middleware->redirectUsersTo(function (Request $request) {
            return $request->user()?->homeRoute() ?? route('menu.index');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

$customStoragePath = $_ENV['APP_STORAGE_PATH'] ?? $_SERVER['APP_STORAGE_PATH'] ?? getenv('APP_STORAGE_PATH') ?: null;
$resolvedCustomStorage = null;
if (is_string($customStoragePath) && $customStoragePath !== '') {
    $resolvedCustomStorage = $customStoragePath;
} elseif (! is_writable(dirname(__DIR__).'/storage')) {
    $resolvedCustomStorage = rtrim(sys_get_temp_dir(), '/\\').'/774hub/storage';
}

if ($resolvedCustomStorage !== null) {
    $app->useStoragePath($resolvedCustomStorage);

    foreach ([
        '/app/public',
        '/app/private/invoices',
        '/fonts',
        '/framework/cache/data',
        '/framework/sessions',
        '/framework/views',
        '/logs',
    ] as $subDir) {
        $fullDir = $resolvedCustomStorage.$subDir;
        if (! is_dir($fullDir)) {
            @mkdir($fullDir, 0777, true);
        }
    }
}

$compiledViewsPath = $_ENV['VIEW_COMPILED_PATH'] ?? $_SERVER['VIEW_COMPILED_PATH'] ?? getenv('VIEW_COMPILED_PATH') ?: null;
if (is_string($compiledViewsPath) && $compiledViewsPath !== '' && ! is_dir($compiledViewsPath)) {
    @mkdir($compiledViewsPath, 0777, true);
}

return $app;
