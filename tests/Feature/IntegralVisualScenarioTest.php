<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Services\OnboardingProgressService;
use App\Services\SubscriptionStatusService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\IntegralVisualScenario;
use Tests\Fixtures\VisualPageExporter;
use Tests\TestCase;

#[\PHPUnit\Framework\Attributes\Group('sqlite-memory-contract')]
class IntegralVisualScenarioTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || config('database.connections.sqlite.url')) {
            throw new \LogicException('Visual scenario refuses any database except testing SQLite :memory:.');
        }
    }

    public function test_isolated_scenario_renders_real_pages_without_deliveries(): void
    {
        config(['notifications.email_enabled' => false, 'notifications.internal_enabled' => false, 'notifications.telegram.enabled' => false, 'mail.default' => 'array',
            'mercadopago.enabled' => false, 'mercadopago.environment' => 'sandbox', 'mercadopago.account_id' => null, 'mercadopago.access_token' => null, 'mercadopago.webhook_secret' => null]);
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Queue::fake();
        Bus::fake();
        $this->travelTo(CarbonImmutable::parse('2026-09-28 08:00', config('acerca.timezone')));
        $admin = User::factory()->superAdmin()->create(['name' => 'Administrador ficticio', 'email' => 'admin-fixture@example.test']);
        $this->actingAs($admin);
        $scenario = new IntegralVisualScenario;
        $scenario->build($admin);
        $org = $scenario->organizations;
        $pages = [
            'dashboard' => ['Dashboard', '/admin/dashboard'],
            'clients' => ['Clientes · página 1', '/admin/clients'],
            'clients-2' => ['Clientes · página 2', '/admin/clients?page=2'],
            'followups' => ['Seguimientos pendientes', '/admin/followups'],
            'followups-due' => ['Seguimientos hoy / atrasados', '/admin/followups?status=due'],
            'followups-completed' => ['Seguimientos completados', '/admin/followups?status=completed'],
            'invitations' => ['Invitaciones · todas', '/admin/activations?status=all'],
            'invitations-unused' => ['Invitaciones no usadas', '/admin/activations'],
            'billing' => ['Cobranza', '/admin/billing'],
            'billing-charges' => ['Cobranza · pestaña Cargos', '/admin/billing?tab=charges'],
            'billing-payments' => ['Cobranza · pestaña Pagos', '/admin/billing?tab=payments'],
            'billing-overdue' => ['Cobranza · vencidos', '/admin/billing?status=overdue'],
            'plans' => ['Planes · seis ofertas', '/admin/plans'],
            'plans-expanded' => ['Planes · edición expandida', '/admin/plans?fixture=expanded'],
            'solutions' => ['Soluciones · catálogo', '/admin/commercial-solutions'],
            'leads' => ['Leads', '/admin/leads'],
            'leads-empty' => ['Leads · sin resultados', '/admin/leads?q=sin-coincidencias-fixture'],
            'lead-detail' => ['Lead · detalle', '/admin/leads/'.Lead::first()->id],
            'appointments' => ['Agenda · citas', '/admin/appointments'],
            'calendar' => ['Agenda · calendario', '/admin/appointments/calendar?week=2026-09-28'],
            'calendar-current' => ['Agenda · semana actual', '/admin/appointments/calendar'],
            'agenda-entry' => ['Agenda · entrada a configuración', '/admin/appointments/setup'],
            'appointments-barber' => ['Agenda · citas Barber Shop', '/admin/appointments?organization_id='.$org['barber']->id],
            'calendar-barber' => ['Agenda · calendario Barber Shop', '/admin/appointments/calendar?organization_id='.$org['barber']->id],
            'agenda-setup' => ['Agenda · configuración Barber Shop', '/admin/appointments/setup?organization_id='.$org['barber']->id],
            'agenda-full' => ['Agenda · día lleno Barber Shop', '/admin/appointments/setup?organization_id='.$org['barber']->id.'&section=availability&preview_date=2026-09-28&preview_service_id='.$scenario->agenda['barber']['service']->id],
            'agenda-partial' => ['Agenda · día parcial y bloqueo', '/admin/appointments/setup?organization_id='.$org['barber']->id.'&section=hours'],
            'agenda-slots' => ['Agenda · disponibilidad parcial', '/admin/appointments/setup?organization_id='.$org['barber']->id.'&section=availability&preview_date=2026-09-29&preview_service_id='.$scenario->agenda['barber']['service']->id],
            'agenda-none' => ['Agenda · Emiliano sin citas ni solución', '/admin/appointments?organization_id='.$org['presence']->id],
            'agenda-incomplete' => ['Agenda · configuración incompleta', '/admin/appointments/setup?organization_id='.$org['incomplete']->id],
            'settings' => ['Empresa · datos, acceso y notificaciones', '/admin/settings'],
            'legal' => ['Empresa · Legal', '/admin/legal'],
            'privacy' => ['Empresa · solicitudes ARCO', '/admin/privacy-requests'],
            'account' => ['Mi cuenta', '/admin/account'],
            'account-privacy' => ['Privacidad y datos personales', '/admin/account/privacy'],
            'microsites' => ['Micrositios · branding', '/admin/microsites'],
        ];
        foreach ($org as $key => $organization) {
            $pages['onboarding-'.$key] = ['Onboarding · '.$organization->name, '/admin/organizations/'.$organization->id];
        }
        $pages['access-incomplete'] = ['Acceso · invitación expirada', '/admin/organizations/'.$org['incomplete']->id.'/users'];
        $pages['client-billing'] = ['Ficha · Cobranza Barber Shop', '/admin/organizations/'.$org['barber']->id.'?section=billing'];
        $pages['client-billing-production'] = ['Ficha · Cobranza Barber Shop · production', '/admin/organizations/'.$org['barber']->id.'?section=billing&fixture=production'];
        $pages['client-followups'] = ['Ficha · seguimiento Café Acerca', '/admin/organizations/'.$org['cafe']->id.'?section=followup'];
        $pages['clients-expired'] = ['Clientes · vencidos', '/admin/clients?status=expired'];
        $pages['clients-inactive'] = ['Clientes · sin actividad', '/admin/clients?activity=inactive'];
        $pages['clients-due'] = ['Clientes · vencen en 7 días', '/admin/clients?due=7&sort=due'];
        $demoMicro = $org['cafe']->microsites()->firstOrFail();
        $pages['microsite-edit'] = ['Micrositio · edición', '/admin/microsites/'.$demoMicro->id.'/edit'];
        $pages['microsite-links'] = ['Micrositio · enlaces', '/admin/microsites/'.$demoMicro->id];
        $routes = [];
        foreach ($pages as $id => [$label,$url]) {
            $routes[VisualPageExporter::key($url)] = $id;
        }
        $manifest = ['clock' => now()->toIso8601String(), 'pages' => [], 'clients' => []];
        $directory = getenv('INTEGRAL_VISUAL_EXPORT');
        if ($directory && ! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        foreach ($pages as $id => [$label,$url]) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $providerEnvironment = config('mercadopago.environment');
            if ($id === 'client-billing-production') {
                config(['mercadopago.environment' => 'production']);
            }
            try {
                $response = $this->get($url);
            } finally {
                config(['mercadopago.environment' => $providerEnvironment]);
            }
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();
            $response->assertOk();
            if ($id === 'clients') {
                $response->assertSee('Listo')->assertSee('clients-setup-low')->assertSee('clients-setup-muted')
                    ->assertDontSee('pagination.previous')->assertDontSee('Showing');
                // Acquisition attribution adds one bounded query for the filter options.
                $this->assertCount(1, array_filter(DB::getQueryLog(), fn ($query) => str_contains($query['sql'] ?? $query['query'], 'acquired_by')));
                // DA-01B refreshes the credential version once per authenticated request.
                $this->assertCount(2, array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'select * from "users" where "id" ='))); // Session authentication plus credential refresh.
                $this->assertLessThanOrEqual(15, $count);
            }
            if ($id === 'billing') {
                $this->assertLessThanOrEqual(14, $count);
            }
            if ($id === 'plans') {
                $this->assertLessThanOrEqual(6, $count);
                $document = new \DOMDocument;
                @$document->loadHTML($response->getContent());
                $xpath = new \DOMXPath($document);
                $this->assertSame(6, $xpath->query('//details[@class="plan-details"]')->length);
                $this->assertSame(0, $xpath->query('//details[@class="plan-details"][@open]')->length);
            }
            if ($id === 'agenda-full') {
                $this->assertEmpty($response->viewData('previewSlots'));
                $this->assertNull($response->viewData('previewError'));
            }
            if ($id === 'agenda-slots') {
                $this->assertNotEmpty($response->viewData('previewSlots'));
            }
            $manifest['pages'][$id] = ['label' => $label, 'url' => $url, 'queries' => $count];
            if ($directory) {
                $html = VisualPageExporter::render($response->getContent(), $routes);
                if (in_array($id, ['microsite-edit', 'microsite-links'])) {
                    $html = str_replace('</body>', '<script src="/assets/admin/microsite-editor.js" defer></script></body>', $html);
                    $html = preg_replace('/(<button[^>]*data-clear-file[^>]*) disabled(?:="disabled")?/', '$1', $html);
                }
                if ($id === 'plans-expanded') {
                    $html = preg_replace('/<details class="plan-details"/', '<details open class="plan-details"', $html, 1);
                }
                $this->assertStringNotContainsString('name="_token"', $html);
                file_put_contents($directory.'/'.$id.'.html', $html);
            }
        }
        $progress = app(OnboardingProgressService::class)->forOrganizations(Organization::with('currentSubscription.plan')->get());
        foreach (Organization::with('currentSubscription.plan')->get() as $organization) {
            $manifest['clients'][] = ['name' => $organization->name, 'id' => $organization->id, 'plan' => $organization->currentSubscription?->plan->name,
                'state' => app(SubscriptionStatusService::class)->status($organization), 'progress' => $progress[$organization->id]['percent']];
        }
        $this->assertSame(30, Organization::count());
        $this->assertSame(100, $progress[$org['restaurant']->id]['percent']);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        Bus::assertNothingDispatched();
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('jobs')->count());
        if ($directory) {
            file_put_contents($directory.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $html = '<!doctype html><html lang="es"><meta charset="utf-8"><title>Escenario integral ACERCA</title><style>body{font:16px system-ui;background:#f6f4fb;color:#252033;margin:40px;max-width:1300px}h1{color:#7136bc}nav{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}a{display:block;background:white;border:1px solid #ddd3eb;border-radius:10px;padding:16px;color:#6235a0}table{background:white;width:100%;border-collapse:collapse}td,th{text-align:left;padding:10px;border-bottom:1px solid #eee}</style><h1>FIXTURE VISUAL AISLADO</h1><p>ACERCA · 28/09/2026 · 30 clientes ficticios · Un escenario integral. Sin conexión a acerca_dev.</p><p>Las páginas son renders reales. Los enlaces capturados funcionan; escrituras, envíos y filtros dinámicos están deshabilitados. Usa las variantes del índice.</p><nav>';
            foreach ($pages as $id => [$label]) {
                $html .= '<a href="/preview/'.$id.'.html">'.htmlspecialchars($label).'</a>';
            }
            $html .= '</nav><h2>Estados calculados por el sistema</h2><table><tr><th>Cliente</th><th>Plan</th><th>Estado</th><th>Configuración</th></tr>';
            foreach ($manifest['clients'] as $client) {
                $html .= '<tr><td>'.htmlspecialchars($client['name']).'</td><td>'.htmlspecialchars($client['plan'] ?? 'Sin contrato').'</td><td>'.$client['state'].'</td><td>'.$client['progress'].'%</td></tr>';
            }
            file_put_contents($directory.'/index.html', $html.'</table></html>');
        }
        fwrite(STDERR, "\nINTEGRAL_PAGES ".count($pages).' CLIENTS '.Organization::count()."\n");
    }

    public function test_export_removes_transmission_controls_and_external_links(): void
    {
        $html = VisualPageExporter::render('<html><body><main id="main-content"><a href="http://localhost/admin/clients">Clientes</a><a href="https://example.test">Externo</a><form action="/write"><input type="hidden" name="_token" value="fixture-secret"><button onclick="send()">Guardar</button></form><script>send()</script></main></body></html>', ['/admin/clients' => 'clients']);
        $this->assertStringContainsString('/preview/clients.html', $html);
        $this->assertStringNotContainsString('https://example.test', $html);
        $this->assertStringNotContainsString('fixture-secret', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('action=', $html);
        $this->assertStringContainsString('disabled', $html);
    }
}
