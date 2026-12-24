<?php

return [
    'key' => env('FILE_CIPHER_KEY'),
    'chunk_size' => (int) env('FILE_CIPHER_CHUNK_SIZE', 4 * 1024 * 1024),
    'max_upload_kilobytes' => (int) env('FILE_CIPHER_MAX_UPLOAD_KB', 1536 * 1024),
];
