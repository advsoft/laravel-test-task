<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ApiErrorCode;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiExceptionRenderer
{
    public function __construct(private readonly bool $debug) {}

    public function render(Throwable $exception): JsonResponse
    {
        if ($exception instanceof ValidationException) {
            return $this->respond(
                ApiErrorCode::ValidationFailed,
                Response::HTTP_UNPROCESSABLE_ENTITY,
                $exception->errors(),
            );
        }

        if ($exception instanceof AuthenticationException) {
            return $this->respond(ApiErrorCode::Unauthenticated, Response::HTTP_UNAUTHORIZED);
        }

        if ($exception instanceof HttpExceptionInterface) {
            return $this->renderHttp($exception);
        }

        return $this->respond(
            ApiErrorCode::ServerError,
            Response::HTTP_INTERNAL_SERVER_ERROR,
            message: $this->debug ? $exception->getMessage() : null,
        );
    }

    private function renderHttp(HttpExceptionInterface $exception): JsonResponse
    {
        $status = $exception->getStatusCode();

        $code = match ($status) {
            Response::HTTP_UNAUTHORIZED => ApiErrorCode::Unauthenticated,
            Response::HTTP_FORBIDDEN => ApiErrorCode::Forbidden,
            Response::HTTP_NOT_FOUND => ApiErrorCode::NotFound,
            Response::HTTP_METHOD_NOT_ALLOWED => ApiErrorCode::MethodNotAllowed,
            Response::HTTP_UNPROCESSABLE_ENTITY => ApiErrorCode::ValidationFailed,
            Response::HTTP_TOO_MANY_REQUESTS => ApiErrorCode::TooManyRequests,
            default => ApiErrorCode::ServerError,
        };

        $message = null;

        if ($code === ApiErrorCode::ServerError && $this->debug) {
            $message = $exception->getMessage();
        }

        return $this->respond($code, $status, headers: $this->headers($exception), message: $message);
    }

    /**
     * @param  array<string, list<string>>|null  $details
     * @param  array<string, string>  $headers
     */
    private function respond(
        ApiErrorCode $code,
        int $status,
        ?array $details = null,
        array $headers = [],
        ?string $message = null,
    ): JsonResponse {
        $error = [
            'code' => $code->value,
            'message' => $message !== null && $message !== '' ? $message : $code->message(),
        ];

        if ($details !== null) {
            $error['details'] = $details;
        }

        return new JsonResponse(['error' => $error], $status, $headers);
    }

    /**
     * @return array<string, string>
     */
    private function headers(HttpExceptionInterface $exception): array
    {
        $headers = [];

        foreach ($exception->getHeaders() as $name => $value) {
            if (! is_string($name)) {
                continue;
            }

            if (is_string($value)) {
                $headers[$name] = $value;
            } elseif (is_int($value)) {
                $headers[$name] = (string) $value;
            }
        }

        return $headers;
    }
}
