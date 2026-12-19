<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Pricing\PricingXml;
use Tests\TestCase;

final class FakeLegacyPricingTest extends TestCase
{
    public function test_local_endpoint_returns_the_success_fixture(): void
    {
        $this->registerLocalFakeRoute();

        $this->post(PricingXml::FAKE_PATH, [], [
            'CONTENT_TYPE' => PricingXml::CONTENT_TYPE,
        ])
            ->assertOk()
            ->assertHeader('Content-Type', PricingXml::CONTENT_TYPE)
            ->assertSee('EURUSD', false)
            ->assertSee('1.08430', false);
    }

    public function test_endpoint_is_not_available_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->post(PricingXml::FAKE_PATH)->assertNotFound();
    }

    private function registerLocalFakeRoute(): void
    {
        $this->app['env'] = 'local';
        require base_path('routes/fake-legacy-pricing.php');
    }
}
