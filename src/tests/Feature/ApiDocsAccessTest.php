<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class ApiDocsAccessTest extends TestCase
{
    public function test_docs_are_available_in_local(): void
    {
        $this->app['env'] = 'local';

        $this->get('/docs/api')->assertOk();
        $this->getJson('/docs/api.json')
            ->assertOk()
            ->assertJsonPath('info.title', 'Trade Ledger API');
    }

    public function test_docs_are_not_available_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/docs/api')->assertForbidden();
        $this->get('/docs/api.json')->assertForbidden();
    }
}
