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

    'report_ai' => [
        'base_url' => env('AI_BASE_URL', 'https://platform.beeknoee.com/v1'),
        'key' => env('AI_API_KEY'),
        'model' => env('AI_MODEL', 'gpt-5.4-mini'),
    ],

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

    // Thông báo đẩy tới app vựa qua Firebase Cloud Messaging. Đường dẫn tệp khóa service account (JSON),
    // tuyệt đối hoặc tính từ thư mục backend, ví dụ storage/app/private/firebase-service-account.json.
    // Để trống thì không đẩy, thông báo vẫn vào hộp thư của app. Xem docs/thong-bao-day-firebase.md.
    'fcm' => [
        'credentials' => env('FCM_CREDENTIALS'),

        // Thông báo đẩy tới trình duyệt của người dùng CRM: cấu hình "Web app" của cùng dự án Firebase
        // (Project settings, Your apps). Thiếu một trong ba mục đầu thì CRM không hiện nút bật thông báo.
        // Khóa Web Push (VAPID) để trống thì Firebase dùng khóa mặc định của họ.
        'web' => [
            'api_key' => env('FCM_WEB_API_KEY'),
            'app_id' => env('FCM_WEB_APP_ID'),
            'sender_id' => env('FCM_WEB_SENDER_ID'),
            'vapid_key' => env('FCM_WEB_VAPID_KEY'),
        ],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
