# Ledger – personal finance tracker

Plain PHP + SQLite + vanilla JavaScript. No framework, no build step.

## Run it
Requires PHP 7.4+ with the `pdo_sqlite` extension (enabled by default on most installs).

    cd finance-tracker
    php -S localhost:8000

Open http://localhost:8000. The database (`data/finance.db`) is created on first load,
with starter categories. To use XAMPP/Apache, copy the folder into `htdocs`.

## Files
- config.php  database setup, currency symbol (CURRENCY)
- api.php     JSON endpoints (transactions, categories, budgets, goals, analytics)
- export.php  CSV reports: transactions, budgets, monthly summary
- index.php, assets/style.css, assets/app.js  the interface (charts use Chart.js from a CDN)

## Note
There is no login. If you host it publicly, put it behind HTTP auth or add a login first.
