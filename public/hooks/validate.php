<?php
require __DIR__ . '/../../src/hook.php';

$in = body_json();
$table = find_table((string) ($in['BillRefNumber'] ?? ''), (string) ($in['BusinessShortCode'] ?? ''));

if (!$table) {
    json_out(['ResultCode' => 'C2B00012', 'ResultDesc' => 'Rejected']);
}
if ((int) ($in['TransAmount'] ?? 0) < (int) $table['price'] || $table['locked']) {
    json_out(['ResultCode' => 'C2B00013', 'ResultDesc' => 'Rejected']);
}
json_out(['ResultCode' => '0', 'ResultDesc' => 'Accepted']);
