<?php

return [
    // Keep this key stable across deployments and key rotations.
    'hash_key' => env('CARD_HASH_KEY'),
    'max_import_kilobytes' => 10240,
    'insert_chunk_size' => (int) env('CARD_INSERT_CHUNK_SIZE', 500),
    'reservation_minutes' => (int) env('CARD_RESERVATION_MINUTES', 10),
];
