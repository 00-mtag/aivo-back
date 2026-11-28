<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiNutritionWeekPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_week_plan_uses_database_foods_and_saves_meals_and_weekly_calorie_goal(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        DB::table('user_profiles')->insert([
            'user_id' => $user->user_id,
            'dietary_preferences' => 'Vegetarian',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_profiles')->insert([
            'user_id' => $otherUser->user_id,
            'dietary_preferences' => 'Private dietary preference',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('food_allergies')->insert([
            [
                'user_id' => $user->user_id,
                'allergy_name' => 'Peanuts',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $otherUser->user_id,
                'allergy_name' => 'Private allergy',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Rice bowl',
            'ingredients' => 'Rice, salt (optional).',
            'calories' => 500,
            'protein' => 25,
            'carbohydrates' => 60,
            'fat' => 10,
            'serving_size' => '1',
            'serving_unit' => 'bowl',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        DB::table('food')->insert([
            'uploaded_by' => (string) $otherUser->user_id,
            'name' => 'Other user private food',
            'calories' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $date = Carbon::parse('2026-11-09')->addDays($offset)->toDateString();
            $days[] = [
                'date' => $date,
                'meals' => array_map(fn ($type) => [
                    'meal_type' => $type,
                    'items' => [['food_id' => $foodId, 'quantity' => 1]],
                ], ['Breakfast', 'Lunch', 'Dinner', 'Snack']),
            ];
        }
        Http::fake(fn () => Http::response(['message' => json_encode(['days' => $days])]));

        $this->actingAs($user)
            ->postJson('/api/nutrition/ai-week-plan', [
                'daily_calories' => 2050,
                'daily_protein' => 110,
                'daily_carbohydrates' => 250,
                'daily_fat' => 50,
                'start_date' => '2026-11-09',
                'goal' => 'Maintain fitness',
            ])
            ->assertOk()
            ->assertJsonCount(28, 'meals')
            ->assertJsonPath('nutrition_goal.daily_calories', 2050)
            ->assertJsonPath('meals.0.items.0.food_id', $foodId)
            ->assertJsonPath('meals.0.items.0.calories', 500)
            ->assertJsonPath('meals.0.items.0.protein', 25)
            ->assertJsonPath('meals.0.is_done', false)
            ->assertJsonPath('nutrition_goal.daily_protein', 110)
            ->assertJsonPath('nutrition_goal.daily_carbohydrates', 250)
            ->assertJsonPath('nutrition_goal.daily_fat', 50);

        $this->assertDatabaseCount('meals', 28);
        $this->assertDatabaseCount('meal_items', 28);
        $this->assertDatabaseCount('calorie_intake_records', 0);
        $this->assertDatabaseHas('nutrition_goal', [
            'user_id' => $user->user_id,
            'daily_calories' => 2050,
            'start_date' => '2026-11-09 00:00:00',
            'end_date' => '2026-11-15 23:59:59',
        ]);
        Http::assertSent(function (Request $request) {
            $prompt = json_decode($request['messages'][1]['content'], true);

            return str_contains($request['messages'][0]['content'], "silently check that every day's foods and portions fit")
                && $prompt['daily_calorie_target'] === 2050
                && $prompt['daily_macro_targets'] === ['protein' => 110, 'carbohydrates' => 250, 'fat' => 50]
                && $prompt['description'] === 'Recommend daily kcal/day for Maintain fitness = 2050 kcal'
                && $prompt['food_catalog'][0]['name'] === 'Rice bowl'
                && $prompt['food_catalog'][0]['ingredients'] === 'Rice, salt (optional).'
                && $prompt['food_catalog'][0]['protein'] == 25
                && $prompt['food_catalog'][0]['carbohydrates'] == 60
                && $prompt['food_catalog'][0]['fat'] == 10
                && $prompt['allergies'] === ['Peanuts']
                && $prompt['dietary_preferences'] === 'Vegetarian'
                && ! str_contains($request['messages'][1]['content'], 'Private allergy')
                && ! str_contains($request['messages'][1]['content'], 'Private dietary preference')
                && ! str_contains($request['messages'][1]['content'], 'Other user private food');
        });
    }

    public function test_ai_week_plan_retries_allergen_conflicts_before_saving(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        DB::table('food_allergies')->insert([
            'user_id' => $user->user_id,
            'allergy_name' => 'Peanuts',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $allergenFoodId = DB::table('food')->insertGetId([
            'name' => 'Peanut oats',
            'ingredients' => 'Oats, peanuts, honey.',
            'calories' => 500,
            'protein' => 25,
            'carbohydrates' => 60,
            'fat' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $safeFoodId = DB::table('food')->insertGetId([
            'name' => 'Rice and chicken bowl',
            'ingredients' => 'Rice, chicken, salt.',
            'calories' => 500,
            'protein' => 25,
            'carbohydrates' => 60,
            'fat' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $attempt = 0;
        Http::fake(function (Request $request) use ($allergenFoodId, $safeFoodId, &$attempt) {
            $attempt++;
            $prompt = json_decode($request['messages'][1]['content'], true);
            $foodId = $attempt === 1 ? $allergenFoodId : $safeFoodId;
            $days = array_map(fn ($date) => [
                'date' => $date,
                'meals' => array_map(fn ($type) => [
                    'meal_type' => $type,
                    'items' => [['food_id' => $foodId, 'quantity' => 1]],
                ], ['Breakfast', 'Lunch', 'Dinner', 'Snack']),
            ], $prompt['week_dates']);

            return Http::response(['message' => json_encode(['days' => $days])]);
        });

        $this->actingAs($user)
            ->postJson('/api/nutrition/ai-week-plan', [
                'daily_calories' => 2050,
                'daily_protein' => 110,
                'daily_carbohydrates' => 250,
                'daily_fat' => 50,
                'start_date' => '2026-11-23',
                'goal' => 'Maintain fitness',
            ])
            ->assertOk()
            ->assertJsonCount(28, 'meals')
            ->assertJsonPath('meals.0.items.0.food_id', $safeFoodId);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => isset($request['messages'][2])
            && str_contains($request['messages'][2]['content'], 'saved allergy'));
        $this->assertDatabaseCount('meals', 28);
        $this->assertDatabaseCount('meal_items', 28);
        $this->assertDatabaseHas('meal_items', ['food_id' => $safeFoodId]);
        $this->assertDatabaseMissing('meal_items', ['food_id' => $allergenFoodId]);
    }

    public function test_ai_week_plan_started_midweek_only_generates_through_sunday(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Balanced meal',
            'calories' => 500,
            'protein' => 25,
            'carbohydrates' => 60,
            'fat' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');

        $requestedDates = [];
        Http::fake(function (Request $request) use ($foodId, &$requestedDates) {
            $prompt = json_decode($request['messages'][1]['content'], true);
            $requestedDates = $prompt['week_dates'];
            $days = array_map(fn ($date) => [
                'date' => $date,
                'meals' => array_map(fn ($type) => [
                    'meal_type' => $type,
                    'items' => [['food_id' => $foodId, 'quantity' => 1]],
                ], ['Breakfast', 'Lunch', 'Dinner', 'Snack']),
            ], $requestedDates);

            return Http::response(['message' => json_encode(['days' => $days])]);
        });

        $this->actingAs($user)
            ->postJson('/api/nutrition/ai-week-plan', [
                'daily_calories' => 2000,
                'daily_protein' => 100,
                'daily_carbohydrates' => 240,
                'daily_fat' => 40,
                'start_date' => '2026-11-13',
                'goal' => 'Maintain fitness',
            ])
            ->assertOk()
            ->assertJsonCount(12, 'meals');

        $this->assertSame(['2026-11-13', '2026-11-14', '2026-11-15'], $requestedDates);
        $this->assertDatabaseHas('nutrition_goal', [
            'user_id' => $user->user_id,
            'start_date' => '2026-11-13 00:00:00',
            'end_date' => '2026-11-15 23:59:59',
        ]);
        $this->assertDatabaseMissing('meals', [
            'user_id' => $user->user_id,
            'meal_date' => '2026-11-16',
        ]);
    }

    public function test_ai_week_plan_does_not_save_when_macro_caps_conflict_with_calorie_range(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $lowMacroEfficiencyFoodId = DB::table('food')->insertGetId([
            'name' => 'Carbohydrate-heavy food',
            'calories' => 100,
            'protein' => 0,
            'carbohydrates' => 20,
            'fat' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $dates = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $date = Carbon::parse('2026-11-09')->addDays($offset)->toDateString();
            $dates[] = [
                'date' => $date,
                'meals' => array_map(fn ($type) => [
                    'meal_type' => $type,
                    'items' => [['food_id' => $lowMacroEfficiencyFoodId, 'quantity' => 1]],
                ], ['Breakfast', 'Lunch', 'Dinner', 'Snack']),
            ];
        }
        Http::fake(fn () => Http::response(['message' => json_encode(['days' => $dates])]));

        $user = User::factory()->create();
        $this->actingAs($user)
            ->postJson('/api/nutrition/ai-week-plan', [
                'daily_calories' => 2000,
                'daily_protein' => 100,
                'daily_carbohydrates' => 100,
                'daily_fat' => 100,
                'start_date' => '2026-11-09',
                'goal' => 'Maintain fitness',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The available foods could not meet both the calorie range and macro limits. Adjust your targets or food catalog and try again; no meals were saved.');

        Http::assertSentCount(2);
        $this->assertDatabaseCount('meals', 0);
        $this->assertDatabaseCount('meal_items', 0);
    }

    public function test_ai_week_plan_adjusts_servings_to_keep_daily_macros_within_targets(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $highCarbFoodId = DB::table('food')->insertGetId([
            'name' => 'High-carb food',
            'calories' => 300,
            'protein' => 5,
            'carbohydrates' => 60,
            'fat' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $balancedFoodId = DB::table('food')->insertGetId([
            'name' => 'Balanced food',
            'calories' => 300,
            'protein' => 20,
            'carbohydrates' => 10,
            'fat' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');

        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $days[] = [
                'date' => Carbon::parse('2026-11-09')->addDays($offset)->toDateString(),
                'meals' => array_map(fn ($type) => [
                    'meal_type' => $type,
                    'items' => [
                        ['food_id' => $highCarbFoodId, 'quantity' => 2],
                        ['food_id' => $balancedFoodId, 'quantity' => 1],
                    ],
                ], ['Breakfast', 'Lunch', 'Dinner', 'Snack']),
            ];
        }
        Http::fake(fn () => Http::response(['message' => json_encode(['days' => $days])]));

        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/nutrition/ai-week-plan', [
                'daily_calories' => 2000,
                'daily_protein' => 210,
                'daily_carbohydrates' => 200,
                'daily_fat' => 100,
                'start_date' => '2026-11-09',
                'goal' => 'Build muscle',
            ])
            ->assertOk();

        $items = $response->json('meals');
        foreach (array_chunk($items, 4) as $dayMeals) {
            $dayMacros = array_reduce($dayMeals, function (array $totals, array $meal): array {
                foreach ($meal['items'] as $item) {
                    foreach (['protein', 'carbohydrates', 'fat'] as $macro) {
                        $totals[$macro] += (float) $item[$macro];
                    }
                }

                return $totals;
            }, ['protein' => 0, 'carbohydrates' => 0, 'fat' => 0]);

            $this->assertLessThanOrEqual(210, $dayMacros['protein']);
            $this->assertLessThanOrEqual(200, $dayMacros['carbohydrates']);
            $this->assertLessThanOrEqual(100, $dayMacros['fat']);
        }
    }

    public function test_ai_week_plan_rejects_foods_not_in_the_user_available_catalog(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $availableFoodId = DB::table('food')->insertGetId([
            'name' => 'Available food',
            'calories' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $existingMealId = DB::table('meals')->insertGetId([
            'user_id' => $user->user_id,
            'meal_type' => 'Breakfast',
            'meal_date' => '2026-11-09',
            'notes' => 'Existing breakfast',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'meal_id');
        DB::table('meal_items')->insert([
            'meal_id' => $existingMealId,
            'food_id' => $availableFoodId,
            'quantity' => 1,
            'calories' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('calorie_intake_records')->insert([
            'user_id' => $user->user_id,
            'meal_id' => $existingMealId,
            'food_id' => $availableFoodId,
            'calories_intake' => '500',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 1800,
            'daily_protein' => 100,
            'daily_carbohydrates' => 200,
            'daily_fat' => 60,
            'start_date' => '2026-11-09 00:00:00',
            'end_date' => '2026-11-15 23:59:59',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $foreignFoodId = DB::table('food')->insertGetId([
            'uploaded_by' => (string) $otherUser->user_id,
            'name' => 'Private food',
            'calories' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $days[] = [
                'date' => Carbon::parse('2026-11-09')->addDays($offset)->toDateString(),
                'meals' => array_map(fn ($type) => [
                    'meal_type' => $type,
                    'items' => [['food_id' => $foreignFoodId, 'quantity' => 1]],
                ], ['Breakfast', 'Lunch', 'Dinner', 'Snack']),
            ];
        }
        Http::fake(fn () => Http::response(['message' => json_encode(['days' => $days])]));

        $this->actingAs($user)
            ->postJson('/api/nutrition/ai-week-plan', [
                'daily_calories' => 2000,
                'start_date' => '2026-11-09',
                'goal' => 'Maintain fitness',
            ])
            ->assertStatus(502)
            ->assertJsonPath('message', 'The AI meal plan included a food that is not available in your catalog. Please try again.');

        $this->assertDatabaseCount('meals', 1);
        $this->assertDatabaseHas('meals', [
            'meal_id' => $existingMealId,
            'notes' => 'Existing breakfast',
        ]);
        $this->assertDatabaseCount('meal_items', 1);
        $this->assertDatabaseHas('meal_items', [
            'meal_id' => $existingMealId,
            'food_id' => $availableFoodId,
            'calories' => 500,
        ]);
        $this->assertDatabaseCount('calorie_intake_records', 1);
        $this->assertDatabaseHas('calorie_intake_records', [
            'meal_id' => $existingMealId,
            'food_id' => $availableFoodId,
            'calories_intake' => '500',
        ]);
        $this->assertDatabaseCount('nutrition_goal', 1);
        $this->assertDatabaseHas('nutrition_goal', [
            'user_id' => $user->user_id,
            'daily_calories' => 1800,
            'start_date' => '2026-11-09 00:00:00',
        ]);
    }

    public function test_ai_week_plan_adjusts_servings_to_meet_the_daily_calorie_range(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Plain rice serving',
            'ingredients' => 'Rice.',
            'calories' => 100,
            'protein' => 2,
            'carbohydrates' => 22,
            'fat' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');

        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $days[] = [
                'date' => Carbon::parse('2026-11-09')->addDays($offset)->toDateString(),
                'meals' => array_map(fn ($type) => [
                    'meal_type' => $type,
                    'items' => [['food_id' => $foodId, 'quantity' => 1]],
                ], ['Breakfast', 'Lunch', 'Dinner', 'Snack']),
            ];
        }
        Http::fake(fn () => Http::response(['message' => json_encode(['days' => $days])]));

        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/nutrition/ai-week-plan', [
                'daily_calories' => 2000,
                'start_date' => '2026-11-09',
                'goal' => 'Maintain fitness',
            ])
            ->assertOk()
            ->assertJsonCount(28, 'meals');

        foreach (array_chunk($response->json('meals'), 4) as $dayMeals) {
            $dailyCalories = array_sum(array_map(
                fn ($meal) => array_sum(array_column($meal['items'], 'calories')),
                $dayMeals
            ));
            $this->assertGreaterThanOrEqual(1600, $dailyCalories);
            $this->assertLessThanOrEqual(2400, $dailyCalories);
        }
        $this->assertDatabaseCount('meals', 28);
        $this->assertDatabaseCount('meal_items', 28);
    }

    public function test_ai_week_plan_reports_gateway_rejection_status_without_exposing_request_data(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        DB::table('food')->insert([
            'name' => 'Rice',
            'ingredients' => 'Rice, water.',
            'calories' => 200,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(fn () => Http::response(['error' => 'Request too large'], 413));

        $this->actingAs(User::factory()->create())
            ->postJson('/api/nutrition/ai-week-plan', [
                'daily_calories' => 2000,
                'start_date' => '2026-11-09',
                'goal' => 'Maintain fitness',
            ])
            ->assertStatus(502)
            ->assertJsonPath('message', 'The meal-plan request is too large for the AI service. Reduce the food catalog and try again.');
    }

    public function test_ai_week_plan_enforces_gender_aware_calorie_minimums_and_absolute_maximum(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        DB::table('food')->insert([
            'name' => 'Rice',
            'calories' => 200,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([
            ['gender' => 'Female', 'calories' => 1199, 'minimum' => 1200],
            ['gender' => 'Male', 'calories' => 1499, 'minimum' => 1500],
            ['gender' => 'Prefer not to say', 'calories' => 1499, 'minimum' => 1500],
        ] as $case) {
            $user = User::factory()->create();
            DB::table('user_profiles')->insert([
                'user_id' => $user->user_id,
                'gender' => $case['gender'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->actingAs($user)
                ->postJson('/api/nutrition/ai-week-plan', [
                    'daily_calories' => $case['calories'],
                    'start_date' => '2026-11-09',
                    'goal' => 'Maintain fitness',
                ])
                ->assertStatus(422)
                ->assertJsonPath('errors.daily_calories.0', "The daily calorie target must be at least {$case['minimum']} kcal.");
        }

        $this->actingAs(User::factory()->create())
            ->postJson('/api/nutrition/ai-week-plan', [
                'daily_calories' => 5001,
                'start_date' => '2026-11-09',
                'goal' => 'Maintain fitness',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['daily_calories']);
    }
}
