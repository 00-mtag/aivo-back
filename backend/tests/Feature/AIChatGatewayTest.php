<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AIChatGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_chat_forwards_prompt_and_history_to_gateway(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        Http::fake(fn (Request $request) => Http::response([
            'success' => true,
            'message' => str_contains($request['messages'][0]['content'], 'Create a concise')
                ? '20-Minute Workout Ideas'
                : 'Try a short walk.',
        ]));

        $this->actingAs(User::factory()->create())
            ->postJson('/api/ai/chat', [
                'system_prompt' => 'You are AIVO.',
                'message' => 'What should I do today?',
                'messages' => [
                    ['role' => 'user', 'content' => 'I have 20 minutes.'],
                    ['role' => 'assistant', 'content' => 'What equipment do you have?'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Try a short walk.')
            ->assertJsonPath('title', '20-Minute Workout Ideas')
            ->assertJsonStructure(['conversation_id']);

        $conversationId = DB::table('conversations')->value('conversation_id');
        $this->assertDatabaseHas('conversations', [
            'conversation_id' => $conversationId,
            'title' => '20-Minute Workout Ideas',
            'category' => 'general',
        ]);
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversationId,
            'sender' => 'assistant',
            'content' => 'Try a short walk.',
        ]);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://gateway.example/api/ai/chat'
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && count($request['messages']) === 4
            && $request['messages'][0] === ['role' => 'system', 'content' => 'You are AIVO.']
            && $request['messages'][1] === ['role' => 'user', 'content' => 'I have 20 minutes.']
            && $request['messages'][2] === ['role' => 'assistant', 'content' => 'What equipment do you have?']
            && $request['messages'][3] === ['role' => 'user', 'content' => 'What should I do today?']
        );
        Http::assertSent(fn (Request $request) => $request->url() === 'https://gateway.example/api/ai/chat'
            && $request['messages'][0]['content'] === 'Create a concise, accurate title for this conversation in 3 to 7 words. Return only the title, with no quotes or explanation.'
            && $request['messages'][1] === ['role' => 'user', 'content' => 'What should I do today?']
        );
    }

    public function test_workout_chat_revises_exercises_that_conflict_with_saved_health_conditions(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $conflictingAnswer = "### Monday\n**Bodyweight Squats**\n- Sets: 3\n- Reps: 10";
        $revisedAnswer = "### Monday\n**Seated Chest Press** - 3 sets of 10\n**Band Pull-Aparts** - 3 sets of 12\n\n### Tuesday\n**Seated Dumbbell Curl** - 3 sets of 10\n**Seated Shoulder Press** - 3 sets of 10\n\n### Friday\n**Triceps Pushdown** - 3 sets of 10\n**Band Pull-Aparts** - 3 sets of 12\n\n### Saturday\n**Seated Chest Press** - 3 sets of 10\n**Seated Dumbbell Curl** - 3 sets of 10\n\nStart with a gradual warm-up, rest between sets, and stop if symptoms worsen.";
        Http::fake(function (Request $request) use ($conflictingAnswer, $revisedAnswer) {
            $messages = $request['messages'];
            if (str_contains($messages[0]['content'], 'Create a concise')) {
                return Http::response(['message' => 'Workout planning']);
            }
            if (str_contains($messages[count($messages) - 1]['content'], 'Use these safety constraints and provide the complete workout plan now.')) {
                return Http::response(['message' => $revisedAnswer]);
            }

            return Http::response(['message' => $conflictingAnswer]);
        });
        $user = User::factory()->create();
        DB::table('health_conditions')->insert([
            'user_id' => $user->user_id,
            'condition_name' => 'Mild knee discomfort',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $message = 'Create a four-day workout plan based on my profile.';

        $response = $this->actingAs($user)
            ->postJson('/api/ai/chat', [
                'system_prompt' => 'You are AIVO.',
                'message' => $message,
                'messages' => [['role' => 'user', 'content' => $message]],
                'category' => 'workout',
            ])
            ->assertOk()
            ->assertJsonPath('message', $revisedAnswer);

        $conversationId = $response->json('conversation_id');
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversationId,
            'sender' => 'assistant',
            'content' => $revisedAnswer,
        ]);
        $this->assertDatabaseMissing('messages', [
            'conversation_id' => $conversationId,
            'sender' => 'assistant',
            'content' => $conflictingAnswer,
        ]);
        Http::assertSent(fn (Request $request) => str_contains(
            $request['messages'][0]['content'],
            '"health_conditions":["Mild knee discomfort"]',
        ));
        Http::assertSent(fn (Request $request) => str_contains(
            $request['messages'][0]['content'],
            'Prefer supported seated upper-body exercises and gentle mobility,'
        ) && str_contains(
            $request['messages'][0]['content'],
            'squats'
        ) && $request['messages'][count($request['messages']) - 1]['content'] === 'Use these safety constraints and provide the complete workout plan now.');
        Http::assertSentCount(3);
    }

    public function test_workout_chat_returns_a_conservative_plan_if_ai_revision_still_conflicts(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $conflictingAnswer = "### Monday\n**Leg Press**\n- Sets: 3\n- Reps: 10";
        Http::fake(function (Request $request) use ($conflictingAnswer) {
            $messages = $request['messages'];
            if (str_contains($messages[0]['content'], 'Create a concise')) {
                return Http::response(['message' => 'Workout planning']);
            }

            return Http::response(['message' => $conflictingAnswer]);
        });
        $user = User::factory()->create();
        foreach (['Mild knee discomfort', 'Occasional lower-back tightness'] as $condition) {
            DB::table('health_conditions')->insert([
                'user_id' => $user->user_id,
                'condition_name' => $condition,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $message = 'Create a four day plan for Mon Tue Fri Sat based on my profile.';

        $response = $this->actingAs($user)
            ->postJson('/api/ai/chat', [
                'system_prompt' => 'You are AIVO.',
                'message' => $message,
                'messages' => [['role' => 'user', 'content' => $message]],
                'category' => 'workout',
            ])
            ->assertOk();
        $answer = $response->json('message');
        $this->assertStringContainsString('### Monday', $answer);
        $this->assertStringContainsString('### Tuesday', $answer);
        $this->assertStringContainsString('### Friday', $answer);
        $this->assertStringContainsString('### Saturday', $answer);
        $this->assertStringContainsString("### Monday\n1. Dumbbell Chest Press", $answer);
        $this->assertStringContainsString("### Tuesday\n1. Bench Press", $answer);
        $this->assertStringContainsString("### Friday\n1. Incline Dumbbell Press", $answer);
        $this->assertStringContainsString("### Saturday\n1. Dumbbell Chest Press", $answer);
        $this->assertStringContainsString('Face Pulls', $answer);
        $this->assertStringContainsString('Dumbbell Shoulder Flys', $answer);
        $this->assertStringContainsString('Instructions: Use a light, comfortable range and move with control.', $answer);
        $this->assertStringContainsString('stop if pain or breathing symptoms worsen', $answer);
        $this->assertStringNotContainsString('Leg Press', $answer);

        $conversationId = $response->json('conversation_id');
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversationId,
            'sender' => 'assistant',
            'content' => $response->json('message'),
        ]);
        $this->assertDatabaseMissing('messages', [
            'conversation_id' => $conversationId,
            'sender' => 'assistant',
            'content' => $conflictingAnswer,
        ]);
        Http::assertSentCount(3);
    }

    public function test_chat_requires_gateway_configuration(): void
    {
        config(['services.ai_gateway.url' => null, 'services.ai_gateway.key' => null]);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/ai/chat', [
                'system_prompt' => 'You are AIVO.',
                'message' => 'Hello',
            ])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'The AI chat service is not configured.');
    }

    public function test_chat_saves_later_messages_to_the_owned_conversation(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        Http::fake([
            'gateway.example/*' => Http::response(['message' => 'Add a gentle warm-up.']),
        ]);
        $user = User::factory()->create();
        $conversationId = DB::table('conversations')->insertGetId([
            'user_id' => $user->user_id,
            'title' => 'Workout help',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'conversation_id');

        $this->actingAs($user)
            ->postJson('/api/ai/chat', [
                'system_prompt' => 'You are AIVO.',
                'message' => 'How should I start?',
                'conversation_id' => $conversationId,
                'messages' => [['role' => 'user', 'content' => 'I want to work out.']],
            ])
            ->assertOk()
            ->assertJsonPath('conversation_id', $conversationId);

        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_chat_saves_category_and_conversation_list_can_filter_by_it(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        Http::fake(fn (Request $request) => Http::response([
            'message' => str_contains($request['messages'][0]['content'], 'Create a concise')
                ? 'Workout chat'
                : 'Try a steady routine.',
        ]));
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson('/api/ai/chat', [
                'system_prompt' => 'You are AIVO.',
                'message' => 'Suggest a workout.',
                'category' => 'workout',
            ])
            ->assertOk();
        $conversationId = $response->json('conversation_id');

        $this->assertDatabaseHas('conversations', [
            'conversation_id' => $conversationId,
            'category' => 'workout',
        ]);

        $this->getJson('/api/ai-chat/conversations?category=workout')
            ->assertOk()
            ->assertJsonCount(1, 'conversations')
            ->assertJsonPath('conversations.0.category', 'workout');

        $this->getJson('/api/ai-chat/conversations?category=nutrition')
            ->assertOk()
            ->assertJsonCount(0, 'conversations');
    }

    public function test_nutrition_chat_receives_server_verified_buffered_meal_targets(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        Http::fake(fn (Request $request) => Http::response([
            'message' => str_contains($request['messages'][0]['content'], 'Create a concise')
                ? 'Nutrition plan'
                : 'A balanced meal.',
        ]));
        $user = User::factory()->create();
        DB::table('nutrition_goal')->insert([
            'user_id' => $user->user_id,
            'daily_calories' => 2000,
            'daily_protein' => 140,
            'daily_carbohydrates' => 210,
            'daily_fat' => 60,
            'start_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->postJson('/api/ai/chat', [
                'system_prompt' => 'You are AIVO.',
                'message' => 'Make me a weekly meal plan.',
                'category' => 'nutrition',
            ])
            ->assertOk();

        Http::assertSent(function (Request $request) {
            $content = $request['messages'][0]['content'] ?? '';
            $marker = 'null means no saved target: ';
            $markerPosition = strrpos($content, $marker);
            $targets = $markerPosition === false
                ? null
                : json_decode(substr($content, $markerPosition + strlen($marker)), true);

            return $request->url() === 'https://gateway.example/api/ai/chat'
                && count($request['messages']) === 2
                && $request['messages'][0]['role'] === 'system'
                && str_contains($content, 'App-verified nutrition goals (authoritative')
                && (float) ($targets['daily_targets']['calories'] ?? 0) === 2000.0
                && (float) ($targets['daily_targets']['protein'] ?? 0) === 140.0
                && (float) ($targets['daily_targets']['carbohydrates'] ?? 0) === 210.0
                && (float) ($targets['daily_targets']['fat'] ?? 0) === 60.0
                && (float) ($targets['per_meal_maxima']['Breakfast']['calories'] ?? 0) === 450.0
                && (float) ($targets['per_meal_maxima']['Snack']['calories'] ?? 0) === 180.0;
        });
    }

    public function test_chat_cannot_continue_a_conversation_under_a_different_category(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        Http::fake(['gateway.example/*' => Http::response(['message' => 'A response.'])]);
        $user = User::factory()->create();
        $conversationId = DB::table('conversations')->insertGetId([
            'user_id' => $user->user_id,
            'title' => 'Workout help',
            'category' => 'workout',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'conversation_id');

        $this->actingAs($user)
            ->postJson('/api/ai/chat', [
                'system_prompt' => 'You are AIVO.',
                'message' => 'What next?',
                'conversation_id' => $conversationId,
                'category' => 'nutrition',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Conversation category does not match.');
    }

    public function test_workout_plan_uses_only_goal_and_database_exercises_when_profile_sharing_is_declined(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $exerciseId = DB::table('exercises')->insertGetId([
            'name' => 'Bodyweight Squat',
            'muscle_group' => 'Legs',
            'equipment' => 'None',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'exercise_id');
        $secondExerciseId = DB::table('exercises')->insertGetId([
            'name' => 'Glute Bridge',
            'muscle_group' => 'Glutes',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'exercise_id');
        $user = User::factory()->create();
        DB::table('user_profiles')->insert([
            'user_id' => $user->user_id,
            'birth_date' => now()->subYears(28)->toDateString(),
            'height' => '170 cm',
            'weight' => '70 kg',
            'activity_level' => 'Moderate',
            'address' => 'Private address',
            'dietary_preferences' => 'Private preference',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('health_conditions')->insert([
            'user_id' => $user->user_id,
            'condition_name' => 'Private health condition',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(fn () => Http::response(['message' => json_encode([
            'name' => 'Starter Strength',
            'level' => 'Beginner',
            'exercises' => [
                ['exercise_id' => $exerciseId, 'day' => 'Mon', 'sets' => 3, 'reps' => '10'],
                ['exercise_id' => $secondExerciseId, 'day' => 'Mon', 'sets' => 3, 'reps' => '12'],
            ],
        ])]));

        $this->actingAs($user)
            ->postJson('/api/ai/workout-plan', [
                'goal' => 'Build muscle',
                'include_profile' => false,
                'schedule_days' => ['Mon'],
            ])
            ->assertOk()
            ->assertJsonPath('plan.goal', 'Build muscle')
            ->assertJsonPath('plan.exercises.0.exercise_id', $exerciseId)
            ->assertJsonPath('plan.exercises.0.name', 'Bodyweight Squat')
            ->assertJsonCount(2, 'plan.exercises');

        Http::assertSent(fn (Request $request) => $request['messages'][1]['content'] !== ''
            && str_contains($request['messages'][0]['content'], 'silently check that the plan fits the supplied goal')
            && str_contains($request['messages'][1]['content'], '"goal":"Build muscle"')
            && str_contains($request['messages'][1]['content'], '"profile":[]')
            && str_contains($request['messages'][1]['content'], '"schedule_days":["Mon"]')
            && str_contains($request['messages'][1]['content'], '"name":"Bodyweight Squat"')
            && ! str_contains($request['messages'][1]['content'], '70 kg')
            && ! str_contains($request['messages'][1]['content'], 'Private address')
            && ! str_contains($request['messages'][1]['content'], 'Private preference')
            && ! str_contains($request['messages'][1]['content'], 'Private health condition')
        );
    }

    public function test_generated_workout_plan_can_be_saved_without_losing_its_selected_days(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $exerciseIds = [];
        foreach (['Bodyweight Squat', 'Glute Bridge'] as $name) {
            $exerciseIds[] = DB::table('exercises')->insertGetId([
                'name' => $name,
                'muscle_group' => 'Legs',
                'created_at' => now(),
                'updated_at' => now(),
            ], 'exercise_id');
        }
        Http::fake(fn () => Http::response(['message' => json_encode([
            'name' => 'Two-Day Strength',
            'description' => 'A focused lower-body routine.',
            'level' => 'Beginner',
            'minutes' => 35,
            'weeks' => 6,
            'exercises' => [
                ['exercise_id' => $exerciseIds[0], 'day' => 'Mon', 'sets' => 3, 'reps' => '10'],
                ['exercise_id' => $exerciseIds[1], 'day' => 'Wed', 'sets' => 2, 'reps' => '12'],
            ],
        ])]));
        $user = User::factory()->create();

        $generatedPlan = $this->actingAs($user)
            ->postJson('/api/ai/workout-plan', [
                'goal' => 'Build muscle',
                'include_profile' => false,
                'schedule_days' => ['Mon', 'Wed'],
            ])
            ->assertOk()
            ->json('plan');

        $this->postJson('/api/workouts', [
            'plan_name' => $generatedPlan['name'],
            'description' => $generatedPlan['description'],
            'goal' => $generatedPlan['goal'],
            'level' => $generatedPlan['level'],
            'minutes_per_session' => (string) $generatedPlan['minutes'],
            'duration' => $generatedPlan['weeks'].' weeks',
            'active' => true,
            'exercises' => array_map(fn ($exercise) => [
                'day' => $exercise['day'],
                'exercise_id' => $exercise['exercise_id'],
                'sets' => (string) $exercise['sets'],
                'reps' => (string) $exercise['reps'],
                'duration' => $exercise['duration'] ?: null,
                'rest_seconds' => $exercise['rest_seconds'] ?: null,
                'notes' => $exercise['notes'] ?: null,
                'muscle' => $exercise['muscle'] ?: null,
            ], $generatedPlan['exercises']),
        ])
            ->assertCreated()
            ->assertJsonPath('workout.plan_name', 'Two-Day Strength')
            ->assertJsonCount(2, 'workout.exercises')
            ->assertJsonPath('workout.exercises.0.day', 'Mon')
            ->assertJsonPath('workout.exercises.1.day', 'Wed');

        $this->assertDatabaseCount('workouts', 1);
        $this->assertDatabaseCount('workout_exercises', 2);
        $this->assertSame(
            ['Mon' => 1, 'Wed' => 1],
            DB::table('workout_exercises')
                ->selectRaw('day, COUNT(*) as total')
                ->groupBy('day')
                ->orderBy('day')
                ->pluck('total', 'day')
                ->map(fn ($total) => (int) $total)
                ->all()
        );
    }

    public function test_workout_plan_returns_duration_targets_for_timed_catalog_exercises(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $plankId = DB::table('exercises')->insertGetId([
            'name' => 'Plank',
            'muscle_group' => 'Core',
            'weightORduration' => 'duration',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'exercise_id');
        $squatId = DB::table('exercises')->insertGetId([
            'name' => 'Bodyweight Squat',
            'muscle_group' => 'Legs',
            'weightORduration' => 'weight',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'exercise_id');
        Http::fake(fn () => Http::response(['message' => json_encode([
            'name' => 'Core and Legs',
            'exercises' => [
                ['exercise_id' => $plankId, 'day' => 'Mon', 'sets' => 3, 'reps' => '10', 'duration' => 45],
                ['exercise_id' => $squatId, 'day' => 'Mon', 'sets' => 3, 'reps' => '10'],
            ],
        ])]));

        $this->actingAs(User::factory()->create())
            ->postJson('/api/ai/workout-plan', [
                'goal' => 'Improve endurance',
                'include_profile' => false,
                'schedule_days' => ['Mon'],
            ])
            ->assertOk()
            ->assertJsonPath('plan.exercises.0.weightORduration', 'duration')
            ->assertJsonPath('plan.exercises.0.duration', '45')
            ->assertJsonPath('plan.exercises.1.weightORduration', 'weight')
            ->assertJsonPath('plan.exercises.1.duration', '');

        Http::assertSent(fn (Request $request) => str_contains(
            $request['messages'][1]['content'],
            '"weightORduration":"duration"'
        ));
    }

    public function test_workout_plan_targets_exercise_count_to_profile_activity_level(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $exerciseIds = [];
        for ($index = 1; $index <= 12; $index++) {
            $exerciseIds[] = DB::table('exercises')->insertGetId([
                'name' => "Exercise {$index}",
                'created_at' => now(),
                'updated_at' => now(),
            ], 'exercise_id');
        }

        $user = User::factory()->create();
        DB::table('user_profiles')->insert([
            'user_id' => $user->user_id,
            'activity_level' => 'Sedentary',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(function (Request $request) use ($exerciseIds) {
            $prompt = json_decode($request['messages'][1]['content'], true);
            $count = $prompt['exercise_count_per_day']['target'];

            return Http::response(['message' => json_encode([
                'name' => 'Activity Based Plan',
                'exercises' => array_map(fn ($exerciseId) => [
                    'exercise_id' => $exerciseId,
                    'day' => 'Mon',
                    'sets' => 3,
                    'reps' => '10',
                ], array_slice($exerciseIds, 0, $count)),
            ])]);
        });

        $levels = [
            'Sedentary' => 2,
            'Lightly active' => 4,
            'Moderately active' => 6,
            'Very active' => 8,
            'Extra active' => 10,
        ];
        foreach ($levels as $activityLevel => $expectedCount) {
            DB::table('user_profiles')
                ->where('user_id', $user->user_id)
                ->update(['activity_level' => $activityLevel]);

            $this->actingAs($user)
                ->postJson('/api/ai/workout-plan', [
                    'goal' => 'Build muscle',
                    'include_profile' => true,
                    'schedule_days' => ['Mon'],
                ])
                ->assertOk()
                ->assertJsonCount($expectedCount, 'plan.exercises');
        }

        $this->actingAs($user)
            ->postJson('/api/ai/workout-plan', [
                'goal' => 'Build muscle',
                'include_profile' => false,
                'activity_level' => 'Very active',
                'schedule_days' => ['Mon'],
            ])
            ->assertOk()
            ->assertJsonCount(8, 'plan.exercises');

        Http::assertSent(fn (Request $request) => str_contains(
            $request['messages'][1]['content'],
            '"activity_level_for_plan":"Very active"'
        ) && str_contains(
            $request['messages'][1]['content'],
            '"exercise_count_per_day":{"min":7,"max":8,"target":8}'
        ) && str_contains($request['messages'][1]['content'], '"profile":[]'));
    }

    public function test_workout_plan_includes_only_approved_profile_fields_and_rejects_non_catalog_exercises(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $exerciseId = DB::table('exercises')->insertGetId([
            'name' => 'Push-up',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'exercise_id');
        $user = User::factory()->create();
        DB::table('user_profiles')->insert([
            'user_id' => $user->user_id,
            'birth_date' => now()->subYears(28)->toDateString(),
            'height' => '170 cm',
            'weight' => '70 kg',
            'activity_level' => 'Moderate',
            'address' => 'Private address',
            'dietary_preferences' => 'Private preference',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('health_conditions')->insert([
            'user_id' => $user->user_id,
            'condition_name' => 'Knee condition',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(fn (Request $request) => Http::response(['message' => json_encode([
            'name' => 'Starter Strength',
            'level' => 'Beginner',
            'exercises' => [['exercise_id' => $exerciseId + 999, 'day' => 'Mon', 'sets' => 3, 'reps' => '10']],
        ])]));

        $this->actingAs($user)
            ->postJson('/api/ai/workout-plan', [
                'goal' => 'Build muscle',
                'include_profile' => true,
                'schedule_days' => ['Mon'],
            ])
            ->assertStatus(502)
            ->assertJsonPath('message', 'The AI plan included an exercise that is not in the app catalog. Please try again.');

        Http::assertSent(fn (Request $request) => str_contains($request['messages'][1]['content'], '"age":28')
            && str_contains($request['messages'][1]['content'], '"schedule_days":["Mon"]')
            && str_contains($request['messages'][1]['content'], '"height":"170 cm"')
            && str_contains($request['messages'][1]['content'], '"weight":"70 kg"')
            && str_contains($request['messages'][1]['content'], '"activity_level":"Moderate"')
            && str_contains($request['messages'][1]['content'], '"health_conditions":["Knee condition"]')
            && ! str_contains($request['messages'][1]['content'], 'Private address')
            && ! str_contains($request['messages'][1]['content'], 'Private preference')
        );
    }

    public function test_workout_plan_rejects_exercise_counts_outside_the_activity_target(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $exerciseIds = [];
        foreach (['Squat', 'Lunge', 'Bridge', 'Step-up'] as $name) {
            $exerciseIds[] = DB::table('exercises')->insertGetId([
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ], 'exercise_id');
        }
        Http::fake(fn () => Http::response(['message' => json_encode([
            'name' => 'Leg Day',
            'exercises' => array_map(fn ($exerciseId) => [
                'exercise_id' => $exerciseId,
                'day' => 'Mon',
                'sets' => 3,
                'reps' => '10',
            ], $exerciseIds),
        ])]));

        $this->actingAs(User::factory()->create())
            ->postJson('/api/ai/workout-plan', [
                'goal' => 'Build muscle',
                'include_profile' => false,
                'schedule_days' => ['Mon'],
            ])
            ->assertStatus(502)
            ->assertJsonPath('message', 'The AI plan included duplicate exercises or exceeded the activity-level limit. Please try again.');
    }

    public function test_workout_plan_accepts_any_exercise_count_within_activity_range(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $exerciseIds = [];
        for ($index = 1; $index <= 7; $index++) {
            $exerciseIds[] = DB::table('exercises')->insertGetId([
                'name' => "Exercise {$index}",
                'created_at' => now(),
                'updated_at' => now(),
            ], 'exercise_id');
        }
        $user = User::factory()->create();
        DB::table('user_profiles')->insert([
            'user_id' => $user->user_id,
            'activity_level' => 'Moderately active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(function (Request $request) use ($exerciseIds) {
            $prompt = json_decode($request['messages'][1]['content'], true);

            return Http::response(['message' => json_encode([
                'name' => 'Flexible Activity Plan',
                'exercises' => array_map(fn ($exerciseId) => [
                    'exercise_id' => $exerciseId,
                    'day' => 'Mon',
                    'sets' => 3,
                    'reps' => 10,
                ], array_slice($exerciseIds, 0, $prompt['exercise_count_per_day']['min'])),
            ])]);
        });

        $this->actingAs($user)
            ->postJson('/api/ai/workout-plan', [
                'goal' => 'Build muscle',
                'include_profile' => true,
                'schedule_days' => ['Mon'],
            ])
            ->assertOk()
            ->assertJsonCount(5, 'plan.exercises');
    }

    public function test_workout_plan_fills_missing_exercises_from_catalog_to_meet_activity_minimum(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        $exerciseIds = [];
        for ($index = 1; $index <= 7; $index++) {
            $exerciseIds[] = DB::table('exercises')->insertGetId([
                'name' => "Exercise {$index}",
                'best_for' => 'Build muscle',
                'created_at' => now(),
                'updated_at' => now(),
            ], 'exercise_id');
        }
        Http::fake(fn () => Http::response(['message' => json_encode([
            'name' => 'Leg Day',
            'exercises' => [['exercise_id' => $exerciseIds[0], 'day' => 'Mon', 'sets' => 3, 'reps' => '10']],
        ])]));

        $this->actingAs(User::factory()->create())
            ->postJson('/api/ai/workout-plan', [
                'goal' => 'Build muscle',
                'include_profile' => false,
                'activity_level' => 'Moderately active',
                'schedule_days' => ['Mon'],
            ])
            ->assertOk()
            ->assertJsonCount(5, 'plan.exercises')
            ->assertJsonPath('plan.exercises.0.exercise_id', $exerciseIds[0]);
    }

    public function test_chat_reports_a_non_json_gateway_response_as_a_url_configuration_error(): void
    {
        config([
            'services.ai_gateway.url' => 'https://gateway.example/api/ai/chat',
            'services.ai_gateway.key' => 'test-key',
        ]);
        Http::fake([
            'gateway.example/*' => Http::response('<html>Hosting dashboard</html>', 200, [
                'Content-Type' => 'text/html',
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/ai/chat', [
                'system_prompt' => 'You are AIVO.',
                'message' => 'Hello',
            ])
            ->assertStatus(502)
            ->assertJsonPath(
                'message',
                'The AI gateway returned a non-JSON response. Check AI_GATEWAY_URL points to the API host and /api/ai/chat path.'
            );
    }
}
