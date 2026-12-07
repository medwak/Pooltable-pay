<?php
require __DIR__ . '/../../src/bootstrap.php';

$code = (string) ($_SERVER['HTTP_X_TABLE'] ?? '');
$key = (string) ($_SERVER['HTTP_X_KEY'] ?? '');
$table = query('SELECT * FROM pool_tables WHERE code = ?', [$code])->fetch();

if (!$table || !hash_equals($table['device_key'], $key)) {
    json_out(['error' => 'unauthorised'], 401);
}

$in = body_json();
$tamper = !empty($in['tamper']);
if ($tamper && !$table['tamper']) {
    log_event($table['id'], 'tamper', 'Cabinet opened');
}
query('UPDATE pool_tables SET last_seen = now(), tamper = ? WHERE id = ?', [$tamper ? 't' : 'f', $table['id']]);

$released = false;
$requestId = substr((string) ($in['request_id'] ?? ''), 0, 40);

if ($requestId !== '') {
    db()->beginTransaction();
    $row = query('SELECT credits, locked FROM pool_tables WHERE id = ? FOR UPDATE', [$table['id']])->fetch();
    $done = query('SELECT 1 FROM releases WHERE table_id = ? AND request_id = ?', [$table['id'], $requestId])->fetchColumn();
    if ($done) {
        $released = true; // retry of a request already charged
    } elseif (!$row['locked'] && $row['credits'] > 0) {
        query('INSERT INTO releases (request_id, table_id) VALUES (?,?)', [$requestId, $table['id']]);
        query('UPDATE pool_tables SET credits = credits - 1 WHERE id = ?', [$table['id']]);
        $released = true;
    }
    db()->commit();
}

$now = query('SELECT credits, price, locked FROM pool_tables WHERE id = ?', [$table['id']])->fetch();
json_out([
    'credits' => (int) $now['credits'],
    'price' => (int) $now['price'],
    'locked' => (bool) $now['locked'],
    'released' => $released,
]);
