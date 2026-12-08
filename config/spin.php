<?php

/*
|--------------------------------------------------------------------------
| SPINternational game settings
|--------------------------------------------------------------------------
|
| Every number the game uses lives here, so you can tune the game without
| touching any other code. Change a value, save the file and reload the game.
|
| On the live server, also run this once after changing the file:
|     php artisan config:clear
|
| Only use whole numbers. Settings marked "0-20" use steps of 5%:
|     0 = 0%    4 = 20%    10 = 50%    16 = 80%    20 = 100%
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Points
    |--------------------------------------------------------------------------
    */

    // Points a player starts a new game with.
    'starting_points' => 100,

    // Points one paid spin costs. Free bonus spins cost nothing.
    'spin_cost' => 10,

    // Points for a correct answer, depending on how many reels show the
    // same symbol as the reel you held.
    'question_points' => [
        // Your symbol is on just that one reel: the points depend on the level.
        'single_level_1' => 10,
        'single_level_2' => 20,
        'single_level_3' => 30,

        // Two reels show your symbol (a pair).
        'pair' => 40,

        // All three reels show your symbol (three of a kind).
        'triple' => 50,
    ],

    // Points taken away for REJECT (refuse the question) and SKIP (swap it
    // for another question). Write them as positive numbers.
    'reject_penalty' => 10,
    'skip_penalty' => 20,

    // Points for a correct theme question, per level.
    'theme_question_points' => [
        'level_1' => 50,
        'level_2' => 75,
        'level_3' => 100,
    ],

    // Extra points for completing a column on the badge board, and for
    // answering all three questions of a theme.
    'vertical_bonus' => 100,
    'theme_completion_bonus' => 100,

    /*
    |--------------------------------------------------------------------------
    | Rounds
    |--------------------------------------------------------------------------
    |
    | A round is a number of spins. Held reels stay in place for the rest of
    | the round. The first spin after the round resets every reel.
    |
    */

    // Spins in one round. 2 means: spin 1, spin 2, and spin 3 starts over.
    'spins_per_round' => 2,

    // Free spins when a spin lands a pair. The pair stays in place and only
    // the third reel spins, for a shot at three of a kind. The round ends
    // after these free spins. Use 0 to turn the bonus off.
    'free_spins_after_pair' => 3,

    /*
    |--------------------------------------------------------------------------
    | Assist: help to get three of a kind
    |--------------------------------------------------------------------------
    |
    | With 16 symbols, the third reel matches a pair only 1 time in 16 (6%).
    | The assist gives it a bigger chance to land on the pair's symbol.
    | It only works when two reels in place show the same symbol.
    |
    | Use EITHER the simple setting OR the advanced settings:
    |
    | - 'general' filled in (0-20): that is the chance, and the advanced
    |   settings below are ignored. 0 = no help at all, 20 = always a match.
    |
    | - 'general' => null: the advanced settings are used instead.
    |
    */

    'assist' => [

        // Simple setting, 0-20. Use null to use the advanced settings.
        'general' => null,

        'advanced' => [
            // Starting chance at the beginning of every round, 0-20.
            // 5 = 25%.
            'base' => 5,

            // Extra chance for every correct answer in this round, 0-20.
            // 2 = +10% per correct answer.
            'per_correct_answer' => 2,

            // The chance never goes above this, 0-20. 10 = 50%.
            'max' => 10,
        ],
    ],

];
