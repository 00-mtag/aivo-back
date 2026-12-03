<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AISuggestionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_three_day_chat_suggestion_saves_all_scheduled_days_and_user_owned_exercises(): void
    {
        Http::preventStrayRequests();
        $pushUpId = DB::table('exercises')->insertGetId([
            'name' => 'Push-Up',
            'muscle_group' => 'Chest',
            'weightORduration' => 'weight',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'exercise_id');
        $exerciseNamesByDay = [
            'Mon' => ['Push-Up', 'Incline Push-Up', 'Dumbbell Floor Press', 'Shoulder Press', 'Lateral Raise', 'Bicep Curl', 'Triceps Dip'],
            'Wed' => ['Squat', 'Reverse Lunge', 'Glute Bridge', 'Calf Raise', 'Romanian Deadlift', 'Step-Up', 'Wall Sit', 'Hamstring Curl'],
            'Sat' => ['Plank', 'Side Plank', 'Bicycle Crunch', 'Dead Bug', 'Russian Twist', 'Mountain Climber', 'Jumping Jack', 'High Knees'],
        ];
        $dayTitles = ['Mon' => 'Monday: Upper Body', 'Wed' => 'Wednesday: Lower Body', 'Sat' => 'Saturday: Core and Cardio'];
        $suggestionLines = [];
        foreach ($exerciseNamesByDay as $day => $names) {
            $suggestionLines[] = '**'.$dayTitles[$day].'**';
            foreach ($names as $index => $name) {
                $suggestionLines[] = ($index + 1).'. '.$name.': 3 sets of 8-12 reps, 60 seconds rest';
            }
        }
        $suggestionLines[] = '**Tuesday: Rest**';
        $suggestionLines[] = '**Thursday: Rest**';
        $suggestionLines[] = '**Friday: Rest**';
        $suggestionLines[] = '**Sunday: Rest**';
        $suggestion = implode("\n", $suggestionLines);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/workout/save', [
                'question' => 'Suggest a 3-day workout for strength.',
                'suggestion' => $suggestion,
            ])
            ->assertCreated()
            ->assertJsonPath('workout.plan_name', 'AIVO 3-Day Build muscle Plan')
            ->assertJsonPath('workout.goal', 'Build muscle')
            ->assertJsonCount(23, 'workout.exercises')
            ->assertJsonPath('workout.exercises.0.exercise_id', $pushUpId)
            ->assertJsonPath('workout.exercises.0.day', 'Mon');

        $this->assertDatabaseCount('workouts', 1);
        $this->assertSame(
            ['Mon' => 7, 'Sat' => 8, 'Wed' => 8],
            DB::table('workout_exercises')
                ->selectRaw('day, COUNT(*) as total')
                ->groupBy('day')
                ->orderBy('day')
                ->pluck('total', 'day')
                ->map(fn ($total) => (int) $total)
                ->all()
        );
        foreach (['Tue', 'Thu', 'Fri', 'Sun'] as $restDay) {
            $this->assertDatabaseMissing('workout_exercises', ['day' => $restDay]);
        }
        $this->assertSame(
            22,
            DB::table('exercises')->where('created_by', 'AI+'.$user->user_id)->count()
        );
        $this->assertDatabaseHas('workout_exercises', [
            'exercise_id' => $pushUpId,
            'sets' => '3',
            'reps' => '8-12',
            'day' => 'Mon',
        ]);
        Http::assertNothingSent();
    }

    public function test_numbered_week_schedule_counts_only_training_days_when_saving_chat_suggestion(): void
    {
        Http::preventStrayRequests();
        $activeDayNumbers = [1, 2, 6, 7];
        $suggestionLines = [];
        foreach (range(1, 7) as $dayNumber) {
            $suggestionLines[] = '**Day '.$dayNumber.': '.(in_array($dayNumber, $activeDayNumbers, true) ? 'Workout' : 'Rest').'**';
            if (! in_array($dayNumber, $activeDayNumbers, true)) {
                continue;
            }
            foreach (range(1, 5) as $exerciseNumber) {
                $suggestionLines[] = $exerciseNumber.'. Move '.$dayNumber.'-'.$exerciseNumber.': 3 sets of 10 reps';
            }
        }

        $this->actingAs(User::factory()->create())
            ->postJson('/api/ai/suggestions/workout/save', [
                'question' => 'Create a workout plan based on my profile.',
                'suggestion' => implode("\n", $suggestionLines),
            ])
            ->assertCreated()
            ->assertJsonPath('workout.plan_name', 'AIVO 4-Day Maintain fitness Plan')
            ->assertJsonCount(20, 'workout.exercises');

        $this->assertSame(
            ['Fri' => 5, 'Mon' => 5, 'Sun' => 5, 'Wed' => 5],
            DB::table('workout_exercises')
                ->selectRaw('day, COUNT(*) as total')
                ->groupBy('day')
                ->orderBy('day')
                ->pluck('total', 'day')
                ->map(fn ($total) => (int) $total)
                ->all()
        );
        Http::assertNothingSent();
    }

    public function test_custom_ai_exercises_are_only_visible_to_their_owner_and_cannot_be_used_by_another_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $sharedExerciseId = DB::table('exercises')->insertGetId([
            'name' => 'Shared Push-Up',
            'created_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'exercise_id');
        $ownerExerciseId = DB::table('exercises')->insertGetId([
            'name' => 'Owner AI Squat',
            'created_by' => 'AI+'.$owner->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'exercise_id');
        $otherExerciseId = DB::table('exercises')->insertGetId([
            'name' => 'Other User AI Lunge',
            'created_by' => 'AI+'.$otherUser->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'exercise_id');

        $this->actingAs($owner)
            ->getJson('/api/exercises')
            ->assertOk()
            ->assertJsonFragment(['exercise_id' => $sharedExerciseId])
            ->assertJsonFragment(['exercise_id' => $ownerExerciseId])
            ->assertJsonMissing(['exercise_id' => $otherExerciseId]);

        $this->actingAs($otherUser)
            ->postJson('/api/workouts', [
                'plan_name' => 'Unauthorized custom exercise test',
                'exercises' => [['exercise_id' => $ownerExerciseId]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('exercises.0.exercise_id');
    }

    public function test_workout_suggestion_is_not_saved_when_it_omits_a_requested_training_day(): void
    {
        Http::preventStrayRequests();
        $suggestionLines = [];
        foreach (['Monday', 'Wednesday', 'Friday'] as $dayIndex => $day) {
            $suggestionLines[] = '**'.$day.': Workout**';
            foreach (range(1, 5) as $exerciseNumber) {
                $suggestionLines[] = $exerciseNumber.'. Move '.$dayIndex.'-'.$exerciseNumber.': 3 sets of 10 reps';
            }
        }
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/workout/save', [
                'question' => '4 days per week.',
                'suggestion' => implode("\n", $suggestionLines),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', "This plan doesn't match your request for 4 training days, with 5 to 8 listed exercises per day. Ask AIVO to correct the schedule and try saving again.");

        $this->assertDatabaseCount('workouts', 0);
        $this->assertDatabaseCount('workout_exercises', 0);
        $this->assertDatabaseCount('exercises', 0);
    }

    public function test_workout_suggestion_saves_how_to_instructions_for_new_exercises(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        $instruction = 'Stand tall, step backward, lower with control, then push through the front foot to return.';
        $suggestion = implode("\n", [
            '**Monday: Workout**',
            '1. Custom Reverse Lunge: 3 sets of 10 reps; Instructions: '.$instruction.'; Purpose: Strengthen the legs.',
            '**Tuesday: Rest**',
            '**Wednesday: Workout**',
            '1. Custom Push: 3 sets of 10 reps; Instructions: Place hands on a stable surface, lower your chest, then press away.',
            '**Thursday: Rest**',
            '**Friday: Workout**',
            '1. Custom Row: 3 sets of 10 reps; Instructions: Pull the handle toward your torso, then return slowly.',
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/ai/suggestions/workout/save', [
                'question' => 'Create a 3-day workout plan.',
                'suggestion' => $suggestion,
            ])
            ->assertCreated()
            ->assertJsonPath('workout.exercises.0.instructions', $instruction);

        $exerciseId = $response->json('workout.exercises.0.exercise_id');
        $this->assertDatabaseHas('exercises', [
            'exercise_id' => $exerciseId,
            'instructions' => $instruction,
        ]);
    }

    public function test_workout_suggestion_can_save_between_one_and_eight_exercises_per_day(): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();

        foreach ([1, 8] as $exerciseCount) {
            $suggestionLines = [];
            foreach (['Monday', 'Wednesday', 'Saturday'] as $dayIndex => $day) {
                $suggestionLines[] = '**'.$day.': Strength workout**';
                foreach (range(1, $exerciseCount) as $exerciseNumber) {
                    $suggestionLines[] = $exerciseNumber.'. Move '.$dayIndex.' '.$exerciseNumber.': 3 sets of 10 reps';
                }
            }

            $this->actingAs($user)
                ->postJson('/api/ai/suggestions/workout/save', [
                    'question' => 'Create a 3-day workout plan for weight loss.',
                    'suggestion' => implode("\n", $suggestionLines),
                ])
                ->assertCreated()
                ->assertJsonPath('workout.goal', 'Lose weight')
                ->assertJsonCount($exerciseCount * 3, 'workout.exercises');
        }
    }

    public function test_nutrition_chat_suggestion_is_saved_to_the_requested_meal_plan_date(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        Http::fake(fn () => Http::response(['message' => json_encode([
            'meal_type' => 'Dinner',
            'items' => [['food_id' => $foodId, 'quantity' => 2]],
        ])]));
        $user = User::factory()->create();
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 2000,
            'daily_protein' => 136,
            'daily_carbohydrates' => 48,
            'daily_fat' => 8,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save', [
                'question' => 'Suggest a high-protein breakfast for tomorrow.',
                'suggestion' => 'Have Greek yogurt for breakfast.',
                'meal_date' => '2026-11-15',
            ])
            ->assertCreated()
            ->assertJsonPath('meal.meal_type', 'Breakfast')
            ->assertJsonPath('meal.meal_date', '2026-11-16')
            ->assertJsonPath('meal.items.0.food_id', $foodId)
            ->assertJsonPath('meal.items.0.quantity', 2)
            ->assertJsonPath('meal.items.0.calories', 200)
            ->assertJsonPath('meal.items.0.protein', 34);

        $this->assertDatabaseCount('meals', 1);
        $this->assertDatabaseHas('meal_items', [
            'food_id' => $foodId,
            'quantity' => 2,
            'calories' => 200,
            'protein' => 34,
        ]);
        Http::assertSent(function ($request) {
            $prompt = json_decode($request['messages'][1]['content'], true);

            return ($prompt['requested_meal_type'] ?? null) === 'Breakfast'
                && ($prompt['macro_targets_by_meal']['Breakfast'] ?? null) == [
                    'calories' => 500,
                    'protein' => 34,
                    'carbohydrates' => 12,
                    'fat' => 2,
                ]
                && ($prompt['food_catalog'][0]['protein'] ?? null) == 17;
        });
    }

    public function test_nutrition_chat_suggestion_adds_missing_food_to_the_current_users_ai_catalog(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        DB::table('food')->insert([
            'name' => 'Grilled chicken',
            'ingredients' => 'Chicken.',
            'calories' => 165,
            'protein' => 31,
            'carbohydrates' => 0,
            'fat' => 3.6,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('food')->insert([
            'uploaded_by' => (string) $otherUser->user_id,
            'name' => 'Brown rice',
            'ingredients' => 'Brown rice.',
            'calories' => 110,
            'protein' => 2.5,
            'carbohydrates' => 23,
            'fat' => 0.9,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 2000,
            'daily_protein' => 136,
            'daily_carbohydrates' => 48,
            'daily_fat' => 8,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(function ($request) use ($user) {
            if (str_contains($request['messages'][0]['content'], 'Estimate the nutrition details')) {
                $prompt = json_decode($request['messages'][1]['content'], true);

                return Http::response(['message' => json_encode(['foods' => array_map(
                    fn ($name) => [
                        'name' => $name,
                        'ingredients' => $name.'.',
                        'calories' => 110,
                        'protein' => 2.5,
                        'carbohydrates' => 23,
                        'fat' => 0.9,
                        'serving_size' => '0.5',
                        'serving_unit' => 'cup cooked',
                    ],
                    $prompt['missing_food_names'],
                )])]);
            }

            $foodId = DB::table('food')
                ->where('name', 'Brown rice')
                ->where('uploaded_by', $user->user_id.'_AI')
                ->value('food_id');

            return Http::response(['message' => json_encode([
                'meal_type' => 'Lunch',
                'items' => [['food_id' => $foodId, 'quantity' => 0.5]],
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save', [
                'question' => 'Suggest grilled chicken for lunch on 2026-12-02.',
                'suggestion' => "**Lunch**\n- Grilled chicken (100g)\n- Brown rice (1/2 cup cooked)\n- Broccoli (1 cup)\n- Lentil soup (1 cup)\n- Whole grain bread (1 slice)\n- Turkey meatballs (100g)\n- Zucchini noodles (1 cup)",
                'meal_date' => '2026-12-02',
            ])
            ->assertCreated()
            ->assertJsonPath('meal.meal_type', 'Lunch')
            ->assertJsonPath('meal.meal_date', '2026-12-02')
            ->assertJsonPath('meal.items.0.food_name', 'Brown rice');

        $food = DB::table('food')->where('name', 'Brown rice')->where('uploaded_by', $user->user_id.'_AI')->first();
        $this->assertNotNull($food);
        $this->assertSame(6, DB::table('food')->where('uploaded_by', $user->user_id.'_AI')->count());
        $this->assertDatabaseHas('meal_items', ['food_id' => $food->food_id]);
        $this->actingAs($otherUser)
            ->getJson('/api/nutrition/foods')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Brown rice', 'uploaded_by' => (string) $otherUser->user_id])
            ->assertJsonMissing(['uploaded_by' => $user->user_id.'_AI']);
        Http::assertSentCount(3);
    }

    public function test_nutrition_chat_suggestion_is_rejected_when_it_misses_per_meal_macro_targets(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 100,
            'daily_protein' => 4,
            'daily_carbohydrates' => 4,
            'daily_fat' => 4,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(fn () => Http::response(['message' => json_encode([
            'meal_type' => 'Breakfast',
            'items' => [['food_id' => $foodId, 'quantity' => 1]],
        ])]));

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save', [
                'question' => 'Suggest Greek yogurt for breakfast.',
                'suggestion' => 'Have Greek yogurt for breakfast.',
                'meal_date' => '2026-11-15',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'AIVO could not fit this meal under all calorie and macro targets after four attempts. The closest option is shown below and was not saved.')
            ->assertJsonPath('closest_suggestion.days.0.meals.0.items.0.name', 'Greek yogurt')
            ->assertJsonPath('closest_suggestion.days.0.meals.0.totals.calories', 100);

        $this->assertDatabaseCount('meals', 0);
        $this->assertDatabaseCount('meal_items', 0);
        Http::assertSentCount(4);
    }

    public function test_nutrition_chat_retries_an_over_target_meal_and_saves_a_corrected_attempt(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 2000,
            'daily_protein' => 136,
            'daily_carbohydrates' => 48,
            'daily_fat' => 8,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $attempt = 0;
        Http::fake(function () use (&$attempt, $foodId) {
            $attempt++;

            return Http::response(['message' => json_encode([
                'meal_type' => 'Breakfast',
                'items' => [['food_id' => $foodId, 'quantity' => $attempt === 1 ? 8 : 2]],
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save', [
                'question' => 'Suggest Greek yogurt for breakfast.',
                'suggestion' => 'Have Greek yogurt for breakfast.',
                'meal_date' => '2026-11-15',
            ])
            ->assertCreated()
            ->assertJsonPath('meal.items.0.quantity', 2);

        $this->assertDatabaseHas('meal_items', ['food_id' => $foodId, 'quantity' => 2]);
        Http::assertSentCount(2);
    }

    public function test_weekly_chat_suggestion_saves_all_meals_after_confirming_replacement(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $dates = ['2026-11-15', '2026-11-16'];
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = [];
        $generatedDays = [];
        foreach ($dates as $date) {
            $suggestionLines[] = '## '.$date;
            $generatedMeals = [];
            foreach ($mealTypes as $mealType) {
                $suggestionLines[] = '### '.$mealType;
                $suggestionLines[] = '- Greek yogurt';
                $generatedMeals[] = [
                    'meal_type' => $mealType,
                    'items' => [['food_name' => 'Greek yogurt', 'quantity' => 1]],
                ];
            }
            $generatedDays[] = ['date' => $date, 'meals' => $generatedMeals];
        }
        $oldMealId = DB::table('meals')->insertGetId([
            'user_id' => $user->user_id,
            'meal_type' => 'Breakfast',
            'meal_date' => $dates[0],
            'notes' => 'Existing meal',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'meal_id');
        DB::table('meal_items')->insert([
            'meal_id' => $oldMealId,
            'food_id' => $foodId,
            'quantity' => 1,
            'calories' => 100,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $conversionAttempt = 0;
        $conversionPrompts = [];
        Http::fake(function ($request) use (&$conversionAttempt, &$conversionPrompts, $generatedDays) {
            $conversionAttempt++;
            $conversionPrompts[] = json_decode($request['messages'][1]['content'], true);

            return Http::response(['message' => json_encode([
                'days' => $conversionAttempt === 1 ? [] : $generatedDays,
            ])]);
        });
        $payload = [
            'question' => 'Create a weekly meal plan.',
            'suggestion' => implode("\n", $suggestionLines),
            'start_date' => $dates[0],
            'end_date' => $dates[1],
        ];

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', $payload)
            ->assertStatus(409);
        $this->assertDatabaseCount('meals', 1);
        Http::assertNothingSent();

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [...$payload, 'replace_existing' => true])
            ->assertCreated()
            ->assertJsonCount(8, 'meals');

        $this->assertDatabaseMissing('meals', ['meal_id' => $oldMealId]);
        $this->assertDatabaseCount('meals', 8);
        Http::assertSentCount(2);
        $this->assertStringContainsString('food_catalog', $conversionPrompts[1]['correction_feedback']);
        $this->assertStringContainsString('exact 0.1 increments', $conversionPrompts[1]['correction_feedback']);
    }

    public function test_weekly_save_accepts_inline_bold_meal_headings_with_food_on_the_same_line(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        DB::table('food')->insert([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 10,
            'carbohydrates' => 5,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $date = '2026-11-28';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['### '.$date];
        $generatedMeals = [];
        foreach ($mealTypes as $mealType) {
            $suggestionLines[] = '**'.$mealType.':** Greek yogurt';
            $generatedMeals[] = [
                'meal_type' => $mealType,
                'items' => [['food_name' => 'Greek yogurt', 'quantity' => 1]],
            ];
        }
        $suggestionLines[] = 'Estimated nutrition: ~400 kcal | Protein: ~40 g | Carbs: ~20 g | Fat: ~4 g.';
        Http::fake(fn () => Http::response(['message' => json_encode([
            'days' => [['date' => $date, 'meals' => $generatedMeals]],
        ])]));

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertCreated()
            ->assertJsonCount(4, 'meals');

        $this->assertDatabaseCount('meal_items', 4);
        Http::assertSentCount(1);
    }

    public function test_weekly_save_imports_uncatalogued_food_from_inline_meal_heading(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        DB::table('food')->insert([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 10,
            'carbohydrates' => 5,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $date = '2026-11-28';
        $newFoodName = 'Chia seed pudding with almond milk and mixed berries';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['### '.$date, '**Breakfast:** '.$newFoodName];
        $generatedMeals = [[
            'meal_type' => 'Breakfast',
            'items' => [['food_name' => $newFoodName, 'quantity' => 1]],
        ]];
        foreach (array_slice($mealTypes, 1) as $mealType) {
            $suggestionLines[] = '**'.$mealType.':** Greek yogurt';
            $generatedMeals[] = [
                'meal_type' => $mealType,
                'items' => [['food_name' => 'Greek yogurt', 'quantity' => 1]],
            ];
        }
        $suggestionLines[] = 'Estimated nutrition: ~480 kcal | Protein: ~40 g | Carbs: ~35 g | Fat: ~10 g.';
        $requestedFoodNames = null;
        Http::fake(function ($request) use (&$requestedFoodNames, $date, $generatedMeals, $newFoodName) {
            if (str_contains($request['messages'][0]['content'], 'Estimate the nutrition details')) {
                $prompt = json_decode($request['messages'][1]['content'], true);
                $requestedFoodNames = $prompt['missing_food_names'];

                return Http::response(['message' => json_encode(['foods' => [[
                    'name' => $newFoodName,
                    'ingredients' => 'Chia seeds, almond milk, mixed berries.',
                    'calories' => 180,
                    'protein' => 6,
                    'carbohydrates' => 28,
                    'fat' => 5,
                    'serving_size' => '100',
                    'serving_unit' => 'g',
                ]]])]);
            }

            return Http::response(['message' => json_encode([
                'days' => [['date' => $date, 'meals' => $generatedMeals]],
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertCreated()
            ->assertJsonCount(4, 'meals');

        $this->assertSame([$newFoodName], $requestedFoodNames);
        $this->assertDatabaseHas('food', [
            'name' => $newFoodName,
            'uploaded_by' => $user->user_id.'_AI',
        ]);
        Http::assertSentCount(2);
    }

    public function test_weekly_conversion_excludes_catalog_foods_that_only_share_a_word(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        foreach (['Greek yogurt', 'Yogurt bark'] as $name) {
            DB::table('food')->insert([
                'name' => $name,
                'ingredients' => 'Milk.',
                'calories' => 100,
                'protein' => 10,
                'carbohydrates' => 5,
                'fat' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $date = '2026-11-15';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['## '.$date];
        $generatedMeals = [];
        foreach ($mealTypes as $mealType) {
            $suggestionLines[] = '### '.$mealType;
            $suggestionLines[] = '- Greek yogurt';
            $generatedMeals[] = [
                'meal_type' => $mealType,
                'items' => [['food_name' => 'Greek yogurt', 'quantity' => 1]],
            ];
        }
        $catalogsByMeal = [];
        Http::fake(function ($request) use (&$catalogsByMeal, $date, $generatedMeals) {
            $prompt = json_decode($request['messages'][1]['content'], true);
            foreach ($prompt['suggestion_sections'] as $section) {
                $catalogsByMeal[$section['meal_type']] = array_column($section['food_catalog'], 'name');
            }

            return Http::response(['message' => json_encode([
                'days' => [['date' => $date, 'meals' => $generatedMeals]],
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertCreated()
            ->assertJsonCount(4, 'meals');

        foreach ($mealTypes as $mealType) {
            $this->assertSame(['Greek yogurt'], $catalogsByMeal[$mealType]);
        }
        Http::assertSentCount(1);
    }

    public function test_weekly_conversion_reports_the_retry_validation_failure(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        DB::table('food')->insert([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $date = '2026-11-15';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['## '.$date];
        $generatedMeals = [];
        foreach ($mealTypes as $mealType) {
            $suggestionLines[] = '### '.$mealType;
            $suggestionLines[] = '- Greek yogurt';
            $generatedMeals[] = [
                'meal_type' => $mealType,
                'items' => [['food_name' => 'Greek yogurt', 'quantity' => 1]],
            ];
        }
        $invalidQuantityDays = [['date' => $date, 'meals' => $generatedMeals]];
        $invalidQuantityDays[0]['meals'][0]['items'][0]['quantity'] = 0.01;
        $invalidFoodDays = [['date' => $date, 'meals' => $generatedMeals]];
        $invalidFoodDays[0]['meals'][2]['items'][0]['food_name'] = 'Unlisted food';
        $conversionPrompts = [];
        $attempt = 0;
        Http::fake(function ($request) use (&$attempt, &$conversionPrompts, $invalidQuantityDays, $invalidFoodDays) {
            $attempt++;
            $conversionPrompts[] = json_decode($request['messages'][1]['content'], true);

            return Http::response(['message' => json_encode([
                'days' => $attempt === 1 ? $invalidQuantityDays : $invalidFoodDays,
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('validation_error', "{$date} Dinner: food_name \"Unlisted food\" did not match a catalog food for that date and meal.")
            ->assertJsonPath('message', 'AIVO could not map every meal to valid catalog foods and serving quantities after two attempts. '.$date.' Dinner: food_name "Unlisted food" did not match a catalog food for that date and meal. Ask for catalog foods with standard serving sizes and try again.');

        $this->assertStringContainsString(
            "{$date} Breakfast: quantity 0.01 was outside the supported range of 0.05 to 8.05 servings.",
            $conversionPrompts[1]['correction_feedback'],
        );
        $this->assertDatabaseCount('meals', 0);
        Http::assertSentCount(2);
    }

    public function test_weekly_conversion_retries_when_the_ai_returns_invalid_json(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 10,
            'carbohydrates' => 5,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $date = '2026-11-15';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['## '.$date];
        $generatedMeals = [];
        foreach ($mealTypes as $mealType) {
            $suggestionLines[] = '### '.$mealType;
            $suggestionLines[] = '- Greek yogurt';
            $generatedMeals[] = [
                'meal_type' => $mealType,
                'items' => [['food_name' => 'Greek yogurt', 'quantity' => 1]],
            ];
        }
        $attempt = 0;
        $retryFeedback = null;
        Http::fake(function ($request) use (&$attempt, &$retryFeedback, $date, $generatedMeals) {
            $attempt++;
            if ($attempt === 1) {
                return Http::response(['message' => '{"days":']);
            }
            $retryFeedback = json_decode($request['messages'][1]['content'], true)['correction_feedback'] ?? null;

            return Http::response(['message' => json_encode([
                'days' => [['date' => $date, 'meals' => $generatedMeals]],
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertCreated()
            ->assertJsonCount(4, 'meals');

        $this->assertStringContainsString('previous response was not valid JSON', $retryFeedback);
        $this->assertDatabaseCount('meal_items', 4);
        Http::assertSentCount(2);
    }

    public function test_weekly_import_does_not_treat_one_catalog_ingredient_as_a_compound_dish_match(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        DB::table('food')->insert([
            'name' => 'Quinoa',
            'ingredients' => 'Quinoa.',
            'calories' => 120,
            'protein' => 4,
            'carbohydrates' => 21,
            'fat' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $date = '2026-11-15';
        $dishName = 'Quinoa and chickpea salad';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['## '.$date];
        $generatedMeals = [];
        foreach ($mealTypes as $mealType) {
            $suggestionLines[] = '### '.$mealType;
            $suggestionLines[] = '- '.$dishName.' (quinoa, chickpeas, and cucumber)';
            $generatedMeals[] = [
                'meal_type' => $mealType,
                'items' => [['food_name' => $dishName, 'quantity' => 1]],
            ];
        }
        $requestedFoodNames = null;
        Http::fake(function ($request) use (&$requestedFoodNames, $date, $generatedMeals) {
            $systemPrompt = $request['messages'][0]['content'];
            if (str_contains($systemPrompt, 'Estimate the nutrition details')) {
                $prompt = json_decode($request['messages'][1]['content'], true);
                $requestedFoodNames = $prompt['missing_food_names'];

                return Http::response(['message' => json_encode(['foods' => [[
                    'name' => 'Quinoa and chickpea salad',
                    'ingredients' => 'Quinoa, chickpeas, cucumber.',
                    'calories' => 180,
                    'protein' => 8,
                    'carbohydrates' => 30,
                    'fat' => 3,
                    'serving_size' => '100',
                    'serving_unit' => 'g',
                ]]])]);
            }

            return Http::response(['message' => json_encode([
                'days' => [['date' => $date, 'meals' => $generatedMeals]],
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertCreated()
            ->assertJsonCount(4, 'meals');

        $this->assertSame([$dishName], $requestedFoodNames);
        $this->assertDatabaseHas('food', [
            'name' => $dishName,
            'uploaded_by' => $user->user_id.'_AI',
        ]);
        Http::assertSentCount(2);
    }

    public function test_weekly_conversion_rounds_nearby_quantities_to_tenth_servings_and_sends_serving_units(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'serving_size' => '100',
            'serving_unit' => 'g',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $date = '2026-11-15';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['## '.$date];
        $generatedMeals = [];
        foreach ($mealTypes as $mealType) {
            $suggestionLines[] = '### '.$mealType;
            $suggestionLines[] = '- Greek yogurt';
            $generatedMeals[] = [
                'meal_type' => $mealType,
                'items' => [['food_name' => 'Greek yogurt', 'quantity' => 0.26]],
            ];
        }
        $prompt = null;
        Http::fake(function ($request) use (&$prompt, $date, $generatedMeals) {
            $prompt = json_decode($request['messages'][1]['content'], true);

            return Http::response(['message' => json_encode([
                'days' => [['date' => $date, 'meals' => $generatedMeals]],
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertCreated()
            ->assertJsonCount(4, 'meals');

        $this->assertSame(4, DB::table('meal_items')->where('food_id', $foodId)->where('quantity', 0.3)->count());
        $this->assertSame('100', $prompt['suggestion_sections'][0]['food_catalog'][0]['serving_size']);
        $this->assertSame('g', $prompt['suggestion_sections'][0]['food_catalog'][0]['serving_unit']);
        Http::assertSentCount(1);
    }

    public function test_weekly_conversion_imports_side_foods_and_resolves_preparation_name_aliases(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $zucchiniId = DB::table('food')->insertGetId([
            'name' => 'Zucchini',
            'ingredients' => 'Zucchini.',
            'calories' => 20,
            'protein' => 1,
            'carbohydrates' => 4,
            'fat' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        foreach (['Lentil soup', 'Greek yogurt'] as $name) {
            DB::table('food')->insert([
                'name' => $name,
                'ingredients' => 'Plant-based ingredients.',
                'calories' => 100,
                'protein' => 10,
                'carbohydrates' => 5,
                'fat' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $date = '2026-11-15';
        $suggestionLines = [
            '## '.$date,
            '### Breakfast',
            '- Sautéed zucchini',
            '### Lunch',
            '- Lentil soup (1 cup) with a side of whole grain bread (1 slice)',
            '### Dinner',
            '- Greek yogurt',
            '### Snack',
            '- Greek yogurt',
        ];
        $generatedMeals = [
            ['meal_type' => 'Breakfast', 'items' => [['food_name' => 'Sautéed zucchini', 'quantity' => 1]]],
            ['meal_type' => 'Lunch', 'items' => [
                ['food_name' => 'Lentil soup', 'quantity' => 1],
                ['food_name' => 'Whole grain bread', 'quantity' => 1],
            ]],
            ['meal_type' => 'Dinner', 'items' => [['food_name' => 'Greek yogurt', 'quantity' => 1]]],
            ['meal_type' => 'Snack', 'items' => [['food_name' => 'Greek yogurt', 'quantity' => 1]]],
        ];
        $requestedFoodNames = [];
        Http::fake(function ($request) use (&$requestedFoodNames, $date, $generatedMeals) {
            $userPrompt = json_decode($request['messages'][1]['content'], true);
            if (str_contains($request['messages'][0]['content'], 'Estimate the nutrition details')) {
                $requestedFoodNames = $userPrompt['missing_food_names'];

                return Http::response(['message' => json_encode(['foods' => [[
                    'name' => 'Whole grain bread',
                    'ingredients' => 'Whole wheat flour, water, yeast.',
                    'calories' => 80,
                    'protein' => 4,
                    'carbohydrates' => 14,
                    'fat' => 1,
                    'serving_size' => '1',
                    'serving_unit' => 'slice',
                ]]])]);
            }

            return Http::response(['message' => json_encode([
                'days' => [['date' => $date, 'meals' => $generatedMeals]],
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertCreated()
            ->assertJsonCount(4, 'meals');

        $this->assertSame(['whole grain bread'], $requestedFoodNames);
        $this->assertDatabaseHas('food', [
            'name' => 'whole grain bread',
            'uploaded_by' => $user->user_id.'_AI',
        ]);
        $breakfastMealId = DB::table('meals')
            ->where('user_id', $user->user_id)
            ->where('meal_date', $date)
            ->where('meal_type', 'Breakfast')
            ->value('meal_id');
        $this->assertDatabaseHas('meal_items', ['meal_id' => $breakfastMealId, 'food_id' => $zucchiniId]);
        Http::assertSentCount(2);
    }

    public function test_weekly_chat_shows_the_closest_plan_without_saving_after_two_over_target_attempts(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 1000,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 100,
            'daily_protein' => null,
            'daily_carbohydrates' => null,
            'daily_fat' => null,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $dates = ['2026-11-15', '2026-11-16'];
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = [];
        $generatedDays = [];
        foreach ($dates as $date) {
            $suggestionLines[] = '## '.$date;
            $generatedMeals = [];
            foreach ($mealTypes as $mealType) {
                $suggestionLines[] = '### '.$mealType;
                $suggestionLines[] = '- Greek yogurt';
                $generatedMeals[] = [
                    'meal_type' => $mealType,
                    'items' => [['food_name' => 'Greek yogurt', 'quantity' => 1]],
                ];
            }
            $generatedDays[] = ['date' => $date, 'meals' => $generatedMeals];
        }
        Http::fake(fn () => Http::response(['message' => json_encode(['days' => $generatedDays])]));

        $response = $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $dates[0],
                'end_date' => $dates[1],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('closest_suggestion.days.0.meals.0.totals.calories', 100);

        $this->assertStringContainsString('2026-11-15 Breakfast:', $response->json('target_violations'));
        $this->assertStringContainsString('calories: 100.0 exceeds the 25.0 target', $response->json('message'));
        $this->assertDatabaseCount('meals', 0);
        $this->assertDatabaseCount('meal_items', 0);
        Http::assertSentCount(2);
    }

    public function test_weekly_chat_locally_substitutes_a_lower_macro_food_after_structural_retry(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $greekYogurtId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 1000,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $cucumberId = DB::table('food')->insertGetId([
            'name' => 'Cucumber',
            'ingredients' => 'Cucumber.',
            'calories' => 5,
            'protein' => 0,
            'carbohydrates' => 1,
            'fat' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 100,
            'daily_protein' => null,
            'daily_carbohydrates' => null,
            'daily_fat' => null,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $dates = ['2026-11-15', '2026-11-16'];
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = [];
        $generatedDays = [];
        foreach ($dates as $date) {
            $suggestionLines[] = '## '.$date;
            $generatedMeals = [];
            foreach ($mealTypes as $mealType) {
                $suggestionLines[] = '### '.$mealType;
                $suggestionLines[] = '- Greek yogurt and Cucumber';
                $generatedMeals[] = [
                    'meal_type' => $mealType,
                    'items' => [['food_name' => 'Greek yogurt', 'quantity' => 1]],
                ];
            }
            $generatedDays[] = ['date' => $date, 'meals' => $generatedMeals];
        }
        $attempt = 0;
        $structuralRetryPrompt = null;
        Http::fake(function ($request) use (&$attempt, &$structuralRetryPrompt, $generatedDays) {
            $attempt++;
            $prompt = json_decode($request['messages'][1]['content'], true);
            if ($attempt === 2) {
                $structuralRetryPrompt = $prompt;
            }

            return Http::response(['message' => json_encode([
                'days' => $attempt === 1 ? [] : $generatedDays,
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $dates[0],
                'end_date' => $dates[1],
            ])
            ->assertCreated()
            ->assertJsonCount(8, 'meals');

        $this->assertSame(8, DB::table('meal_items')->where('food_id', $cucumberId)->count());
        $this->assertDatabaseMissing('meal_items', ['food_id' => $greekYogurtId]);
        $this->assertStringContainsString('failed validation', $structuralRetryPrompt['correction_feedback']);
        Http::assertSentCount(2);
    }

    public function test_weekly_chat_substitutes_a_lower_macro_food_from_the_same_meal_catalog(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $avocadoId = DB::table('food')->insertGetId([
            'name' => 'Avocado',
            'ingredients' => 'Avocado.',
            'calories' => 100,
            'protein' => 1,
            'carbohydrates' => 5,
            'fat' => 15,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $appleId = DB::table('food')->insertGetId([
            'name' => 'Apple',
            'ingredients' => 'Apple.',
            'calories' => 20,
            'protein' => 0,
            'carbohydrates' => 5,
            'fat' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 100,
            'daily_protein' => null,
            'daily_carbohydrates' => null,
            'daily_fat' => null,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $date = '2026-11-15';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['## '.$date];
        foreach ($mealTypes as $mealType) {
            $suggestionLines[] = '### '.$mealType;
            $suggestionLines[] = '- Avocado or Apple';
        }
        $generatedMeals = [
            ['meal_type' => 'Breakfast', 'items' => [['food_name' => 'Avocado', 'quantity' => 1]]],
            ['meal_type' => 'Lunch', 'items' => [['food_name' => 'Apple', 'quantity' => 1]]],
            ['meal_type' => 'Dinner', 'items' => [['food_name' => 'Apple', 'quantity' => 1]]],
            ['meal_type' => 'Snack', 'items' => [['food_name' => 'Apple', 'quantity' => 1]]],
        ];
        Http::fake(fn () => Http::response(['message' => json_encode([
            'days' => [['date' => $date, 'meals' => $generatedMeals]],
        ])]));

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertCreated()
            ->assertJsonCount(4, 'meals');

        $breakfastMealId = DB::table('meals')
            ->where('user_id', $user->user_id)
            ->where('meal_date', $date)
            ->where('meal_type', 'Breakfast')
            ->value('meal_id');
        $this->assertDatabaseHas('meal_items', ['meal_id' => $breakfastMealId, 'food_id' => $appleId]);
        $this->assertDatabaseMissing('meal_items', ['meal_id' => $breakfastMealId, 'food_id' => $avocadoId]);
        Http::assertSentCount(1);
    }

    public function test_weekly_chat_reduces_servings_to_meet_caps_before_retrying_ai(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 10,
            'carbohydrates' => 5,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 1000,
            'daily_protein' => 100,
            'daily_carbohydrates' => 100,
            'daily_fat' => 100,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $date = '2026-11-15';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['## '.$date];
        $generatedMeals = [];
        foreach ($mealTypes as $mealType) {
            $suggestionLines[] = '### '.$mealType;
            $suggestionLines[] = '- Greek yogurt';
            $generatedMeals[] = [
                'meal_type' => $mealType,
                'items' => [['food_name' => 'Greek yogurt', 'quantity' => 3]],
            ];
        }
        $conversionPrompt = null;
        Http::fake(function ($request) use (&$conversionPrompt, $date, $generatedMeals) {
            $conversionPrompt = json_decode($request['messages'][1]['content'], true);

            return Http::response(['message' => json_encode([
                'days' => [['date' => $date, 'meals' => $generatedMeals]],
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertCreated()
            ->assertJsonCount(4, 'meals');

        $snackMealId = DB::table('meals')
            ->where('user_id', $user->user_id)
            ->where('meal_date', $date)
            ->where('meal_type', 'Snack')
            ->value('meal_id');
        $this->assertEquals(0.9, (float) DB::table('meal_items')->where('meal_id', $snackMealId)->value('quantity'));
        $this->assertEquals(
            ['calories' => 90.0, 'protein' => 9.0, 'carbohydrates' => 9.0, 'fat' => 9.0],
            $conversionPrompt['meal_targets_by_date'][$date]['Snack'],
        );
        Http::assertSentCount(1);
    }

    public function test_nutrition_chat_suggestion_uses_requested_weekday_and_meal_slot(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        Http::fake(fn () => Http::response(['message' => json_encode([
            'meal_type' => 'Dinner',
            'items' => [['food_id' => $foodId, 'quantity' => 1]],
        ])]));

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save', [
                'question' => 'Suggest a lunch for Friday.',
                'suggestion' => 'Have Greek yogurt for lunch.',
                'meal_date' => '2026-11-18',
            ])
            ->assertCreated()
            ->assertJsonPath('meal.meal_type', 'Lunch')
            ->assertJsonPath('meal.meal_date', '2026-11-20');
    }

    public function test_weekly_adjustment_continues_after_meal_cannot_meet_buffered_target(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foods = [];
        foreach ([
            'Breakfast food' => 250,
            'Lunch food' => 0,
            'Dinner food' => 100,
            'Snack food' => 0,
        ] as $name => $calories) {
            $foods[$name] = DB::table('food')->insertGetId([
                'name' => $name,
                'ingredients' => $name,
                'calories' => $calories,
                'protein' => 0,
                'carbohydrates' => 0,
                'fat' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ], 'food_id');
        }
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 100,
            'daily_protein' => null,
            'daily_carbohydrates' => null,
            'daily_fat' => null,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $date = '2026-11-15';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['## '.$date];
        $generatedMeals = [];
        foreach ($mealTypes as $mealType) {
            $name = $mealType.' food';
            $suggestionLines[] = '### '.$mealType;
            $suggestionLines[] = '- '.$name;
            $generatedMeals[] = [
                'meal_type' => $mealType,
                'items' => [[
                    'food_name' => $name,
                    'quantity' => $mealType === 'Dinner' ? 0.4 : 0.1,
                ]],
            ];
        }
        Http::fake(fn () => Http::response(['message' => json_encode([
            'days' => [['date' => $date, 'meals' => $generatedMeals]],
        ])]));

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertCreated()
            ->assertJsonCount(4, 'meals');

        $this->assertDatabaseHas('meal_items', [
            'meal_id' => DB::table('meals')
                ->where('user_id', $user->user_id)
                ->where('meal_date', $date)
                ->where('meal_type', 'Dinner')
                ->value('meal_id'),
            'food_id' => $foods['Dinner food'],
            'quantity' => 0.2,
        ]);
        $this->assertDatabaseHas('meal_items', [
            'food_id' => $foods['Breakfast food'],
            'quantity' => 0.1,
        ]);
        Http::assertSentCount(1);
    }

    public function test_nutrition_suggestion_that_matches_a_saved_allergy_is_not_saved(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Peanut butter',
            'ingredients' => 'Peanut, salt.',
            'calories' => 90,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        DB::table('food_allergies')->insert([
            'user_id' => $user->user_id,
            'allergy_name' => 'Peanuts',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(fn () => Http::response(['message' => json_encode([
            'meal_type' => 'Snack',
            'items' => [['food_id' => $foodId, 'quantity' => 1]],
        ])]));

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save', [
                'question' => 'Suggest a snack.',
                'suggestion' => 'Try peanut butter as a snack.',
                'meal_date' => '2026-11-15',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The suggested meal may contain one of your saved allergens. Ask AIVO for another suggestion.');

        $this->assertDatabaseCount('meals', 0);
        $this->assertDatabaseCount('meal_items', 0);
    }

    public function test_weekly_nutrition_suggestion_with_wheat_in_couscous_is_not_saved(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $foodId = DB::table('food')->insertGetId([
            'name' => 'Couscous',
            'ingredients' => 'Durum wheat semolina, water.',
            'calories' => 100,
            'protein' => 3,
            'carbohydrates' => 20,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        DB::table('food_allergies')->insert([
            'user_id' => $user->user_id,
            'allergy_name' => 'Wheat',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $date = '2026-11-23';
        $mealTypes = ['Breakfast', 'Lunch', 'Dinner', 'Snack'];
        $suggestionLines = ['### '.$date];
        $generatedMeals = [];
        foreach ($mealTypes as $mealType) {
            $suggestionLines[] = '**'.$mealType.':** Couscous';
            $generatedMeals[] = [
                'meal_type' => $mealType,
                'items' => [['food_name' => 'Couscous', 'quantity' => 1]],
            ];
        }
        Http::fake(fn () => Http::response(['message' => json_encode([
            'days' => [['date' => $date, 'meals' => $generatedMeals]],
        ])]));

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save-week', [
                'question' => 'Create a weekly meal plan.',
                'suggestion' => implode("\n", $suggestionLines),
                'start_date' => $date,
                'end_date' => $date,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The weekly plan may contain one of your saved allergens. Ask AIVO for another plan.');

        $this->assertDatabaseCount('meals', 0);
        $this->assertDatabaseCount('meal_items', 0);
        Http::assertSentCount(1);
    }

    public function test_nutrition_suggestion_adds_food_to_an_existing_incomplete_meal(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $user = User::factory()->create();
        $yogurtId = DB::table('food')->insertGetId([
            'name' => 'Greek yogurt',
            'ingredients' => 'Milk, live cultures.',
            'calories' => 100,
            'protein' => 17,
            'carbohydrates' => 6,
            'fat' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $bananaId = DB::table('food')->insertGetId([
            'name' => 'Banana',
            'ingredients' => 'Banana.',
            'calories' => 105,
            'protein' => 1.3,
            'carbohydrates' => 27,
            'fat' => 0.4,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'food_id');
        $mealId = DB::table('meals')->insertGetId([
            'user_id' => $user->user_id,
            'meal_type' => 'Breakfast',
            'meal_date' => '2026-11-15',
            'notes' => 'Existing breakfast',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'meal_id');
        DB::table('meal_items')->insert([
            'meal_id' => $mealId,
            'food_id' => $bananaId,
            'quantity' => 1,
            'calories' => 105,
            'protein' => 1.3,
            'carbohydrates' => 27,
            'fat' => 0.4,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 2000,
            'daily_protein' => 73.2,
            'daily_carbohydrates' => 132,
            'daily_fat' => 5.6,
            'start_date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(fn () => Http::response(['message' => json_encode([
            'meal_type' => 'Breakfast',
            'items' => [['food_id' => $yogurtId, 'quantity' => 1]],
        ])]));

        $this->actingAs($user)
            ->postJson('/api/ai/suggestions/nutrition/save', [
                'question' => 'Suggest a yogurt breakfast.',
                'suggestion' => 'Have Greek yogurt for breakfast.',
                'meal_date' => '2026-11-15',
            ])
            ->assertOk()
            ->assertJsonCount(2, 'meal.items')
            ->assertJsonPath('meal.notes', 'Existing breakfast');

        $this->assertDatabaseCount('meals', 1);
        $this->assertDatabaseCount('meal_items', 2);
        $this->assertDatabaseHas('meal_items', ['meal_id' => $mealId, 'food_id' => $bananaId]);
        $this->assertDatabaseHas('meal_items', ['meal_id' => $mealId, 'food_id' => $yogurtId]);
        Http::assertSent(function ($request) {
            $prompt = json_decode($request['messages'][1]['content'], true);

            return ($prompt['macro_targets_by_meal']['Breakfast'] ?? null) == [
                'calories' => 395,
                'protein' => 17,
                'carbohydrates' => 6,
                'fat' => 1,
            ]
                && ($prompt['existing_meal_macro_totals_by_type']['Breakfast'] ?? null) == [
                    'calories' => 105,
                    'protein' => 1.3,
                    'carbohydrates' => 27,
                    'fat' => 0.4,
                ];
        });
    }
}
