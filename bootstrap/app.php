<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . "/../routes/web.php",
        commands: __DIR__ . "/../routes/console.php",
        health: "/up",
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR |
                \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->web(
            append: [\App\Security::class, \App\WebVersion::class],
        );
        $middleware->validateCsrfTokens(except: ["mcp", "oauth/token"]);
        $middleware->redirectGuestsTo("/login");
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (
            \Illuminate\Http\Exceptions\ThrottleRequestsException $e,
            $r,
        ) {
            if ($r->header("X-Inertia")) {
                return back()->withErrors([
                    "record" =>
                        "Too many attempts. Wait a minute and try again.",
                ]);
            }
        });
        // A browser that cannot send the photo again gets a form error.
        $exceptions->render(function (
            \Symfony\Component\HttpKernel\Exception\HttpException $e,
            $r,
        ) {
            if (
                isset($e->getHeaders()["X-Photo-Queue"]) &&
                $r->header("X-Inertia") &&
                !$r->header("X-Photo-Retry")
            ) {
                return back()->withErrors(["record" => $e->getMessage()]);
            }
        });
        $exceptions->dontFlash([
            "setup_code",
            "reset_code",
            "otp",
            "current_password",
            "password",
            "password_confirmation",
        ]);
    })
    ->create();
