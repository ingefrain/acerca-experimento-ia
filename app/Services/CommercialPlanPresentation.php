<?php
namespace App\Services;
use App\Models\Plan;

/** Read-only labels: no contracting, snapshots, charges or catalogue mutation. */
class CommercialPlanPresentation
{
    private const SOLUTION_ORDER = ['reviews', 'smart-links', 'microsite', 'appointments', 'leads', 'loyalty', 'menu', 'product-sheets'];

    public function label(Plan $plan): string
    {
        return $this->summary($plan).' - '.$this->includedSolutions($plan);
    }

    public function summary(Plan $plan): string
    {
        $label = $plan->name.' · $'.number_format($plan->price, 2).' '.$plan->currency
            .' · '.(Plan::INTERVALS[$plan->billing_interval] ?? $plan->billing_interval);

        if ($plan->is_featured) {
            $label .= ' · Fijado';
        }

        return $label;
    }

    public function optionLabel(Plan $plan): string
    {
        return $plan->name.' · $'.number_format($plan->price, 2).' '.$plan->currency;
    }

    public function features(Plan $plan): array
    {
        $plan->loadMissing('solutions.commercialSolution');
        $features = [];
        $rows = $plan->solutions->sortBy(function ($row) {
            $index = array_search($row->commercialSolution->slug, self::SOLUTION_ORDER, true);
            return $index === false ? count(self::SOLUTION_ORDER) : $index;
        });
        foreach ($rows as $row) {
            $solution = $row->commercialSolution;
            $details = [];
            foreach (CommercialSolutionMetrics::forSolution($solution->slug) as $key => $definition) {
                $limits = (array) $row->limits;
                $details[] = $definition['label'].': '.(! array_key_exists($key, $limits) ? 'Sin definir'
                    : ($limits[$key] === null ? 'Sin límite contractual' : number_format($limits[$key])));
            }
            $features[] = ['name' => $solution->name, 'details' => $details];
        }

        return $features;
    }

    private function includedSolutions(Plan $plan): string
    {
        return implode(' + ', array_map(function ($feature) {
            return implode(' · ', array_merge([$feature['name']], $feature['details']));
        }, $this->features($plan)) ?: ['Sin servicios configurados']);
    }
}
