/* ============ 课时账本 前端单页应用（原生 JS，无外部依赖） ============ */
(() => {
  'use strict';

  // ---------- 工具函数 ----------
  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
  const sel = (a, b) => (String(a) === String(b) ? 'selected' : '');
  const fmtMoney = (n) => {
    const v = Math.round((Number(n) || 0) * 100) / 100;
    return '¥' + (Number.isInteger(v) ? v.toString() : v.toFixed(2));
  };
  const fmtHours = (minutes) => {
    const hours = (Number(minutes) || 0) / 60;
    return (Math.round(hours * 10) / 10).toString().replace(/\.0$/, '');
  };
  const pad = (n) => String(n).padStart(2, '0');
  const todayStr = () => {
    const d = new Date();
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  };
  const monthStr = () => todayStr().slice(0, 7);

  const STATUS_TEXT = {
    active: '在读', paused: '暂停', archived: '归档',
    completed: '已完成', scheduled: '已预约', cancelled: '已取消',
  };

  const ICONS = {
    dashboard: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></svg>',
    students: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg>',
    lessons: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M19 3h-1V1h-2v2H8V1H6v2H5c-1.11 0-2 .9-2 2v14c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 16H5V8h14v11z"/></svg>',
    feedback: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l2.4 6.9L21 9.3l-5.2 4.3 1.8 7-5.6-3.9L6.4 20.6l1.8-7L3 9.3l6.6-.4z"/></svg>',
  };

  // ---------- 全局状态 ----------
  const state = {
    user: null,
    students: [],
    studentsLoaded: false,
    dashMonth: '',
    lessonPage: 1,
    lessonFilters: { student_id: '', month: '', status: '', q: '' },
    studentFilters: { q: '', status: '' },
    feedbackForm: null,
  };
  let listedStudents = [];
  let listedLessons = [];

  // ---------- API 封装 ----------
  async function api(method, path, body) {
    const options = {
      method,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'fetch' },
    };
    if (body !== undefined) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(body);
    }
    let res;
    try {
      res = await fetch('/api' + path, options);
    } catch (e) {
      throw Object.assign(new Error('网络异常，请检查网络后重试'), { status: 0 });
    }
    let data = null;
    try { data = await res.json(); } catch (e) { /* 非 JSON 响应 */ }
    if (!res.ok) {
      const err = new Error((data && data.error && data.error.message) || `请求失败（${res.status}）`);
      err.status = res.status;
      err.code = data && data.error && data.error.code;
      throw err;
    }
    return data;
  }

  // ---------- 全局提示 ----------
  let toastTimer = null;
  function toast(message, type = 'info') {
    const el = document.getElementById('toast');
    el.textContent = message;
    el.className = `toast show ${type}`;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { el.classList.remove('show'); }, 2600);
  }

  function handleError(err) {
    if (err && err.status === 401) {
      state.user = null;
      state.studentsLoaded = false;
      if (location.hash !== '#/login') location.hash = '#/login';
      toast('登录已失效，请重新登录', 'warn');
      return;
    }
    toast((err && err.message) || '操作失败，请稍后重试', 'error');
  }

  // ---------- 通用弹窗 ----------
  function openModal({ title, bodyHtml, submitText = '保存', onSubmit }) {
    const root = document.getElementById('modal-root');
    root.innerHTML = `<div class="modal-mask" id="modal-mask"><div class="modal" role="dialog" aria-modal="true">
      <div class="modal-head"><h3>${esc(title)}</h3><button type="button" class="icon-btn" id="modal-close" aria-label="关闭">✕</button></div>
      <form id="modal-form" novalidate="false">
        <div class="modal-body">${bodyHtml}</div>
        <div class="modal-foot"><button type="button" class="btn btn-ghost" id="modal-cancel">取消</button><button type="submit" class="btn btn-primary" id="modal-submit">${esc(submitText)}</button></div>
      </form></div></div>`;
    const close = () => { root.innerHTML = ''; };
    $('#modal-close').addEventListener('click', close);
    $('#modal-cancel').addEventListener('click', close);
    $('#modal-mask').addEventListener('click', (e) => { if (e.target.id === 'modal-mask') close(); });
    $('#modal-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = $('#modal-submit');
      btn.disabled = true;
      btn.textContent = '提交中…';
      try {
        await onSubmit(new FormData(e.target));
        close();
      } catch (err) {
        btn.disabled = false;
        btn.textContent = submitText;
        handleError(err);
      }
    });
    const firstInput = root.querySelector('input, select, textarea');
    if (firstInput) firstInput.focus();
    return close;
  }

  // ---------- 路由 ----------
  const VIEWS = {
    dashboard: renderDashboard,
    students: renderStudents,
    lessons: renderLessons,
    feedback: renderFeedback,
  };

  function currentRoute() {
    const raw = (location.hash || '#/dashboard').replace(/^#\/?/, '');
    return raw.split('?')[0] || 'dashboard';
  }

  async function router() {
    const name = currentRoute();
    if (!state.user) {
      if (name !== 'login') { location.hash = '#/login'; return; }
      renderLogin();
      return;
    }
    if (name === 'login') { location.hash = '#/dashboard'; return; }
    const view = VIEWS[name];
    if (!view) { location.hash = '#/dashboard'; return; }
    renderShell(name);
    try {
      await view();
    } catch (err) {
      handleError(err);
    }
  }

  // ---------- 登录 / 注册 ----------
  function renderLogin() {
    const app = document.getElementById('app');
    app.innerHTML = `<div class="auth-wrap"><div class="auth-card">
      <div class="auth-hero">
        <div class="brand"><span class="brand-logo">账</span><div><div class="brand-name">课时账本</div><div class="brand-sub">家教课时与课酬台账</div></div></div>
        <h1>把每一节课，<br>都记清楚。</h1>
        <p>学生档案 · 课时记录 · 课酬统计 · AI 月度反馈，一个台账全部搞定。</p>
        <ul class="auth-points">
          <li>自动按「时薪 × 时长」计算课酬</li>
          <li>看板一眼看清本月课时与收入</li>
          <li>一键生成给家长的月度学习反馈</li>
        </ul>
      </div>
      <div class="auth-form">
        <div class="tabs">
          <button type="button" class="tab active" data-tab="login">登录</button>
          <button type="button" class="tab" data-tab="register">注册</button>
        </div>
        <form id="form-login">
          <div class="field"><label for="login-username">用户名</label><input class="input" id="login-username" name="username" autocomplete="username" required placeholder="请输入用户名"></div>
          <div class="field"><label for="login-password">密码</label><input class="input" id="login-password" name="password" type="password" autocomplete="current-password" required placeholder="请输入密码"></div>
          <button type="submit" class="btn btn-primary btn-block" id="btn-login">登 录</button>
          <div class="demo-tip"><span>演示账号：demo / demo1234</span><button type="button" class="link-btn" id="btn-fill-demo">一键填入</button></div>
        </form>
        <form id="form-register" hidden>
          <div class="field"><label for="reg-username">用户名 *</label><input class="input" id="reg-username" name="username" autocomplete="username" required minlength="3" maxlength="20" placeholder="3-20 位字母、数字或下划线"></div>
          <div class="field"><label for="reg-display">昵称</label><input class="input" id="reg-display" name="display_name" maxlength="30" placeholder="如：马老师（选填）"></div>
          <div class="field"><label for="reg-password">密码 *</label><input class="input" id="reg-password" name="password" type="password" autocomplete="new-password" required minlength="6" placeholder="至少 6 位"></div>
          <div class="field"><label for="reg-password2">确认密码 *</label><input class="input" id="reg-password2" name="password2" type="password" autocomplete="new-password" required placeholder="再输入一次密码"></div>
          <button type="submit" class="btn btn-primary btn-block" id="btn-register">注册并登录</button>
        </form>
      </div>
    </div></div>`;

    $$('.tab').forEach((tab) => {
      tab.addEventListener('click', () => {
        $$('.tab').forEach((t) => t.classList.toggle('active', t === tab));
        $('#form-login').hidden = tab.dataset.tab !== 'login';
        $('#form-register').hidden = tab.dataset.tab !== 'register';
      });
    });

    $('#btn-fill-demo').addEventListener('click', () => {
      $('#login-username').value = 'demo';
      $('#login-password').value = 'demo1234';
      $('#login-password').focus();
    });

    $('#form-login').addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = $('#btn-login');
      btn.disabled = true;
      btn.textContent = '登录中…';
      try {
        const data = await api('POST', '/auth/login', { username: $('#login-username').value.trim(), password: $('#login-password').value });
        state.user = data.user;
        state.studentsLoaded = false;
        toast(`欢迎回来，${data.user.display_name}`, 'success');
        location.hash = '#/dashboard';
      } catch (err) {
        handleError(err);
        btn.disabled = false;
        btn.textContent = '登 录';
      }
    });

    $('#form-register').addEventListener('submit', async (e) => {
      e.preventDefault();
      const password = $('#reg-password').value;
      if (password !== $('#reg-password2').value) { toast('两次输入的密码不一致', 'warn'); return; }
      const btn = $('#btn-register');
      btn.disabled = true;
      btn.textContent = '注册中…';
      try {
        const data = await api('POST', '/auth/register', {
          username: $('#reg-username').value.trim(),
          display_name: $('#reg-display').value.trim(),
          password,
        });
        state.user = data.user;
        state.studentsLoaded = false;
        toast('注册成功，已自动登录', 'success');
        location.hash = '#/dashboard';
      } catch (err) {
        handleError(err);
        btn.disabled = false;
        btn.textContent = '注册并登录';
      }
    });
  }

  // ---------- 应用外壳 ----------
  function renderShell(active) {
    const navItems = [
      ['dashboard', '数据看板'],
      ['students', '学生档案'],
      ['lessons', '课时记录'],
      ['feedback', '月度反馈'],
    ];
    const app = document.getElementById('app');
    app.innerHTML = `<div class="layout">
      <aside class="sidebar">
        <div class="brand"><span class="brand-logo">账</span><div><div class="brand-name">课时账本</div><div class="brand-sub">家教课时与课酬台账</div></div></div>
        <nav class="nav">
          ${navItems.map(([key, label]) => `<a href="#/${key}" class="nav-item ${active === key ? 'active' : ''}">${ICONS[key]}<span>${label}</span></a>`).join('')}
        </nav>
        <div class="sidebar-foot">
          <div class="user-chip"><span class="avatar">${esc(String(state.user.display_name || state.user.username || '师').slice(0, 1))}</span>
            <div><div class="user-name">${esc(state.user.display_name)}</div><div class="user-account">@${esc(state.user.username)}</div></div></div>
          <button type="button" class="btn btn-ghost btn-sm btn-block" id="btn-password">修改密码</button>
          <button type="button" class="btn btn-ghost btn-sm btn-block" id="btn-logout">退出登录</button>
        </div>
      </aside>
      <main class="main" id="main"></main>
    </div>`;

    $('#btn-password').addEventListener('click', () => openModal({
      title: '修改密码',
      submitText: '确认修改',
      bodyHtml: `
        <div class="field"><label>当前密码 *</label><input class="input" type="password" name="old_password" autocomplete="current-password" required></div>
        <div class="field"><label>新密码 *（至少 6 位）</label><input class="input" type="password" name="new_password" autocomplete="new-password" minlength="6" maxlength="72" required></div>
        <div class="field"><label>确认新密码 *</label><input class="input" type="password" name="confirm_password" autocomplete="new-password" minlength="6" maxlength="72" required></div>`,
      onSubmit: async (fd) => {
        const oldPassword = String(fd.get('old_password') || '');
        const newPassword = String(fd.get('new_password') || '');
        if (newPassword !== String(fd.get('confirm_password') || '')) {
          throw new Error('两次输入的新密码不一致');
        }
        await api('POST', '/auth/password', { old_password: oldPassword, new_password: newPassword });
        toast('密码已修改，下次请用新密码登录', 'success');
      },
    }));

    $('#btn-logout').addEventListener('click', async () => {
      try { await api('POST', '/auth/logout'); } catch (e) { /* 忽略退出异常 */ }
      state.user = null;
      state.students = [];
      state.studentsLoaded = false;
      toast('已退出登录', 'info');
      location.hash = '#/login';
    });
  }

  async function ensureStudents() {
    if (!state.studentsLoaded) {
      const data = await api('GET', '/students');
      state.students = data.items;
      state.studentsLoaded = true;
    }
    return state.students;
  }

  // ---------- 数据看板 ----------
  function trendSvg(trend) {
    const W = 600;
    const H = 230;
    const padX = 24;
    const padTop = 26;
    const padBottom = 36;
    const max = Math.max(...trend.map((t) => t.fee), 1);
    const slot = (W - padX * 2) / trend.length;
    const barW = Math.min(46, slot * 0.5);
    let shapes = '';
    trend.forEach((t, i) => {
      const h = Math.max(2, Math.round((t.fee / max) * (H - padTop - padBottom)));
      const x = padX + i * slot + (slot - barW) / 2;
      const y = H - padBottom - h;
      const cx = x + barW / 2;
      shapes += `<rect x="${x.toFixed(1)}" y="${y}" width="${barW.toFixed(1)}" height="${h}" rx="6" class="trend-bar"></rect>`;
      if (t.fee > 0) shapes += `<text x="${cx.toFixed(1)}" y="${y - 8}" text-anchor="middle" class="trend-value">${esc(fmtMoney(t.fee))}</text>`;
      shapes += `<text x="${cx.toFixed(1)}" y="${H - 12}" text-anchor="middle" class="trend-label">${esc(t.month.slice(5))}月</text>`;
    });
    return `<svg viewBox="0 0 ${W} ${H}" class="trend-svg" role="img" aria-label="近 6 个月课酬趋势">${shapes}</svg>`;
  }

  async function renderDashboard() {
    const main = $('#main');
    if (!state.dashMonth) state.dashMonth = monthStr();
    main.innerHTML = `<div class="page-head">
        <div><h1>数据看板</h1><p class="muted">查看每月课时、课酬与近 6 个月趋势（统计口径：已完成课时）</p></div>
        <div class="page-actions"><label class="muted" for="dash-month">选择月份</label><input type="month" class="input" id="dash-month" style="width:168px" value="${esc(state.dashMonth)}"></div>
      </div>
      <div id="dash-body"><div class="loading">加载中…</div></div>`;
    $('#dash-month').addEventListener('change', (e) => {
      state.dashMonth = e.target.value || monthStr();
      renderDashboard().catch(handleError);
    });

    const data = await api('GET', '/stats/summary?month=' + encodeURIComponent(state.dashMonth));
    const body = $('#dash-body');
    if (!body) return;

    const maxFee = Math.max(...data.by_student.map((s) => s.fee), 0.01);
    const barsHtml = data.by_student.length
      ? data.by_student.map((s) => `<div class="bar-row">
          <div class="bar-head"><span class="bar-name">${esc(s.name)}</span><span class="bar-val">${s.lessons} 次 · ${esc(fmtHours(s.minutes))} 小时 · ${esc(fmtMoney(s.fee))}</span></div>
          <div class="bar-track"><div class="bar-fill" style="width:${Math.max(4, Math.round((s.fee / maxFee) * 100))}%"></div></div>
        </div>`).join('')
      : `<div class="empty"><div class="empty-icon">📊</div><strong>本月暂无已完成课时</strong><p>到「课时记录」添加一条已完成的课时吧</p></div>`;

    body.innerHTML = `<div class="stat-grid">
        <div class="stat-card accent"><div class="stat-label">本月已完成课时</div><div class="stat-value">${data.lesson_count}<small>次</small></div></div>
        <div class="stat-card"><div class="stat-label">本月授课时长</div><div class="stat-value">${esc(fmtHours(data.total_minutes))}<small>小时</small></div></div>
        <div class="stat-card accent"><div class="stat-label">本月课酬合计</div><div class="stat-value">${esc(fmtMoney(data.total_fee))}</div></div>
        <div class="stat-card"><div class="stat-label">在读学生</div><div class="stat-value">${data.active_students}<small>人</small></div></div>
      </div>
      <div class="dash-grid">
        <div class="card"><div class="card-title">${esc(data.month)} 各学生课酬占比</div>${barsHtml}</div>
        <div class="card"><div class="card-title">近 6 个月课酬趋势</div>${trendSvg(data.trend)}</div>
      </div>`;
  }

  // ---------- 学生档案 ----------
  async function renderStudents() {
    const main = $('#main');
    main.innerHTML = `<div class="page-head">
        <div><h1>学生档案</h1><p class="muted">管理学生信息、时薪标准与上课状态</p></div>
        <div class="page-actions"><button type="button" class="btn btn-primary" id="btn-add-student">＋ 新增学生</button></div>
      </div>
      <div class="toolbar">
        <input class="input grow" id="stu-q" placeholder="搜索姓名 / 年级 / 科目" value="${esc(state.studentFilters.q)}">
        <select class="input" id="stu-status" style="max-width:150px">
          <option value="">全部状态</option>
          <option value="active" ${sel(state.studentFilters.status, 'active')}>在读</option>
          <option value="paused" ${sel(state.studentFilters.status, 'paused')}>暂停</option>
          <option value="archived" ${sel(state.studentFilters.status, 'archived')}>归档</option>
        </select>
      </div>
      <div class="card table-card" id="stu-table"><div class="loading">加载中…</div></div>`;

    let timer = null;
    $('#stu-q').addEventListener('input', (e) => {
      state.studentFilters.q = e.target.value.trim();
      clearTimeout(timer);
      timer = setTimeout(() => loadStudentsTable().catch(handleError), 250);
    });
    $('#stu-status').addEventListener('change', (e) => {
      state.studentFilters.status = e.target.value;
      loadStudentsTable().catch(handleError);
    });
    $('#btn-add-student').addEventListener('click', () => openStudentModal(null));
    $('#stu-table').addEventListener('click', async (e) => {
      const btn = e.target.closest('button[data-action]');
      if (!btn) return;
      const id = Number(btn.dataset.id);
      const stu = listedStudents.find((s) => s.id === id);
      if (btn.dataset.action === 'edit' && stu) {
        openStudentModal(stu);
      } else if (btn.dataset.action === 'delete' && stu) {
        if (!confirm(`确定删除学生「${stu.name}」吗？该学生的全部课时记录与月度反馈也会一并删除，且无法恢复。`)) return;
        try {
          await api('DELETE', '/students/' + id);
          toast('已删除学生', 'success');
          state.studentsLoaded = false;
          await loadStudentsTable();
        } catch (err) { handleError(err); }
      }
    });
    await loadStudentsTable();
  }

  async function loadStudentsTable() {
    const box = $('#stu-table');
    if (!box) return;
    const params = new URLSearchParams();
    if (state.studentFilters.q) params.set('q', state.studentFilters.q);
    if (state.studentFilters.status) params.set('status', state.studentFilters.status);
    const data = await api('GET', '/students' + (params.toString() ? '?' + params.toString() : ''));
    listedStudents = data.items;
    state.studentsLoaded = false;
    if (!data.items.length) {
      box.innerHTML = `<div class="empty"><div class="empty-icon">🎓</div><strong>暂无学生档案</strong><p>点击右上角「新增学生」添加第一位学生</p></div>`;
      return;
    }
    box.innerHTML = `<table class="table">
      <thead><tr><th>学生</th><th>年级 / 科目</th><th>时薪</th><th>状态</th><th>备注</th><th style="text-align:right">操作</th></tr></thead>
      <tbody>${data.items.map((s) => `<tr>
        <td><div class="student-name">${esc(s.name)}</div></td>
        <td>${esc(s.grade || '—')} · ${esc(s.subject || '—')}</td>
        <td class="num">${esc(fmtMoney(s.hourly_rate))}<span class="muted">/时</span></td>
        <td><span class="badge badge-${esc(s.status)}">${esc(STATUS_TEXT[s.status] || s.status)}</span></td>
        <td><div class="sub" title="${esc(s.note)}">${esc(s.note || '—')}</div></td>
        <td><div class="actions">
          <button type="button" class="btn btn-ghost btn-sm" data-action="edit" data-id="${s.id}">编辑</button>
          <button type="button" class="btn btn-danger btn-sm" data-action="delete" data-id="${s.id}">删除</button>
        </div></td>
      </tr>`).join('')}</tbody></table>`;
  }

  function openStudentModal(student) {
    const isEdit = !!student;
    const s = student || { name: '', grade: '', subject: '', hourly_rate: '', status: 'active', note: '' };
    openModal({
      title: isEdit ? '编辑学生档案' : '新增学生',
      submitText: isEdit ? '保存修改' : '创建学生',
      bodyHtml: `
        <div class="field"><label>学生姓名 *</label><input class="input" name="name" maxlength="30" required value="${esc(s.name)}" placeholder="如：湛岚"></div>
        <div class="field-row">
          <div class="field"><label>年级</label><input class="input" name="grade" maxlength="20" value="${esc(s.grade)}" placeholder="如：四年级"></div>
          <div class="field"><label>科目</label><input class="input" name="subject" maxlength="20" value="${esc(s.subject)}" placeholder="如：全科 / 英语"></div>
        </div>
        <div class="field-row">
          <div class="field"><label>时薪（元/小时）*</label><input class="input" name="hourly_rate" type="number" step="0.01" min="0" max="9999" required value="${esc(s.hourly_rate)}" placeholder="如：80"></div>
          <div class="field"><label>状态</label><select class="input" name="status">
            <option value="active" ${sel(s.status, 'active')}>在读</option>
            <option value="paused" ${sel(s.status, 'paused')}>暂停</option>
            <option value="archived" ${sel(s.status, 'archived')}>归档</option>
          </select></div>
        </div>
        <div class="field"><label>备注</label><textarea class="input" name="note" maxlength="255" placeholder="上课时间、学习情况等">${esc(s.note)}</textarea></div>`,
      onSubmit: async (fd) => {
        const payload = {
          name: String(fd.get('name') || '').trim(),
          grade: String(fd.get('grade') || '').trim(),
          subject: String(fd.get('subject') || '').trim(),
          hourly_rate: Number(fd.get('hourly_rate')),
          status: fd.get('status'),
          note: String(fd.get('note') || '').trim(),
        };
        if (isEdit) await api('PUT', '/students/' + s.id, payload);
        else await api('POST', '/students', payload);
        toast(isEdit ? '学生信息已更新' : '学生已创建', 'success');
        state.studentsLoaded = false;
        await loadStudentsTable();
      },
    });
  }

  // ---------- 课时记录 ----------
  async function renderLessons() {
    const main = $('#main');
    state.lessonFilters = state.lessonFilters || { student_id: '', month: '', status: '', q: '' };
    const students = await ensureStudents();
    const opts = students.map((s) => `<option value="${s.id}" ${sel(state.lessonFilters.student_id, s.id)}>${esc(s.name)}（${esc(fmtMoney(s.hourly_rate))}/时）</option>`).join('');
    main.innerHTML = `<div class="page-head">
        <div><h1>课时记录</h1><p class="muted">记录每一节课，课酬按「学生时薪 × 时长 ÷ 60」自动计算</p></div>
        <div class="page-actions"><button type="button" class="btn btn-primary" id="btn-add-lesson" ${students.length ? '' : 'disabled title="请先在学生档案中添加学生"'}>＋ 新增课时</button></div>
      </div>
      <div class="toolbar">
        <input class="input" type="search" id="ls-q" maxlength="50" style="max-width:200px" placeholder="搜索主题 / 备注 / 学生" value="${esc(state.lessonFilters.q || '')}">
        <select class="input" id="ls-student" style="max-width:210px"><option value="">全部学生</option>${opts}</select>
        <input class="input" type="month" id="ls-month" style="max-width:170px" value="${esc(state.lessonFilters.month)}">
        <select class="input" id="ls-status" style="max-width:150px">
          <option value="">全部状态</option>
          <option value="completed" ${sel(state.lessonFilters.status, 'completed')}>已完成</option>
          <option value="scheduled" ${sel(state.lessonFilters.status, 'scheduled')}>已预约</option>
          <option value="cancelled" ${sel(state.lessonFilters.status, 'cancelled')}>已取消</option>
        </select>
        <button type="button" class="btn btn-ghost" id="btn-ls-export">导出 CSV</button>
        <button type="button" class="btn btn-ghost" id="btn-ls-reset">重置筛选</button>
      </div>
      <div class="card table-card" id="ls-table"><div class="loading">加载中…</div></div>`;

    const reload = (page) => loadLessonsTable(page).catch(handleError);
    $('#ls-q').addEventListener('change', (e) => { state.lessonFilters.q = e.target.value.trim(); reload(1); });
    $('#ls-student').addEventListener('change', (e) => { state.lessonFilters.student_id = e.target.value; reload(1); });
    $('#ls-month').addEventListener('change', (e) => { state.lessonFilters.month = e.target.value; reload(1); });
    $('#ls-status').addEventListener('change', (e) => { state.lessonFilters.status = e.target.value; reload(1); });
    $('#btn-ls-reset').addEventListener('click', () => {
      state.lessonFilters = { student_id: '', month: '', status: '', q: '' };
      renderLessons().catch(handleError);
    });
    $('#btn-add-lesson').addEventListener('click', () => openLessonModal(null));
    $('#btn-ls-export').addEventListener('click', () => {
      const params = new URLSearchParams();
      if (state.lessonFilters.student_id) params.set('student_id', state.lessonFilters.student_id);
      if (state.lessonFilters.month) params.set('month', state.lessonFilters.month);
      if (state.lessonFilters.status) params.set('status', state.lessonFilters.status);
      if (state.lessonFilters.q) params.set('q', state.lessonFilters.q);
      const qs = params.toString();
      window.location.href = '/api/lessons/export' + (qs ? '?' + qs : '');
    });
    $('#ls-table').addEventListener('click', async (e) => {
      const btn = e.target.closest('button[data-action]');
      if (!btn) return;
      if (btn.dataset.action === 'page') { reload(Number(btn.dataset.page)); return; }
      const id = Number(btn.dataset.id);
      if (btn.dataset.action === 'edit') {
        const lesson = listedLessons.find((l) => l.id === id);
        if (lesson) openLessonModal(lesson);
      } else if (btn.dataset.action === 'delete') {
        if (!confirm('确定删除这条课时记录吗？')) return;
        try {
          await api('DELETE', '/lessons/' + id);
          toast('课时记录已删除', 'success');
          await loadLessonsTable(state.lessonPage);
        } catch (err) { handleError(err); }
      }
    });
    await loadLessonsTable(state.lessonPage || 1);
  }

  async function loadLessonsTable(page) {
    const box = $('#ls-table');
    if (!box) return;
    state.lessonPage = Math.max(1, page || 1);
    const params = new URLSearchParams({ page: String(state.lessonPage), per_page: '8' });
    if (state.lessonFilters.student_id) params.set('student_id', state.lessonFilters.student_id);
    if (state.lessonFilters.month) params.set('month', state.lessonFilters.month);
    if (state.lessonFilters.status) params.set('status', state.lessonFilters.status);
    if (state.lessonFilters.q) params.set('q', state.lessonFilters.q);
    const data = await api('GET', '/lessons?' + params.toString());
    listedLessons = data.items;
    const totalPages = Math.max(1, Math.ceil(data.total / data.per_page));
    if (!data.items.length) {
      box.innerHTML = `<div class="empty"><div class="empty-icon">📅</div><strong>暂无课时记录</strong><p>调整筛选条件，或点击「新增课时」记录第一节课</p></div>`;
      return;
    }
    box.innerHTML = `<table class="table">
      <thead><tr><th>日期</th><th>学生</th><th>课堂主题</th><th>时长</th><th>状态</th><th>课酬</th><th style="text-align:right">操作</th></tr></thead>
      <tbody>${data.items.map((l) => `<tr>
        <td class="num">${esc(l.lesson_date)}</td>
        <td><span class="student-name">${esc(l.student_name)}</span></td>
        <td><div>${esc(l.topic || '—')}</div>${l.note ? `<div class="sub" title="${esc(l.note)}">${esc(l.note)}</div>` : ''}</td>
        <td>${l.duration_minutes} 分钟</td>
        <td><span class="badge badge-${esc(l.status)}">${esc(STATUS_TEXT[l.status] || l.status)}</span></td>
        <td class="num">${esc(fmtMoney(l.fee))}</td>
        <td><div class="actions">
          <button type="button" class="btn btn-ghost btn-sm" data-action="edit" data-id="${l.id}">编辑</button>
          <button type="button" class="btn btn-danger btn-sm" data-action="delete" data-id="${l.id}">删除</button>
        </div></td>
      </tr>`).join('')}</tbody></table>
      <div class="table-foot">
        <span>共 ${data.total} 条记录 · 第 ${data.page} / ${totalPages} 页</span>
        <div class="pager">
          <button type="button" class="btn btn-ghost btn-sm" data-action="page" data-page="${data.page - 1}" ${data.page <= 1 ? 'disabled' : ''}>上一页</button>
          <button type="button" class="btn btn-ghost btn-sm" data-action="page" data-page="${data.page + 1}" ${data.page >= totalPages ? 'disabled' : ''}>下一页</button>
        </div>
      </div>`;
  }

  function openLessonModal(lesson) {
    const isEdit = !!lesson;
    const l = lesson || { student_id: '', lesson_date: todayStr(), duration_minutes: 60, status: 'completed', topic: '', note: '' };
    const opts = state.students.map((s) => `<option value="${s.id}" ${sel(l.student_id, s.id)}>${esc(s.name)}（${esc(fmtMoney(s.hourly_rate))}/时）</option>`).join('');
    openModal({
      title: isEdit ? '编辑课时记录' : '新增课时',
      submitText: isEdit ? '保存修改' : '保存课时',
      bodyHtml: `
        <div class="field"><label>学生 *</label><select class="input" name="student_id" required>${opts}</select></div>
        <div class="field-row">
          <div class="field"><label>上课日期 *</label><input class="input" type="date" name="lesson_date" required value="${esc(l.lesson_date)}"></div>
          <div class="field"><label>时长（分钟）*</label><input class="input" type="number" name="duration_minutes" min="15" max="480" step="15" required value="${esc(l.duration_minutes)}"></div>
        </div>
        <div class="field"><label>状态</label><select class="input" name="status">
          <option value="completed" ${sel(l.status, 'completed')}>已完成（计课酬）</option>
          <option value="scheduled" ${sel(l.status, 'scheduled')}>已预约（暂不计课酬）</option>
          <option value="cancelled" ${sel(l.status, 'cancelled')}>已取消（不计课酬）</option>
        </select></div>
        <div class="field"><label>课堂主题</label><input class="input" name="topic" maxlength="100" value="${esc(l.topic)}" placeholder="如：分数应用题、字母拼读"></div>
        <div class="field"><label>课堂备注</label><textarea class="input" name="note" maxlength="500" placeholder="课堂表现、作业情况、下次注意点">${esc(l.note)}</textarea></div>
        <p style="margin:0 0 6px;color:var(--muted);font-size:12px">提示：课酬会在保存时按所选学生的时薪自动计算并写入记录。</p>`,
      onSubmit: async (fd) => {
        const payload = {
          student_id: Number(fd.get('student_id')),
          lesson_date: String(fd.get('lesson_date') || ''),
          duration_minutes: Number(fd.get('duration_minutes')),
          status: fd.get('status'),
          topic: String(fd.get('topic') || '').trim(),
          note: String(fd.get('note') || '').trim(),
        };
        if (isEdit) await api('PUT', '/lessons/' + l.id, payload);
        else await api('POST', '/lessons', payload);
        toast(isEdit ? '课时记录已更新' : '课时记录已保存', 'success');
        await loadLessonsTable(state.lessonPage);
      },
    });
  }

  // ---------- 月度学习反馈（亮点功能） ----------
  async function renderFeedback() {
    const main = $('#main');
    const students = await ensureStudents();
    if (!students.length) {
      main.innerHTML = `<div class="page-head"><div><h1>月度学习反馈</h1><p class="muted">根据该月课时记录，一键生成给家长看的月度学习反馈</p></div></div>
        <div class="card"><div class="empty"><div class="empty-icon">✨</div><strong>还没有学生档案</strong><p>请先到「学生档案」添加学生，再来生成月度反馈</p></div></div>`;
      return;
    }
    if (!state.feedbackForm) state.feedbackForm = { student_id: String(students[0].id), month: monthStr() };
    const f = state.feedbackForm;
    if (!students.some((s) => String(s.id) === String(f.student_id))) f.student_id = String(students[0].id);

    const opts = students.map((s) => `<option value="${s.id}" ${sel(f.student_id, s.id)}>${esc(s.name)}${s.grade ? '（' + esc(s.grade) + '）' : ''}</option>`).join('');
    main.innerHTML = `<div class="page-head"><div><h1>月度学习反馈</h1><p class="muted">汇总某学生当月的课时与课堂主题，生成一段给家长看的月度学习反馈</p></div></div>
      <div class="feedback-grid">
        <div class="card">
          <div class="card-title">生成反馈</div>
          <div class="field"><label for="fb-student">学生</label><select class="input" id="fb-student">${opts}</select></div>
          <div class="field"><label for="fb-month">月份</label><input class="input" type="month" id="fb-month" value="${esc(f.month)}"></div>
          <button type="button" class="btn btn-primary btn-block" id="btn-generate">✨ 生成月度反馈</button>
          <p style="margin:12px 0 0;color:var(--muted);font-size:12px;line-height:1.7">优先调用 DeepSeek 大模型生成；若未配置、超时（8 秒）或调用失败，会自动降级为模板汇总，并在结果中标注来源。</p>
          <div id="fb-result"></div>
        </div>
        <div class="card">
          <div class="card-title">历史反馈 <span class="muted" id="fb-history-count"></span></div>
          <div id="fb-history"><div class="loading">加载中…</div></div>
        </div>
      </div>`;

    $('#fb-student').addEventListener('change', (e) => {
      f.student_id = e.target.value;
      $('#fb-result').innerHTML = '';
      loadFeedbackHistory().catch(handleError);
    });
    $('#fb-month').addEventListener('change', (e) => { f.month = e.target.value || monthStr(); });
    $('#btn-generate').addEventListener('click', async () => {
      const btn = $('#btn-generate');
      btn.disabled = true;
      btn.textContent = '生成中，请稍候…';
      try {
        const res = await api('POST', '/feedback/generate', { student_id: Number(f.student_id), month: f.month });
        renderFeedbackResult(res);
        toast(res.source === 'ai' ? 'AI 反馈已生成' : 'AI 暂不可用，已用模板降级生成', res.source === 'ai' ? 'success' : 'warn');
        await loadFeedbackHistory();
      } catch (err) {
        if (err.status === 401) { handleError(err); return; }
        if (err.code === 'NO_LESSONS') {
          $('#fb-result').innerHTML = `<div class="fallback-note">${esc(err.message)}，换个学生或月份再试试。</div>`;
        } else {
          handleError(err);
        }
      }
      btn.disabled = false;
      btn.textContent = '✨ 生成月度反馈';
    });

    await loadFeedbackHistory();
  }

  function renderFeedbackResult(res) {
    const box = $('#fb-result');
    if (!box) return;
    const isAi = res.source === 'ai';
    box.innerHTML = `<div class="feedback-result">${esc(res.content)}</div>
      <div class="feedback-meta" style="margin-top:10px">
        <span>${esc(res.student_name || '')} · ${esc(res.month)}</span>
        <span class="badge badge-${esc(res.source)}">${isAi ? 'AI 生成' : '模板降级'}</span>
      </div>
      ${!isAi && res.fallback_reason ? `<div class="fallback-note">AI 暂不可用，已自动降级为模板生成：${esc(res.fallback_reason)}</div>` : ''}`;
  }

  async function loadFeedbackHistory() {
    const box = $('#fb-history');
    if (!box) return;
    const sid = state.feedbackForm ? state.feedbackForm.student_id : '';
    const data = await api('GET', '/feedback' + (sid ? '?student_id=' + encodeURIComponent(sid) : ''));
    const countEl = $('#fb-history-count');
    if (countEl) countEl.textContent = data.items.length ? `共 ${data.items.length} 条` : '';
    if (!data.items.length) {
      box.innerHTML = `<div class="empty"><div class="empty-icon">🗂️</div><strong>暂无历史反馈</strong><p>生成的第一条反馈会保存在这里</p></div>`;
      return;
    }
    box.innerHTML = data.items.map((item) => `<div class="feedback-item">
        <div class="feedback-meta">
          <span><strong>${esc(item.month)}</strong> · ${esc(item.student_name)}</span>
          <span class="badge badge-${esc(item.source)}">${item.source === 'ai' ? 'AI 生成' : '模板降级'}</span>
        </div>
        <div class="content">${esc(item.content)}</div>
        <div class="feedback-meta" style="margin-top:8px"><span>更新于 ${esc(item.updated_at)}</span></div>
      </div>`).join('');
  }

  // ---------- 启动 ----------
  async function init() {
    try {
      const data = await api('GET', '/auth/me');
      state.user = data.user;
    } catch (e) {
      state.user = null;
    }
    window.addEventListener('hashchange', () => { router().catch(handleError); });
    await router();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => { init().catch(handleError); });
  } else {
    init().catch(handleError);
  }
})();