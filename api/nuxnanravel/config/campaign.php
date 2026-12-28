<?php

return [
    'gross_reward_per_view_per_second' => (int) env('CAMPAIGN_GROSS_REWARD_PER_VIEW_PER_SECOND', 20),
    'ad_price_per_view_second' => (float) env('CAMPAIGN_AD_PRICE_PER_VIEW_SECOND', 0.10),
    'viewer_reward_per_second' => (float) env('CAMPAIGN_VIEWER_REWARD_PER_SECOND', 0.06),
    'referrer_reward_per_second' => (float) env('CAMPAIGN_REFERRER_REWARD_PER_SECOND', 0.02),
    'points_per_reward_baht' => (float) env('CAMPAIGN_POINTS_PER_REWARD_BAHT', 1200),
    'points_rate' => [
        'platform' => (int) env('CAMPAIGN_POINTS_RATE_PLATFORM', 1080),
        'academy' => (int) env('CAMPAIGN_POINTS_RATE_ACADEMY', 1080),
        'course' => (int) env('CAMPAIGN_POINTS_RATE_COURSE', 1080),
    ],
    'revenue_split' => [
        'academy' => (float) env('CAMPAIGN_REVENUE_SPLIT_ACADEMY', 0.70),
        'instructor' => (float) env('CAMPAIGN_REVENUE_SPLIT_INSTRUCTOR', 0.20),
        'platform' => (float) env('CAMPAIGN_REVENUE_SPLIT_PLATFORM', 0.10),
    ],
    'platform_account_code' => (int) env('CAMPAIGN_PLATFORM_ACCOUNT_CODE', 99999999),
    'daily_views_per_user' => 5,
    'transfer_account' => [
        'bank_name' => env('CAMPAIGN_TRANSFER_BANK_NAME'),
        'account_number' => env('CAMPAIGN_TRANSFER_ACCOUNT_NUMBER'),
        'account_name' => env('CAMPAIGN_TRANSFER_ACCOUNT_NAME'),
    ],
    'guest' => [
        'rate_limits' => [
            'options_per_minute' => max(1, (int) env('CAMPAIGN_GUEST_OPTIONS_PER_MINUTE', 60)),
            'create_per_hour' => max(1, (int) env('CAMPAIGN_GUEST_CREATE_PER_HOUR', 3)),
            'requests_per_hour' => max(1, (int) env('CAMPAIGN_GUEST_REQUESTS_PER_HOUR', 20)),
            'track_per_minute' => max(1, (int) env('CAMPAIGN_GUEST_TRACK_PER_MINUTE', 60)),
            'resubmit_per_hour' => max(1, (int) env('CAMPAIGN_GUEST_RESUBMIT_PER_HOUR', 5)),
        ],
    ],
];
