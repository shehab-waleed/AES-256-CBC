<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/health',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $exception, Request $request): mixed {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            if (
                $exception instanceof ValidationException
                || $exception instanceof AuthenticationException
                || $exception instanceof HttpResponseException
            ) {
                return null;
            }

            if (! $exception instanceof HttpExceptionInterface) {
                return response()->json(
                    ['message' => 'An unexpected server error occurred.'],
                    Response::HTTP_INTERNAL_SERVER_ERROR,
                );
            }

            $statusCode = $exception->getStatusCode();
            $message = $exception->getMessage() ?: (Response::$statusTexts[$statusCode] ?? 'An error occurred.');

            return response()->json(
                ['message' => $message],
                $statusCode,
                $exception->getHeaders(),
            );
        });
    })->create();
