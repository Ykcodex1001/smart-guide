<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ai_engine' => [
        // Command that runs the Python design engine (JSON on stdin/stdout).
        'python' => env('AI_ENGINE_PYTHON', 'python3'),
        'script' => env('AI_ENGINE_SCRIPT', base_path('../ai-engine/run.py')),
        'timeout' => (int) env('AI_ENGINE_TIMEOUT', 30),
    ],

    // Photo -> 3D: Claude reads a few photos of the piece, the furniture builder
    // (render/furniture/build.py, Blender) makes the model at the real size.
    'claude' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('CLAUDE_3D_MODEL', 'claude-opus-5-6'),
        'min_photos' => 2,
        'max_photos' => 8,
    ],

    // Photorealistic renders of designs (Blender as a Python module, Cycles on CPU).
    'render' => [
        'python' => env('RENDER_PYTHON', '/opt/blender-venv/bin/python'),
        'script' => env('RENDER_SCRIPT', base_path('../render/render_design.py')),
        'assets' => env('RENDER_ASSETS', base_path('../render/assets')),
        'samples' => (int) env('RENDER_SAMPLES', 64),
        'width' => (int) env('RENDER_WIDTH', 900),
        'height' => (int) env('RENDER_HEIGHT', 1560),
        'timeout' => (int) env('RENDER_TIMEOUT', 1500),
    ],

    'scan' => [
        // kiri: KIRI Engine cloud photogrammetry (needs KIRI_API_KEY); local: experimental CPU pipeline.
        'provider' => env('SCAN_PROVIDER', env('KIRI_API_KEY') ? 'kiri' : 'local'),
        'python' => env('SCAN_PYTHON', base_path('../scan-processing/.venv/bin/python')),
        'script' => env('SCAN_SCRIPT', base_path('../scan-processing/run.py')),
        'timeout' => (int) env('SCAN_TIMEOUT', 3600),
        'poll_seconds' => (int) env('SCAN_POLL_SECONDS', 30),
        'max_polls' => (int) env('SCAN_MAX_POLLS', 480),
    ],

    'kiri' => [
        'key' => env('KIRI_API_KEY'),
        'base_url' => env('KIRI_BASE_URL', 'https://api.kiriengine.app/api'),
        'model_quality' => (int) env('KIRI_MODEL_QUALITY', 1),     // 0 high, 1 medium, 2 low, 3 ultra
        'texture_quality' => (int) env('KIRI_TEXTURE_QUALITY', 1), // 0 4K, 1 2K, 2 1K, 3 8K
    ],

];
