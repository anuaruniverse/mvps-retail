<?php

return [
    'providers' => [
        'openai' => ['key' => env('OPENAI_API_KEY', ''), 'model' => env('OPENAI_MODEL', '')],
        'nvidia' => ['key' => env('NVIDIA_API_KEY', ''), 'model' => env('NVIDIA_MODEL', '')],
    ],
];
