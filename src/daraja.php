<?php
declare(strict_types=1);

function daraja_base(): string
{
    return env('MPESA_ENV') === 'production' ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke';
}

function daraja_call(string $path, array $headers, ?array $body = null): array
{
    $ch = curl_init(daraja_base() . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $headers]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $res = curl_exec($ch);
    if ($res === false) {
        throw new RuntimeException('Could not reach M-Pesa: ' . curl_error($ch));
    }
    return json_decode($res, true) ?? [];
}

function daraja_token(): string
{
    $auth = base64_encode(env('MPESA_KEY') . ':' . env('MPESA_SECRET'));
    $r = daraja_call('/oauth/v1/generate?grant_type=client_credentials', ["Authorization: Basic $auth"]);
    return $r['access_token'] ?? throw new RuntimeException('M-Pesa rejected the API keys');
}

function daraja_post(string $path, array $body): array
{
    return daraja_call($path, ['Authorization: Bearer ' . daraja_token(), 'Content-Type: application/json'], $body);
}

function stk_push(string $phone, int $amount, string $tableCode): array
{
    $time = (new DateTime('now', new DateTimeZone('Africa/Nairobi')))->format('YmdHis');
    $short = env('MPESA_SHORTCODE');
    return daraja_post('/mpesa/stkpush/v1/processrequest', [
        'BusinessShortCode' => $short,
        'Password' => base64_encode($short . env('MPESA_PASSKEY') . $time),
        'Timestamp' => $time,
        'TransactionType' => env('MPESA_TYPE', 'CustomerPayBillOnline'),
        'Amount' => $amount,
        'PartyA' => $phone,
        'PartyB' => env('MPESA_TILL') ?: $short,
        'PhoneNumber' => $phone,
        'CallBackURL' => env('BASE_URL') . '/hooks/stk.php?k=' . env('HOOK_SECRET'),
        'AccountReference' => $tableCode,
        'TransactionDesc' => 'Pool game',
    ]);
}
