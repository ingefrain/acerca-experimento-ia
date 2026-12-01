<?php

return [
    'async_enabled' => env('MENU_PDF_ASYNC_ENABLED', true),
    // Linux must use the SAME pre-provisioned inode in both domains; fail closed if absent.
    'host_lock' => env('MENU_PDF_HOST_LOCK', PHP_OS_FAMILY === 'Windows' ? sys_get_temp_dir().'/acerca-pdf-host.lock' : ''),
    'max_pending' => (int) env('MENU_PDF_MAX_PENDING', 4),
    'max_per_organization' => (int) env('MENU_PDF_MAX_PER_ORGANIZATION', 2),
    'max_per_menu' => (int) env('MENU_PDF_MAX_PER_MENU', 2),
    'temporary_bytes' => (int) env('MENU_PDF_TEMPORARY_BYTES', 1024 * 1024 * 1024),
    // Fixed partition: at most two domains, each <= half the physical-host budget.
    'host_temporary_bytes' => (int) env('MENU_PDF_HOST_TEMPORARY_BYTES', 2 * 1024 * 1024 * 1024),
    'minimum_free_bytes' => (int) env('MENU_PDF_MINIMUM_FREE_BYTES', 512 * 1024 * 1024),
    'max_attempts' => (int) env('MENU_PDF_MAX_ATTEMPTS', 3),
    'backoff_seconds' => (int) env('MENU_PDF_BACKOFF_SECONDS', 60),
    'retention_hours' => (int) env('MENU_PDF_RETENTION_HOURS', 24),
    // Explicit executables; never derive commands from uploaded names.
    'python' => env('MENU_PDF_PYTHON', PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3'),
    'php' => env('MENU_PDF_PHP', PHP_BINARY),
    'pdfinfo' => env('MENU_PDF_INFO', 'pdfinfo'),
    'pdftoppm' => env('MENU_PDF_RENDERER', 'pdftoppm'),
    'dpi' => 150,
    'quality' => 80,
    'thumbnail_width' => 500,
    'timeout' => 300,
    'cpu_seconds' => 180,
    'memory_mb' => 512,
    'max_pixels' => 12000000,
    'max_output_bytes' => 100 * 1024 * 1024,
];
