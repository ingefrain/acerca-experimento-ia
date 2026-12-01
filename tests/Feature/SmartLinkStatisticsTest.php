<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SmartLinkStatistics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class SmartLinkStatisticsTest extends TestCase
{
    use CreatesSaas, RefreshDatabase;

    public function test_period_origins_devices_and_unavailable_attempts_are_separated(): void
    {
        $link = $this->ra['smart-links'];
        foreach ([['qr','iPhone Mobile',null], ['nfc','Windows NT',null], [null,null,null], ['qr','bot',['resolution'=>'temporarily_unavailable']]] as [$source,$agent,$metadata]) {
            $link->analyticsEvents()->create(['organization_id'=>$this->a->id,'event_type'=>'visit','source'=>$source,'user_agent'=>$agent,'metadata'=>$metadata]);
        }
        $old = $link->analyticsEvents()->create(['organization_id'=>$this->a->id,'event_type'=>'visit']);
        $old->forceFill(['created_at'=>now()->subDays(31)])->save();
        $this->rb['smart-links']->analyticsEvents()->create(['organization_id'=>$this->b->id,'event_type'=>'visit']);
        foreach (['day','week','month'] as $group) {
            $stats = app(SmartLinkStatistics::class)->forLink($link,$group);
            $this->assertSame(3,$stats['total']);
            $this->assertSame(1,$stats['unavailable']);
            $this->assertSame(['QR'=>1,'NFC'=>1,'No identificado'=>1],$stats['origins']);
            $this->assertSame(['Móvil'=>1,'Escritorio'=>1,'Desconocido'=>1],$stats['devices']);
            $this->assertSame(3,array_sum(array_column($stats['buckets'],'count')));
        }
        $this->assertCount(30,app(SmartLinkStatistics::class)->forLink($link)['buckets']);
    }

    public function test_empty_chart_and_admin_page_are_accessible_without_export(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $link=$this->ra['smart-links'];
        $this->get(route('admin.smart-links.show',[$link,'group'=>'week']))->assertOk()
            ->assertSee('No hay accesos con redirección')->assertSee('Ver valores del gráfico')->assertDontSee('Exportar')
            ->assertSee('smart-url-area', false)->assertSee('Copiar enlace NFC')->assertSee('Compartir enlace directo')
            ->assertDontSee('Ver QR del enlace NFC')->assertDontSee('Compartir enlace QR');
        $this->get(route('admin.smart-links.share-qr', [$link, 'source'=>'invalid']))->assertSessionHasErrors('source');
        $this->get(route('admin.smart-links.show',[$link,'group'=>'invalid']))->assertSessionHasErrors('group');
        $this->actingAs($this->client);
        $this->contractSolutions(['smart-links']);
        $this->get(route('admin.smart-links.show',$this->rb['smart-links']))->assertNotFound();
    }

    public function test_date_boundary_uses_business_timezone(): void
    {
        $link=$this->ra['smart-links'];
        $start=\Carbon\CarbonImmutable::now(config('acerca.timezone'))->startOfDay()->subDays(29)->utc();
        foreach ([$start,$start->subSecond()] as $date) {
            $event=$link->analyticsEvents()->create(['organization_id'=>$this->a->id,'event_type'=>'visit']);
            $event->forceFill(['created_at'=>$date])->save();
        }
        $stats=app(SmartLinkStatistics::class)->forLink($link);
        $this->assertSame(1,$stats['total']);
        $this->assertSame(1,$stats['buckets'][0]['count']);
    }
}
