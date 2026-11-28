<?php

namespace App\Support;

final class FoodAllergyMatcher
{
    private const ALLERGEN_TERMS = [
        'milk' => ['milk', 'casein', 'whey', 'lactose', 'butter', 'cream', 'cheese', 'yogurt', 'ghee'],
        'eggs' => ['egg', 'eggs', 'albumin', 'lysozyme'],
        'peanuts' => ['peanut', 'peanuts'],
        'tree nuts' => ['tree nut', 'tree nuts', 'almond', 'cashew', 'hazelnut', 'macadamia', 'pecan', 'pistachio', 'walnut', 'brazil nut', 'brazil nuts'],
        'fish' => ['fish', 'anchovy', 'cod', 'salmon', 'sardine', 'tuna', 'trout'],
        'shellfish' => ['shellfish', 'shrimp', 'prawn', 'crab', 'lobster', 'clam', 'oyster', 'mussel', 'scallop'],
        'wheat' => ['wheat', 'spelt', 'durum', 'semolina', 'bulgur', 'couscous', 'soy sauce'],
        'soybeans' => ['soy', 'soya', 'soybean', 'soybeans', 'tofu', 'tempeh', 'edamame', 'miso'],
        'sesame' => ['sesame', 'tahini'],
    ];

    public static function matches(string $ingredients, string $allergy): bool
    {
        $allergy = mb_strtolower(trim($allergy));
        if ($allergy === '') {
            return false;
        }

        foreach (self::ALLERGEN_TERMS[$allergy] ?? [$allergy] as $term) {
            if (preg_match('/\b'.preg_quote($term, '/').'\b/iu', $ingredients) === 1) {
                return true;
            }
        }

        return false;
    }
}
