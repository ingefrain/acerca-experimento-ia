<?php

namespace Tests\BillingPostgres;

use App\Models\LoyaltySelfServicePortal;
use App\Models\Menu;
use App\Models\Microsite;
use App\Models\Organization;
use App\Models\SellerCard;
use App\Models\SmartLink;
use App\Models\User;
use App\Services\SellerCardDestination;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SellerCardsTest extends TestCase
{
    public function test_multiple_cards_share_the_public_home_independently_in_demo_and_production(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame('acerca_test', DB::selectOne('select current_database() as n')->n);
        $schema = 'billing_test_'.bin2hex(random_bytes(6));
        $original = config('database.connections.pgsql');
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            config(['database.connections.pgsql.search_path' => $schema, 'app.url' => 'https://acerca.mx', 'acerca.site_mode' => 'production']);
            DB::purge('pgsql');
            $this->assertSame($schema, DB::selectOne('select current_schema() as n')->n);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
            Http::preventStrayRequests();

            $admin = User::factory()->superAdmin()->create();
            $sellers = collect(range(1, 3))->map(function () {
                $seller = User::factory()->create();
                $seller->forceFill(['internal_role' => 'commercial_executive'])->save();

                return $seller;
            });

            $scenarios = [
                ['mode' => 'production', 'host' => 'acerca.mx'],
                ['mode' => 'demo', 'host' => 'efra.biz'],
            ];
            $productionCards = collect();
            foreach ($scenarios as $scenario) {
                $root = 'https://'.$scenario['host'];
                config(['app.url' => $root, 'acerca.site_mode' => $scenario['mode']]);
                \Illuminate\Support\Facades\URL::forceRootUrl($root);
                $cards = collect();

                $this->assertSame($root, config('app.url'));
                $this->assertTrue(app(\App\Services\SitePolicy::class)->valid());
                $this->assertSame($scenario['host'], parse_url(route('admin.cards.batch'), PHP_URL_HOST));

                foreach ($sellers as $index => $seller) {
                    $response = $this->actingAs($admin)->post(route('admin.cards.batch'), [
                        'name' => $scenario['mode'].' shared destination '.$index,
                        'seller_id' => $seller->id,
                        'quantity' => 1,
                    ]);
                    $response->assertRedirect()->assertSessionHasNoErrors();
                    $batch = DB::table('seller_card_batches')->orderByDesc('id')->first();
                    $cards->push(SellerCard::where('batch_id', $batch->id)->firstOrFail());
                }

                foreach ($cards as $index => $card) {
                    if ($index === 0) {
                        $this->actingAs($sellers[$index])->post(route('admin.cards.preview', $card), [
                            'destination' => $root,
                            'revision' => 0,
                        ])->assertOk()->assertSee('Página principal de ACERCA');
                    }
                    $this->actingAs($sellers[$index])->postJson(route('admin.cards.assign', $card), [
                        'destination' => $root,
                        'revision' => 0,
                        'confirm' => 1,
                    ])->assertOk()->assertJson(['saved' => true]);
                    $this->assertSame($root, $card->fresh()->destination_url);
                    $this->assertSame('external', $card->fresh()->target_type);
                    $this->assertNull($card->fresh()->target_id);
                    $this->assertNull($card->fresh()->organization_id);

                    if ($index === 1) {
                        $this->assertSame(2, SellerCard::where('destination_url', $root)->count());
                    }
                }

                $this->assertSame(3, SellerCard::where('destination_url', $root)->count());
                $this->assertCount(3, $cards->pluck('code')->unique());
                $this->assertCount(3, $cards->pluck('folio')->unique());
                $this->assertCount(3, $cards->map(fn ($card) => route('cards.public', $card->code))->unique());
                foreach ($cards as $card) {
                    $this->get(route('cards.public', $card->code))->assertRedirect($root);
                    $this->assertSame($card->batch->seller_id, $card->fresh()->batch->seller_id);
                }

                if ($scenario['mode'] === 'production') {
                    $productionCards = $cards;
                }
            }

            config(['app.url' => 'https://acerca.mx', 'acerca.site_mode' => 'production']);
            \Illuminate\Support\Facades\URL::forceRootUrl('https://acerca.mx');
            $changed = $productionCards[1];
            $this->actingAs($sellers[1])->postJson(route('admin.cards.assign', $changed), [
                'destination' => 'https://example.com/campaign',
                'revision' => 1,
                'confirm' => 1,
            ])->assertOk()->assertJson(['saved' => true]);
            $this->assertSame('https://example.com/campaign', $changed->fresh()->destination_url);
            $this->assertSame('https://acerca.mx', $productionCards[0]->fresh()->destination_url);
            $this->assertSame('https://acerca.mx', $productionCards[2]->fresh()->destination_url);

            $unsafe = [
                'https://acerca.mx/admin',
                'https://acerca.mx/login',
                'https://acerca.mx/activate-account/private-token',
                'https://acerca.mx/n/'.$productionCards[1]->code,
                'http://127.0.0.1',
                'https://user:secret@example.com',
                'https://example.com:8080/path',
            ];
            foreach ($unsafe as $url) {
                $this->actingAs($sellers[0])->postJson(route('admin.cards.preview', $productionCards[0]), [
                    'destination' => $url,
                    'revision' => 1,
                ])->assertUnprocessable()->assertJsonValidationErrors('destination');
            }

            $this->assertSame(2, DB::table('seller_card_changes')->where('card_id', $changed->id)->count());
            $this->assertSame(1, DB::table('seller_card_changes')->where('card_id', $productionCards[0]->id)->count());
            $this->assertSame(1, DB::table('seller_card_changes')->where('card_id', $productionCards[2]->id)->count());
            $this->assertSame(1, DB::table('seller_card_changes')->where('card_id', $cards[0]->id)->count());
            $this->assertSame(1, DB::table('seller_card_changes')->where('card_id', $cards[1]->id)->count());
            $this->assertSame(1, DB::table('seller_card_changes')->where('card_id', $cards[2]->id)->count());
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }

    public function test_inventory_assignment_permissions_and_corrections(): void
    {
        $this->assertSame('pgsql', DB::getDriverName());
        $this->assertSame('acerca_test', DB::selectOne('select current_database() as n')->n);
        $schema = 'billing_test_'.bin2hex(random_bytes(6));
        $original = config('database.connections.pgsql');
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            config(['database.connections.pgsql.search_path' => $schema, 'app.url' => 'http://localhost', 'acerca.site_mode' => 'production']);
            DB::purge('pgsql');
            $this->assertSame($schema, DB::selectOne('select current_schema() as n')->n);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'pgsql', '--force' => true]));
            Http::preventStrayRequests();
            $admin = User::factory()->superAdmin()->create();
            $seller = User::factory()->create();
            $seller->forceFill(['internal_role' => 'commercial_executive'])->save();
            $other = User::factory()->create();
            $other->forceFill(['internal_role' => 'commercial_executive'])->save();
            $client = User::factory()->create();
            $this->actingAs($admin)->post(route('admin.cards.batch'), ['name' => 'Lote Michel', 'seller_id' => $seller->id, 'quantity' => 2])->assertRedirect()->assertSessionHasNoErrors();
            $card = SellerCard::firstOrFail();
            $this->assertSame(2, SellerCard::count());
            $this->assertSame(48, strlen($card->code));
            $this->actingAs($other)->get(route('admin.cards.show', $card))->assertForbidden();
            $this->actingAs($client)->get(route('admin.cards.index'))->assertForbidden();
            $this->actingAs($seller)->post(route('admin.cards.batch'), ['name' => 'No', 'seller_id' => $seller->id, 'quantity' => 1])->assertForbidden();
            $this->get(route('admin.cards.index'))->assertOk()->assertSee($card->folio);
            $this->get(route('cards.public', $card->code))->assertOk()->assertSee('pendiente de activación');
            $org = Organization::create(['name' => 'Cliente A', 'slug' => 'cliente-a']);
            $org2 = Organization::create(['name' => 'Cliente B', 'slug' => 'cliente-b']);
            $micro = Microsite::create(['organization_id' => $org->id, 'title' => 'Micrositio', 'slug' => 'micro', 'is_active' => true]);
            $url = route('microsites.public', $micro->slug);
            $this->post(route('admin.cards.preview', $card), ['destination' => $url, 'revision' => 0])->assertOk()->assertSee('Cliente A');
            $this->post(route('admin.cards.assign', $card), ['destination' => $url, 'revision' => 0])->assertSessionHasErrors('confirm');
            $this->post(route('admin.cards.assign', $card), ['destination' => $url, 'revision' => 0, 'confirm' => 1])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($org->id, $card->fresh()->organization_id);
            $this->get(route('admin.cards.index'))->assertViewHas('cards', fn ($cards) => ! $cards->contains('id', $card->id));
            $this->get(route('admin.cards.index', ['q' => $card->folio]))->assertSee($card->folio)->assertSee('Cliente A');
            $this->get(route('admin.cards.index', ['state' => 'assigned']))->assertOk()
                ->assertViewHas('cards', fn ($cards) => $cards->count() === 1 && $cards->contains('id', $card->id))
                ->assertViewHas('counts', ['total' => 2, 'free' => 1, 'assigned' => 1]);
            $this->actingAs($other)->get(route('admin.cards.index', ['state' => 'all', 'seller' => $seller->id, 'batch' => $card->batch_id]))
                ->assertOk()->assertViewHas('cards', fn ($cards) => $cards->isEmpty())
                ->assertViewHas('counts', ['total' => 0, 'free' => 0, 'assigned' => 0]);
            $this->actingAs($admin)->get(route('admin.cards.index', ['seller' => $other->id]))
                ->assertOk()->assertViewHas('cards', fn ($cards) => $cards->isEmpty());
            $this->actingAs($seller);
            $this->postJson(route('admin.cards.preview', $card), ['destination' => 'http://127.0.0.1', 'revision' => 1])
                ->assertUnprocessable()->assertJsonValidationErrors('destination');
            $this->get(route('admin.cards.show', $card))->assertOk()->assertSee('CORREGIR TARJETA')->assertSee('#B91C1C');
            $this->get(route('cards.public', $card->code))->assertRedirect($url)->assertHeader('Cache-Control', 'no-store, private');
            $micro->update(['slug' => 'renamed']);
            $this->get(route('cards.public', $card->code))->assertRedirect(route('microsites.public', 'renamed'));
            $url2 = route('booking.show', $org2->slug);
            $this->post(route('admin.cards.assign', $card), ['destination' => $url2, 'revision' => 0, 'confirm' => 1])->assertStatus(409);
            $this->postJson(route('admin.cards.assign', $card), ['destination' => $url2, 'revision' => 1, 'confirm' => 1])->assertOk()->assertJson(['saved' => true]);
            $this->assertSame($org2->id, $card->fresh()->organization_id);
            $this->assertSame(2, DB::table('seller_card_changes')->count());
            foreach (['http://127.0.0.1', 'http://localhost/admin', 'http://localhost/activate-account/secret', route('cards.public', $card->code), 'http://localhost/book/cliente-b?next=evil'] as $bad) {
                $this->post(route('admin.cards.preview', $card), ['destination' => $bad, 'revision' => 2])->assertSessionHasErrors('destination');
            }
            $this->actingAs($other)->post(route('admin.cards.assign', $card), ['destination' => $url2, 'revision' => 2, 'confirm' => 1])->assertForbidden();
            $org2->update(['is_active' => false]);
            $this->get(route('cards.public', $card->code))->assertStatus(503);

            $this->actingAs($seller)->get(route('admin.cards.qr', $card))->assertOk()->assertHeader('Content-Type', 'image/png');
            $dest = app(SellerCardDestination::class);
            $menu = Menu::create(['organization_id' => $org->id, 'name' => 'Menu', 'slug' => 'menu', 'is_active' => true]);
            $this->assertSame('menu', $dest->parse(route('menus.public', $menu->slug))['type']);
            $portal = LoyaltySelfServicePortal::create(['organization_id' => $org->id, 'is_enabled' => true]);
            $this->assertSame('loyalty', $dest->parse(route('loyalty.portal', $portal->code))['type']);
            $smart = SmartLink::create(['organization_id' => $org->id, 'code' => 'test', 'name' => 'Review', 'destination_type' => 'redirect', 'destination_url' => 'https://example.com', 'is_active' => true]);
            $this->assertSame('smartlink', $dest->parse(url('/t/test'))['type']);
            $this->assertSame('microsite', $dest->parse(route('microsites.public', 'renamed'))['type']);
            $this->actingAs($admin)->get(route('admin.cards.export', $card->batch_id))->assertOk()->assertDownload();
            $external = 'https://search.google.com/local/writereview?placeid=example#reviews';
            $this->actingAs($seller)->post(route('admin.cards.preview', $card), ['destination' => $external, 'revision' => 2])
                ->assertOk()->assertSee('search.google.com')->assertSee('Enlace externo');
            $this->postJson(route('admin.cards.assign', $card), ['destination' => $external, 'revision' => 2, 'confirm' => 1])->assertOk();
            $this->get(route('cards.public', $card->code))->assertRedirect($external)->assertHeader('Cache-Control', 'no-store, private');
            $this->get(route('admin.cards.index', ['state' => 'assigned']))->assertSee('Enlace externo');
            $this->assertNull($card->fresh()->target_id);
            $this->assertSame($external, $card->fresh()->destination_url);
            $this->postJson(route('admin.cards.assign', $card), ['destination' => $external, 'organization_id' => $org->id, 'revision' => 3, 'confirm' => 1])->assertUnprocessable();
            $org->forceFill(['acquired_by' => $seller->id, 'acquisition_type' => 'vendedor'])->save();
            $this->postJson(route('admin.cards.assign', $card), ['destination' => $external, 'revision' => 3, 'confirm' => 1])->assertOk();
            $this->assertNull($card->fresh()->organization_id);
            $this->get(route('admin.cards.show', $card))->assertOk()->assertDontSee('external-client')->assertDontSee('Cliente para enlace externo');
            $this->post(route('admin.cards.preview', $card), ['destination' => route('microsites.public', 'renamed'), 'revision' => 4])->assertOk()->assertSee('Cliente identificado')->assertSee('Cliente A');
            $this->postJson(route('admin.cards.assign', $card), ['destination' => route('microsites.public', 'renamed'), 'revision' => 4, 'confirm' => 1])->assertOk();
            $this->assertNull($card->fresh()->destination_url);
            foreach (['javascript:alert(1)', 'https://user:pass@example.com', 'http://localhost', 'http://10.0.0.1', 'http://2130706433', 'https://efra.biz/n/abc', 'https://example.local', 'https://example.com/%0d%0aLocation:evil'] as $bad) {
                $this->postJson(route('admin.cards.preview', $card), ['destination' => $bad, 'revision' => 5])->assertUnprocessable();
            }
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
            config(['database.connections.pgsql' => $original]);
            DB::purge('pgsql');
        }
    }
}
