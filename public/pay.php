<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/daraja.php';

$table = find_table((string) ($_GET['t'] ?? ''));
if (!$table) {
    http_response_code(404);
    exit('Unknown table. Scan the QR code on the table again.');
}
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = preg_replace('/\D/', '', (string) ($_POST['phone'] ?? ''));
    $phone = preg_replace('/^0/', '254', $phone);
    $games = max(1, min(10, (int) ($_POST['games'] ?? 1)));
    $amount = $games * (int) $table['price'];
    $recent = query(
        "SELECT count(*) FILTER (WHERE phone = ?) AS by_phone, count(*) AS by_table
         FROM stk_requests WHERE table_id = ? AND created_at > now() - interval '45 seconds'",
        [$phone, $table['id']]
    )->fetch();

    if (!preg_match('/^254[17]\d{8}$/', $phone)) {
        $msg = 'Enter a Safaricom number like 0712345678.';
    } elseif ($table['locked']) {
        $msg = 'This table is closed at the moment.';
    } elseif ($recent['by_phone'] > 0 || $recent['by_table'] >= 4) {
        $msg = 'A request was just sent. Wait a moment and try again.';
    } else {
        try {
            $r = stk_push($phone, $amount, $table['code']);
            if (($r['ResponseCode'] ?? '') === '0') {
                query('INSERT INTO stk_requests (checkout_id, table_id, phone, amount) VALUES (?,?,?,?)',
                    [$r['CheckoutRequestID'], $table['id'], $phone, $amount]);
                $msg = "Check your phone and enter your M-Pesa PIN to pay KSh $amount. Then press the button on the table.";
            } else {
                $msg = 'M-Pesa: ' . ($r['errorMessage'] ?? 'request failed');
            }
        } catch (RuntimeException $ex) {
            error_log($ex->getMessage());
            $msg = 'M-Pesa is not reachable. Try again shortly.';
        }
    }
}
?>
<!doctype html>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Pay for a game</title><link rel="stylesheet" href="style.css">
<h1><?= e($table['name']) ?> (<?= e($table['code']) ?>)</h1>
<div class="card">
  <div class="big">KSh <?= e($table['price']) ?> per game</div>
  <?php if ($msg): ?><p class="warn"><?= e($msg) ?></p><?php endif ?>
  <form method="post">
    <input name="phone" inputmode="numeric" placeholder="07XXXXXXXX" required>
    <select name="games"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"><?= $i ?> game<?= $i > 1 ? 's' : '' ?></option><?php endfor ?></select>
    <button>Pay with M-Pesa</button>
  </form>
</div>
