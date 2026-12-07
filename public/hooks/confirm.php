<?php
require __DIR__ . '/../../src/hook.php';

$in = body_json();
$id = (string) ($in['TransID'] ?? '');
$amount = (int) floor((float) ($in['TransAmount'] ?? 0));

if ($id !== '' && $amount > 0) {
    $table = find_table((string) ($in['BillRefNumber'] ?? ''), (string) ($in['BusinessShortCode'] ?? ''));
    credit_payment($id, $table, $amount, (string) ($in['FirstName'] ?? ''));
}
json_out(['ResultCode' => 0, 'ResultDesc' => 'OK']);
