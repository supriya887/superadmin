<?php

namespace Tests\Unit;

use App\Http\Controllers\SuperAdmin\Crm\Api\QuotationController;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class ApiQuotationPlanProvidersTest extends TestCase
{
    public function test_api_accepts_different_plans_from_the_same_provider(): void
    {
        $controller = new QuotationController();
        $checkPlans = new ReflectionMethod(QuotationController::class, 'checkPlans');
        $checkPlans->setAccessible(true);

        $result = $checkPlans->invoke($controller, [
            ['provider_id' => 7, 'plan_id' => 21],
            ['provider_id' => 7, 'plan_id' => 22],
        ]);

        $this->assertNull($result);
    }

    public function test_api_accepts_plans_from_different_providers(): void
    {
        $controller = new QuotationController();
        $checkPlans = new ReflectionMethod(QuotationController::class, 'checkPlans');
        $checkPlans->setAccessible(true);

        $result = $checkPlans->invoke($controller, [
            ['provider_id' => 7, 'plan_id' => 21],
            ['provider_id' => 8, 'plan_id' => 31],
        ]);

        $this->assertNull($result);
    }

    public function test_api_rejects_the_same_provider_plan_pair_twice(): void
    {
        $controller = new QuotationController();
        $checkPlans = new ReflectionMethod(QuotationController::class, 'checkPlans');
        $checkPlans->setAccessible(true);

        $this->expectException(ValidationException::class);

        $checkPlans->invoke($controller, [
            ['provider_id' => 7, 'plan_id' => 21],
            ['provider_id' => 7, 'plan_id' => 21],
        ]);
    }

}
