<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The website has no visitors' accounts, so it gets none of the session middleware.
        then: fn () => Route::group([], base_path('routes/site.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(SecurityHeaders::class);
        $middleware->redirectGuestsTo('/admin/login');
        $middleware->redirectUsersTo('/admin');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('admin/api/*') || $request->expectsJson(),
        );
        // The screens show these sentences as they are.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('admin/api/*')) {
                return response()->json(['error' => 'You are signed out. Reload the page to sign in again.'], 401);
            }
        });
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            if ($request->is('admin/api/*')) {
                return response()->json(['error' => 'This is too large to send.'], 413);
            }
        });
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            // The page sat open until its form token ran out.
            return $request->is('admin/api/*')
                ? response()->json(['error' => 'Your sign-in expired. Reload the page to continue.'], 419)
                : redirect('/admin/login');
        });
    })->create();
