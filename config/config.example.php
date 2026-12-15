<?php
declare(strict_types=1);

return [
    'app' => [
        'name' => 'Cash Flow Empire',
        'base_url' => getenv('APP_URL') ?: '',
        'session_name' => 'cfe_session',
        'app_key' => getenv('APP_KEY') ?: '',
    ],

    'openai' => [
        'api_key' => getenv('OPENAI_API_KEY') ?: '',
        'model' => getenv('OPENAI_MODEL') ?: 'gpt-4.1-mini',
    ],
];
