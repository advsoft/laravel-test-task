<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class PortalPageTest extends TestCase
{
    public function test_local_portal_page_hosts_the_positions_table(): void
    {
        $this->registerLocalPortalRoute();

        $this->get('/portal')
            ->assertOk()
            ->assertSee('<positions-table', false)
            ->assertSee('/js/positions-table.js', false)
            ->assertSee('trading_accounts.id', false)
            ->assertSee('trades:open', false);
    }

    public function test_portal_page_is_not_available_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/portal')->assertNotFound();
    }

    private function registerLocalPortalRoute(): void
    {
        $this->app['env'] = 'local';
        require base_path('routes/portal.php');
    }
}
