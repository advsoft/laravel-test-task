<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

final class ErrorEnvelopeTest extends TestCase
{
    public function test_unsupported_method_returns_method_not_allowed(): void
    {
        $this->getJson('/api/login')
            ->assertStatus(405)
            ->assertJsonPath('error.code', 'method_not_allowed')
            ->assertJsonPath('error.message', 'Method not allowed.');
    }

    public function test_unexpected_error_hides_internals_unless_debug_is_on(): void
    {
        Route::get('/api/testing/boom', static function (): never {
            throw new RuntimeException('database password leaked');
        });

        config(['app.debug' => false]);

        $hidden = $this->getJson('/api/testing/boom');
        $hidden->assertServerError();
        $hidden->assertJsonPath('error.code', 'server_error');
        $hidden->assertJsonPath('error.message', 'Server error.');
        $body = (string) $hidden->getContent();
        $this->assertStringNotContainsString('database password', $body);
        $this->assertStringNotContainsString('vendor/', $body);

        config(['app.debug' => true]);

        $this->getJson('/api/testing/boom')
            ->assertServerError()
            ->assertJsonPath('error.message', 'database password leaked');
    }
}
