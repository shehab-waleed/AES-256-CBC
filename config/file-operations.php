<?php

return [
    'disk' => env('FILE_OPERATIONS_DISK', 'file-operations'),
    'retention_hours' => (int) env('FILE_OPERATION_RETENTION_HOURS', 24),
    'output_name_max_length' => (int) env('FILE_OPERATION_OUTPUT_NAME_MAX_LENGTH', 255),

    'job' => [
        'tries' => (int) env('FILE_OPERATION_JOB_TRIES', 3),
        'timeout' => (int) env('FILE_OPERATION_JOB_TIMEOUT', 3600),
    ],

    'sse' => [
        'heartbeat_interval_seconds' => (int) env('FILE_OPERATION_SSE_HEARTBEAT_SECONDS', 15),
        'max_stream_seconds' => (int) env('FILE_OPERATION_SSE_MAX_STREAM_SECONDS', 300),
        'poll_interval_microseconds' => (int) env('FILE_OPERATION_SSE_POLL_INTERVAL_MICROSECONDS', 1_000_000),
    ],
];
