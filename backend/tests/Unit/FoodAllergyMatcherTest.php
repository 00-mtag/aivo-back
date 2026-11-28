<?php

namespace Tests\Unit;

use App\Support\FoodAllergyMatcher;
use PHPUnit\Framework\TestCase;

class FoodAllergyMatcherTest extends TestCase
{
    public function test_unspecified_soy_sauce_is_flagged_for_wheat_allergy(): void
    {
        $this->assertTrue(FoodAllergyMatcher::matches('Chicken, soy sauce, vinegar.', 'Wheat'));
    }
}
