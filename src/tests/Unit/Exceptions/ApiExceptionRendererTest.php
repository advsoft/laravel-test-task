<?php

declare(strict_types=1);

namespace Tests\Unit\Exceptions;

use App\Exceptions\ApiExceptionRenderer;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class ApiExceptionRendererTest extends TestCase
{
    public function test_validation_errors_keep_field_details(): void
    {
        $response = (new ApiExceptionRenderer(debug: false))->render(
            ValidationException::withMessages([
                'symbol' => ['The symbol format is invalid.'],
            ]),
        );

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame([
            'error' => [
                'code' => 'validation_failed',
                'message' => 'The given data was invalid.',
                'details' => [
                    'symbol' => ['The symbol format is invalid.'],
                ],
            ],
        ], $response->getData(true));
    }

    public function test_throttle_exception_keeps_retry_after(): void
    {
        $response = (new ApiExceptionRenderer(debug: false))->render(
            new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 12]),
        );

        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame('too_many_requests', $response->getData(true)['error']['code']);
        $this->assertSame('12', $response->headers->get('Retry-After'));
    }

    public function test_server_error_message_depends_on_debug(): void
    {
        $exception = new RuntimeException('database password leaked');

        $hidden = (new ApiExceptionRenderer(debug: false))->render($exception);
        $this->assertSame('Server error.', $hidden->getData(true)['error']['message']);
        $this->assertStringNotContainsString('database password', (string) $hidden->getContent());

        $visible = (new ApiExceptionRenderer(debug: true))->render($exception);
        $this->assertSame('database password leaked', $visible->getData(true)['error']['message']);
    }
}
