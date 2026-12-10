<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\SetInitialLocale;
use App\Http\Middleware\SetLocale;
use App\Services\ApplicationLocaleService;
use App\Services\HttpErrorPresentationService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(SetInitialLocale::class);

        $middleware->encryptCookies(except: [
            ApplicationLocaleService::COOKIE_NAME,
        ]);

        $middleware->web(append: [
            SetLocale::class,
        ]);

        $middleware->appendToPriorityList(
            StartSession::class,
            SetLocale::class
        );

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(
            function (Throwable $exception, Request $request): void {
                app(ApplicationLocaleService::class)
                    ->apply($request);
            }
        );

        $exceptions->respond(
            function (
                Response $response,
                Throwable $exception,
                Request $request
            ): Response {
                app(ApplicationLocaleService::class)
                    ->apply($request);

                return app(HttpErrorPresentationService::class)
                    ->localizeJsonResponse(
                        $response,
                        $exception
                    );
            }
        );
    })->create();
