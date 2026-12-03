<?php require __DIR__ . '/config.php'; db(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ledger – personal finance</title>
<link rel="stylesheet" href="assets/style.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
</head>
<body>
<header class="top">
  <h1>Ledger</h1>
  <nav id="tabs">
    <button data-tab="dashboard" class="on">Overview</button>
    <button data-tab="transactions">Transactions</button>
    <button data-tab="budgets">Budgets</button>
    <button data-tab="goals">Savings goals</button>
    <button data-tab="categories">Categories</button>
  </nav>
  <label class="month">Month <input type="month" id="month"></label>
</header>
<div id="toast" role="status"></div>
<main>

<section id="dashboard" class="tab on">
  <div class="stats" id="stats"></div>
  <div class="grid2">
    <div class="panel"><h2>Where the money went</h2><div class="chartbox"><canvas id="chCat"></canvas></div><p class="empty" id="catEmpty" hidden>No expenses this month yet.</p></div>
    <div class="panel"><h2>Last 6 months</h2><div class="chartbox"><canvas id="chTrend"></canvas></div></div>
  </div>
  <div class="grid2">
    <div class="panel"><h2>Daily spending</h2><div class="chartbox"><canvas id="chDaily"></canvas></div></div>
    <div class="panel"><h2>Budget use</h2><div class="chartbox"><canvas id="chBudget"></canvas></div><p class="empty" id="budEmpty" hidden>Set budgets to compare them here.</p></div>
  </div>
  <div class="panel"><h2>Top spending categories</h2><div id="topCats"></div></div>
</section>

<section id="transactions" class="tab">
  <div class="panel">
    <h2>Add transaction</h2>
    <form id="txForm" class="row">
      <select name="type" id="txType"><option value="expense">Expense</option><option value="income">Income</option></select>
      <input name="amount" type="number" step="0.01" min="0.01" placeholder="Amount" required>
      <select name="category_id" id="txCat" required></select>
      <input name="date" type="date" required>
      <input name="description" placeholder="Note (optional)" maxlength="120">
      <button class="btn">Add</button>
    </form>
  </div>
  <div class="panel">
    <div class="row between">
      <h2>History</h2>
      <div class="row">
        <a class="btn ghost" id="exTx" href="#">Export transactions CSV</a>
        <a class="btn ghost" id="exSum" href="#">Export monthly summary CSV</a>
      </div>
    </div>
    <div class="row filters">
      <input id="fq" placeholder="Search notes">
      <select id="ft"><option value="">All types</option><option value="income">Income</option><option value="expense">Expenses</option></select>
      <select id="fc"></select>
      <label class="chk"><input type="checkbox" id="fall"> All months</label>
    </div>
    <div class="tablewrap"><table><thead><tr><th>Date</th><th>Category</th><th>Note</th><th class="num">Amount</th><th></th></tr></thead><tbody id="txBody"></tbody></table></div>
    <p class="empty" id="txEmpty" hidden>No transactions match. Add one above.</p>
  </div>
</section>

<section id="budgets" class="tab">
  <div class="panel">
    <div class="row between">
      <h2>Budgets for <span id="budMonth"></span></h2>
      <div class="row">
        <button class="btn ghost" id="copyBud">Copy last month's budgets</button>
        <a class="btn ghost" id="exBud" href="#">Export budget report CSV</a>
      </div>
    </div>
    <div id="budList"></div>
  </div>
</section>

<section id="goals" class="tab">
  <div class="panel">
    <h2>New savings goal</h2>
    <form id="goalForm" class="row">
      <input name="name" placeholder="Goal (e.g. Emergency fund)" required maxlength="60">
      <input name="target" type="number" step="0.01" min="0.01" placeholder="Target amount" required>
      <input name="saved" type="number" step="0.01" min="0" placeholder="Already saved">
      <label class="chk">Deadline <input name="deadline" type="date"></label>
      <button class="btn">Create goal</button>
    </form>
  </div>
  <div id="goalList" class="goalgrid"></div>
</section>

<section id="categories" class="tab">
  <div class="panel">
    <h2>Add category</h2>
    <form id="catForm" class="row">
      <input name="name" placeholder="Category name" required maxlength="40">
      <select name="type"><option value="expense">Expense</option><option value="income">Income</option></select>
      <input name="color" type="color" value="#3b5bdb" aria-label="Colour">
      <button class="btn">Add category</button>
    </form>
  </div>
  <div class="grid2">
    <div class="panel"><h2>Expense categories</h2><ul class="catlist" id="catExp"></ul></div>
    <div class="panel"><h2>Income categories</h2><ul class="catlist" id="catInc"></ul></div>
  </div>
</section>

</main>
<script>const CUR = <?= json_encode(CURRENCY) ?>;</script>
<script src="assets/app.js"></script>
</body>
</html>
