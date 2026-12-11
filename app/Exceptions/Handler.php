<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (PostTooLargeException $e, Request $request) {
            if (!$this->isApiRequest($request) && !$request->expectsJson()) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => true,
                'code' => 413,
                'message' => '413 request entity too large',
            ], 413);
        });

        $this->renderable(function (ValidationException $e, Request $request) {
            if (!$this->isApiRequest($request)) {
                return null;
            }

            $firstMessage = collect($e->errors())->flatten()->first();
            $lower = strtolower((string) $firstMessage);
            if (
                str_contains($lower, 'kilobytes')
                || str_contains($lower, 'too large')
                || str_contains($lower, '413')
            ) {
                return response()->json([
                    'success' => false,
                    'error' => true,
                    'code' => 413,
                    'message' => '413 request entity too large',
                ], 413);
            }

            return response()->json([
                'success' => false,
                'message' => $firstMessage ?: 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        });
    }

    protected function isApiRequest(Request $request): bool
    {
        return $request->is('api/*')
            || str_contains('/' . ltrim($request->path(), '/') . '/', '/api/')
            || $request->routeIs('api.*');
    }
}
