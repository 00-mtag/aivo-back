<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ExerciseImageSeeder extends Seeder
{
    private const SOURCES = [
        'Bodyweight Squat' => [
            'image_path' => 'exercises/bodyweight-squat.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Bodyweight_Squat/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Single-Leg Glute Bridge' => [
            'image_path' => 'exercises/single-leg-glute-bridge.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Single_Leg_Glute_Bridge/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Romanian Deadlift' => [
            'image_path' => 'exercises/romanian-deadlift.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Romanian_Deadlift/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Barbell Deadlift' => [
            'image_path' => 'exercises/barbell-deadlift.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Barbell_Deadlift/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Leg Press' => [
            'image_path' => 'exercises/leg-press.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Leg_Press/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Seated Leg Curl' => [
            'image_path' => 'exercises/seated-leg-curl.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Seated_Leg_Curl/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Goblet Squat' => [
            'image_path' => 'exercises/goblet-squat.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Goblet_Squat/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Dumbbell Shoulder Press' => [
            'image_path' => 'exercises/dumbbell-shoulder-press.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Dumbbell_Shoulder_Press/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Incline Push-Up' => [
            'image_path' => 'exercises/incline-push-up.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Incline_Push-Up/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Decline Push-Up' => [
            'image_path' => 'exercises/decline-push-up.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Decline_Push-Up/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Dumbbell Bench Press' => [
            'image_path' => 'exercises/dumbbell-bench-press.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Dumbbell_Bench_Press/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Incline Dumbbell Press' => [
            'image_path' => 'exercises/incline-dumbbell-press.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Incline_Dumbbell_Press/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Triceps Pushdown' => [
            'image_path' => 'exercises/triceps-pushdown.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Triceps_Pushdown/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Barbell Curl' => [
            'image_path' => 'exercises/barbell-curl.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Barbell_Curl/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Inverted Row' => [
            'image_path' => 'exercises/inverted-row.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Inverted_Row/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'One-Arm Dumbbell Row' => [
            'image_path' => 'exercises/one-arm-dumbbell-row.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/One-Arm_Dumbbell_Row/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Bent-Over Barbell Row' => [
            'image_path' => 'exercises/bent-over-barbell-row.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Bent_Over_Barbell_Row/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Face Pull' => [
            'image_path' => 'exercises/face-pull.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Face_Pull/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Dumbbell Shrug' => [
            'image_path' => 'exercises/dumbbell-shrug.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Dumbbell_Shrug/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Plank' => [
            'image_path' => 'exercises/plank.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Plank/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Dead Bug' => [
            'image_path' => 'exercises/dead-bug.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Dead_Bug/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Russian Twist' => [
            'image_path' => 'exercises/russian-twist.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Russian_Twist/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Elliptical Trainer' => [
            'image_path' => 'exercises/elliptical-trainer.jpg',
            'source_url' => 'https://github.com/yuhonas/free-exercise-db/blob/main/exercises/Elliptical_Trainer/0.jpg',
            'license_name' => 'Unlicense',
            'license_url' => 'https://unlicense.org/',
            'attribution' => 'Yuhonas/free-exercise-db',
        ],
        'Front Raise' => [
            'image_path' => 'exercises/front-raise.jpg',
            'source_url' => 'https://wger.de/media/exercise-images/256/b7def5bc-2352-499b-b9e5-fff741003831.png.400x400_q85.jpg',
            'license_name' => 'CC BY-SA 4.0',
            'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/deed.en',
            'attribution' => 'philip (wger.de)',
        ],
        'Hammer Curl' => [
            'image_path' => 'exercises/hammer-curl.png',
            'source_url' => 'https://wger.de/media/exercise-images/86/Bicep-hammer-curl-1.png.400x400_q85.png',
            'license_name' => 'CC BY-SA 3.0',
            'license_url' => 'https://creativecommons.org/licenses/by-sa/3.0/deed.en',
            'attribution' => 'Everkinetic (wger.de)',
        ],
        'Lateral Raise' => [
            'image_path' => 'exercises/lateral-raise.jpg',
            'source_url' => 'https://wger.de/media/exercise-images/148/lateral-dumbbell-raises-large-2.png.400x400_q85.jpg',
            'license_name' => 'CC BY-SA 3.0',
            'license_url' => 'https://creativecommons.org/licenses/by-sa/3.0/deed.en',
            'attribution' => 'Everkinetic (wger.de)',
        ],
        'Pull-Up' => [
            'image_path' => 'exercises/pull-up.jpg',
            'source_url' => 'https://wger.de/media/exercise-images/475/b0554016-16fd-4dbe-be47-a2a17d16ae0e.jpg.400x400_q85.jpg',
            'license_name' => 'CC BY-SA 4.0',
            'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/deed.en',
            'attribution' => 'Imobard (wger.de)',
        ],
        'Reverse Lunge' => [
            'image_path' => 'exercises/reverse-lunge.jpg',
            'source_url' => 'https://wger.de/media/exercise-images/999/d0931eb3-8db0-4049-bb08-aa4036072056.jfif.400x400_q85.jpg',
            'license_name' => 'CC BY-SA 4.0',
            'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/deed.en',
            'attribution' => 'philip (wger.de)',
        ],
        'Barbell Back Squat' => [
            'image_path' => 'exercises/barbell-back-squat.jpg',
            'source_url' => 'https://wger.de/media/exercise-images/1801/60043328-1cfb-4289-9865-aaf64d5aaa28.jpg.400x400_q85.jpg',
            'license_name' => 'CC BY-SA 4.0',
            'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/deed.en',
            'attribution' => 'Workout Guru (wger.de)',
        ],
        'Walking Lunge' => [
            'image_path' => 'exercises/repdb-walking-lunge-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/walking-lunge-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Glute Bridge' => [
            'image_path' => 'exercises/repdb-glute-bridge-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/glute-bridge-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Step-Up' => [
            'image_path' => 'exercises/repdb-step-ups-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/step-ups-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Wall Sit' => [
            'image_path' => 'exercises/repdb-wall-sit-main.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/wall-sit-main.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Dumbbell Deadlift' => [
            'image_path' => 'exercises/repdb-dumbbell-deadlift-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/dumbbell-deadlift-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Leg Extension' => [
            'image_path' => 'exercises/repdb-leg-extension-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/leg-extension-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Barbell Overhead Press' => [
            'image_path' => 'exercises/repdb-ohp-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/ohp-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Push-Up' => [
            'image_path' => 'exercises/repdb-push-up-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/push-up-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Knee Push-Up' => [
            'image_path' => 'exercises/repdb-knee-push-ups-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/knee-push-ups-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Barbell Bench Press' => [
            'image_path' => 'exercises/repdb-bench-press-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/bench-press-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Dips' => [
            'image_path' => 'exercises/repdb-dips-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/dips-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Assisted Pull-Up' => [
            'image_path' => 'exercises/repdb-assisted-pull-ups-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/assisted-pull-ups-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Seated Cable Row' => [
            'image_path' => 'exercises/repdb-seated-cable-row-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/seated-cable-row-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Lat Pulldown' => [
            'image_path' => 'exercises/repdb-lat-pulldown-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/lat-pulldown-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Side Plank' => [
            'image_path' => 'exercises/repdb-side-plank-main.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/side-plank-main.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Bird Dog' => [
            'image_path' => 'exercises/repdb-bird-dog-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/bird-dog-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Bicycle Crunch' => [
            'image_path' => 'exercises/repdb-bicycle-crunch-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/bicycle-crunch-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Mountain Climber' => [
            'image_path' => 'exercises/repdb-mountain-climbers-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/mountain-climbers-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Jumping Jack' => [
            'image_path' => 'exercises/repdb-jumping-jacks-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/jumping-jacks-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'High Knees' => [
            'image_path' => 'exercises/repdb-high-knees-main.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/high-knees-main.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Burpee' => [
            'image_path' => 'exercises/repdb-burpees-main.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/burpees-main.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Bodyweight Good Morning' => [
            'image_path' => 'exercises/repdb-bodyweight-good-morning-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/bodyweight-good-morning-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Kettlebell Swing' => [
            'image_path' => 'exercises/repdb-kettlebell-swing-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/kettlebell-swing-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Machine Chest Press' => [
            'image_path' => 'exercises/repdb-chest-press-machine-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/chest-press-machine-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Machine Shoulder Press' => [
            'image_path' => 'exercises/repdb-machine-shoulder-press-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/machine-shoulder-press-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Hip Thrust' => [
            'image_path' => 'exercises/repdb-hip-thrust-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/hip-thrust-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Stationary Bike' => [
            'image_path' => 'exercises/repdb-stationary-bike-main.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/stationary-bike-main.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Rowing Machine' => [
            'image_path' => 'exercises/repdb-rowing-machine-start.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/rowing-machine-start.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Hollow Body Hold' => [
            'image_path' => 'exercises/repdb-hollow-body-hold-main.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/hollow-body-hold-main.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Glute Bridge Hold' => [
            'image_path' => 'exercises/repdb-glute-bridge-hold-main.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/glute-bridge-hold-main.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
        'Jump Rope' => [
            'image_path' => 'exercises/repdb-jump-rope-main.webp',
            'source_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/images/flat/jump-rope-main.webp',
            'license_name' => 'RepDB Free Tier License (v1.0)',
            'license_url' => 'https://github.com/RepDB/exercise-dataset/blob/main/LICENSE-DATA.md',
            'attribution' => 'Exercise data by RepDB (repdb.co)',
        ],
    ];

    public function run(): void
    {
        $ids = DB::table('exercises')
            ->whereIn('name', array_keys(self::SOURCES))
            ->pluck('exercise_id', 'name')
            ->all();

        $missing = array_diff(array_keys(self::SOURCES), array_keys($ids));
        if ($missing !== []) {
            throw new RuntimeException('Missing exercises for image seeding: '.implode(', ', $missing));
        }

        $now = now();
        $rows = [];
        foreach (self::SOURCES as $name => $source) {
            $rows[] = array_merge($source, [
                'exercise_id' => $ids[$name],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('exercise_images')->upsert(
            $rows,
            ['exercise_id'],
            ['image_path', 'source_url', 'license_name', 'license_url', 'attribution', 'updated_at']
        );
    }
}
