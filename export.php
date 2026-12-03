<?php
// CSV exports: ?report=transactions|budgets|summary  &month=YYYY-MM  (&all=1 for every month)
require __DIR__ . '/config.php';
$pdo = db();
$report = $_GET['report'] ?? 'transactions';
$month = preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');
$all = !empty($_GET['all']);

header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"$report-" . ($all ? 'all' : $month) . ".csv\"");
$f = fopen('php://output', 'w');
fwrite($f, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads it correctly

if ($report === 'budgets') {
    fputcsv($f, ['Category', 'Budget', 'Spent', 'Remaining', 'Used %']);
    $st = $pdo->prepare("SELECT c.name, COALESCE(b.amount,0) budget,
        COALESCE((SELECT SUM(amount) FROM transactions t WHERE t.category_id=c.id AND t.type='expense'
                  AND substr(t.date,1,7)=:m),0) spent
        FROM categories c LEFT JOIN budgets b ON b.category_id=c.id AND b.month=:m
        WHERE c.type='expense' ORDER BY c.name");
    $st->execute([':m' => $month]);
    foreach ($st->fetchAll() as $r) {
        fputcsv($f, [cell_safe($r['name']), $r['budget'], $r['spent'], $r['budget'] - $r['spent'],
                     $r['budget'] > 0 ? round($r['spent'] / $r['budget'] * 100, 1) : '']);
    }
} elseif ($report === 'summary') {
    fputcsv($f, ['Month', 'Income', 'Expenses', 'Net', 'Savings rate %']);
    $rows = $pdo->query("SELECT substr(date,1,7) m,
        SUM(CASE WHEN type='income' THEN amount END) i, SUM(CASE WHEN type='expense' THEN amount END) e
        FROM transactions GROUP BY m ORDER BY m")->fetchAll();
    foreach ($rows as $r) {
        $i = (float)$r['i']; $e = (float)$r['e'];
        fputcsv($f, [$r['m'], $i, $e, $i - $e, $i > 0 ? round(($i - $e) / $i * 100, 1) : '']);
    }
} else {
    fputcsv($f, ['Date', 'Type', 'Category', 'Description', 'Amount']);
    $sql = "SELECT t.date, t.type, c.name, t.description, t.amount FROM transactions t
            JOIN categories c ON c.id=t.category_id" . ($all ? '' : " WHERE substr(t.date,1,7)=?") . " ORDER BY t.date, t.id";
    $st = $pdo->prepare($sql); $st->execute($all ? [] : [$month]);
    foreach ($st->fetchAll() as $r) fputcsv($f, [$r['date'], $r['type'], cell_safe($r['name']), cell_safe($r['description']), $r['amount']]);
}
fclose($f);
