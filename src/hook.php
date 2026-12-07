<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

// Safaricom callbacks are unsigned, so the secret in the URL is what keeps out fake payments
if (env('HOOK_SECRET') === '' || !hash_equals(env('HOOK_SECRET'), (string) ($_GET['k'] ?? ''))) {
    json_out(['error' => 'forbidden'], 403);
}
