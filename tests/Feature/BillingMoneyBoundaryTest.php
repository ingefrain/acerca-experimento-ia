<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\User;
use App\Services\ManualPaymentApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSaas;
use Tests\TestCase;

class BillingMoneyBoundaryTest extends TestCase
{
    use CreatesSaas,RefreshDatabase;

    public function test_negative_cent_is_rejected_before_inserting_a_payment(): void
    {
        $charge = Charge::create(['organization_id' => $this->a->id, 'kind' => 'manual', 'amount' => '0.01', 'currency' => 'MXN', 'status' => 'pending', 'due_date' => now()->toDateString(), 'concept' => 'LAB negative-cent regression']);
        $user = User::factory()->superAdmin()->create();
        try {
            app(ManualPaymentApplicationService::class)->registerAndApply($charge, ['amount' => '-0.01', 'paid_at' => now()->toIso8601String(), 'payment_method' => 'cash', 'concept' => 'LAB negative', 'idempotency_key' => (string) Str::uuid()], $user->id);
            $this->fail('Negative payment accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }
        $this->assertSame(0, $charge->payments()->count());
        $this->assertSame(1, $charge->fresh()->balanceCents());
    }
}
