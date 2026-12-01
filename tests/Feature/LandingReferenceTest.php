<?php

namespace Tests\Feature;

use Tests\TestCase;

class LandingReferenceTest extends TestCase
{
    public function test_landing_has_reference_sections_brand_and_existing_seo(): void
    {
        $response = $this->get('/?campaign=demo')->assertOk();

        foreach (['inicio', 'como-funciona', 'soluciones', 'demo', 'smart-link', 'beneficios', 'para-quien', 'agenda', 'analitica', 'crecimiento', 'contacto'] as $id) {
            $response->assertSee('id="'.$id.'"', false);
        }

        $response->assertSee(asset('assets/brand/logo-acerca.png'))
            ->assertSee(asset('assets/landing/landing.css'))
            ->assertSee('<link rel="canonical" href="'.rtrim(url('/'), '/').'/'.'">', false)
            ->assertSee('property="og:image"', false)
            ->assertSee('name="twitter:card"', false)
            ->assertSee('rel="icon"', false);

        $this->assertSame(2, substr_count($response->getContent(), 'src="'.asset('assets/brand/logo-acerca.png').'"'));
    }
}
