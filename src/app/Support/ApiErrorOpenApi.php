<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ApiErrorCode;
use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\Exceptions\OpenApiReferenceTargetNotFoundException;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Scramble documents Laravel's default error bodies, misses login 401 thrown
 * from IssueApiTokenAction, and treats Gate::authorize as 403. This transformer
 * rewrites generated error responses to the API envelope, adds login 401, and
 * maps account 403 to 404 to match denyAsNotFound().
 */
final class ApiErrorOpenApi implements DocumentTransformer
{
    private const string SCHEMA_NAME = 'ApiError';

    public function handle(OpenApi $document, OpenApiContext $context): void
    {
        $schema = $document->components->addSchema(
            self::SCHEMA_NAME,
            Schema::fromType($this->envelopeType()),
        );

        foreach ($document->paths as $path) {
            foreach ($path->operations as $operation) {
                if ($operation->responses === null) {
                    continue;
                }

                $rewritten = [];

                foreach ($operation->responses as $response) {
                    $status = $this->statusCode($response);

                    if ($status !== null && $status >= HttpResponse::HTTP_BAD_REQUEST) {
                        $rewritten[] = $this->errorResponse($status, $schema);

                        continue;
                    }

                    $rewritten[] = $response;
                }

                if ($path->path === 'login' && strtolower($operation->method) === 'post' && ! $this->hasStatus($rewritten, HttpResponse::HTTP_UNAUTHORIZED)) {
                    $rewritten[] = $this->errorResponse(HttpResponse::HTTP_UNAUTHORIZED, $schema);
                }

                if (str_starts_with($path->path, 'accounts/')) {
                    $rewritten = $this->hideForbiddenAsNotFound($rewritten, $schema);
                }

                $operation->responses = $rewritten;
            }
        }
    }

    private function envelopeType(): ObjectType
    {
        $code = new StringType;
        $code->enum = array_map(
            static fn (ApiErrorCode $case): string => $case->value,
            ApiErrorCode::cases(),
        );

        $details = (new ObjectType)->additionalProperties(
            (new ArrayType)->setItems(new StringType),
        );

        $error = (new ObjectType)
            ->addProperty('code', $code)
            ->addProperty('message', new StringType)
            ->addProperty('details', $details)
            ->setRequired(['code', 'message']);

        return (new ObjectType)
            ->addProperty('error', $error)
            ->setRequired(['error']);
    }

    private function errorResponse(int $status, Reference $schema): Response
    {
        return Response::make($status)
            ->setDescription($this->descriptionFor($status))
            ->setContent('application/json', $schema);
    }

    private function descriptionFor(int $status): string
    {
        return match ($status) {
            HttpResponse::HTTP_UNAUTHORIZED => 'Unauthenticated',
            HttpResponse::HTTP_FORBIDDEN => 'Forbidden',
            HttpResponse::HTTP_NOT_FOUND => 'Not found',
            HttpResponse::HTTP_METHOD_NOT_ALLOWED => 'Method not allowed',
            HttpResponse::HTTP_UNPROCESSABLE_ENTITY => 'Validation error',
            HttpResponse::HTTP_TOO_MANY_REQUESTS => 'Too many requests',
            default => 'API error',
        };
    }

    /**
     * @param  list<Response|Reference>  $responses
     * @return list<Response|Reference>
     */
    private function hideForbiddenAsNotFound(array $responses, Reference $schema): array
    {
        $hasNotFound = $this->hasStatus($responses, HttpResponse::HTTP_NOT_FOUND);
        $rewritten = [];

        foreach ($responses as $response) {
            if ($this->statusCode($response) !== HttpResponse::HTTP_FORBIDDEN) {
                $rewritten[] = $response;

                continue;
            }

            if (! $hasNotFound) {
                $rewritten[] = $this->errorResponse(HttpResponse::HTTP_NOT_FOUND, $schema);
                $hasNotFound = true;
            }
        }

        return $rewritten;
    }

    /**
     * @param  list<mixed>  $responses
     */
    private function hasStatus(array $responses, int $status): bool
    {
        foreach ($responses as $response) {
            if ($this->statusCode($response) === $status) {
                return true;
            }
        }

        return false;
    }

    private function statusCode(mixed $response): ?int
    {
        if ($response instanceof Response && is_numeric($response->code)) {
            return (int) $response->code;
        }

        if (! $response instanceof Reference) {
            return null;
        }

        try {
            $resolved = $response->resolve();
        } catch (OpenApiReferenceTargetNotFoundException) {
            return null;
        }

        if ($resolved instanceof Response && is_numeric($resolved->code)) {
            return (int) $resolved->code;
        }

        return null;
    }
}
