<?php

return [

    'enabled' => filter_var(env('FCM_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'credentials_path' => env('FCM_CREDENTIALS_PATH', storage_path('app/firebase/fcm.json')),

    'project_id' => env('FCM_PROJECT_ID'),

    'tester_nik' => env('FCM_TESTER_NIK', '187225'),

    'android_channel_id' => env('FCM_ANDROID_CHANNEL_ID', 'qco_notifications'),

];
