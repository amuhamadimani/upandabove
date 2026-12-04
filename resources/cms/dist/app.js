/* Up+Above CMS screens. One page: the shell (rail, module menu, page head) and every screen are drawn
   from the data the server sends. Each change goes to the server first and the screen redraws from
   what comes back, so what you see is always what is saved. */
(function () {
  'use strict';

  const ICONS = window.UA_ICONS || {};
  const icon = (name, cls = '') =>
    `<svg class="size-[18px] shrink-0 ${cls}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name] || ''}</svg>`;
  const esc = (v) => String(v === undefined || v === null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
  const plain = (t) => String(t || '').replace(/\*/g, '');
  const who = (email) => String(email || '').split('@')[0];
  const fmt = (iso) => (iso ? new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—');
  const ago = (iso) => {
    if (!iso) return '';
    const s = (Date.now() - new Date(iso).getTime()) / 1000;
    if (s < 60) return 'Just now';
    if (s < 3600) return `${Math.floor(s / 60)} min ago`;
    if (s < 86400) return `${Math.floor(s / 3600)} h ago`;
    if (s < 172800) return 'Yesterday';
    return fmt(iso);
  };
  const slugify = (t) => plain(t).toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, '')
    .replace(/\+/g, ' plus ').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

  const MAX_GALLERY = 10;
  const REQ = ' <span class="req" aria-hidden="true">*</span><span class="sr-only">(required)</span>';
  /* What a work must have to be saved (the server checks the same), and where to go to fill it. */
  const REQUIRED = [
    ['Title', '#f-title', (w) => w.title.trim()],
    ['Cover', '[data-action="cover-pick"]', (w) => w.cover],
    ['About the work', '#f-info', (w) => w.info.trim()],
    ['Scope', '[data-scope]', (w) => w.scope.length],
    ['Client', '#f-client', (w) => w.client.trim()],
    ['Gallery', '[data-action="gal-pick"]', (w) => w.gallery.length],
  ];
  const LIMITS = { title: 60, slug: 80, info: 600, client: 60, year: 9, result: 160, link: 300, label: 40, name: 60 }; // characters
  const MAX_IMAGE = 5 * 1024 * 1024;     // the largest picture that may be picked, and what the server takes
  const MAX_WIDTH = { work: 2400, client: 1200 };
  const MAX_HEIGHT = 4000;
  const TYPES = { work: ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'], client: ['image/svg+xml', 'image/png', 'image/webp'] };
  const MAX_VIDEO = 50 * 1024 * 1024;
  const MAX_SECONDS = 30;
  const VIDEO_TYPES = ['video/mp4', 'video/quicktime', 'video/webm'];

  let DATA = null;
  let EDIT = null;          // the work open in the editor, as it is being edited
  const UI = { query: '', filter: 'All', busy: false, saving: false, uploading: 0, uploadTo: '', uploadText: '', publishing: false, publishedAt: 0 };
  const NEW_VIDEOS = {};   // uploaded since the page loaded: DATA hears of them at the next change
  const app = document.getElementById('app');

  /* ---------- Server ---------- */

  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const api = async (fn, ...args) => {
    let res;
    try {
      res = await fetch(`/admin/api/${fn}`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify({ args }) });
    } catch (e) {
      throw new Error('Can\'t reach the CMS. Check your connection and try again.');
    }
    const body = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(body.error || (res.status === 403 || res.status === 401 ? 'You are signed out. Reload the page to sign in again.' : 'Something went wrong. Try again.'));
    return body.value;
  };
  const message = (e) => String((e && e.message) || e || 'Something went wrong.').replace(/^(Exception|Error):\s*/, '');

  /* One change on the server, then redraw from the fresh data. Returns null if it failed. */
  async function run(fn, args, done) {
    if (UI.busy) return null;
    UI.busy = true;
    document.body.classList.add('cursor-progress');
    try {
      const res = await api(fn, ...args);
      DATA = res.data || res;
      render();
      if (done) flash(done);
      return res;
    } catch (e) {
      flash(message(e), 'error');
      return null;
    } finally {
      UI.busy = false;
      document.body.classList.remove('cursor-progress');
    }
  }

  /* ---------- Images ---------- */

  const isUpload = (v) => !!v && !/^(assets\/|https?:)/.test(v);
  const siteSrc = (v) => (/^https?:/.test(v) ? v : DATA.siteBase + v);

  const videoInfo = (v) => NEW_VIDEOS[v] || (DATA.videos || {})[v] || null;
  const megabytes = (bytes) => (bytes < 104858 ? `${Math.ceil(bytes / 1024)} KB` : `${(bytes / 1048576).toFixed(1)} MB`);
  const clock = (seconds) => `0:${String(Math.max(1, Math.round(seconds))).padStart(2, '0')}`;
  const videoLabel = (v) => `Video · ${clock(v.seconds)} · ${megabytes(v.bytes)}`;

  /* An <img> for a website path or an uploaded file; a video shows its still. */
  function pic(v, cls, alt = '') {
    if (!v) return '';
    const src = isUpload(v) ? `/admin/img/${v}${videoInfo(v) ? '?still=1' : ''}` : siteSrc(v);
    return `<img src="${esc(src)}" alt="${esc(alt)}" class="${cls}" loading="lazy">`;
  }

  /* What the editor shows: a picture, or a video that can be played, with its length and size. */
  function preview(v, cls) {
    const info = v && videoInfo(v);
    if (!info) return pic(v, cls);
    return `<video src="/admin/img/${esc(v)}" poster="/admin/img/${esc(v)}?still=1" class="${cls}" controls muted loop playsinline preload="none"></video>
      <span class="badge badge-plain pointer-events-none absolute left-2 top-2">${videoLabel(info)}</span>`;
  }

  function readFile(file) {
    return new Promise((resolve, reject) => {
      const r = new FileReader();
      r.onload = () => resolve(r.result);
      r.onerror = () => reject(new Error(`Couldn't read ${file.name}.`));
      r.readAsDataURL(file);
    });
  }

  /* Shrinks a picture to what the website can use: no wider than MAX_WIDTH, as WebP. SVGs are left alone.
     A big phone photo drops from several MB to a few hundred KB and looks the same on the page. If the
     browser can't do it, or the result isn't smaller, the original goes up as it is. */
  async function shrink(file, kind) {
    if (file.type === 'image/svg+xml') return file;
    try {
      const bitmap = await createImageBitmap(file); // applies the photo's own rotation
      const scale = Math.min(1, MAX_WIDTH[kind] / bitmap.width, MAX_HEIGHT / bitmap.height);
      const w = Math.max(1, Math.round(bitmap.width * scale));
      const h = Math.max(1, Math.round(bitmap.height * scale));
      const canvas = document.createElement('canvas');
      canvas.width = w;
      canvas.height = h;
      canvas.getContext('2d').drawImage(bitmap, 0, 0, w, h);
      bitmap.close();
      const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', 0.82));
      if (!blob || blob.type !== 'image/webp' || (scale === 1 && blob.size >= file.size)) return file;
      return new File([blob], `${file.name.replace(/\.[^.]+$/, '')}.webp`, { type: 'image/webp' });
    } catch (e) {
      return file;
    }
  }

  const isVideo = (file) => file.type.indexOf('video/') === 0 || /\.(mp4|mov|webm)$/i.test(file.name);

  /* Shown in the place the file is going to. Typing elsewhere isn't disturbed: only the words change. */
  function progress(text) {
    UI.uploadText = text;
    const el = app.querySelector('[data-upload-status]');
    if (el) el.textContent = text;
  }

  /* A video goes up as a file, and the server compresses it before answering. */
  function uploadVideo(file) {
    if (file.size > MAX_VIDEO) return Promise.reject(new Error(`${file.name} is larger than 50 MB.`));
    progress('Uploading 0%');
    return new Promise((resolve, reject) => {
      const x = new XMLHttpRequest();
      x.open('POST', '/admin/api/uploadVideo');
      x.setRequestHeader('Accept', 'application/json');
      x.setRequestHeader('X-CSRF-TOKEN', csrf());
      x.upload.onprogress = (ev) => { if (ev.lengthComputable) progress(`Uploading ${Math.floor((ev.loaded / ev.total) * 100)}%`); };
      x.upload.onload = () => progress('Making it web-ready… this can take a minute.');
      x.onload = () => {
        let body = {};
        try { body = JSON.parse(x.responseText); } catch (e) { /* a host's own error page */ }
        if (x.status === 200) resolve(body.value);
        else reject(new Error(body.error || 'The video couldn\'t be compressed. Try a shorter or smaller one.'));
      };
      x.onerror = () => reject(new Error('Can\'t reach the CMS. Check your connection and try again.'));
      const form = new FormData();
      form.append('video', file);
      x.send(form);
    });
  }

  /* Why a picture can't be taken, or '' when it can. */
  function refusal(file, kind) {
    if (TYPES[kind].indexOf(file.type) < 0) {
      return kind === 'client' ? `${file.name}: logos must be SVG, PNG or WebP.` : `${file.name}: use a JPG, PNG, WebP or SVG image, or an MP4, MOV or WebM video.`;
    }
    return file.size > MAX_IMAGE ? `${file.name} is larger than 5 MB.` : '';
  }

  async function upload(file, kind) {
    if (kind === 'work' && isVideo(file)) {
      const made = await uploadVideo(file);
      NEW_VIDEOS[made.id] = { seconds: made.seconds, bytes: made.bytes };
      return made;
    }
    const why = refusal(file, kind);
    if (why) throw new Error(why);
    const small = await shrink(file, kind);
    const dataUrl = await readFile(small);
    return api('uploadImage', kind, small.name, small.type, dataUrl.split(',')[1]);
  }

  /* ---------- Routes and modules ---------- */

  function route() {
    const [a, b] = location.hash.replace(/^#\/?/, '').split('/');
    if (a === 'works') return { view: 'works' };
    if (a === 'work') return { view: 'work', id: b || 'new' };
    if (a === 'scope') return { view: 'scope' };
    if (a === 'clients') return { view: 'clients' };
    if (a === 'publish') return { view: 'publish', pane: b === 'history' ? 'history' : 'publish' };
    return { view: 'dashboard' };
  }

  const MODULES = [
    { key: 'home', label: 'Home', icon: 'smart-home', href: '#/', views: ['dashboard'], groups: [
      { items: [{ label: 'Dashboard', icon: 'layout-list', href: '#/', on: (r) => r.view === 'dashboard' }] },
    ] },
    { key: 'works', label: 'Works', icon: 'briefcase', href: '#/works', views: ['works', 'work', 'scope'], groups: [
      { title: 'Projects', items: [
        { label: 'All works', icon: 'briefcase', href: '#/works', on: (r) => r.view === 'works' || (r.view === 'work' && r.id !== 'new') },
        { label: 'New work', icon: 'plus', href: '#/work/new', on: (r) => r.view === 'work' && r.id === 'new' },
      ] },
      { title: 'Master data', items: [{ label: 'Scope list', icon: 'list-check', href: '#/scope', on: (r) => r.view === 'scope' }] },
    ] },
    { key: 'clients', label: 'Clients', icon: 'users', href: '#/clients', views: ['clients'], groups: [
      { title: 'Seen & Trust', items: [{ label: 'Client logos', icon: 'photo', href: '#/clients', on: (r) => r.view === 'clients' }] },
    ] },
    { key: 'publish', label: 'Publish', icon: 'rocket', href: '#/publish', views: ['publish'], groups: [
      { title: 'Website', items: [
        { label: 'Publish site', icon: 'cloud-upload', href: '#/publish', on: (r) => r.view === 'publish' && r.pane === 'publish' },
        { label: 'History', icon: 'history', href: '#/publish/history', on: (r) => r.view === 'publish' && r.pane === 'history' },
      ] },
    ] },
  ];

  /* ---------- Shell ---------- */

  function render() {
    const r = route();
    if (r.view === 'work' && (!EDIT || EDIT.key !== r.id)) EDIT = fromData(r.id);
    if (r.view !== 'work') EDIT = null;

    const main = app.querySelector('#main');
    const keepScroll = main && main.dataset.route === location.hash ? main.scrollTop : 0;
    const view = VIEWS[r.view](r);
    const mod = MODULES.find((m) => m.views.indexOf(r.view) >= 0);
    const pending = DATA.pending.length;
    const initials = who(DATA.me).slice(0, 2).toUpperCase();

    app.className = 'grid h-dvh grid-cols-[72px_minmax(0,1fr)] grid-rows-[minmax(0,1fr)] gap-3 overflow-hidden px-3 py-2.5';
    app.innerHTML = `
      <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded-control focus:bg-ink-900 focus:px-3 focus:py-2 focus:text-white">Skip to content</a>
      <nav class="relative flex min-h-0 flex-col items-center gap-1 overflow-y-auto rounded-panel bg-ink-950 px-1 py-3" aria-label="Modules">
        <a href="#/" aria-label="Up+Above CMS" class="mt-0.5 grid h-9 w-12 place-items-center rounded-control focus-visible:outline-white"><img src="/admin/assets/parvis-logo.svg" alt="" class="h-[30px] w-auto"></a>
        <div class="my-2 h-px w-9 bg-ink-800" role="separator"></div>
        <button type="button" data-action="menu" aria-expanded="false" aria-controls="module-menu" aria-label="Show the module menu" class="mb-1 grid size-9 place-items-center rounded-control text-ink-400 transition-colors duration-150 hover:text-white focus-visible:outline-white min-[1100px]:hidden">${icon('layout-sidebar')}</button>
        ${MODULES.map((m) => `
          <a href="${m.href}" class="rail-link" ${m === mod ? 'aria-current="page"' : ''}>
            ${icon(m.icon)}${m.label}
            ${m.key === 'publish' && pending ? `<span class="absolute right-[15px] top-1.5 size-2 rounded-full bg-danger-bright" aria-hidden="true"></span><span class="sr-only">, ${plural(pending, 'change')} not published</span>` : ''}
          </a>`).join('')}
        <span class="flex-1"></span>
        <button type="button" data-action="account" aria-expanded="false" aria-haspopup="true" aria-controls="account-menu" aria-label="Account menu" class="mt-2 rounded-full p-0.5 focus-visible:outline-white">
          <span class="grid size-8 place-items-center rounded-full bg-ink-200 text-xs font-semibold text-ink-900">${esc(initials)}</span>
        </button>
      </nav>

      <div id="account-menu" hidden class="fixed bottom-3 left-[92px] z-40 w-72 rounded-panel border border-ink-200 bg-white p-1.5 shadow-pop">
        <div class="px-2.5 pb-3 pt-2.5"><p class="text-sm font-medium text-ink-900">${esc(who(DATA.me))}</p><p class="truncate text-[13px] text-ink-500">${esc(DATA.me)}</p></div>
        ${DATA.canSignOut ? `<div class="my-1 h-px bg-ink-150"></div><form method="post" action="/admin/logout"><input type="hidden" name="_token" value="${esc(csrf())}"><button type="submit" class="menu-link !mt-0 h-9 w-full cursor-pointer">${icon('logout')}Sign out</button></form>` : ''}
      </div>

      <div id="scrim" hidden class="fixed inset-0 z-20 bg-ink-950/20 min-[1100px]:hidden" aria-hidden="true"></div>

      <div class="grid min-h-0 min-w-0 grid-rows-[minmax(0,1fr)] overflow-hidden rounded-panel border border-ink-200 bg-white min-[1100px]:grid-cols-[224px_minmax(0,1fr)]">
        <aside id="module-menu" aria-label="Module menu" class="invisible fixed inset-y-2.5 left-24 z-30 flex w-56 -translate-x-4 flex-col overflow-y-auto rounded-panel border border-ink-150 bg-white px-2.5 pt-3 opacity-0 shadow-pop transition-[transform,opacity,visibility] duration-200 ease-out-quart min-[1100px]:visible min-[1100px]:static min-[1100px]:z-auto min-[1100px]:w-auto min-[1100px]:translate-x-0 min-[1100px]:rounded-none min-[1100px]:border-0 min-[1100px]:border-r min-[1100px]:bg-ink-50 min-[1100px]:opacity-100 min-[1100px]:shadow-none">
          ${mod.groups.map((g, i) => `
            <div class="${i ? 'mt-5' : ''}">
              ${g.title ? `<p class="px-2.5 pb-1.5 text-xs font-medium text-ink-500">${g.title}</p>` : ''}
              ${g.items.map((it) => (it.ext
                ? `<a href="${esc(it.ext())}" target="_blank" rel="noopener" class="menu-link">${icon(it.icon)}${it.label}${icon('external-link', 'ml-auto !size-3.5')}</a>`
                : `<a href="${it.href}" class="menu-link" ${it.on(r) ? 'aria-current="page"' : ''}>${icon(it.icon)}${it.label}</a>`)).join('')}
            </div>`).join('')}
          <div class="sticky bottom-0 -mx-2.5 mt-auto bg-white px-5 pb-4 pt-6 min-[1100px]:bg-ink-50"><p class="text-xs text-ink-500">© 2026 · Product owned byParvis</p></div>
        </aside>
        <main id="main" data-route="${esc(location.hash)}" tabindex="-1" class="relative flex min-h-0 min-w-0 flex-col overflow-y-auto focus:outline-none">
          <div class="px-6 pb-10 pt-6 sm:px-8">
            ${view.back ? `<a href="${view.back.href}" class="btn btn-secondary btn-sm mb-3">${icon('chevron-left')}${view.back.label}</a>` : ''}
            <div class="mb-5 flex flex-wrap items-center gap-3">
              <h1 class="text-[22px] font-bold leading-7 tracking-tight text-ink-900">${view.title}</h1>
              ${view.meta ? `<span class="text-sm text-ink-500">${view.meta}</span>` : ''}
              <div class="ml-auto flex flex-wrap items-center gap-2">${view.actions || ''}</div>
            </div>
            ${view.body}
          </div>
        </main>
      </div>`;

    const m2 = app.querySelector('#main');
    if (keepScroll) m2.scrollTop = keepScroll;
    if (view.after) view.after();
  }

  /* ---------- Small pieces ---------- */

  const badge = {
    Visible: `<span class="badge badge-done">${icon('check')}Visible</span>`,
    Draft: '<span class="badge badge-draft">Draft</span>',
    Active: `<span class="badge badge-done">${icon('check')}Active</span>`,
    Hidden: '<span class="badge badge-draft">Hidden</span>',
    Live: `<span class="badge badge-done">${icon('check')}Live</span>`,
    Replaced: '<span class="badge badge-plain">Replaced</span>',
    Failed: `<span class="badge badge-alert">${icon('alert-triangle')}Failed</span>`,
    Created: '<span class="badge badge-accent">New</span>',
    Edited: '<span class="badge badge-plain">Edited</span>',
    Deleted: '<span class="badge badge-draft">Removed</span>',
  };
  const iconBtn = (action, name, label, extra = '', danger = false) =>
    `<button type="button" class="btn-icon ${danger ? 'hover:bg-danger-soft hover:text-danger' : ''}" data-action="${action}" ${extra} aria-label="${esc(label)}">${icon(name)}</button>`;
  const scopeName = (id) => (DATA.scope.find((s) => s.id === id) || {}).name || '';
  const scopeLine = (csv) => String(csv || '').split(',').filter(Boolean).map(scopeName).filter(Boolean).join(', ');
  const pendingFor = (area, id) => DATA.pending.some((p) => p.area === area && p.item_id === id);
  const homeIds = () => DATA.works.filter((w) => w.status === 'Visible' && w.featured).slice(0, 4).map((w) => w.id);
  const emptyState = (title, text, action = '') => `
    <div class="grid place-items-center gap-2 px-5 py-14 text-center">
      <p class="text-sm font-medium text-ink-900">${title}</p>
      <p class="max-w-[340px] text-[13px] leading-5 text-ink-500">${text}</p>${action}
    </div>`;

  function reviewHref(p) {
    if (p.area === 'Works' && p.action !== 'Deleted' && DATA.works.some((w) => w.id === p.item_id)) return `#/work/${p.item_id}`;
    if (p.area === 'Works') return '#/works';
    if (p.area === 'Clients') return '#/clients';
    if (p.area === 'Scope') return '#/scope';
    return '#/';
  }

  function pendingList(limit) {
    const items = limit ? DATA.pending.slice(0, limit) : DATA.pending;
    return `<ul class="divide-y divide-ink-150">${items.map((p) => `
      <li class="flex items-start gap-3 px-5 py-3.5">
        <span class="mt-0.5 w-[72px] shrink-0">${badge[p.action] || ''}</span>
        <span class="min-w-0 flex-1">
          <span class="block truncate text-sm font-medium text-ink-900">${esc(p.item)}</span>
          <span class="block text-[13px] leading-5 text-ink-500">${esc(p.detail)} · ${esc(who(p.by))}, ${esc(ago(p.time).toLowerCase())}</span>
        </span>
        <a href="${reviewHref(p)}" class="btn btn-secondary btn-sm">Review</a>
      </li>`).join('')}</ul>`;
  }

  /* ---------- Screens ---------- */

  const VIEWS = {};

  VIEWS.dashboard = () => {
    const visible = DATA.works.filter((w) => w.status === 'Visible').length;
    const drafts = DATA.works.length - visible;
    const n = DATA.pending.length;
    const stat = (href, label, value, sub) => `
      <a href="${href}" class="card p-5 transition-colors duration-150 hover:border-ink-300">
        <p class="text-[13px] font-medium text-ink-500">${label}</p>
        <p class="mt-2 text-[28px] font-bold leading-8 tabular-nums text-ink-900">${value}</p>
        <p class="mt-1 text-[13px] text-ink-500">${sub}</p>
      </a>`;
    return {
      title: 'Dashboard',
      meta: new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
      actions: `<a href="#/publish" class="btn ${n ? 'btn-primary' : 'btn-secondary'}">${icon('cloud-upload')}${n ? `Publish ${plural(n, 'change')}` : 'Nothing to publish'}</a>`,
      body: `
        <div class="grid gap-4 sm:grid-cols-3">
          ${stat('#/publish', 'Waiting to publish', n, n ? 'Not on the website yet' : 'All published')}
          ${stat('#/works', 'Works visible', visible, drafts ? plural(drafts, 'draft') : 'No drafts')}
          ${stat('#/clients', 'Client logos', DATA.clients.length, 'On the home page')}
        </div>
        <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
          <section class="card">
            <div class="card-head">
              <h2 class="card-title">Not published yet</h2>
              ${n ? `<span class="badge badge-wait ml-1">${icon('clock')}${plural(n, 'change')}</span><a href="#/publish" class="btn btn-secondary btn-sm ml-auto">Review all</a>` : `<span class="badge badge-done ml-1">${icon('check')}Up to date</span>`}
            </div>
            ${n ? pendingList(5) : emptyState('Nothing waiting', 'Everything is published.')}
          </section>
          <section class="card">
            <div class="card-head"><h2 class="card-title">Add something</h2></div>
            <div class="card-body grid gap-2">
              <a href="#/work/new" class="menu-link !mt-0 h-10 border border-ink-200 bg-white hover:bg-ink-50">${icon('plus')}New work</a>
              <a href="#/clients" class="menu-link !mt-0 h-10 border border-ink-200 bg-white hover:bg-ink-50">${icon('photo-plus')}New client logo</a>
            </div>
          </section>
        </div>
        <section class="card mt-6">
          <div class="card-head"><h2 class="card-title">Recent changes</h2></div>
          ${DATA.changes.length ? `
          <div class="tablewrap !rounded-none !border-0">
            <table class="t">
              <thead><tr><th>What changed</th><th>Where</th><th>By</th><th class="num">When</th></tr></thead>
              <tbody>${DATA.changes.slice(0, 8).map((c) => `
                <tr><td class="font-medium text-ink-900">${esc(c.detail || c.action)}</td><td class="nowrap">${esc(c.area)} · ${esc(c.item)}</td><td>${esc(who(c.by))}</td><td class="num nowrap">${esc(fmt(c.time))}</td></tr>`).join('')}
              </tbody>
            </table>
          </div>` : emptyState('No changes yet', 'Your edits show here.')}
        </section>`,
    };
  };

  /* Works: the table is drawn separately so typing in the search box never loses focus. */
  function worksRows() {
    const q = UI.query.trim().toLowerCase();
    const filtered = UI.filter !== 'All' || q;
    const home = homeIds();
    const list = DATA.works.filter((w) => (UI.filter === 'All' || w.status === UI.filter)
      && (!q || `${plain(w.title)} ${w.client}`.toLowerCase().indexOf(q) >= 0));
    if (!list.length) {
      return `<tr><td colspan="7">${DATA.works.length ? emptyState('No works match', 'Try another search or filter.') : emptyState('No works yet', 'Add your first work.', `<a href="#/work/new" class="btn btn-primary mt-2">${icon('plus')}New work</a>`)}</td></tr>`;
    }
    return list.map((w) => {
      const n = DATA.works.indexOf(w) + 1;
      return `
      <tr>
        <td class="text-center text-[13px] tabular-nums text-ink-400">${n}</td>
        <td>
          <span class="flex items-center gap-3">
            <span class="thumb">${pic(w.cover, 'h-full w-full object-cover') || icon('photo')}</span>
            <span class="min-w-0">
              <a href="#/work/${esc(w.id)}" class="cell-title block truncate">${esc(plain(w.title))}</a>
              <span class="block truncate text-[13px] text-ink-500">${esc(scopeLine(w.scope)) || 'No scope yet'}</span>
            </span>
          </span>
        </td>
        <td class="truncate" title="${esc(w.client)}">${esc(w.client) || '<span class="text-ink-400">—</span>'}</td>
        <td class="num">${esc(w.year) || '<span class="text-ink-400">—</span>'}</td>
        <td>${home.indexOf(w.id) >= 0 ? `<span class="badge badge-accent">${icon('star')}Shown</span>` : w.featured ? '<span class="badge badge-plain">Featured</span>' : '<span class="text-[13px] text-ink-400">—</span>'}</td>
        <td><span class="flex flex-wrap items-center gap-1.5">${badge[w.status] || ''}${pendingFor('Works', w.id) ? `<span class="badge badge-wait">${icon('clock')}Not published</span>` : ''}</span></td>
        <td>
          <span class="rowact">
            ${filtered ? '' : iconBtn('work-move', 'arrow-up', `Move ${plain(w.title)} up`, `data-id="${esc(w.id)}" data-dir="up" ${n === 1 ? 'disabled' : ''}`)}
            ${filtered ? '' : iconBtn('work-move', 'arrow-down', `Move ${plain(w.title)} down`, `data-id="${esc(w.id)}" data-dir="down" ${n === DATA.works.length ? 'disabled' : ''}`)}
            <a href="#/work/${esc(w.id)}" class="btn-icon" aria-label="Edit ${esc(plain(w.title))}">${icon('pencil')}</a>
            ${iconBtn('work-delete', 'trash', `Delete ${plain(w.title)}`, `data-id="${esc(w.id)}"`, true)}
          </span>
        </td>
      </tr>`;
    }).join('');
  }

  VIEWS.works = () => {
    const visible = DATA.works.filter((w) => w.status === 'Visible').length;
    return {
      title: 'Works',
      meta: `${plural(DATA.works.length, 'project')} · ${visible} visible`,
      actions: `<a href="#/work/new" class="btn btn-primary">${icon('plus')}New work</a>`,
      body: `
        <div class="mb-4 flex flex-wrap items-center gap-3">
          <div class="relative w-full sm:w-80">
            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-400">${icon('search')}</span>
            <label for="q" class="sr-only">Search works</label>
            <input id="q" type="search" class="input pl-9" placeholder="Search by title or client" value="${esc(UI.query)}">
          </div>
          <div class="seg" role="group" aria-label="Filter by status">
            ${['All', 'Visible', 'Draft'].map((f) => `<button type="button" data-action="works-filter" data-value="${f}" aria-pressed="${UI.filter === f}">${f}</button>`).join('')}
          </div>
          <p class="ml-auto text-[13px] text-ink-500">The home page shows the first 4 marked works.</p>
        </div>
        <div class="tablewrap">
          <table class="t table-fixed min-w-[980px]">
            <thead><tr><th class="w-[46px] text-center">No.</th><th>Work</th><th class="w-[180px]">Client</th><th class="w-[80px] num">Year</th><th class="w-[112px]">Home page</th><th class="w-[190px]">Status</th><th class="w-[148px]"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody id="works-rows">${worksRows()}</tbody>
          </table>
        </div>
        <p class="mt-3 text-[13px] text-ink-500">Same order as the website. Drafts stay hidden.${UI.filter !== 'All' || UI.query ? ' Show all to reorder.' : ''}</p>`,
      after() {
        const q = app.querySelector('#q');
        q.addEventListener('input', () => {
          UI.query = q.value;
          app.querySelector('#works-rows').innerHTML = worksRows();
        });
      },
    };
  };

  /* ---------- Work editor ---------- */

  /* What saving would send. Save is offered only when this differs from the saved work. */
  const payload = (e) => ({
    id: e.id, title: e.title, slug: e.slug, client: e.client, year: e.year, info: e.info,
    scope: e.scope, result: e.result, link_url: e.link_url, link_label: e.link_label, cover: e.cover, status: e.status, featured: e.featured,
    gallery: e.gallery.map((g) => ({ id: g.id || '', image: g.image, width: g.width })),
  });
  const changed = () => !!EDIT && !EDIT.missing && JSON.stringify(payload(EDIT)) !== EDIT.saved;
  const canSave = () => changed() && !UI.saving && !UI.uploading;

  function fromData(key) {
    const open = (work) => ({ ...work, saved: JSON.stringify(payload(work)) });
    if (key === 'new') {
      return open({ key, id: '', title: '', slug: '', client: '', year: '', info: '', scope: [], result: '', link_url: '', link_label: '', cover: '', status: 'Draft', featured: false, gallery: [], slugTouched: false });
    }
    const w = DATA.works.find((x) => x.id === key);
    if (!w) return { key, missing: true };
    return open({
      key, id: w.id, title: w.title, slug: w.slug, client: w.client, year: String(w.year || ''), info: w.info,
      scope: String(w.scope || '').split(',').filter(Boolean), result: w.result, link_url: w.link_url || '', link_label: w.link_label || '', cover: w.cover,
      status: w.status === 'Draft' ? 'Draft' : 'Visible', featured: !!w.featured,
      gallery: DATA.gallery.filter((g) => g.work_id === w.id).map((g) => ({ id: g.id, image: g.image, width: g.width === 'Wide' ? 'Wide' : 'Narrow' })),
      slugTouched: true,
    });
  }

  /* Copies what is typed into the form back into EDIT before anything redraws it. */
  function syncEditor() {
    const f = app.querySelector('#work');
    if (!f || !EDIT) return;
    ['title', 'slug', 'client', 'year', 'info', 'result', 'link_url', 'link_label'].forEach((k) => { if (f.elements[k]) EDIT[k] = f.elements[k].value; });
    EDIT.scope = DATA.scope.map((s) => s.id).filter((id) => { const c = f.querySelector(`[data-scope="${id}"]`); return c && c.checked; });
    if (f.elements.featured) EDIT.featured = f.elements.featured.checked;
  }

  const scopePreview = () => {
    const names = DATA.scope.filter((s) => EDIT.scope.indexOf(s.id) >= 0).map((s) => s.name);
    return names.length ? esc(names.join(' · ')) : '<span class="text-ink-400">None picked, so the page shows no scope.</span>';
  };

  VIEWS.work = (r) => {
    if (EDIT.missing) {
      return { title: 'Work not found', back: { href: '#/works', label: 'Works' }, body: `<div class="card">${emptyState('This work doesn\'t exist', 'It may have been deleted.')}</div>` };
    }
    const e = EDIT;
    const isNew = !e.id;
    const onSite = !isNew && !pendingFor('Works', e.id);
    const picks = DATA.scope.filter((s) => s.status !== 'Hidden' || e.scope.indexOf(s.id) >= 0);
    const free = MAX_GALLERY - e.gallery.length;
    const busy = UI.saving || UI.uploading > 0;
    const accept = [...TYPES.work, ...VIDEO_TYPES, '.mov'].join(',');
    const spinner = icon('loader-2', 'animate-spin !size-6');

    return {
      title: isNew ? 'New work' : esc(plain(e.title) || 'Untitled'),
      meta: isNew ? 'Not saved yet' : (pendingFor('Works', e.id) ? 'Saved · not published' : 'Saved · on the website'),
      back: { href: '#/works', label: 'Works' },
      actions: `<button type="button" class="btn btn-primary" data-action="save" ${canSave() ? '' : 'disabled'}>${icon(UI.saving ? 'loader-2' : 'check', UI.saving ? 'animate-spin' : '')}${UI.saving ? 'Saving…' : isNew ? 'Create work' : 'Save'}</button>`,
      body: `
        <form id="work" class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_320px] xl:items-start" novalidate>
          <div class="grid gap-6">
            <p class="-mb-2 text-[13px] text-ink-500" id="required-note">Fields marked <span class="req">*</span> are required.</p>

            <section class="card">
              <div class="card-head"><h2 class="card-title">Project</h2><span class="ml-auto text-[13px] text-ink-500">Title and address</span></div>
              <div class="card-body grid gap-5">
                <div>
                  <label class="label" for="f-title">Title${REQ}</label>
                  <input id="f-title" maxlength="${LIMITS.title}" aria-describedby="f-title-help" name="title" class="input" value="${esc(e.title)}" placeholder="*IFFINA+* 2025">
                  <p class="hint" id="f-title-help">Use *asterisks* for <span class="font-bold">bold</span> words. Max ${LIMITS.title} characters.</p>
                </div>
                <div>
                  <label class="label" for="f-slug">Web address${REQ}</label>
                  <div class="flex items-center gap-2">
                    <span class="shrink-0 text-sm text-ink-500">upandabove.id/work/</span>
                    <input id="f-slug" maxlength="${LIMITS.slug}" aria-describedby="f-slug-help" name="slug" class="input" value="${esc(e.slug)}" placeholder="made from the title">
                  </div>
                  <p class="hint" id="f-slug-help">${isNew ? 'Filled from the title.' : 'Changing it breaks old links.'} Max ${LIMITS.slug} characters.</p>
                </div>
              </div>
            </section>

            <section class="card">
              <div class="card-head"><h2 class="card-title" id="cover-title">Cover image or video${REQ}</h2><span class="ml-auto text-[13px] text-ink-500">Works and home page</span></div>
              <div class="card-body">
                <div class="flex flex-wrap items-center gap-4">
                  <span id="cover-media" class="relative grid h-[108px] w-[192px] place-items-center overflow-hidden rounded-card border border-ink-150 bg-ink-100 text-ink-400">${UI.uploading && UI.uploadTo === 'cover' ? spinner : preview(e.cover, 'h-full w-full object-cover') || icon('photo')}</span>
                  <div class="grid gap-2">
                    <p class="text-sm font-medium text-ink-900">${e.cover ? (isUpload(e.cover) ? (videoInfo(e.cover) ? 'Uploaded video' : 'Uploaded image') : esc(e.cover.split('/').pop())) : 'No cover yet'}</p>
                    ${UI.uploading && UI.uploadTo === 'cover' ? `<p id="cover-status" class="text-[13px] font-medium text-ink-700" aria-live="polite" data-upload-status>${esc(UI.uploadText)}</p>` : ''}
                    <p class="text-[13px] text-ink-500" id="cover-help">Image: JPG, PNG, WebP, SVG, max 5 MB. Best 1600 × 1550 px.<br>Video: MP4, MOV, WebM, max 50 MB and ${MAX_SECONDS} s, no sound. Best 1080 × 1080 px.</p>
                    <div class="flex gap-2">
                      <button type="button" class="btn btn-secondary btn-sm" data-action="cover-pick" ${busy ? 'disabled' : ''}>${icon('upload')}${e.cover ? 'Replace' : 'Upload'}</button>
                      ${e.cover ? '<button type="button" class="btn btn-danger-soft btn-sm" data-action="cover-remove">Remove</button>' : ''}
                    </div>
                  </div>
                </div>
                <p class="hint">Not repeated in the gallery.</p>
                <input type="file" id="cover-file" accept="${accept}" hidden>
              </div>
            </section>

            <section class="card">
              <div class="card-head"><h2 class="card-title">Content</h2><span class="badge badge-plain ml-1">Left column</span><span class="ml-auto text-[13px] text-ink-500">Text only</span></div>
              <div class="card-body grid gap-5">
                <div>
                  <label class="label" for="f-info">About the work${REQ}</label>
                  <textarea id="f-info" maxlength="${LIMITS.info}" aria-describedby="f-info-help" name="info" class="input" rows="3">${esc(e.info)}</textarea>
                  <p class="hint" id="f-info-help">What was done, in 40–60 words. Max ${LIMITS.info} characters.</p>
                </div>
                <fieldset>
                  <legend class="label" id="scope-label">Scope${REQ}</legend>
                  <div class="rounded-card border border-ink-200">
                    <div class="grid gap-0.5 p-2 sm:grid-cols-2">
                      ${picks.length ? picks.map((s) => `
                        <label class="flex items-start gap-2.5 rounded-control px-2 py-1.5 transition-colors duration-150 hover:bg-ink-50">
                          <input type="checkbox" class="check mt-0.5" data-scope="${esc(s.id)}" ${e.scope.indexOf(s.id) >= 0 ? 'checked' : ''}>
                          <span class="text-sm text-ink-700">${esc(s.name)}${s.status === 'Hidden' ? ' <span class="text-ink-400">· hidden</span>' : ''}</span>
                        </label>`).join('') : '<p class="px-2 py-1.5 text-[13px] text-ink-500">The scope list is empty.</p>'}
                    </div>
                    <div class="flex flex-wrap items-center gap-2 border-t border-ink-150 bg-ink-50 px-3 py-2.5">
                      <span class="text-[13px] tabular-nums text-ink-500"><span id="scope-count">${e.scope.length}</span> selected</span>
                      <a href="#/scope" class="btn btn-ghost btn-sm ml-auto">Edit the scope list</a>
                    </div>
                  </div>
                  <p class="hint">Shown on the page in this order:</p>
                  <p class="mt-1.5 text-[13px] leading-5 text-ink-900" id="scope-preview">${scopePreview()}</p>
                </fieldset>
                <div class="grid gap-5 sm:grid-cols-2">
                  <div><label class="label" for="f-client">Client${REQ}</label><input id="f-client" maxlength="${LIMITS.client}" aria-describedby="f-client-help" name="client" class="input" value="${esc(e.client)}"><p class="hint" id="f-client-help">Max ${LIMITS.client} characters.</p></div>
                  <div><label class="label" for="f-year">Year</label><input id="f-year" maxlength="${LIMITS.year}" aria-describedby="f-year-help" name="year" class="input" inputmode="numeric" value="${esc(e.year)}"><p class="hint" id="f-year-help">E.g. 2025 or 2024–2025. Max ${LIMITS.year} characters.</p></div>
                </div>
                <div>
                  <label class="label" for="f-result">Result</label>
                  <input id="f-result" maxlength="${LIMITS.result}" aria-describedby="f-result-help" name="result" class="input" value="${esc(e.result)}" placeholder="15,000+ visitors">
                  <p class="hint" id="f-result-help">Optional. One short line. Max ${LIMITS.result} characters.</p>
                </div>
                <div class="grid gap-5 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                  <div>
                    <label class="label" for="f-link_url">Website link</label>
                    <input id="f-link_url" maxlength="${LIMITS.link}" aria-describedby="f-link_url-help" name="link_url" type="url" class="input" value="${esc(e.link_url)}" placeholder="https://example.com">
                    <p class="hint" id="f-link_url-help">Optional. E.g. https://example.com. Opens in a new tab.</p>
                  </div>
                  <div>
                    <label class="label" for="f-link_label">Button text</label>
                    <input id="f-link_label" maxlength="${LIMITS.label}" aria-describedby="f-link_label-help" name="link_label" class="input" value="${esc(e.link_label)}" placeholder="Visit website">
                    <p class="hint" id="f-link_label-help">Empty shows “Visit website”. Max ${LIMITS.label} characters.</p>
                  </div>
                </div>
              </div>
            </section>

            <section class="card">
              <div class="card-head"><h2 class="card-title" id="gallery-title">Gallery${REQ}</h2><span class="badge badge-plain ml-1">Right column</span><span class="ml-auto text-[13px] tabular-nums text-ink-500">${e.gallery.length} of ${MAX_GALLERY} used</span></div>
              <div class="card-body">
                <p class="mb-2 text-[13px] leading-5 text-ink-500">Same order and width as the page. Wide fills a row; two Narrow share one.</p>
                <p class="mb-4 text-[13px] leading-5 text-ink-500" id="gallery-help">Image: JPG, PNG, WebP, SVG, max 5 MB.<br>Wide 2000 × 1500 px, narrow 1200 × 1500 px.<br>Video: MP4, MOV, WebM, max 50 MB and ${MAX_SECONDS} s, no sound.<br>Wide 1920 × 1440 px, narrow 1080 × 1350 px.</p>
                <div class="grid gap-3 sm:grid-cols-2">
                  ${e.gallery.map((g, i) => `
                    <figure class="card overflow-hidden ${g.width === 'Wide' ? 'sm:col-span-2' : ''}">
                      <div class="relative grid h-28 place-items-center overflow-hidden bg-ink-100 text-ink-400">${preview(g.image, 'h-full w-full object-cover')}</div>
                      <figcaption class="flex flex-wrap items-center gap-2 border-t border-ink-150 px-3 py-2.5">
                        <span class="w-full min-w-0 truncate text-sm font-medium text-ink-900">${isUpload(g.image) ? `${videoInfo(g.image) ? 'Video' : 'Image'} ${i + 1}` : esc(g.image.split('/').pop())}</span>
                        <span class="seg" role="group" aria-label="Width of item ${i + 1}">
                          <button type="button" data-action="gal-width" data-i="${i}" data-value="Wide" aria-pressed="${g.width === 'Wide'}">Wide</button>
                          <button type="button" data-action="gal-width" data-i="${i}" data-value="Narrow" aria-pressed="${g.width !== 'Wide'}">Narrow</button>
                        </span>
                        <span class="ml-auto flex gap-1">
                          ${iconBtn('gal-move', 'arrow-up', 'Move earlier', `data-i="${i}" data-dir="-1" ${i === 0 ? 'disabled' : ''}`)}
                          ${iconBtn('gal-move', 'arrow-down', 'Move later', `data-i="${i}" data-dir="1" ${i === e.gallery.length - 1 ? 'disabled' : ''}`)}
                          ${iconBtn('gal-remove', 'trash', videoInfo(g.image) ? 'Remove video' : 'Remove image', `data-i="${i}"`, true)}
                        </span>
                      </figcaption>
                    </figure>`).join('')}
                  ${UI.uploading && UI.uploadTo === 'gallery' ? `<div class="drop min-h-[172px] sm:col-span-2" aria-live="polite">${spinner}<span class="font-medium text-ink-700" data-upload-status>${esc(UI.uploadText)}</span><span>${plural(UI.uploading, 'file')} to go</span></div>` : ''}
                  ${free > 0 && !UI.uploading ? `
                    <button type="button" class="drop min-h-[172px] sm:col-span-2" data-action="gal-pick" ${busy ? 'disabled' : ''}>
                      ${icon('photo-plus', '!size-6 text-ink-400')}
                      <span class="font-medium text-ink-700">Add images or videos</span>
                      <span>${plural(free, 'slot')} free</span>
                    </button>` : ''}
                </div>
                <input type="file" id="gal-file" accept="${accept}" multiple hidden>
              </div>
            </section>
          </div>

          <aside class="grid gap-6">
            <section class="card">
              <div class="card-head"><h2 class="card-title">Visibility</h2></div>
              <div class="card-body grid gap-4">
                <div>
                  <span class="label">Status</span>
                  <div class="seg w-full" role="group" aria-label="Status">
                    ${['Draft', 'Visible'].map((s) => `<button type="button" class="flex-1" data-action="status" data-value="${s}" aria-pressed="${e.status === s}">${s}</button>`).join('')}
                  </div>
                  <p class="hint">Drafts are not shown on the website.</p>
                </div>
                <div class="h-px bg-ink-150"></div>
                <label class="flex items-start gap-2.5">
                  <input type="checkbox" name="featured" class="check mt-0.5" ${e.featured ? 'checked' : ''}>
                  <span><span class="block text-sm font-medium text-ink-900">Show on the home page</span><span class="block text-[13px] text-ink-500">Shows the first 4 marked works.</span></span>
                </label>
              </div>
            </section>

            <section class="card">
              <div class="card-head"><h2 class="card-title">This page holds</h2></div>
              <div class="card-body grid gap-3 text-sm">
                <div class="flex items-center justify-between gap-3"><span class="text-ink-600">Scope items</span><span class="tabular-nums text-ink-900" id="holds-scope">${e.scope.length}</span></div>
                <div class="h-px bg-ink-150"></div>
                <div class="flex items-center justify-between gap-3"><span class="text-ink-600">Result</span><span class="text-ink-900">${e.result ? 'Set' : 'Empty'}</span></div>
                <div class="h-px bg-ink-150"></div>
                <div class="flex items-center justify-between gap-3"><span class="text-ink-600">Gallery items</span><span class="tabular-nums text-ink-900">${e.gallery.length} of ${MAX_GALLERY}</span></div>
              </div>
            </section>

            <section class="card">
              <div class="card-head"><h2 class="card-title">On the website</h2></div>
              <div class="card-body grid gap-3">
                <div class="flex items-center justify-between gap-3">
                  <span class="text-sm text-ink-600">Live version</span>
                  ${isNew ? '<span class="badge badge-draft">Not on the website</span>' : onSite ? `<span class="badge badge-done">${icon('check')}Up to date</span>` : `<span class="badge badge-wait">${icon('clock')}Behind</span>`}
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="text-sm text-ink-600">Last publish</span>
                  <span class="text-sm tabular-nums text-ink-900">${esc(fmt(DATA.lastPublish && DATA.lastPublish.time))}</span>
                </div>
                <a href="#/publish" class="btn btn-secondary mt-1 w-full">${icon('cloud-upload')}Go to publish</a>
              </div>
            </section>

            ${isNew ? '' : `
            <section class="card border-danger/30">
              <div class="card-body flex items-center gap-3">
                <span class="text-danger">${icon('alert-triangle')}</span>
                <p class="flex-1 text-[13px] leading-5 text-ink-600">Removes the work and its page.</p>
                <button type="button" class="btn btn-danger-soft btn-sm" data-action="work-delete" data-id="${esc(e.id)}">Delete</button>
              </div>
            </section>`}
          </aside>
        </form>`,
      after() {
        const f = app.querySelector('#work');
        f.addEventListener('input', (ev) => {
          syncEditor();
          if (ev.target.name === 'slug') EDIT.slugTouched = true;
          if (ev.target.name === 'title' && !EDIT.id && !EDIT.slugTouched) {
            EDIT.slug = slugify(EDIT.title);
            f.elements.slug.value = EDIT.slug;
          }
          if (ev.target.dataset.scope !== undefined) {
            app.querySelector('#scope-preview').innerHTML = scopePreview();
            app.querySelector('#scope-count').textContent = EDIT.scope.length;
            app.querySelector('#holds-scope').textContent = EDIT.scope.length;
          }
          app.querySelector('[data-action="save"]').disabled = !canSave(); // typing doesn't redraw the page
        });
        f.addEventListener('submit', (ev) => ev.preventDefault());
        app.querySelector('#cover-file').addEventListener('change', (ev) => uploadCover(ev.target.files[0]));
        app.querySelector('#gal-file').addEventListener('change', (ev) => uploadGallery([...ev.target.files]));
      },
    };
  };

  const LEFT = 'The upload finished after you left that work, so it wasn\'t added.';

  /* Redraws the editor if it is still the work the upload belongs to. */
  function uploadDone() {
    UI.uploading = 0;
    UI.uploadTo = UI.uploadText = '';
    syncEditor();
    render();
  }

  async function uploadCover(file) {
    if (!file) return;
    syncEditor();
    const work = EDIT;
    Object.assign(UI, { uploading: 1, uploadTo: 'cover', uploadText: 'Uploading…' });
    render();
    try {
      const res = await upload(file, 'work');
      if (EDIT !== work) flash(LEFT, 'error');
      else {
        work.cover = res.id;
        flash(res.seconds ? `Video ready: ${megabytes(res.bytes)} (was ${megabytes(file.size)}). Save to keep it.` : 'Cover uploaded. Save to keep it.');
      }
    } catch (e) {
      flash(message(e), 'error');
    }
    uploadDone();
  }

  async function uploadGallery(files) {
    syncEditor();
    const work = EDIT;
    const room = MAX_GALLERY - work.gallery.length;
    const take = files.slice(0, room);
    if (!take.length) return;
    let failed = 0;
    for (let i = 0; i < take.length; i++) {
      Object.assign(UI, { uploading: take.length - i, uploadTo: 'gallery', uploadText: `Uploading ${take[i].name}…` });
      syncEditor();
      render();
      try {
        const res = await upload(take[i], 'work');
        if (EDIT !== work) {
          flash(LEFT, 'error');
          uploadDone();
          return;
        }
        work.gallery.push({ image: res.id, width: 'Narrow' });
      } catch (e) {
        failed++;
        flash(message(e), 'error');
      }
    }
    uploadDone();
    const done = take.length - failed;
    if (files.length > room) flash(`Only ${plural(room, 'file')} fit, so the rest were left out.`, 'error');
    else if (done && !failed) flash(`${plural(done, 'file')} added. Save to keep ${done === 1 ? 'it' : 'them'}.`);
  }

  async function saveWork() {
    syncEditor();
    const missing = REQUIRED.filter(([, , filled]) => !filled(EDIT));
    if (missing.length) {
      flash(`Fill in the required fields: ${missing.map(([name]) => name).join(', ')}.`, 'error');
      app.querySelector(missing[0][1])?.focus();
      return;
    }
    UI.saving = true;
    render();
    try {
      const res = await api('saveWork', payload(EDIT));
      DATA = res.data;
      const wasNew = !EDIT.id;
      EDIT = fromData(res.id);
      UI.saving = false;
      flash(wasNew ? 'Work created. Publish to put it on the website.' : 'Saved. Publish to update the website.');
      if (wasNew) location.hash = `#/work/${res.id}`;
      else render();
    } catch (e) {
      UI.saving = false;
      render();
      flash(message(e), 'error');
    }
  }

  /* ---------- Scope list ---------- */

  VIEWS.scope = () => {
    const used = (id) => DATA.works.filter((w) => String(w.scope).split(',').indexOf(id) >= 0).length;
    const inUse = DATA.scope.filter((s) => used(s.id)).length;
    const hidden = DATA.scope.filter((s) => s.status === 'Hidden').length;
    return {
      title: 'Scope list',
      meta: `${plural(DATA.scope.length, 'item')} · ${inUse} in use${hidden ? ` · ${hidden} hidden` : ''}`,
      body: `
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_320px] xl:items-start">
          <section class="card">
            <div class="card-head"><h2 class="card-title">Scope items</h2><span class="ml-auto text-[13px] text-ink-500">Same order as the page</span></div>
            ${DATA.scope.length ? `
            <div class="tablewrap !rounded-none !border-0">
              <table class="t">
                <thead><tr><th class="w-[46px] text-center">No.</th><th>Scope</th><th class="w-[108px] num">Used by</th><th class="w-[116px]">Status</th><th class="w-[176px]"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>${DATA.scope.map((s, i) => {
                  const n = used(s.id);
                  return `
                  <tr>
                    <td class="text-center text-[13px] tabular-nums text-ink-400">${i + 1}</td>
                    <td class="font-medium ${s.status === 'Hidden' ? 'text-ink-500' : 'text-ink-900'}">${esc(s.name)}</td>
                    <td class="num ${n ? '' : 'text-ink-400'}">${n ? plural(n, 'work') : 'Not used'}</td>
                    <td>${badge[s.status] || ''}</td>
                    <td>
                      <span class="rowact">
                        ${iconBtn('scope-move', 'arrow-up', `Move ${s.name} up`, `data-id="${esc(s.id)}" data-dir="up" ${i === 0 ? 'disabled' : ''}`)}
                        ${iconBtn('scope-move', 'arrow-down', `Move ${s.name} down`, `data-id="${esc(s.id)}" data-dir="down" ${i === DATA.scope.length - 1 ? 'disabled' : ''}`)}
                        ${iconBtn('scope-rename', 'pencil', `Rename ${s.name}`, `data-id="${esc(s.id)}"`)}
                        ${iconBtn('scope-toggle', s.status === 'Hidden' ? 'eye' : 'eye-off', s.status === 'Hidden' ? `Show ${s.name} again` : `Hide ${s.name}`, `data-id="${esc(s.id)}"`)}
                        ${n ? '' : iconBtn('scope-delete', 'trash', `Delete ${s.name}`, `data-id="${esc(s.id)}"`, true)}
                      </span>
                    </td>
                  </tr>`;
                }).join('')}</tbody>
              </table>
            </div>` : emptyState('The list is empty', 'Add your first service.')}
            <form id="scope-add" class="flex flex-wrap items-center gap-2 border-t border-ink-150 px-5 py-4">
              <label class="sr-only" for="new-scope">New scope item</label>
              <input id="new-scope" class="input w-full sm:w-80" placeholder="Content Production" maxlength="${LIMITS.name}" aria-describedby="new-scope-help">
              <button type="submit" class="btn btn-secondary">${icon('plus')}Add</button>
              <p class="ml-auto text-[13px] text-ink-500" id="new-scope-help">As shown on the website. Max ${LIMITS.name} characters.</p>
            </form>
          </section>
          <aside class="grid gap-6">
            <section class="card">
              <div class="card-head"><h2 class="card-title">How this list works</h2></div>
              <div class="card-body grid gap-3 text-[13px] leading-5 text-ink-600">
                <p>Works pick their scope from this list.</p>
                <p>Renaming an item updates every work.</p>
              </div>
            </section>
            <section class="card">
              <div class="card-head"><h2 class="card-title">Hiding and deleting</h2></div>
              <div class="card-body grid gap-3 text-[13px] leading-5 text-ink-600">
                <p><span class="font-medium text-ink-900">Hidden</span> items stay on works but can't be picked.</p>
                <p>Only unused items can be deleted.</p>
              </div>
            </section>
          </aside>
        </div>`,
      after() {
        app.querySelector('#scope-add').addEventListener('submit', async (ev) => {
          ev.preventDefault();
          const input = app.querySelector('#new-scope');
          const name = input.value.trim();
          if (!name) { input.focus(); return; }
          await run('addScope', [name], `"${name}" added. Works can pick it now.`);
        });
      },
    };
  };

  /* ---------- Client logos ---------- */

  VIEWS.clients = () => ({
    title: 'Client logos',
    meta: `${plural(DATA.clients.length, 'logo')} on the home page`,
    actions: `<button type="button" class="btn btn-primary" data-action="client-pick">${icon('plus')}Add logo</button>`,
    body: `
      <p class="mb-2 text-[13px] text-ink-500">Same order as the website. A white SVG looks best.</p>
      <p class="mb-4 text-[13px] text-ink-500" id="logo-help">SVG, or transparent PNG or WebP at least 80 px tall. Max 5 MB.</p>
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
        ${DATA.clients.map((c, i) => `
          <article class="card overflow-hidden">
            <div class="grid h-[104px] place-items-center overflow-hidden bg-ink-950 px-6">${pic(c.logo, 'h-6 w-auto max-w-full opacity-80', c.name)}</div>
            <div class="flex items-center gap-2 px-4 py-3">
              <span class="min-w-0"><span class="block truncate text-sm font-medium text-ink-900">${esc(c.name)}</span><span class="block text-[13px] tabular-nums text-ink-500">No. ${i + 1}</span></span>
              <span class="ml-auto flex gap-1">
                ${iconBtn('client-move', 'arrow-up', `Move ${c.name} earlier`, `data-id="${esc(c.id)}" data-dir="up" ${i === 0 ? 'disabled' : ''}`)}
                ${iconBtn('client-move', 'arrow-down', `Move ${c.name} later`, `data-id="${esc(c.id)}" data-dir="down" ${i === DATA.clients.length - 1 ? 'disabled' : ''}`)}
                ${iconBtn('client-rename', 'pencil', `Rename ${c.name}`, `data-id="${esc(c.id)}"`)}
                ${iconBtn('client-replace', 'upload', `Replace the file of ${c.name}`, `data-id="${esc(c.id)}"`)}
                ${iconBtn('client-delete', 'trash', `Remove ${c.name}`, `data-id="${esc(c.id)}"`, true)}
              </span>
            </div>
          </article>`).join('')}
        ${UI.uploading ? `<div class="drop min-h-[172px]">${icon('loader-2', 'animate-spin !size-6')}<span class="font-medium text-ink-700">Uploading…</span></div>` : `
        <button type="button" class="drop h-full min-h-[172px]" data-action="client-pick">
          ${icon('photo-plus', '!size-6 text-ink-400')}
          <span class="font-medium text-ink-700">Add a logo</span>
          <span>SVG, PNG, WebP · max 5 MB</span>
        </button>`}
      </div>
      <input type="file" id="client-file" accept="${TYPES.client.join(',')}" hidden>
      <input type="file" id="client-replace-file" accept="${TYPES.client.join(',')}" hidden>`,
    after() {
      app.querySelector('#client-file').addEventListener('change', (ev) => addClient(ev.target.files[0]));
      app.querySelector('#client-replace-file').addEventListener('change', (ev) => replaceLogo(ev.target.files[0]));
    },
  });

  async function addClient(file) {
    if (!file) return;
    const why = refusal(file, 'client'); // said before a name is asked for
    if (why) { flash(why, 'error'); return; }
    const guess = file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
    const name = await dialog({ title: 'Add a client logo', text: 'The name is not visible on the website.', field: 'Client name', value: guess.slice(0, LIMITS.name), ok: 'Add logo' });
    if (!name) return;
    UI.uploading = 1;
    render();
    try {
      const res = await upload(file, 'client');
      UI.uploading = 0;
      await run('addClient', [name, res.id], `${name} added. Publish to show it.`);
    } catch (e) {
      UI.uploading = 0;
      render();
      flash(message(e), 'error');
    }
  }

  async function replaceLogo(file) {
    const id = UI.replacing;
    if (!file || !id) return;
    UI.uploading = 1;
    render();
    try {
      const res = await upload(file, 'client');
      UI.uploading = 0;
      await run('replaceClientLogo', [id, res.id], 'Logo replaced. Publish to update the website.');
    } catch (e) {
      UI.uploading = 0;
      render();
      flash(message(e), 'error');
    }
  }

  /* ---------- Publish ---------- */

  /* The website shows a publish within seconds. This notice says so while it happens, then that it
     should be done. */
  const BUILD_MS = 5 * 1000;
  const NOTICE_MS = 5 * 60 * 1000;

  function buildPhase() {
    const p = DATA && DATA.lastPublish;
    const t0 = UI.publishedAt || (p ? Date.parse(p.time) : 0);
    if (!t0 || !p || !p.commit || p.commit === 'no change') return { name: '' };
    const age = Math.max(0, Date.now() - t0);
    if (age < BUILD_MS) return { name: 'building' };
    return { name: age < NOTICE_MS ? 'done' : '' };
  }

  function buildNotice(phase = buildPhase()) {
    if (phase.name === 'building') {
      return `<div class="flex items-start gap-3 rounded-card border border-ink-200 bg-ink-50 px-5 py-4"><span class="mt-0.5 text-ink-500">${icon('loader-2', 'animate-spin')}</span><div class="grid gap-0.5"><p class="text-sm font-medium text-ink-900">Publishing to the website…</p><p class="text-[13px] leading-5 text-ink-600">Live in a few seconds. You can keep working.</p></div></div>`;
    }
    if (phase.name === 'done') {
      return `<div class="flex items-start gap-3 rounded-card border border-ink-200 bg-success-soft px-5 py-4 text-success"><span class="mt-0.5">${icon('circle-check')}</span><div class="grid gap-0.5"><p class="text-sm font-medium">The website should be updated now.</p><p class="text-[13px] leading-5">Refresh the website to see your changes.</p></div></div>`;
    }
    return '';
  }

  /* Moves the notice to its next stage without redrawing the page. */
  setInterval(() => {
    const el = document.getElementById('build-banner');
    if (!el) return;
    const phase = buildPhase();
    if (el.dataset.phase !== phase.name) {
      el.dataset.phase = phase.name;
      el.innerHTML = buildNotice(phase);
    }
  }, 1000);

  VIEWS.publish = (r) => {
    const n = DATA.pending.length;
    const connected = DATA.publishConnected;
    const label = UI.publishing ? 'Publishing…' : !n ? 'Nothing to publish' : connected ? 'Publish now' : 'Not connected yet';
    const notice = buildPhase();
    return {
      title: 'Publish',
      meta: n ? `${plural(n, 'change')} waiting` : 'Up to date',
      actions: r.pane === 'publish' ? `<button type="button" class="btn btn-primary" data-action="publish" ${n && connected && !UI.publishing ? '' : 'disabled'} ${UI.publishing ? 'aria-busy="true"' : ''}>${UI.publishing ? icon('loader-2', 'animate-spin') : icon(n ? 'cloud-upload' : 'check')}${label}</button>` : '',
      body: r.pane === 'history' ? `
        ${DATA.publishes.length ? `
        <div class="tablewrap">
          <table class="t">
            <thead><tr><th>Published</th><th>By</th><th>What went out</th><th class="w-[112px]">Result</th></tr></thead>
            <tbody>${DATA.publishes.map((p) => `
              <tr><td class="font-medium tabular-nums text-ink-900 nowrap">${esc(fmt(p.time))}</td><td>${esc(who(p.by))}</td><td>${esc(p.summary)}</td><td>${badge[p.result] || esc(p.result)}</td></tr>`).join('')}
            </tbody>
          </table>
        </div>` : `<div class="card">${emptyState('Nothing published yet', 'Your publishes show here.')}</div>`}` : `
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_320px] xl:items-start">
          <div class="grid gap-6">
            <div id="build-banner" data-phase="${notice.name}" class="empty:hidden">${buildNotice(notice)}</div>
            ${connected ? '' : `
            <div class="flex items-start gap-3 rounded-card border border-ink-200 bg-ink-50 px-5 py-4">
              <span class="mt-0.5 text-ink-500">${icon('alert-triangle')}</span>
              <p class="text-[13px] leading-5 text-ink-600"><span class="font-medium text-ink-900">Publishing isn't connected to the website yet.</span> Changes stay saved here.</p>
            </div>`}
            <section class="card">
              <div class="card-head">
                <h2 class="card-title">Going live</h2>
                ${n ? `<span class="badge badge-wait ml-1">${icon('clock')}${plural(n, 'change')}</span>` : `<span class="badge badge-done ml-1">${icon('check')}Up to date</span>`}
              </div>
              ${n ? pendingList() : emptyState('Nothing to publish', 'Everything is published.')}
              ${n ? `<div class="flex items-center gap-3 border-t border-ink-150 bg-ink-50 px-5 py-4"><span class="text-ink-500">${icon('alert-triangle')}</span><p class="text-[13px] leading-5 text-ink-600">Publishing updates the live website.</p></div>` : ''}
            </section>
          </div>
          <aside class="grid gap-6">
            <section class="card">
              <div class="card-head"><h2 class="card-title">The website now</h2></div>
              <div class="card-body grid gap-3 text-sm">
                <div class="flex items-center justify-between gap-3"><span class="text-ink-600">Last publish</span><span class="tabular-nums text-ink-900">${esc(fmt(DATA.lastPublish && DATA.lastPublish.time))}</span></div>
                <div class="flex items-center justify-between gap-3"><span class="text-ink-600">By</span><span class="text-ink-900">${esc(who(DATA.lastPublish && DATA.lastPublish.by)) || '—'}</span></div>
                <div class="flex items-center justify-between gap-3"><span class="text-ink-600">Matches your edits</span>${n ? `<span class="badge badge-wait">${icon('clock')}Behind</span>` : `<span class="badge badge-done">${icon('check')}Yes</span>`}</div>
              </div>
            </section>
          </aside>
        </div>`,
    };
  };

  /* ---------- Dialogs and messages ---------- */

  document.body.insertAdjacentHTML('beforeend', `
    <dialog id="dlg" class="m-auto w-[min(440px,calc(100vw-32px))] rounded-panel border border-ink-200 bg-white p-0 shadow-pop backdrop:bg-ink-950/30">
      <form method="dialog" class="p-6">
        <h2 id="dlg-title" class="text-base font-bold text-ink-900"></h2>
        <p id="dlg-text" class="mt-2 text-sm leading-5 text-ink-600"></p>
        <div id="dlg-field" class="mt-4" hidden><label id="dlg-label" class="label" for="dlg-input"></label><input id="dlg-input" class="input" autocomplete="off" maxlength="${LIMITS.name}" aria-describedby="dlg-help"><p id="dlg-help" class="hint">Max ${LIMITS.name} characters.</p></div>
        <div class="mt-6 flex justify-end gap-2">
          <button type="button" id="dlg-cancel" class="btn btn-secondary">Cancel</button>
          <button type="submit" value="ok" id="dlg-ok" class="btn btn-primary">OK</button>
        </div>
      </form>
    </dialog>
    <div id="toast" class="pointer-events-none fixed bottom-5 left-1/2 z-50 w-[min(480px,calc(100vw-32px))] -translate-x-1/2" aria-live="polite"></div>`);

  /* Resolves to the typed value (field dialogs), true (confirm), or false when cancelled. */
  function dialog({ title, text = '', ok = 'OK', danger = false, field = '', value = '' }) {
    const d = document.getElementById('dlg');
    const input = d.querySelector('#dlg-input');
    d.querySelector('#dlg-title').textContent = title;
    d.querySelector('#dlg-text').textContent = text;
    d.querySelector('#dlg-text').hidden = !text;
    d.querySelector('#dlg-field').hidden = !field;
    d.querySelector('#dlg-label').textContent = field;
    input.value = value;
    const okBtn = d.querySelector('#dlg-ok');
    okBtn.textContent = ok;
    okBtn.className = `btn ${danger ? 'btn-danger' : 'btn-primary'}`;
    d.returnValue = '';
    return new Promise((resolve) => {
      const cancel = () => d.close('cancel');
      d.querySelector('#dlg-cancel').onclick = cancel;
      d.addEventListener('close', () => {
        if (d.returnValue !== 'ok') return resolve(false);
        resolve(field ? input.value.trim() || false : true);
      }, { once: true });
      d.showModal();
      if (field) { input.focus(); input.select(); }
    });
  }

  function flash(msg, tone = 'done') {
    const t = document.getElementById('toast');
    const cls = tone === 'error' ? 'bg-danger-soft text-danger' : 'bg-success-soft text-success';
    t.innerHTML = `<div role="status" class="flex items-start gap-2 rounded-card border border-ink-200 px-4 py-3 text-sm font-medium shadow-pop ${cls}">${icon(tone === 'error' ? 'alert-triangle' : 'circle-check', 'mt-px')}<span>${esc(msg)}</span></div>`;
    clearTimeout(flash.timer);
    flash.timer = setTimeout(() => { t.innerHTML = ''; }, tone === 'error' ? 7000 : 4000);
  }

  /* ---------- Clicks ---------- */

  const find = (list, id) => list.find((x) => x.id === id);

  document.addEventListener('click', async (ev) => {
    /* Leaving the editor with unsaved edits asks first. */
    const link = ev.target.closest('a[href^="#"]');
    if (link && (changed() || (EDIT && UI.uploading)) && link.getAttribute('href') !== location.hash && link.getAttribute('href') !== '#main') {
      ev.preventDefault();
      if (await dialog({ title: 'Leave without saving?', text: 'Your changes are not saved.', ok: 'Leave', danger: true })) {
        location.hash = link.getAttribute('href');
      }
      return;
    }

    const account = app.querySelector('#account-menu');
    if (account && !ev.target.closest('#account-menu,[data-action="account"]')) account.hidden = true;

    const t = ev.target.closest('[data-action]');
    if (!t || t.disabled) return;
    const a = t.dataset.action;
    const id = t.dataset.id;

    if (a === 'menu') {
      const m = app.querySelector('#module-menu');
      const open = t.getAttribute('aria-expanded') !== 'true';
      t.setAttribute('aria-expanded', open);
      app.querySelector('#scrim').hidden = !open;
      ['!visible', '!translate-x-0', '!opacity-100'].forEach((c) => m.classList.toggle(c, open));
      return;
    }
    if (a === 'account') { account.hidden = !account.hidden; t.setAttribute('aria-expanded', !account.hidden); return; }
    if (a === 'retry') { start(); return; }

    if (a === 'works-filter') { UI.filter = t.dataset.value; render(); return; }
    if (a === 'work-move') { run('moveWork', [id, t.dataset.dir]); return; }
    if (a === 'work-delete') {
      const w = find(DATA.works, id);
      if (!w) return;
      if (await dialog({ title: `Delete ${plain(w.title)}?`, text: 'Removed at the next publish. This cannot be undone.', ok: 'Delete', danger: true })) {
        const editing = !!EDIT;
        const res = await run('deleteWork', [id], `${plain(w.title)} deleted. Publish to take it off the website.`);
        if (res && editing) location.hash = '#/works';
      }
      return;
    }

    if (EDIT && !EDIT.missing) {
      if (a === 'save') { saveWork(); return; }
      if (a === 'status') { syncEditor(); EDIT.status = t.dataset.value; render(); return; }
      if (a === 'cover-pick') { app.querySelector('#cover-file').click(); return; }
      if (a === 'cover-remove') { syncEditor(); EDIT.cover = ''; render(); return; }
      if (a === 'gal-pick') { app.querySelector('#gal-file').click(); return; }
      const i = Number(t.dataset.i);
      if (a === 'gal-width') { syncEditor(); EDIT.gallery[i].width = t.dataset.value; render(); return; }
      if (a === 'gal-move') {
        syncEditor();
        const j = i + Number(t.dataset.dir);
        [EDIT.gallery[i], EDIT.gallery[j]] = [EDIT.gallery[j], EDIT.gallery[i]];
        render();
        return;
      }
      if (a === 'gal-remove') { syncEditor(); EDIT.gallery.splice(i, 1); render(); return; }
    }

    if (a === 'scope-move') { run('moveScope', [id, t.dataset.dir]); return; }
    if (a === 'scope-rename') {
      const s = find(DATA.scope, id);
      const name = await dialog({ title: 'Rename scope item', text: 'Updates every work that uses it.', field: 'Name', value: s.name, ok: 'Rename' });
      if (name) run('renameScope', [id, name], 'Renamed. Publish to update the website.');
      return;
    }
    if (a === 'scope-toggle') {
      const s = find(DATA.scope, id);
      run('setScopeStatus', [id, s.status === 'Hidden' ? 'Active' : 'Hidden'], s.status === 'Hidden' ? `${s.name} can be picked again.` : `${s.name} is hidden from new picks.`);
      return;
    }
    if (a === 'scope-delete') {
      const s = find(DATA.scope, id);
      if (await dialog({ title: `Delete ${s.name}?`, text: 'No work uses it.', ok: 'Delete', danger: true })) run('deleteScope', [id], `${s.name} deleted.`);
      return;
    }

    if (a === 'client-pick') { app.querySelector('#client-file').click(); return; }
    if (a === 'client-replace') { UI.replacing = id; app.querySelector('#client-replace-file').click(); return; }
    if (a === 'client-move') { run('moveClient', [id, t.dataset.dir]); return; }
    if (a === 'client-rename') {
      const c = find(DATA.clients, id);
      const name = await dialog({ title: 'Rename logo', field: 'Client name', value: c.name, ok: 'Rename' });
      if (name) run('renameClient', [id, name], 'Renamed.');
      return;
    }
    if (a === 'client-delete') {
      const c = find(DATA.clients, id);
      if (await dialog({ title: `Remove ${c.name}?`, text: 'Removed at the next publish.', ok: 'Remove', danger: true })) run('deleteClient', [id], `${c.name} removed. Publish to update the website.`);
      return;
    }

    if (a === 'publish') {
      const n = DATA.pending.length;
      if (await dialog({ title: 'Publish to the website?', text: `${plural(n, 'change')} will go live in a few seconds.`, ok: 'Publish now' })) {
        UI.publishing = true;
        render();
        const res = await run('publish', []);
        UI.publishing = false;
        if (res) {
          const sent = DATA.lastPublish && DATA.lastPublish.commit && DATA.lastPublish.commit !== 'no change';
          UI.publishedAt = sent ? Date.now() : 0;
          flash(sent ? 'Published. The website will show your changes in a few seconds.' : 'Nothing had changed, so nothing was sent.');
        }
        render();
      }
    }
  });

  document.addEventListener('keydown', (ev) => {
    if (ev.key !== 'Escape') return;
    const account = app.querySelector('#account-menu');
    if (account) account.hidden = true;
    const m = app.querySelector('#module-menu');
    const toggle = app.querySelector('[data-action="menu"]');
    if (m && toggle && toggle.getAttribute('aria-expanded') === 'true') toggle.click();
  });

  window.addEventListener('hashchange', () => { if (DATA) render(); });

  /* ---------- Start ---------- */

  async function start() {
    app.className = 'grid h-dvh place-items-center text-sm text-ink-500';
    app.textContent = 'Loading the CMS…';
    try {
      DATA = await api('getData');
      render();
    } catch (e) {
      app.className = 'grid h-dvh place-items-center p-6';
      app.innerHTML = `<div class="max-w-sm text-center"><p class="text-sm font-medium text-ink-900">The CMS couldn't load.</p><p class="mt-1 text-[13px] leading-5 text-ink-500">${esc(message(e))}</p><button type="button" class="btn btn-secondary mt-4" data-action="retry">Try again</button></div>`;
    }
  }
  start();
})();
