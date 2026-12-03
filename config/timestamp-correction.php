<?php

return [

    'storage_path' => env('TIMESTAMP_CORRECTION_STORAGE_PATH')
        ?: storage_path('app/private/timestamp-correction'),

    'report_schema_version' => 1,

    'chunk_size' => 500,

    'required_application_timezone' => 'UTC',

    'required_database_timezone' => '+00:00',

    'allowed_tables' => [

        'reference_data' => [
            'acquisition_methods',
            'acquisition_method_translations',
            'collectible_types',
            'collectible_type_translations',
            'conditions',
            'condition_translations',
            'countries',
            'country_translations',
            'currencies',
            'currency_translations',
            'gum_conditions',
            'gum_condition_translations',
            'themes',
            'theme_translations',
            'watermarks',
            'watermark_images',
            'watermark_translations',
        ],

        'catalog_management' => [
            'catalogs',
            'catalog_condition_rules',
            'catalog_countries',
            'catalog_editions',
            'collectible_catalog_entries',
            'collectible_catalog_values',
            'series_catalog_values',
            'stamp_catalog_entries',
            'stamp_catalog_values',
        ],

        'collectible_management' => [
            'collectibles',
            'collectible_images',
            'collectible_stamps',
            'stamps',
            'stamp_images',
            'stamp_series',
            'stamp_series_translations',
            'stamp_themes',
            'stamp_translations',
        ],

        'personal_collection' => [
            'collectible_copies',
            'collectible_copy_images',
            'collectible_copy_translations',
            'stamp_copies',
            'stamp_copy_images',
            'stamp_copy_translations',
            'user_catalogs',
        ],

        'valuations' => [
            'series_valuations',
            'stamp_copy_valuations',
            'stamp_valuations',
        ],

        'change_history' => [
            'catalog_change_batches',
            'catalog_change_logs',
            'stamp_change_batches',
            'stamp_change_logs',
            'personal_collection_change_batches',
            'personal_collection_change_logs',
        ],

        'user_management' => [
            'users',
        ],

    ],

    'allowed_columns' => [
        'created_at',
        'updated_at',
    ],

    'excluded_tables' => [
        'failed_jobs',
        'passkeys',
        'password_reset_tokens',
        'timestamp_correction_batches',
        'timestamp_correction_logs',
        'timestamp_correction_reversion_attempts',
    ],

    'excluded_columns' => [
        'users' => [
            'email_verified_at',
            'two_factor_confirmed_at',
        ],
    ],

];
