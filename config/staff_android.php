<?php

return [
    // Tetap nonaktif sampai APK produksi benar-benar lulus pilot HP.
    // Metadata diisi pengelola di server, bukan dibaca dari file APK
    // atau manifest yang bisa diubah bersama artifact.
    'enabled' => env('STAFF_ANDROID_RELEASE_ENABLED', false),
    'directory' => env('STAFF_ANDROID_RELEASE_DIR', ''),
    'version' => env('STAFF_ANDROID_VERSION', ''),
    'version_code' => env('STAFF_ANDROID_VERSION_CODE', ''),
    'size' => env('STAFF_ANDROID_SIZE', ''),
    'sha256' => env('STAFF_ANDROID_SHA256', ''),
    'signer_sha256' => env('STAFF_ANDROID_SIGNER_SHA256', ''),
    'commit' => env('STAFF_ANDROID_COMMIT', ''),
];
