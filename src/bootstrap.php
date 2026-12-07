<?php
declare(strict_types=1);

$envFile = getenv('POOLPAY_ENV') ?: __DIR__ . '/../.env';
if (is_file($envFile)) {
    foreach (parse_ini_file($envFile, false, INI_SCANNER_RAW) as $k => $v) {
        $_ENV[$k] = trim($v, "\"'");
    }
}

function env(string $key, string $default = ''): string
{
    return $_ENV[$key] ?? (getenv($key) ?: $default);
}

function db(): PDO
{
    static $pdo;
    return $pdo ??= new PDO(env('DB_DSN'), env('DB_USER'), env('DB_PASS'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

function query(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    $json = json_encode($data);
    header('Content-Length: ' . strlen($json));
    echo $json;
    exit;
}

function body_json(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES);
}

function log_event(?int $tableId, string $kind, string $detail = ''): void
{
    query('INSERT INTO events (table_id, kind, detail) VALUES (?,?,?)', [$tableId, $kind, substr($detail, 0, 200)]);
}

/**
 * Records a payment exactly once and adds the games it buys.
 * The same receipt can arrive from both C2B and STK, in either order.
 */
function credit_payment(string $transId, ?array $table, int $amount, string $payer): void
{
    db()->beginTransaction();
    $games = $table ? intdiv($amount, (int) $table['price']) : 0;

    $new = query(
        'INSERT INTO payments (trans_id, table_id, amount, games, payer) VALUES (?,?,?,?,?)
         ON CONFLICT (trans_id) DO NOTHING RETURNING id',
        [$transId, $table['id'] ?? null, $amount, $games, substr($payer, 0, 80)]
    )->fetchColumn();

    if (!$new && $table) {
        // Seen before but not matched to a table: claim it now
        $new = query(
            'UPDATE payments SET table_id = ?, games = ? WHERE trans_id = ? AND table_id IS NULL RETURNING id',
            [$table['id'], $games, $transId]
        )->fetchColumn();
    }

    if ($new && $games > 0) {
        query('UPDATE pool_tables SET credits = credits + ? WHERE id = ?', [$games, $table['id']]);
    }
    db()->commit();
}

function find_table(string $account, string $shortcode = ''): ?array
{
    $code = strtoupper(preg_replace('/\s+/', '', $account));
    $row = query('SELECT * FROM pool_tables WHERE code = ?', [$code])->fetch();
    if ($row) {
        return $row;
    }
    // Till payments carry no account number: usable when one table owns the Till
    if ($code === '' && $shortcode !== '') {
        $rows = query('SELECT * FROM pool_tables WHERE shortcode = ?', [$shortcode])->fetchAll();
        if (count($rows) === 1) {
            return $rows[0];
        }
    }
    return null;
}
