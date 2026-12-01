<?php

namespace App\Services;

use App\Models\CommercialSolution;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CommercialTerms
{
    /** HTML controls are text; convert only the dedicated positive-integer control.
     * Domain JSON limits are never accepted through this form boundary.
     */
    public function fromForm(array $input): array
    {
        Validator::make($input, [
            'limits' => 'prohibited', 'solutions' => 'sometimes|array',
            'solutions.*' => 'array:included,metrics', 'solutions.*.included' => 'required|boolean',
            'solutions.*.metrics' => 'sometimes|array', 'solutions.*.metrics.*' => 'array:mode,value',
            'solutions.*.metrics.*.mode' => 'required|in:undefined,unlimited,value',
            'solutions.*.metrics.*.value' => 'nullable|string|max:19',
        ])->validate();
        $rows = [];
        foreach ($input['solutions'] ?? [] as $id => $fields) {
            $solution = ctype_digit((string) $id) ? CommercialSolution::find($id) : null;
            if (! $solution) {
                throw ValidationException::withMessages(['solutions' => 'La solución seleccionada no existe.']);
            }
            $limits = [];
            foreach ($fields['metrics'] ?? [] as $key => $metric) {
                if (! isset(CommercialSolutionMetrics::forSolution($solution->slug)[$key])) {
                    throw ValidationException::withMessages(['solutions' => 'Métrica no permitida para esta solución.']);
                }
                if ($metric['mode'] === 'undefined') {
                    continue;
                }
                if ($metric['mode'] === 'unlimited') {
                    $limits[$key] = null;
                } else {
                    $value = $metric['value'] ?? '';
                    $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if (! preg_match('/^[1-9][0-9]*$/D', $value) || $integer === false) {
                        throw ValidationException::withMessages(["solutions.$id.metrics.$key.value" => 'Introduce un entero positivo.']);
                    }
                    $limits[$key] = $integer;
                }
            }
            CommercialSolutionMetrics::validate($solution->slug, $limits);
            if ($fields['included']) {
                $rows[] = ['commercial_solution_id' => $solution->id, 'solution_name_snapshot' => $solution->name,
                    'limits_schema_version' => CommercialSolutionMetrics::VERSION, 'limits' => $limits];
            }
        }

        return $rows;
    }

    public function savePlan(Plan $plan, array $input): void
    {
        DB::transaction(function () use ($plan, $input) {
            $plan = Plan::lockForUpdate()->findOrFail($plan->id);
            abort_if($plan->slug === FreeTrial::PLAN, 422, 'La oferta interna de prueba conserva su configuración aprobada.');
            $rows = $this->fromForm($input);
            if (count($rows) === 1 && CommercialSolution::find($rows[0]['commercial_solution_id'])?->slug === 'leads') {
                throw ValidationException::withMessages(['solutions' => 'Leads es una funcionalidad incluida, no una oferta individual.']);
            }
            $existing = $plan->solutions()->pluck('commercial_solution_id')->all();
            foreach ($rows as $row) {
                $solution = CommercialSolution::findOrFail($row['commercial_solution_id']);
                if (! $solution->is_active && ! in_array($solution->id, $existing, true)) {
                    throw ValidationException::withMessages(['solutions' => 'Activa la solución antes de añadirla a una oferta.']);
                }
            }
            $plan->solutions()->delete();
            foreach ($rows as $row) {
                unset($row['solution_name_snapshot']);
                $plan->solutions()->create($row);
            }
        });
    }

    public function freeze(Plan $plan): array
    {
        // Call inside the contracting transaction; the same plan lock serializes offer edits.
        $plan = Plan::lockForUpdate()->findOrFail($plan->id);
        $rows = $plan->solutions()->with('commercialSolution')->orderBy('commercial_solution_id')->get()->map(function ($row) {
            $result = ['commercial_solution_id' => $row->commercial_solution_id, 'solution_name_snapshot' => $row->commercialSolution->name,
                'limits_schema_version' => $row->limits_schema_version,
                'limits' => CommercialSolutionMetrics::validate($row->commercialSolution->slug, $row->limits, $row->limits_schema_version)];
            if ($row->commercialSolution->slug === 'loyalty') {
                $tier = app(LoyaltyCommercial::class)->includedTier($row);
                if ($tier) {
                    \App\Models\CommercialServiceLevel::whereHas('commercialSolution', fn ($q) => $q->where('slug', 'loyalty'))->lockForUpdate()->get();
                    $level = app(LoyaltyCommercial::class)->levels()[$tier];
                    if (($level['active'] ?? true) === false) {
                        throw ValidationException::withMessages(['plan_id' => 'El nivel incluido de Fidelización no está disponible para contratar.']);
                    }
                    $result['loyalty_included_price'] = number_format($level['cents'] / 100, 2, '.', '');
                    $result['loyalty_supplement'] = 0;
                }
            }
            return $result;
        })->all();

        // Keep the existing automatic-payment snapshot format. Manual contracting
        // rejects empty offers before creating a subscription.
        return ['solutions' => $rows, 'confirmed' => $rows !== [], 'usage_timezone' => config('acerca.timezone')];
    }

    public function apply(Subscription $subscription, array $snapshot, ?int $actor): void
    {
        DB::transaction(function () use ($subscription, $snapshot, $actor) {
            $subscription = Subscription::lockForUpdate()->findOrFail($subscription->id);
            if ($subscription->commercial_terms_confirmed_at) {
                throw ValidationException::withMessages(['solutions' => 'Las condiciones ya están confirmadas.']);
            }
            $subscription->solutions()->delete();
            foreach ($snapshot['solutions'] as $row) {
                $subscription->solutions()->create($row);
            }
            $subscription->forceFill([
                'usage_timezone' => $snapshot['usage_timezone'],
                'commercial_terms_confirmed_at' => $snapshot['confirmed'] ? now() : null,
                'commercial_terms_confirmed_by' => $snapshot['confirmed'] ? $actor : null,
            ])->save();
        });
    }
}
