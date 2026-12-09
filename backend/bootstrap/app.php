<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') ? null : '/login/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();

            if (! $request->is('api/*') || $status < 400) {
                return $response;
            }

            $error = [
                'status' => $status,
                'message' => $status >= 500
                    ? 'The service could not complete your request.'
                    : (Response::$statusTexts[$status] ?? 'The request failed.'),
            ];

            if ($exception instanceof ValidationException) {
                $error['details'] = $exception->errors();
            }

            $headers = $response->headers->all();
            unset($headers['content-type'], $headers['content-length']);
            $headers['cache-control'] = ['no-store'];

            return response()->json(['error' => $error], $status, $headers);
        });
    })->create();
