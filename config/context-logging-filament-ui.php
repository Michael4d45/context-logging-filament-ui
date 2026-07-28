<?php

declare(strict_types=1);

return [

    'navigation_label' => 'Log Explorer',
    'navigation_group' => null,
    'navigation_sort' => 90,
    'slug' => 'log-explorer',

    /*
    |--------------------------------------------------------------------------
    | Apps
    |--------------------------------------------------------------------------
    |
    | Each app has one or more JSON log file paths that contain context-logging
    | wide events. Do not point at a generic laravel.log unless that channel is
    | where wide events are written.
    |
    | root_path / container_root: used by the source viewer to remap paths from
    | Docker/WSL (container_root) onto the host/project root (root_path).
    |
    */

    'apps' => [
        'local' => [
            'name' => env('CONTEXT_LOG_FILAMENT_APP_NAME', 'Local'),
            'root_path' => env('CONTEXT_LOG_FILAMENT_ROOT_PATH', base_path()),
            'container_root' => env('CONTEXT_LOG_FILAMENT_CONTAINER_ROOT', '/var/www/html'),
            'paths' => array_values(array_filter([
                env('CONTEXT_LOG_FILAMENT_LOG_PATH'),
            ])),
            'spx_base_url' => env('CONTEXT_LOG_FILAMENT_SPX_BASE_URL', env('APP_URL', 'http://localhost')),
            'spx_http_key' => env('CONTEXT_LOG_FILAMENT_SPX_HTTP_KEY', 'dev'),
            'xdebug_output_dir' => env('CONTEXT_LOG_FILAMENT_XDEBUG_OUTPUT_DIR'),
            'xdebug_container_output_dir' => env('CONTEXT_LOG_FILAMENT_XDEBUG_CONTAINER_OUTPUT_DIR', '/tmp'),
            /*
            | Remap container paths to host paths for source resolution (Docker/WSL).
            | Example: '/var/www/html' => '/home/user/project'
            */
            'path_mappings' => [],
        ],
    ],

    'max_emits' => (int) env('CONTEXT_LOG_FILAMENT_MAX_EMITS', 500),
    'read_bytes' => (int) env('CONTEXT_LOG_FILAMENT_READ_BYTES', 8_000_000),

    /*
    |--------------------------------------------------------------------------
    | Auto-truncate
    |--------------------------------------------------------------------------
    |
    | Destructive: when enabled in the UI, oversized log files are halved
    | (keeping the newest half). Off by default in the UI. Only enable for
    | trusted local/staging admins.
    |
    */

    'auto_truncate_max' => env('CONTEXT_LOG_FILAMENT_AUTO_TRUNCATE_MAX', '10MB'),

    /*
    |--------------------------------------------------------------------------
    | Self-guard
    |--------------------------------------------------------------------------
    |
    | Extra path patterns merged into context-logging.log.ignore_routes when
    | michael4d45/context-logging is installed. Panel-specific patterns are
    | also registered from ContextLoggingFilamentUiPlugin::register().
    |
    */

    'ignore_route_patterns' => [
        '*/log-explorer',
        '*/log-explorer/*',
        '*/context-logging-filament-ui/*',
        'context-logging-filament-ui/*',
    ],
];
