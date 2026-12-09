<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Device Access Policy
    |--------------------------------------------------------------------------
    | Supported modes:
    | - 'audit': Registers devices as PENDING, tracks sessions & logs device IDs,
    |            and immediately blocks explicitly BLOCKED/revoked devices.
    | - 'registered_only': Requires devices to be APPROVED by Super Admin before
    |                      accessing application modules (except /device-pending).
    | - 'managed_compliant_only': Requires devices to have COMPLIANT status
    |                             verified via Identity Gateway / Entra ID or
    |                             explicit admin managed-hardware provisioning.
    */
    'device_policy' => env('SECURITY_DEVICE_POLICY', 'audit'),

    'device_cookie_name' => env('SECURITY_DEVICE_COOKIE', 'cbt_device_token'),

    'device_cookie_days' => 365,

    /*
    |--------------------------------------------------------------------------
    | Step-Up Password Confirmation Timeout (Seconds)
    |--------------------------------------------------------------------------
    | Sensitive administrative & teacher operations require password confirmation
    | within this window (default: 900 seconds = 15 minutes).
    */
    'step_up_timeout' => (int) env('SECURITY_STEP_UP_TIMEOUT', 900),

    /*
    |--------------------------------------------------------------------------
    | Per-User & Per-Session Rate Limits (Requests per Minute)
    |--------------------------------------------------------------------------
    */
    'rate_limits' => [
        'question_mutation_per_minute' => (int) env('RATE_LIMIT_QUESTION_MUTATION', 15),
        'bulk_operation_per_minute' => (int) env('RATE_LIMIT_BULK_OPERATION', 5),
        'export_per_minute' => (int) env('RATE_LIMIT_EXPORT', 10),
        'student_search_per_minute' => (int) env('RATE_LIMIT_STUDENT_SEARCH', 30),
        'general_write_per_minute' => (int) env('RATE_LIMIT_GENERAL_WRITE', 60),
        'exam_autosave_per_minute' => (int) env('RATE_LIMIT_EXAM_AUTOSAVE', 180),
        'exam_heartbeat_per_minute' => (int) env('RATE_LIMIT_EXAM_HEARTBEAT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Bulk Payload Caps
    |--------------------------------------------------------------------------
    */
    'bulk_limits' => [
        'max_student_import_rows' => (int) env('MAX_STUDENT_IMPORT_ROWS', 500),
        'max_question_options' => (int) env('MAX_QUESTION_OPTIONS', 15),
        'max_matching_pairs' => (int) env('MAX_MATCHING_PAIRS', 20),
        'max_exam_questions' => (int) env('MAX_EXAM_QUESTIONS', 200),
        'max_exam_participants_batch' => (int) env('MAX_EXAM_PARTICIPANTS_BATCH', 500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Behavioral & Volume Anomaly Thresholds (Monitoring Only - Non-Blocking)
    |--------------------------------------------------------------------------
    */
    'anomaly_thresholds' => [
        'question_writes_2min' => (int) env('ANOMALY_QUESTION_WRITES_2MIN', 8),
        'question_writes_10min' => (int) env('ANOMALY_QUESTION_WRITES_10MIN', 25),
        'exports_5min' => (int) env('ANOMALY_EXPORTS_5MIN', 5),
        'student_searches_5min' => (int) env('ANOMALY_STUDENT_SEARCHES_5MIN', 25),
        'write_burst_1min' => (int) env('ANOMALY_WRITE_BURST_1MIN', 35),
        'identical_endpoint_writes_30s' => (int) env('ANOMALY_IDENTICAL_WRITES_30S', 6),
    ],

    /*
    |--------------------------------------------------------------------------
    | Identity Gateway / Microsoft Entra ID Conditional Access Integration
    |--------------------------------------------------------------------------
    | IMPORTANT: Upstream headers are ONLY trusted when 'enabled' is true AND
    | 'shared_secret' HMAC signature matches on requests arriving via a
    | configured Reverse Proxy / Identity-Aware Proxy.
    */
    'identity_gateway' => [
        'enabled' => (bool) env('SECURITY_IDENTITY_GATEWAY_ENABLED', false),
        'shared_secret' => env('SECURITY_GATEWAY_SHARED_SECRET'),
        'device_id_header' => env('SECURITY_GATEWAY_DEVICE_ID_HEADER', 'X-Managed-Device-Id'),
        'compliant_header' => env('SECURITY_GATEWAY_COMPLIANT_HEADER', 'X-Entra-Device-Compliant'),
        'tenant_id_header' => env('SECURITY_GATEWAY_TENANT_HEADER', 'X-Entra-Tenant-Id'),
        'signature_header' => env('SECURITY_GATEWAY_SIGNATURE_HEADER', 'X-Gateway-Signature'),
        'allowed_entra_tenant_id' => env('ENTRA_TENANT_ID'),
    ],
];
