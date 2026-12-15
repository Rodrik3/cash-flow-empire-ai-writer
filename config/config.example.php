<?php
// Copy this file to config.php. Never commit config.php to GitHub.
return [
    'db' => [
        'host' => 'localhost',
        'name' => 'YOUR_IONOS_DATABASE_NAME',
        'user' => 'YOUR_IONOS_DATABASE_USER',
        'pass' => 'YOUR_IONOS_DATABASE_PASSWORD',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name' => 'Cash Flow Empire',
        'base_url' => 'https://app.dbtcashflow.com',
        'session_name' => 'cfe_session',
        'app_key' => 'REPLACE_WITH_A_LONG_RANDOM_SECRET',
    ],
    'openai' => [
        'api_key' => '', // Keep server-side only. Add your OpenAI API key here.
        'model' => 'gpt-4.1-mini',
    ],
];
