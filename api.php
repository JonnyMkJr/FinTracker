<?php
require __DIR__ . '/config.php';
header('Content-Type: application/json');

function out($data, int $code = 200) { http_response_code($code); echo json_encode($data); exit; }
function fail(string $msg) { out(['error' => $msg], 400); }
function validMonth($m) { return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$m) === 1; }
function validDate($d) { $x = DateTime::createFromFormat('Y-m-d', (string)$d); return $x && $x->format('Y-m-d') === $d; }

$pdo    = db();
$action = $_GET['action'] ?? '';
$in     = json_decode(file_get_contents('php://input'), true) ?: [];
$month  = $_GET['month'] ?? date('Y-m');
if (!validMonth($month)) fail('Invalid month');

try {
switch ($action) {

case 'categories':
    out($pdo->query("SELECT * FROM categories ORDER BY type, name")->fetchAll());

case 'category_add':
    $name = trim($in['name'] ?? ''); $type = $in['type'] ?? '';
    $color = preg_match('/^#[0-9a-f]{6}$/i', $in['color'] ?? '') ? $in['color'] : '#6c7a89';
    if ($name === '' || !in_array($type, ['income','expense'])) fail('Name and type are required');
    try { $pdo->prepare("INSERT INTO categories(name,type,color) VALUES(?,?,?)")->execute([$name,$type,$color]); }
    catch (PDOException $e) { fail('That category already exists'); }
    out(['ok' => true]);

case 'category_delete':
    $id = (int)($in['id'] ?? 0);
    $n = $pdo->prepare("SELECT COUNT(*) c FROM transactions WHERE category_id=?"); $n->execute([$id]);
    if ($n->fetch()['c'] > 0) fail('This category has transactions. Move or delete them first.');
    $pdo->prepare("DELETE FROM budgets WHERE category_id=?")->execute([$id]);
    $pdo->prepare("DELETE FROM categories WHERE id=?")->execute([$id]);
    out(['ok' => true]);

case 'transactions':
    $w = []; $p = [];
    if (empty($_GET['all'])) { $w[] = "substr(t.date,1,7)=?"; $p[] = $month; }
    if (in_array($_GET['type'] ?? '', ['income','expense'])) { $w[] = "t.type=?"; $p[] = $_GET['type']; }
    if (!empty($_GET['category'])) { $w[] = "t.category_id=?"; $p[] = (int)$_GET['category']; }
    if (($q = trim($_GET['q'] ?? '')) !== '') { $w[] = "t.description LIKE ?"; $p[] = "%$q%"; }
    $sql = "SELECT t.*, c.name category, c.color FROM transactions t JOIN categories c ON c.id=t.category_id"
         . ($w ? " WHERE " . implode(' AND ', $w) : '') . " ORDER BY t.date DESC, t.id DESC LIMIT 500";
    $st = $pdo->prepare($sql); $st->execute($p);
    out($st->fetchAll());

case 'transaction_add':
    $type = $in['type'] ?? ''; $amt = (float)($in['amount'] ?? 0);
    $cat = (int)($in['category_id'] ?? 0); $date = $in['date'] ?? '';
    if (!in_array($type, ['income','expense'])) fail('Choose income or expense');
    if ($amt <= 0) fail('Amount must be greater than zero');
    if (!validDate($date)) fail('Enter a valid date');
    $c = $pdo->prepare("SELECT type FROM categories WHERE id=?"); $c->execute([$cat]); $row = $c->fetch();
    if (!$row || $row['type'] !== $type) fail('Pick a category that matches the type');
    $pdo->prepare("INSERT INTO transactions(type,amount,category_id,description,date) VALUES(?,?,?,?,?)")
        ->execute([$type, round($amt, 2), $cat, trim($in['description'] ?? ''), $date]);
    out(['ok' => true]);

case 'transaction_delete':
    $pdo->prepare("DELETE FROM transactions WHERE id=?")->execute([(int)($in['id'] ?? 0)]);
    out(['ok' => true]);

case 'budgets':
    $st = $pdo->prepare("
      SELECT c.id, c.name, c.color, COALESCE(b.amount,0) budget,
        COALESCE((SELECT SUM(amount) FROM transactions t
                  WHERE t.category_id=c.id AND t.type='expense' AND substr(t.date,1,7)=:m),0) spent
      FROM categories c LEFT JOIN budgets b ON b.category_id=c.id AND b.month=:m
      WHERE c.type='expense' ORDER BY c.name");
    $st->execute([':m' => $month]);
    out($st->fetchAll());

case 'budget_set':
    $cat = (int)($in['category_id'] ?? 0); $amt = (float)($in['amount'] ?? 0);
    if ($amt <= 0) $pdo->prepare("DELETE FROM budgets WHERE category_id=? AND month=?")->execute([$cat, $month]);
    else $pdo->prepare("INSERT INTO budgets(category_id,month,amount) VALUES(?,?,?)
                        ON CONFLICT(category_id,month) DO UPDATE SET amount=excluded.amount")
             ->execute([$cat, $month, round($amt, 2)]);
    out(['ok' => true]);

case 'budget_copy':   // copy previous month's budgets into this month (without overwriting)
    $prev = date('Y-m', strtotime("$month-01 -1 month"));
    $pdo->prepare("INSERT OR IGNORE INTO budgets(category_id,month,amount)
                   SELECT category_id, ?, amount FROM budgets WHERE month=?")->execute([$month, $prev]);
    out(['ok' => true]);

case 'goals':
    out($pdo->query("SELECT * FROM goals ORDER BY (saved>=target), COALESCE(deadline,'9999'), id")->fetchAll());

case 'goal_add':
    $name = trim($in['name'] ?? ''); $target = (float)($in['target'] ?? 0);
    $deadline = $in['deadline'] ?? '';
    if ($name === '' || $target <= 0) fail('Give the goal a name and a target amount');
    if ($deadline !== '' && !validDate($deadline)) fail('Enter a valid deadline');
    $pdo->prepare("INSERT INTO goals(name,target,saved,deadline) VALUES(?,?,?,?)")
        ->execute([$name, round($target, 2), max(0, (float)($in['saved'] ?? 0)), $deadline ?: null]);
    out(['ok' => true]);

case 'goal_contribute':
    $amt = (float)($in['amount'] ?? 0);
    if ($amt == 0) fail('Enter an amount');
    $pdo->prepare("UPDATE goals SET saved=MAX(0, saved+?) WHERE id=?")->execute([$amt, (int)($in['id'] ?? 0)]);
    out(['ok' => true]);

case 'goal_delete':
    $pdo->prepare("DELETE FROM goals WHERE id=?")->execute([(int)($in['id'] ?? 0)]);
    out(['ok' => true]);

case 'analytics':
    $st = $pdo->prepare("SELECT type, SUM(amount) total FROM transactions WHERE substr(date,1,7)=? GROUP BY type");
    $st->execute([$month]);
    $t = ['income' => 0, 'expense' => 0];
    foreach ($st->fetchAll() as $r) $t[$r['type']] = (float)$r['total'];

    $st = $pdo->prepare("SELECT c.name, c.color, SUM(t.amount) total FROM transactions t
        JOIN categories c ON c.id=t.category_id
        WHERE t.type='expense' AND substr(t.date,1,7)=? GROUP BY c.id ORDER BY total DESC");
    $st->execute([$month]);
    $byCat = $st->fetchAll();

    $start = date('Y-m', strtotime("$month-01 -5 months"));
    $st = $pdo->prepare("SELECT substr(date,1,7) m, type, SUM(amount) total FROM transactions
        WHERE substr(date,1,7) BETWEEN ? AND ? GROUP BY m, type");
    $st->execute([$start, $month]);
    $trend = [];
    for ($i = 5; $i >= 0; $i--) $trend[date('Y-m', strtotime("$month-01 -$i months"))] = ['income' => 0, 'expense' => 0];
    foreach ($st->fetchAll() as $r) $trend[$r['m']][$r['type']] = (float)$r['total'];

    $days = (int)date('t', strtotime("$month-01"));
    $elapsed = $month === date('Y-m') ? (int)date('j') : ($month < date('Y-m') ? $days : 1);
    $st = $pdo->prepare("SELECT substr(date,9,2) d, SUM(amount) total FROM transactions
        WHERE type='expense' AND substr(date,1,7)=? GROUP BY d");
    $st->execute([$month]);
    $daily = array_fill(1, $days, 0);
    foreach ($st->fetchAll() as $r) $daily[(int)$r['d']] = (float)$r['total'];

    out([
        'income' => $t['income'], 'expense' => $t['expense'], 'balance' => $t['income'] - $t['expense'],
        'savings_rate' => $t['income'] > 0 ? round(($t['income'] - $t['expense']) / $t['income'] * 100, 1) : null,
        'avg_daily' => round($t['expense'] / max(1, $elapsed), 2),
        'by_category' => $byCat,
        'trend' => array_map(fn($m, $v) => ['month' => $m] + $v, array_keys($trend), $trend),
        'daily' => array_values($daily),
    ]);

default: fail('Unknown action');
}
} catch (Throwable $e) { out(['error' => 'Server error: ' . $e->getMessage()], 500); }
