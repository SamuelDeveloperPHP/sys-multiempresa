<?php

namespace Tests\Feature;

use Tests\TestCase;

class FleetLandingTest extends TestCase
{
    public function test_landing_exposes_commercial_content_in_html(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Frota, manutenção e custos em um único sistema.')
            ->assertSee('<link rel="canonical"', false)
            ->assertSee('credenciais de acesso')
            ->assertSee('js/fleet-landing.js')
            ->assertSee('data-card-template')
            ->assertDontSee('127.0.0.1:8016');
    }

    public function test_crawlers_can_discover_the_landing_without_indexing_the_demo(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('fleet.sitemap'));
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.route('fleet.home').'</loc>', false);
        $this->withoutVite()->get('/demonstracao-frota')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
    }
}
