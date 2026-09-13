<?php

return [
    'portal_urls' => [
        'Owner portal' => 'https://'.env('PORTAL_OWNER_DOMAIN', 'control.localhost').'/health',
        'Staff portal' => 'https://'.env('PORTAL_STAFF_DOMAIN', 'staff.localhost').'/health',
        'Customer portal' => 'https://'.env('PORTAL_CUSTOMER_DOMAIN', 'track.localhost').'/health',
    ],
    'http_timeout_seconds' => (int) env('MONITOR_HTTP_TIMEOUT', 12),
    'queue_stale_seconds' => (int) env('MONITOR_QUEUE_STALE_SECONDS', 900),
    'backup_max_age_hours' => (int) env('MONITOR_BACKUP_MAX_AGE_HOURS', 36),
    'certificate_warning_days' => (int) env('MONITOR_CERTIFICATE_WARNING_DAYS', 21),
    'check_certificates' => (bool) env('MONITOR_CHECK_CERTIFICATES', true),
    'sales_sla_hours' => (int) env('MONITOR_SALES_SLA_HOURS', 2),
];
