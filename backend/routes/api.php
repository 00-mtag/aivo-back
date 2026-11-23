<?php

use App\Http\Controllers\AIChatController;
use App\Http\Controllers\AISuggestionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ExerciseController;
use App\Http\Controllers\NutritionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\WorkoutController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/auth/google', [AuthController::class, 'google'])->middleware('throttle:10,1');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware('throttle:6,1')
    ->name('verification.verify');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
    Route::put('/user/email', [AuthController::class, 'updateEmail']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/email/verification-notification', [AuthController::class, 'sendVerificationEmail'])
        ->middleware('throttle:6,1');

    Route::get('/profile', [ProfileController::class, 'show']);
    Route::match(['put', 'patch'], '/profile', [ProfileController::class, 'update']);

    Route::get('/exercises', [ExerciseController::class, 'index']);

    Route::post('/ai/chat', [AIChatController::class, 'chat'])->middleware('throttle:30,1');
    Route::post('/ai/workout-plan', [AIChatController::class, 'generateWorkoutPlan'])->middleware('throttle:10,1');
    Route::post('/ai/suggestions/workout/save', [AISuggestionController::class, 'saveWorkout'])->middleware('throttle:20,1');
    Route::post('/ai/suggestions/nutrition/save', [AISuggestionController::class, 'saveNutrition'])->middleware('throttle:20,1');
    Route::post('/ai/suggestions/nutrition/save-week', [AISuggestionController::class, 'saveNutritionWeek'])->middleware('throttle:20,1');
    Route::get('/ai-chat/conversations', [AIChatController::class, 'index']);
    Route::post('/ai-chat/conversations', [AIChatController::class, 'store']);
    Route::get('/ai-chat/conversations/{conversationId}', [AIChatController::class, 'show']);
    Route::post('/ai-chat/conversations/{conversationId}/messages', [AIChatController::class, 'storeMessage']);
    Route::delete('/ai-chat/conversations/{conversationId}', [AIChatController::class, 'destroy']);

    Route::get('/nutrition/meals', [NutritionController::class, 'index']);
    Route::post('/nutrition/ai-week-plan', [NutritionController::class, 'generateAiWeekPlan']);
    Route::post('/nutrition/meals', [NutritionController::class, 'store']);
    Route::post('/nutrition/meals/{mealId}/done', [NutritionController::class, 'markMealDone']);
    Route::get('/nutrition/meals/{mealId}', [NutritionController::class, 'show']);
    Route::match(['put', 'patch'], '/nutrition/meals/{mealId}', [NutritionController::class, 'update']);
    Route::get('/nutrition/foods', [NutritionController::class, 'foodIndex']);
    Route::post('/nutrition/foods', [NutritionController::class, 'storeFood']);
    Route::get('/nutrition/goals', [NutritionController::class, 'goalIndex']);
    Route::post('/nutrition/goals', [NutritionController::class, 'storeGoal']);
    Route::get('/nutrition/goals/{goalId}', [NutritionController::class, 'showGoal']);
    Route::match(['put', 'patch'], '/nutrition/goals/{goalId}', [NutritionController::class, 'updateGoal']);

    Route::get('/progress', [ProgressController::class, 'index']);
    Route::post('/progress', [ProgressController::class, 'store']);
    Route::post('/progress/workouts', [ProgressController::class, 'storeWorkout']);
    Route::get('/progress/{progressId}', [ProgressController::class, 'show']);
    Route::match(['put', 'patch'], '/progress/{progressId}', [ProgressController::class, 'update']);

    Route::get('/workouts', [WorkoutController::class, 'index']);
    Route::post('/workouts', [WorkoutController::class, 'store']);
    Route::get('/workouts/{workoutId}', [WorkoutController::class, 'show']);
    Route::match(['put', 'patch'], '/workouts/{workoutId}', [WorkoutController::class, 'update']);
    Route::delete('/workouts/{workoutId}', [WorkoutController::class, 'destroy']);
});
