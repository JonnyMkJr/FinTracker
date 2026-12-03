<?php
// Shared setup: SQLite database (auto-created) + helpers.
const CURRENCY = 'ZMW';   // change to 'K', '€', '£' ...

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
        file_put_contents("$dir/.htaccess", "Require all denied\nDeny from all\n");
    }
    $pdo = new PDO('sqlite:' . $dir . '/finance.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        type TEXT NOT NULL CHECK(type IN ('income','expense')),
        color TEXT NOT NULL DEFAULT '#6c7a89',
        UNIQUE(name, type)
    );
    CREATE TABLE IF NOT EXISTS transactions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        type TEXT NOT NULL CHECK(type IN ('income','expense')),
        amount REAL NOT NULL CHECK(amount > 0),
        category_id INTEGER NOT NULL REFERENCES categories(id),
        description TEXT DEFAULT '',
        date TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS idx_tx_date ON transactions(date);
    CREATE TABLE IF NOT EXISTS budgets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        category_id INTEGER NOT NULL REFERENCES categories(id),
        month TEXT NOT NULL,
        amount REAL NOT NULL,
        UNIQUE(category_id, month)
    );
    CREATE TABLE IF NOT EXISTS goals (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        target REAL NOT NULL,
        saved REAL NOT NULL DEFAULT 0,
        deadline TEXT
    );");
    if (!$pdo->query("SELECT COUNT(*) c FROM categories")->fetch()['c']) {
        $seed = [
            ['Salary','income','#1f8a70'], ['Freelance','income','#3aa675'], ['Other income','income','#7bc29a'],
            ['Housing','expense','#3b5bdb'], ['Food & groceries','expense','#e8590c'], ['Transport','expense','#f59f00'],
            ['Utilities','expense','#0c8599'], ['Health','expense','#d6336c'], ['Entertainment','expense','#7048e8'],
            ['Shopping','expense','#c2255c'], ['Education','expense','#5c940d'],
        ];
        $st = $pdo->prepare("INSERT INTO categories(name,type,color) VALUES(?,?,?)");
        foreach ($seed as $s) $st->execute($s);
    }
    return $pdo;
}

function cell_safe($v) {  // neutralise CSV formula injection
    $v = (string)$v;
    return ($v !== '' && strpos('=+-@', $v[0]) !== false) ? "'" . $v : $v;
}
