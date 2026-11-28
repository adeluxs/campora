<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Consistent JSON error envelope for every /api request: { success: false, error: { code, message, fields? } }. */
class ApiExceptionRenderer
{
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            [$status, $code, $message, $fields] = match (true) {
                $e instanceof ValidationException => [422, 'validation_failed', 'The given data was invalid.', $e->errors()],
                $e instanceof AuthenticationException => [401, 'unauthenticated', 'Authentication is required.', null],
                $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => [403, 'forbidden', $e->getMessage() ?: 'This action is not allowed.', null],
                $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => [404, 'not_found', 'The requested resource was not found.', null],
                $e instanceof ThrottleRequestsException => [429, 'rate_limited', 'Too many requests. Please slow down.', null],
                $e instanceof DomainError => [$e->status, $e->errorCode, $e->getMessage(), null],
                $e instanceof HttpExceptionInterface => [$e->getStatusCode(), 'http_error', $e->getMessage() ?: 'Request failed.', null],
                default => [500, 'server_error', config('app.debug') ? $e->getMessage() : 'Something went wrong.', null],
            };

            if ($message === 'This action is unauthorized.') {
                $message = 'This action is not allowed.';
            }

            $body = ['success' => false, 'error' => array_filter(['code' => $code, 'message' => $message, 'fields' => $fields])];
            $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

            return response()->json($body, $status, $headers);
        });
    }
}
