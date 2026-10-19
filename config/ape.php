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

    /*
    |--------------------------------------------------------------------------
    | Legacy plaintext documents
    |--------------------------------------------------------------------------
    |
    | Document files are encrypted with APP_KEY on upload (see
    | App\Services\Ape\ApeDocumentStorage). Files uploaded before that change
    | are still plaintext until `php artisan ape:encrypt-documents --apply` has
    | been run, so downloads keep serving them while this is true. Once the
    | command reports no plaintext files remaining, set
    | APE_ALLOW_PLAINTEXT_DOCUMENTS=false so a plaintext file can never be
    | served again.
    |
    */

    // Parsed strictly: unset means true; "false", "0", "off", "no" and whitespace-padded
    // variants mean false; anything unrecognised fails closed (false) rather than
    // silently keeping plaintext downloads enabled.
    'allow_plaintext_documents' => filter_var(env('APE_ALLOW_PLAINTEXT_DOCUMENTS', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false,

];
