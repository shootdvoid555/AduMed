<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Document storage disk
    |--------------------------------------------------------------------------
    |
    | APE compliance documents (lab results, clearances) need to survive
    | across app restarts and be reachable from every instance serving
    | downloads. On Render the local disk is ephemeral and not shared across
    | instances, so production should point this at 's3' (configured for
    | Supabase Storage) once a bucket and access keys exist. Defaults to
    | 'local' so local development keeps working without any S3 setup.
    |
    */

    'documents_disk' => env('APE_DOCUMENTS_DISK', 'local'),

];
