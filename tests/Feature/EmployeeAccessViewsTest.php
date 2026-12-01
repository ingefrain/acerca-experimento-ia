<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesEmployeeAccess;
use Tests\TestCase;

class EmployeeAccessViewsTest extends TestCase
{
    use CreatesEmployeeAccess, RefreshDatabase;

    public function test_views_render_from_two_fictitious_tenants_without_foreign_data_or_future_actions(): void
    {
        $this->employeeFixtures();
        $a = $this->accessGrant($this->employee, $this->employerA);
        $this->accessGrant($this->employee, $this->employerB, 'historical');
        $this->accessGrant($this->dual, $this->employerA, 'pending_acceptance');
        $this->personal($this->employee, $this->employerA);
        $home = $this->get('/mi-espacio')->assertOk()->assertSee('Ana Torres')->assertDontSee($this->dual->name)
            ->assertDontSee($this->employerB->name)->assertDontSee('data-presence');
        $this->savePreview('perfil', $home);
        $this->savePreview('organizaciones', $this->get('/mi-espacio/organizaciones')->assertOk());
        $security = $this->get('/mi-espacio/cuenta/seguridad')->assertOk()->assertSee('Contraseña actual')
            ->assertSee('mayúsculas, minúsculas y números')->assertSee('name="_token"', false);
        $this->savePreview('seguridad', $security);
        $this->personal($this->employee, $this->employerB);
        $this->savePreview('historico', $this->get('/mi-espacio')->assertOk()->assertSee('Histórico'));
        $this->personal($this->dual, $this->employerA);
        $this->savePreview('aceptacion', $this->get('/mi-espacio')->assertOk()->assertSee('Revisa tu acceso')->assertSee('Panel de gestión'));
        $this->actingAs($this->responsible)->withSession(['organization_id' => $this->employerA->id]);
        $this->savePreview('gestion', $this->get('/admin/employee-access')->assertOk()->assertSee('Accesos laborales')
            ->assertDontSee($this->employerB->name)->assertDontSee('No tienes una suscripción asignada')->assertHeader('Referrer-Policy', 'no-referrer'));
        app(\App\Attendance\EmployeeAccess::class)->change($this->responsible, $this->employerA->id, $a->id, 1, 'security_revoked');
        $this->personal($this->employee, $this->employerA);
        $this->savePreview('revocado', $this->get('/mi-espacio')->assertForbidden()->assertSee('Este acceso no está disponible'));

        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$home->getContent());
        $dom = new \DOMXPath($document);
        $this->assertSame(1, $dom->query('//meta[@name="viewport"]')->length);
        $this->assertSame(1, $dom->query('//main[@id="employee-content"]')->length);
        $this->assertSame(0, $dom->query('//input[@name="email" or @name="user_id"]')->length);
        // Responsive variants preserve the same protected logout; only one is visible.
        $this->assertSame(2, $dom->query('//form[@method="POST"][@action="'.route('logout').'"]')->length);
        foreach (['//div[@class="employee-account"]', '//nav[@id="employee-mobile-links"]'] as $scope) {
            $this->assertSame(1, $dom->query($scope.'//form[@method="POST"][@action="'.route('logout').'"]/input[@name="_token"]')->length);
        }
        $this->assertSame(1, $dom->query('//details[@id="employee-mobile-menu"][not(@open)]/summary[@aria-controls="employee-mobile-links"]')->length);
        $names = array_keys(app('router')->getRoutes()->getRoutesByName());
        $employeeRoutes = array_values(array_filter($names, fn ($name) => str_starts_with($name, 'employee.')));
        sort($employeeRoutes);
        $this->assertSame(['employee.access.accept', 'employee.context', 'employee.home', 'employee.labor', 'employee.labor.accept',
            'employee.labor.reject', 'employee.labor.revoke', 'employee.organizations', 'employee.password.update', 'employee.security'], $employeeRoutes);
        // New routes remain closed when the separately authorized labor increment is disabled.
        $this->assertFalse(\App\Attendance\LaborPolicy::enabled());
        $home->assertDontSee(route('employee.labor'));
    }

    private function savePreview(string $name, TestResponse $response): void
    {
        if (getenv('DA01A_EXPORT_UI') !== '1') return;
        // HTML is the real Laravel response with fictitious fixtures; no live application/database is served.
        $directory = base_path('docs/asistencia/evidencias/ui');
        if (! is_dir($directory)) mkdir($directory, 0777, true);
        $html = preg_replace('/(name="_token" value=")[^"]*/', '$1test-only', $response->getContent());
        $html = str_replace(['http://localhost', 'https://localhost'], '', $html);
        file_put_contents($directory.'/'.$name.'.html', $html);
    }
}
