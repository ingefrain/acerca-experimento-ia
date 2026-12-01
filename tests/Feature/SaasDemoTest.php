<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\SaasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaasDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_demo_is_repeatable_without_resetting_passwords_or_duplicating_payments(): void
    {
        User::factory()->superAdmin()->create();
        $this->seed(SaasDemoSeeder::class);
        $passwords = User::orderBy('id')->pluck('password', 'email')->all();
        $subscriptionSnapshot = fn () => Subscription::with(['solutions' => fn ($query) => $query->orderBy('id')])
            ->orderBy('id')->get()->map(fn (Subscription $subscription) => [
                'attributes' => $subscription->getAttributes(),
                'solutions' => $subscription->solutions->map(fn ($solution) => $solution->getAttributes())->all(),
            ])->all();
        $subscriptions = $subscriptionSnapshot();
        $this->assertNotEmpty($subscriptions);
        $this->seed(SaasDemoSeeder::class);

        $this->assertSame($passwords, User::orderBy('id')->pluck('password', 'email')->all());
        $this->assertSame(5, User::count());
        $this->assertSame(count($subscriptions), Subscription::count());
        $this->assertSame($subscriptions, $subscriptionSnapshot());
        $this->assertSame(2, Charge::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame('799.00', Payment::firstOrFail()->amount);
        $this->assertSame('active', Organization::where('slug', 'barberia-acerca')->firstOrFail()->currentSubscription->status);
        $this->assertSame('expired', Organization::where('slug', 'cafe-acerca')->firstOrFail()->currentSubscription->status);
    }

    public function test_demo_seeder_refuses_production_before_creating_data(): void
    {
        app()->detectEnvironment(fn () => 'production');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('sólo se permite en local/testing');
        app(SaasDemoSeeder::class)->run();
    }
}
