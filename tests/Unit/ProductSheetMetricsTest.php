<?php
namespace Tests\Unit;
use App\Services\CommercialSolutionMetrics;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
class ProductSheetMetricsTest extends TestCase
{
    public function test_defined_tiers_and_missing_capacity_remain_distinct(): void
    {
        foreach ([100,500,2000] as $capacity) {
            $this->assertSame(['active_product_sheets'=>$capacity],CommercialSolutionMetrics::validate('microsite',['active_product_sheets'=>$capacity]));
        }
        $this->assertSame([],CommercialSolutionMetrics::validate('microsite',[]));
        $this->assertSame('capacity',CommercialSolutionMetrics::forSolution('microsite')['active_product_sheets']['type']);
        $this->expectException(ValidationException::class);
        CommercialSolutionMetrics::validate('microsite',['active_product_sheets'=>null]);
    }
    public function test_other_quotas_cannot_be_used_for_product_sheets(): void
    {
        $this->expectException(ValidationException::class);
        CommercialSolutionMetrics::validate('microsite',['active_customers'=>500]);
    }
}
