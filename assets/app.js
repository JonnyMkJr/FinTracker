'use strict';
const $ = (s, r = document) => r.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money = n => CUR + Number(n || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
const css = v => getComputedStyle(document.documentElement).getPropertyValue(v).trim();

const S = { month: new Date().toISOString().slice(0, 7), cats: [], charts: {}, tab: 'dashboard' };

async function api(action, body, params = {}) {
  const q = new URLSearchParams({action, month: S.month, ...params});
  const opt = body ? {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)} : {};
  const res = await fetch('api.php?' + q, opt);
  const data = await res.json();
  if (!res.ok) throw new Error(data.error || 'Something went wrong');
  return data;
}
function toast(msg, err) {
  const t = $('#toast'); t.textContent = msg; t.className = 'show' + (err ? ' err' : '');
  clearTimeout(toast.t); toast.t = setTimeout(() => t.className = '', 2600);
}
async function run(fn) { try { await fn(); } catch (e) { toast(e.message, true); } }

/* ---------- navigation ---------- */
$('#tabs').addEventListener('click', e => {
  const b = e.target.closest('button'); if (!b) return;
  S.tab = b.dataset.tab;
  document.querySelectorAll('#tabs button').forEach(x => x.classList.toggle('on', x === b));
  document.querySelectorAll('.tab').forEach(x => x.classList.toggle('on', x.id === S.tab));
  refresh();
});
$('#month').value = S.month;
$('#month').addEventListener('change', e => { if (e.target.value) { S.month = e.target.value; refresh(); } });

async function loadCats() {
  S.cats = await api('categories');
  fillTxCats(); fillFilterCats();
}
function fillTxCats() {
  const t = $('#txType').value;
  $('#txCat').innerHTML = S.cats.filter(c => c.type === t).map(c => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
}
function fillFilterCats() {
  const cur = $('#fc').value;
  $('#fc').innerHTML = '<option value="">All categories</option>' +
    S.cats.map(c => `<option value="${c.id}">${esc(c.name)} (${c.type})</option>`).join('');
  $('#fc').value = cur;
}
function refresh() {
  run(async () => {
    await ({dashboard, transactions: loadTx, budgets: loadBudgets, goals: loadGoals, categories: renderCats})[S.tab]();
    updateLinks();
  });
}
function updateLinks() {
  const all = $('#fall').checked ? '&all=1' : '';
  $('#exTx').href = `export.php?report=transactions&month=${S.month}${all}`;
  $('#exSum').href = 'export.php?report=summary';
  $('#exBud').href = `export.php?report=budgets&month=${S.month}`;
}

/* ---------- dashboard & charts ---------- */
function chart(id, cfg) {
  if (S.charts[id]) S.charts[id].destroy();
  Chart.defaults.color = css('--muted'); Chart.defaults.borderColor = css('--line');
  S.charts[id] = new Chart($('#' + id), cfg);
}
async function dashboard() {
  const [a, bud] = await Promise.all([api('analytics'), api('budgets')]);
  $('#stats').innerHTML = `
    <div class="stat in"><small>Income</small><b>${money(a.income)}</b></div>
    <div class="stat out"><small>Expenses</small><b>${money(a.expense)}</b></div>
    <div class="stat bal"><small>Balance</small><b>${money(a.balance)}</b></div>
    <div class="stat"><small>Savings rate · avg daily spend</small><b>${a.savings_rate === null ? '–' : a.savings_rate + '%'} <span style="font-size:14px;color:var(--muted)">${money(a.avg_daily)}/day</span></b></div>`;

  const hasCat = a.by_category.length > 0;
  $('#catEmpty').hidden = hasCat; $('#chCat').parentElement.style.display = hasCat ? '' : 'none';
  if (hasCat) chart('chCat', {type: 'doughnut',
    data: {labels: a.by_category.map(c => c.name), datasets: [{data: a.by_category.map(c => c.total), backgroundColor: a.by_category.map(c => c.color), borderWidth: 0}]},
    options: {maintainAspectRatio: false, plugins: {legend: {position: 'right'}, tooltip: {callbacks: {label: c => ` ${c.label}: ${money(c.raw)}`}}}}});

  chart('chTrend', {type: 'bar',
    data: {labels: a.trend.map(t => t.month), datasets: [
      {label: 'Income', data: a.trend.map(t => t.income), backgroundColor: css('--income')},
      {label: 'Expenses', data: a.trend.map(t => t.expense), backgroundColor: css('--expense')}]},
    options: {maintainAspectRatio: false, scales: {y: {beginAtZero: true}}}});

  chart('chDaily', {type: 'line',
    data: {labels: a.daily.map((_, i) => i + 1), datasets: [{label: 'Spent', data: a.daily, borderColor: css('--accent'), backgroundColor: css('--accent') + '33', fill: true, tension: .3, pointRadius: 2}]},
    options: {maintainAspectRatio: false, plugins: {legend: {display: false}}, scales: {y: {beginAtZero: true}}}});

  const withBud = bud.filter(b => b.budget > 0);
  $('#budEmpty').hidden = withBud.length > 0; $('#chBudget').parentElement.style.display = withBud.length ? '' : 'none';
  if (withBud.length) chart('chBudget', {type: 'bar',
    data: {labels: withBud.map(b => b.name), datasets: [
      {label: 'Budget', data: withBud.map(b => b.budget), backgroundColor: css('--line')},
      {label: 'Spent', data: withBud.map(b => b.spent), backgroundColor: withBud.map(b => b.spent > b.budget ? css('--expense') : css('--income'))}]},
    options: {maintainAspectRatio: false, indexAxis: 'y'}});

  const max = a.by_category[0]?.total || 1;
  $('#topCats').innerHTML = hasCat ? a.by_category.slice(0, 6).map(c => `
    <div class="topc"><span style="min-width:150px"><i class="dot" style="background:${esc(c.color)}"></i>${esc(c.name)}</span>
    <div class="bar"><i style="width:${c.total / max * 100}%;background:${esc(c.color)}"></i></div>
    <em>${a.expense ? Math.round(c.total / a.expense * 100) : 0}%</em><b>${money(c.total)}</b></div>`).join('')
    : '<p class="empty">Nothing to rank yet.</p>';
}

/* ---------- transactions ---------- */
$('#txType').addEventListener('change', fillTxCats);
$('#txForm').addEventListener('submit', e => { e.preventDefault(); run(async () => {
  const f = e.target, d = Object.fromEntries(new FormData(f));
  await api('transaction_add', d);
  const keep = {type: d.type, date: d.date}; f.reset(); f.elements.type.value = keep.type; f.elements.date.value = keep.date; fillTxCats();
  toast('Transaction added'); loadTx();
});});
['fq', 'ft', 'fc', 'fall'].forEach(id => $('#' + id).addEventListener('input', () => { updateLinks(); loadTx(); }));
async function loadTx() {
  const p = {q: $('#fq').value, type: $('#ft').value, category: $('#fc').value};
  if ($('#fall').checked) p.all = 1;
  const rows = await api('transactions', null, p);
  $('#txEmpty').hidden = rows.length > 0;
  $('#txBody').innerHTML = rows.map(t => `<tr>
    <td>${esc(t.date)}</td><td><i class="dot" style="background:${esc(t.color)}"></i>${esc(t.category)}</td>
    <td>${esc(t.description)}</td>
    <td class="num ${t.type === 'income' ? 'in-amt' : 'out-amt'}">${t.type === 'income' ? '+' : '−'}${money(t.amount)}</td>
    <td><button class="btn danger sm" data-del="${t.id}">Delete</button></td></tr>`).join('');
}
$('#txBody').addEventListener('click', e => { const id = e.target.dataset.del;
  if (id && confirm('Delete this transaction?')) run(async () => { await api('transaction_delete', {id}); toast('Transaction deleted'); loadTx(); });
});

/* ---------- budgets ---------- */
async function loadBudgets() {
  $('#budMonth').textContent = S.month;
  const rows = await api('budgets');
  $('#budList').innerHTML = rows.map(b => {
    const pct = b.budget > 0 ? b.spent / b.budget * 100 : 0;
    const cls = pct > 100 ? 'over' : pct >= 80 ? 'warn' : '';
    const left = b.budget - b.spent;
    return `<div class="bud">
      <div><i class="dot" style="background:${esc(b.color)}"></i>${esc(b.name)}</div>
      <div><div class="bar"><i class="${cls}" style="width:${Math.min(pct, 100)}%"></i></div>
        <div class="meta">${b.budget > 0 ? `${money(b.spent)} of ${money(b.budget)} · ${left >= 0 ? money(left) + ' left' : money(-left) + ' over'}` : `${money(b.spent)} spent · no budget set`}</div></div>
      <input type="number" min="0" step="0.01" value="${b.budget || ''}" placeholder="Budget" data-bud="${b.id}" aria-label="Budget for ${esc(b.name)}">
    </div>`;
  }).join('');
}
$('#budList').addEventListener('change', e => { const id = e.target.dataset.bud;
  if (id) run(async () => { await api('budget_set', {category_id: id, amount: e.target.value}); toast('Budget saved'); loadBudgets(); });
});
$('#copyBud').addEventListener('click', () => run(async () => { await api('budget_copy', {}); toast('Budgets copied'); loadBudgets(); }));

/* ---------- goals ---------- */
$('#goalForm').addEventListener('submit', e => { e.preventDefault(); run(async () => {
  await api('goal_add', Object.fromEntries(new FormData(e.target))); e.target.reset(); toast('Goal created'); loadGoals();
});});
async function loadGoals() {
  const gs = await api('goals');
  $('#goalList').innerHTML = gs.length ? gs.map(g => {
    const pct = Math.min(100, g.saved / g.target * 100), done = g.saved >= g.target;
    let hint = '';
    if (done) hint = 'Goal reached';
    else if (g.deadline) {
      const days = Math.ceil((new Date(g.deadline) - new Date()) / 864e5);
      const months = Math.max(1, days / 30.44);
      hint = days < 0 ? 'Deadline passed' : `Save ${money((g.target - g.saved) / months)}/month to finish by ${esc(g.deadline)}`;
    }
    return `<div class="panel goal"><h3>${esc(g.name)}</h3>
      <small>${money(g.saved)} of ${money(g.target)} · ${pct.toFixed(0)}%</small>
      <div class="bar"><i style="width:${pct}%"></i></div><small>${hint}</small>
      <div class="row"><input type="number" step="0.01" placeholder="Amount" id="g${g.id}">
        <button class="btn sm" data-add="${g.id}">Add</button>
        <button class="btn ghost sm" data-sub="${g.id}">Withdraw</button>
        <button class="btn danger sm" data-gdel="${g.id}">Delete</button></div></div>`;
  }).join('') : '<p class="empty">No goals yet. Create one above to start tracking.</p>';
}
$('#goalList').addEventListener('click', e => { const d = e.target.dataset;
  if (d.add || d.sub) { const id = d.add || d.sub, v = parseFloat($('#g' + id).value);
    if (!(v > 0)) return toast('Enter an amount', true);
    run(async () => { await api('goal_contribute', {id, amount: d.add ? v : -v}); toast('Goal updated'); loadGoals(); }); }
  if (d.gdel && confirm('Delete this goal?')) run(async () => { await api('goal_delete', {id: d.gdel}); loadGoals(); });
});

/* ---------- categories ---------- */
function renderCats() {
  const li = c => `<li><i class="dot" style="background:${esc(c.color)}"></i><span>${esc(c.name)}</span><button class="btn danger sm" data-cdel="${c.id}">Delete</button></li>`;
  $('#catExp').innerHTML = S.cats.filter(c => c.type === 'expense').map(li).join('');
  $('#catInc').innerHTML = S.cats.filter(c => c.type === 'income').map(li).join('');
}
$('#catForm').addEventListener('submit', e => { e.preventDefault(); run(async () => {
  await api('category_add', Object.fromEntries(new FormData(e.target)));
  e.target.elements.name.value = ''; await loadCats(); renderCats(); toast('Category added');
});});
$('#categories').addEventListener('click', e => { const id = e.target.dataset.cdel;
  if (id && confirm('Delete this category?')) run(async () => { await api('category_delete', {id}); await loadCats(); renderCats(); toast('Category deleted'); });
});

/* ---------- start ---------- */
$('#txForm').date.value = new Date().toISOString().slice(0, 10);
run(async () => { await loadCats(); refresh(); });
