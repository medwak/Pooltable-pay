<?php
require __DIR__ . '/../src/bootstrap.php';
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'cookie_secure' => !empty($_SERVER['HTTPS'])]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
$error = '';
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        exit('Session expired. Reload the page.');
    }
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'login') {
        if (password_verify((string) $_POST['password'], env('ADMIN_HASH'))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
        } else {
            sleep(2);
            $_SESSION['flash'] = 'Wrong password';
        }
    } elseif (!empty($_SESSION['admin'])) {
        switch ($action) {
            case 'add':
                $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $_POST['code']));
                $price = (int) $_POST['price'];
                if ($code === '' || strlen($code) > 12 || $price < 1 || find_table($code)) {
                    $_SESSION['flash'] = 'Use a new code (up to 12 letters or digits) and a price above 0.';
                    break;
                }
                $key = bin2hex(random_bytes(24));
                query('INSERT INTO pool_tables (code, name, price, shortcode, device_key) VALUES (?,?,?,?,?)',
                    [$code, substr((string) $_POST['name'], 0, 60), $price, substr((string) $_POST['shortcode'], 0, 12) ?: null, $key]);
                $_SESSION['flash'] = "Table $code added. Device key (shown once): $key";
                break;
            case 'price':
                if ((int) $_POST['price'] > 0) {
                    query('UPDATE pool_tables SET price = ? WHERE id = ?', [(int) $_POST['price'], $id]);
                }
                break;
            case 'free':
                query('UPDATE pool_tables SET credits = credits + 1 WHERE id = ?', [$id]);
                log_event($id, 'free_game', 'Added from dashboard');
                break;
            case 'lock':
                query('UPDATE pool_tables SET locked = NOT locked WHERE id = ?', [$id]);
                break;
            case 'assign':
                $table = find_table((string) $_POST['code']);
                $p = query('SELECT * FROM payments WHERE id = ? AND table_id IS NULL', [$id])->fetch();
                if ($table && $p) {
                    credit_payment($p['trans_id'], $table, (int) $p['amount'], (string) $p['payer']);
                }
                break;
            case 'logout':
                $_SESSION = [];
                break;
        }
    }
    header('Location: index.php');
    exit;
}

function hidden(string $action, int $id = 0): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">'
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">';
}
?>
<!doctype html>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>PoolPay</title><link rel="stylesheet" href="style.css">
<h1>PoolPay</h1>
<?php if ($flash): ?><div class="card warn"><code><?= e($flash) ?></code></div><?php endif ?>
<?php if (empty($_SESSION['admin'])): ?>
<form method="post"><?= hidden('login') ?><input type="password" name="password" placeholder="Owner password" required><button>Sign in</button></form>
<?php exit; endif;

$today = "date_trunc('day', now() AT TIME ZONE 'Africa/Nairobi') AT TIME ZONE 'Africa/Nairobi'";
$tables = query("SELECT t.*, COALESCE(t.last_seen > now() - interval '60 seconds', false) AS online,
    (SELECT COALESCE(sum(amount),0) FROM payments p WHERE p.table_id = t.id AND p.created_at >= $today) AS today,
    (SELECT COALESCE(sum(amount),0) FROM payments p WHERE p.table_id = t.id AND p.created_at > now() - interval '7 days') AS week
    FROM pool_tables t ORDER BY code")->fetchAll();
?>
<?php foreach ($tables as $t): ?>
<div class="card">
  <b><?= e($t['code']) ?> · <?= e($t['name']) ?></b>
  <span class="<?= $t['online'] ? 'muted' : 'warn' ?>"><?= $t['online'] ? 'online' : 'OFFLINE' ?></span>
  <?php if ($t['tamper']): ?><b class="warn">TAMPER: cabinet open</b><?php endif ?>
  <?php if ($t['locked']): ?><b class="warn">LOCKED</b><?php endif ?>
  <div class="big">KSh <?= e($t['today']) ?> <span class="muted">today · KSh <?= e($t['week']) ?> in 7 days</span></div>
  <div class="muted"><?= e($t['credits']) ?> game(s) waiting · player page: <a href="pay.php?t=<?= e($t['code']) ?>" style="color:inherit">pay.php?t=<?= e($t['code']) ?></a></div>
  <form method="post"><?= hidden('price', $t['id']) ?><input type="number" name="price" value="<?= e($t['price']) ?>" min="1" style="width:90px"><button>Set price</button></form>
  <form method="post"><?= hidden('free', $t['id']) ?><button>Add free game</button></form>
  <form method="post"><?= hidden('lock', $t['id']) ?><button><?= $t['locked'] ? 'Unlock' : 'Lock' ?></button></form>
</div>
<?php endforeach ?>

<h2>Add a table</h2>
<form method="post"><?= hidden('add') ?>
  <input name="code" placeholder="Code e.g. T1" required><input name="name" placeholder="Name" required>
  <input type="number" name="price" placeholder="Price KSh" min="1" required><input name="shortcode" placeholder="Till (optional)">
  <button>Add table</button>
</form>

<h2>Recent payments</h2>
<div class="scroll"><table><tr><th>Time</th><th>Receipt</th><th>KSh</th><th>Table</th><th>Games</th></tr>
<?php foreach (query("SELECT p.*, t.code, to_char(p.created_at AT TIME ZONE 'Africa/Nairobi', 'DD Mon HH24:MI') AS at
    FROM payments p LEFT JOIN pool_tables t ON t.id = p.table_id ORDER BY p.id DESC LIMIT 30") as $p): ?>
<tr><td><?= e($p['at']) ?></td><td><?= e($p['trans_id']) ?></td><td><?= e($p['amount']) ?></td>
<td><?php if ($p['code']): ?><?= e($p['code']) ?><?php else: ?>
  <form method="post"><?= hidden('assign', $p['id']) ?><input name="code" placeholder="code" style="width:70px"><button>Assign</button></form><?php endif ?></td>
<td><?= e($p['games']) ?></td></tr>
<?php endforeach ?></table></div>

<h2>Alerts and free games</h2>
<div class="scroll"><table>
<?php foreach (query("SELECT e.*, t.code, to_char(e.created_at AT TIME ZONE 'Africa/Nairobi', 'DD Mon HH24:MI') AS at
    FROM events e LEFT JOIN pool_tables t ON t.id = e.table_id ORDER BY e.id DESC LIMIT 15") as $ev): ?>
<tr><td><?= e($ev['at']) ?></td><td><?= e($ev['code']) ?></td><td><?= e($ev['detail']) ?></td></tr>
<?php endforeach ?></table></div>
<form method="post"><?= hidden('logout') ?><button>Sign out</button></form>
