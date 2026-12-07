<?php
// Run once: php bin/register_urls.php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/daraja.php';

$base = env('BASE_URL');
$k = env('HOOK_SECRET');
$version = env('MPESA_ENV') === 'production' ? 'v2' : 'v1';
print_r(daraja_post("/mpesa/c2b/$version/registerurl", [
    'ShortCode' => env('MPESA_TILL') ?: env('MPESA_SHORTCODE'),
    'ResponseType' => 'Completed',
    'ConfirmationURL' => "$base/hooks/confirm.php?k=$k",
    'ValidationURL' => "$base/hooks/validate.php?k=$k",
]));
