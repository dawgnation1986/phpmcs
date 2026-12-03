const $ = (s) => document.querySelector(s);
const $$ = (s) => Array.from(document.querySelectorAll(s));

const api = (action, data) =>
  fetch(`api.php?a=${action}`, data
    ? { method: 'POST', body: new URLSearchParams(data) }
    : {}
  ).then((r) => r.json());

// 功能开关：键 => 显示名。主服务端读 data/features.json
const FEATURES = [
  ['keep_inventory', '死亡不掉落'],
  ['pvp', '允许玩家互相伤害'],
  ['mob_spawn', '自然刷怪'],
  ['explosion_block', '爆炸破坏方块'],
  ['portal', '传送门生效'],
  ['home', '家 / 传送点'],
];

const DIM = { 0: '主世界', '-1': '地狱', 1: '末地' };

let STATUS = { online: [], players: [], plugins: [], count: 0 };
let FEATS = {};

// ---------- 切页 ----------

$$('.nav').forEach((btn) => {
  btn.onclick = () => {
    $$('.nav').forEach((b) => b.classList.toggle('on', b === btn));
    $$('.page').forEach((p) => p.classList.toggle('on', p.id === 'page-' + btn.dataset.page));
    $('#title').textContent = btn.textContent.trim();
  };
});

// ---------- 渲染 ----------

function uptime(sec) {
  if (!sec) return '—';
  const h = Math.floor(sec / 3600);
  const m = Math.floor((sec % 3600) / 60);
  return h > 0 ? `${h}h ${m}m` : `${m}m`;
}

function renderOverview() {
  $('#k-online').textContent = STATUS.count || 0;
  $('#k-uptime').textContent = uptime(STATUS.uptime);
  $('#k-plugins').textContent = (STATUS.plugins || []).length;
  $('#k-players').textContent = (STATUS.players || []).length;

  const box = $('#overview-online');
  if (!STATUS.online || STATUS.online.length === 0) {
    box.innerHTML = '<p class="empty">现在没人</p>';
    return;
  }
  box.innerHTML = STATUS.online.map((p) => `
    <div class="item">
      <span class="name">${esc(p.name)}</span>
      <span class="tag">${DIM[p.dim] ?? p.dim}</span>
      ${p.op ? '<span class="tag">OP</span>' : ''}
      <span class="meta">${p.hp} ❤ ｜ ${p.money} 金币 ｜ ${p.x} ${p.y} ${p.z}</span>
    </div>`).join('');
}

function renderPlayers() {
  const q = ($('#player-search').value || '').trim().toLowerCase();
  const onlineMap = new Map((STATUS.online || []).map((p) => [p.name.toLowerCase(), p]));
  const rows = [];

  const all = new Map();
  (STATUS.players || []).forEach((p) => all.set(p.name.toLowerCase(), { name: p.name, money: p.money }));
  (STATUS.online || []).forEach((p) => all.set(p.name.toLowerCase(), { name: p.name, money: p.money }));

  Array.from(all.values())
    .filter((p) => !q || p.name.toLowerCase().includes(q))
    .sort((a, b) => b.money - a.money)
    .forEach((p) => {
      const on = onlineMap.get(p.name.toLowerCase());
      rows.push(`<tr>
        <td>${esc(p.name)}</td>
        <td>${on ? '<span class="tag">在线</span>' : '<span class="tag mute">离线</span>'}</td>
        <td class="mono">${on ? on.hp + ' ❤' : '—'}</td>
        <td class="mono">${on ? `${on.x} ${on.y} ${on.z}` : '—'}</td>
        <td class="mono">${p.money}</td>
        <td class="mono">${p.homes ?? 0}/${p.homeLimit ?? 1}</td>
        <td class="ops">
          <button class="mini" data-act="money" data-name="${esc(p.name)}">改钱</button>
          <button class="mini" data-act="homelimit" data-name="${esc(p.name)}">家上限</button>
          <button class="mini" data-act="kick" data-name="${esc(p.name)}" ${on ? '' : 'disabled'}>踢</button>
        </td>
      </tr>`);
    });

  $('#player-rows').innerHTML = rows.join('') || '<tr><td colspan="7" class="empty">还没有数据</td></tr>';

  $('#player-rows').querySelectorAll('.mini').forEach((btn) => {
    btn.onclick = () => rowAction(btn.dataset.act, btn.dataset.name);
  });
}

/** 自建弹窗，替掉原生的 prompt / confirm（那个太丑，而且不能换样式） */
function modal(opts) {
  return new Promise((resolve) => {
    const box = document.createElement('div');
    box.className = 'overlay on';
    box.innerHTML = `
      <div class="modal" tabindex="-1">
        <h3>${esc(opts.title || '提示')}</h3>
        ${opts.desc ? `<p class="desc">${esc(opts.desc)}</p>` : ''}
        ${opts.input === false ? '' : `<input class="input" value="${esc(opts.value ?? '')}">`}
        <div class="modal-foot">
          <button class="btn-ghost" data-k="no">取消</button>
          <button class="btn" data-k="ok">确定</button>
        </div>
      </div>`;
    document.body.appendChild(box);

    const input = box.querySelector('input');
    if (input) {
      setTimeout(() => { input.focus(); input.select(); }, 30);
      input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') close(input.value);
      });
    }

    function close(v) {
      box.remove();
      resolve(v);
    }

    box.querySelector('[data-k=no]').onclick = () => close(null);
    box.querySelector('[data-k=ok]').onclick = () => close(input ? input.value : true);
    box.onclick = (e) => { if (e.target === box) close(null); };
    document.addEventListener('keydown', function esc2(e) {
      if (e.key === 'Escape') { close(null); document.removeEventListener('keydown', esc2); }
    });
  });
}

/** 表格里的操作：都是下发一条命令给主服务端 */
async function rowAction(act, name) {
  const op = (STATUS.online || []).find((p) => p.op) || (STATUS.online || [])[0];
  if (!op) {
    await modal({ title: '没人在线', desc: '得先有玩家在线才能代为执行命令', input: false });
    return;
  }

  if (act === 'money') {
    const v = await modal({
      title: '修改金币',
      desc: `${name} 现在有 ${findMoney(name)} 金币，改成多少？`,
      value: String(findMoney(name)),
    });
    if (v === null) return;
    await sendCmd(`/eco ${name} set ${parseInt(v, 10) || 0}`, op.name);
  } else if (act === 'homelimit') {
    const cur = findPlayer(name);
    const v = await modal({
      title: '设置家的上限',
      desc: `${name} 现在 ${cur.homes ?? 0}/${cur.homeLimit ?? 1}，改成几个？`,
      value: String(cur.homeLimit ?? 1),
    });
    if (v === null) return;
    await sendCmd(`/sethome-limit ${name} ${parseInt(v, 10) || 0}`, op.name);
  } else if (act === 'kick') {
    const ok = await modal({
      title: '踢下线',
      desc: `确定把 ${name} 踢出去？`,
      input: false,
    });
    if (!ok) return;
    await sendCmd(`/kick ${name}`, op.name);
  }
}

function findPlayer(name) {
  return (STATUS.players || []).find((p) => p.name.toLowerCase() === name.toLowerCase()) || {};
}

function findMoney(name) {
  return findPlayer(name).money ?? 0;
}

async function sendCmd(cmd, as) {
  const res = await api('cmd', { cmd, as });
  log(res.ok ? `→ ${as} 执行 ${cmd}` : `失败：${res.msg}`);
  setTimeout(refresh, 600);
}

function renderPlugins() {
  const box = $('#plugin-list');
  const names = STATUS.plugins || [];
  if (names.length === 0) {
    box.innerHTML = '<p class="empty">没有插件</p>';
    return;
  }
  const ev = (STATUS.events || []).join('、') || '无';
  box.innerHTML = names.map((n) => `
    <div class="item">
      <span class="name">${esc(n)}</span>
      <span class="meta">事件：${esc(ev)}</span>
    </div>`).join('');
}

function renderFeatures() {
  const box = $('#feature-list');
  box.innerHTML = FEATURES.map(([key, label]) => `
    <div class="item">
      <span class="name">${label}</span>
      <span class="meta">${key}</span>
      <span class="switch ${FEATS[key] ? 'on' : ''}" data-key="${key}"></span>
    </div>`).join('');

  box.querySelectorAll('.switch').forEach((el) => {
    el.onclick = async () => {
      const key = el.dataset.key;
      const next = el.classList.contains('on') ? 0 : 1;
      el.classList.toggle('on', next === 1);
      FEATS[key] = next;
      await api('setfeature', { k: key, v: next });
    };
  });
}

function fillCmdAs() {
  const sel = $('#cmd-as');
  const cur = sel.value;
  const names = (STATUS.online || []).map((p) => p.name);
  sel.innerHTML = names.length
    ? names.map((n) => `<option>${esc(n)}</option>`).join('')
    : '<option value="">（没人在线）</option>';
  if (names.includes(cur)) sel.value = cur;
}

function esc(s) {
  return String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
}

// ---------- 命令台 ----------

$('#cmd-send').onclick = async () => {
  const cmd = $('#cmd-text').value.trim();
  const as = $('#cmd-as').value;
  if (cmd === '') return;
  if (as === '') {
    log('没有在线玩家可以当执行者');
    return;
  }
  const res = await api('cmd', { cmd, as });
  log(res.ok ? `→ ${as} 执行 ${cmd}` : `失败：${res.msg}`);
  $('#cmd-text').value = '';
};

$('#cmd-text').addEventListener('keydown', (e) => {
  if (e.key === 'Enter') $('#cmd-send').click();
});

function log(line) {
  const el = $('#cmd-log');
  el.textContent = `[${new Date().toLocaleTimeString()}] ${line}\n` + el.textContent;
}

// ---------- 启动 ----------

$('#player-search').addEventListener('input', renderPlayers);

async function boot() {
  FEATS = await api('features').catch(() => ({}));
  if (!FEATS || Array.isArray(FEATS)) FEATS = {};
  renderFeatures();
  await refresh();
  setInterval(refresh, 3000);
}

async function refresh() {
  try {
    STATUS = await api('status');
    $('#live').textContent = STATUS.count > 0 ? `${STATUS.count} 人在线` : '服务端空闲';
    $('#live').classList.toggle('off', !STATUS.count);
    $('#sync').textContent = '已同步 ' + new Date().toLocaleTimeString();
  } catch (e) {
    $('#live').textContent = '连不上主服务端';
    $('#live').classList.add('off');
    $('#sync').textContent = '同步失败';
    return;
  }
  renderOverview();
  renderPlayers();
  renderPlugins();
  fillCmdAs();
}

boot();
