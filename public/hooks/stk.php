<?php
require __DIR__ . '/../../src/hook.php';

$cb = body_json()['Body']['stkCallback'] ?? [];
$req = query('SELECT * FROM stk_requests WHERE checkout_id = ?', [(string) ($cb['CheckoutRequestID'] ?? '')])->fetch();

if ($req) {
    if ((int) ($cb['ResultCode'] ?? -1) === 0) {
        $meta = array_column($cb['CallbackMetadata']['Item'] ?? [], 'Value', 'Name');
        $table = query('SELECT * FROM pool_tables WHERE id = ?', [$req['table_id']])->fetch();
        if (!empty($meta['MpesaReceiptNumber'])) {
            credit_payment((string) $meta['MpesaReceiptNumber'], $table, (int) $meta['Amount'], $req['phone']);
            query("UPDATE stk_requests SET status = 'paid' WHERE checkout_id = ?", [$req['checkout_id']]);
        }
    } else {
        query('UPDATE stk_requests SET status = ? WHERE checkout_id = ?',
            [substr((string) ($cb['ResultDesc'] ?? 'failed'), 0, 120), $req['checkout_id']]);
    }
}
json_out(['ResultCode' => 0, 'ResultDesc' => 'OK']);
