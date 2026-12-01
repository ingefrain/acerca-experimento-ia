<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreChargeRequest;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Requests\StoreChargeWaiverRequest;
use App\Models\Charge;
use App\Models\Organization;
use App\Models\Payment;
use App\Services\BillingService;
use App\Services\BillingSummaryService;
use App\Services\ChargeWaiverService;
use App\Services\ChargeSummaryQuery;
use App\Services\ManualPaymentApplicationService;
use App\Services\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['organization_id' => ['nullable', 'integer', 'exists:organizations,id'], 'status' => ['nullable', Rule::in(['pending', 'partial', 'overdue', 'paid', 'cancelled', 'upcoming'])], 'balance' => ['nullable', Rule::in(['outstanding'])],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')]]);
        $summary = app(ChargeSummaryQuery::class);
        $query = $summary->query()->with('organization')->when($filters['organization_id'] ?? null, fn ($q, $id) => $q->where('charges.organization_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->where('due_date', '>=', $date))->when($filters['to'] ?? null, fn ($q, $date) => $q->where('due_date', '<=', $date));
        $summary->filter($query, $filters['status'] ?? null);
        if (($filters['balance'] ?? null) === 'outstanding') {
            $summary->outstanding($query);
        }
        $payments = Payment::with('organization')->when($filters['organization_id'] ?? null, fn ($q, $id) => $q->where('organization_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->where('paid_at', '>=', CarbonImmutable::parse($date, config('acerca.timezone'))->utc()))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->where('paid_at', '<', CarbonImmutable::parse($date, config('acerca.timezone'))->addDay()->utc()));

        return view('admin.saas.billing', ['charges' => $query->orderBy('due_date')->paginate(20, ['*'], 'charges_page')->withQueryString(), 'payments' => $payments->latest('paid_at')->paginate(20, ['*'], 'payments_page')->withQueryString(),
            'organizations' => Organization::select('id', 'name')->orderBy('name')->get(), 'metrics' => app(BillingSummaryService::class)->metrics()]);
    }

    public function storeCharge(StoreChargeRequest $request, Organization $organization, BillingService $billing)
    {
        $data = $request->validated();
        $billing->charge($organization, $data);

        return back()->with('status', 'Cargo registrado.');
    }

    public function storePayment(StorePaymentRequest $request, Charge $charge, ManualPaymentApplicationService $payments)
    {
        $data = $request->validated();
        $result = $payments->registerAndApply($charge, $data, $request->user()->id);

        if ($result->balanceCents > 0) {
            $message = 'Pago registrado. Saldo pendiente: '.Money::format($result->balanceCents).'.';
            if ($result->contractual) {
                $message .= ' La cobertura se actualizará cuando el cargo quede liquidado.';
            }
        } elseif ($result->coveredThrough) {
            $message = 'Pago registrado. Cobertura contractual hasta '.$result->coveredThrough->setTimezone(config('acerca.timezone'))->format('d/m/Y').'.';
            if ($charge->subscription()->value('status') === 'suspended') {
                $message .= ' La suspensión administrativa permanece vigente.';
            }
        } else {
            $message = 'Pago registrado. Cargo liquidado.';
        }

        return back()->with('status', $message);
    }

    public function waive(StoreChargeWaiverRequest $request, Charge $charge, ChargeWaiverService $waivers)
    {
        $adjustment = $waivers->waive($charge, $request->validated(), $request->user()->id);
        $message = $adjustment->grants_coverage
            ? 'Condonación registrada. La cobertura contractual fue evaluada y el periodo concedido quedó en el historial.'
            : 'Condonación registrada como ajuste; no se registró ingreso ni se concedió cobertura.';

        return back()->with('status', $message);
    }

    public function updateCharge(StoreChargeRequest $request, Organization $organization, Charge $charge, BillingService $billing)
    {
        $billing->updateCharge($organization, $charge, $request->validated());

        return back()->with('status', 'Cargo actualizado.');
    }

    public function cancelCharge(Charge $charge, BillingService $billing)
    {
        $billing->cancelCharge($charge);

        return back()->with('status', 'Cargo cancelado.');
    }
}
