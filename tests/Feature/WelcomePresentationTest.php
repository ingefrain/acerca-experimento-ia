<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class WelcomePresentationTest extends TestCase
{
    public function test_navigable_configuration_row_is_one_semantic_link_with_unchanged_progress(): void
    {
        $html = Blade::render('<x-admin.onboarding-progress :progress="$progress" />', ['progress' => $this->progress()]);
        $this->assertStringContainsString('value="50"', $html);
        $this->assertStringContainsString('50% configurado', $html);
        $this->assertStringContainsString('href="'.route('admin.my-business.show').'"', $html);
        $this->assertSame(1, substr_count($html, '<a '));
        $this->assertStringContainsString('setup-step-arrow', $html);
        $this->assertStringContainsString('Datos del negocio', $html);
        $this->assertStringContainsString('Identidad y contacto.', $html);
        $this->assertStringContainsString('aria-label="Configurado"', $html);
        $this->assertStringNotContainsString('>Ver</a>', $html);
    }

    public function test_internal_unauthorized_and_missing_destinations_remain_non_interactive(): void
    {
        foreach ([['internal' => true], ['authorized' => false], ['route' => null], ['route' => 'missing.route']] as $case) {
            $progress = $this->progress();
            $progress['steps'][0] = array_replace($progress['steps'][0], $case);
            $html = Blade::render('<x-admin.onboarding-progress :progress="$progress" :internal="$internal" />', ['progress' => $progress, 'internal' => $case['internal'] ?? false]);
            $this->assertStringNotContainsString('<a ', $html);
            $this->assertStringContainsString('Datos del negocio', $html);
        }
    }

    private function progress(): array
    {
        return ['percent' => 50, 'steps' => [['label' => 'Datos del negocio', 'hint' => 'Identidad y contacto.', 'route' => 'admin.my-business.show', 'done' => true]]];
    }
}
