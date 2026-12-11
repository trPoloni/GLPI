/* Poloni ITSM — tema escuro global, opt-in por navegador. */
(() => {
  'use strict';
  if (window.__poloniThemeGlobalV3) return;
  window.__poloniThemeGlobalV3 = true;
  const KEY = 'poloni_glpi_theme_v1'; // compatibilidade com tema v1
  const root = document.documentElement;
  const SELECTORS = [
    'header input[type="search"]',
    'header input[placeholder*="esquis"]',
    'header input[placeholder*="earch"]',
    '.navbar input[type="search"]',
    '.navbar input[placeholder*="esquis"]',
    '.navbar input[placeholder*="earch"]',
    '[role="banner"] input[type="search"]',
    '[role="banner"] input[placeholder*="esquis"]'
  ];
  let dark = false;
  try { dark = localStorage.getItem(KEY) === 'dark'; } catch (_) {}
  function labelButtons() {
    const btn = document.getElementById('poloni-theme-toggle');
    if (!btn) return;
    btn.innerHTML = `<span class="poloni-theme-glyph" aria-hidden="true">${dark ? '☀' : '☾'}</span><span class="poloni-theme-label">${dark ? 'Claro' : 'Escuro'}</span>`;
    btn.setAttribute('aria-label', dark ? 'Ativar tema claro' : 'Ativar tema escuro');
    btn.setAttribute('aria-pressed', String(dark));
    btn.title = btn.getAttribute('aria-label');
  }
  function styleRoot(r) {
    if (!r) return;
    if (dark) {
      r.setAttribute('data-poloni-dark', '1');
      r.setAttribute('data-glpi-theme-dark', '1');
      r.style.colorScheme = 'dark';
    } else {
      r.removeAttribute('data-poloni-dark');
      // Only revert this attribute if it was added by our script, not by GLPI's native palette.
      if (r.dataset.poloniAddedNativeDark === '1') {
        r.removeAttribute('data-glpi-theme-dark');
        delete r.dataset.poloniAddedNativeDark;
      }
      r.style.removeProperty('color-scheme');
    }
  }
  function applyToFrame(frame) {
    try {
      const doc = frame.contentDocument;
      if (!doc || !doc.documentElement) return;
      const r = doc.documentElement;
      r.toggleAttribute('data-poloni-dark', dark);
      if (dark) r.setAttribute('data-poloni-dark', '1');
      let style = doc.getElementById('poloni-theme-frame-css');
      if (!style) {
        style = doc.createElement('style');
        style.id = 'poloni-theme-frame-css';
        style.textContent = FRAME_STYLE;
        (doc.head || r).appendChild(style);
      }
    } catch (_) { /* cross-origin iframe: never touch */ }
  }
  const FRAME_STYLE = `html[data-poloni-dark="1"]{color-scheme:dark;--tblr-body-bg:#151c27;--tblr-body-color:#e6edf5;--tblr-bg-surface:#242f3e;--tblr-border-color:#3b4a60;--tblr-card-bg:#242f3e}html[data-poloni-dark="1"] body,html[data-poloni-dark="1"] main{background:#151c27!important;color:#e6edf5!important}html[data-poloni-dark="1"] :is(.card,.table,.modal-content,.tab-content,.form-control,.form-select,.input-group-text,.list-group-item,table,td,th){background-color:#242f3e!important;color:#e6edf5!important;border-color:#3b4a60!important}html[data-poloni-dark="1"] :is(input:not([type=checkbox]):not([type=radio]),textarea,select){background:#1b2532!important;color:#f4f7fb!important;border-color:#3b4a60!important}html[data-poloni-dark="1"] :is(a,.nav-link){color:#9cdefd}`;
  function apply() {
    const nativeDark = root.getAttribute('data-glpi-theme-dark') === '1';
    if (dark && !nativeDark) root.dataset.poloniAddedNativeDark = '1';
    styleRoot(root);
    labelButtons();
    document.querySelectorAll('iframe').forEach(applyToFrame);
  }
  function findSearch() {
    for (const selector of SELECTORS) {
      const el = document.querySelector(selector);
      if (el && el.getClientRects().length) return el;
    }
    return null;
  }
  function findSearchBlock(input) {
    let n = input;
    for (let i = 0; n && i < 5; i++, n = n.parentElement) {
      if (n.matches?.('.input-group, .searchbar, .search-box, .search-bar, .navbar-search, form')) return n;
    }
    return input.parentElement;
  }
  function mount() {
    if (!document.body) return;
    const existing = document.getElementById('poloni-theme-toggle');
    if (existing) { labelButtons(); return; }
    const search = findSearch();
    if (!search) return; // nunca inserir botão no lugar errado
    const block = findSearchBlock(search);
    if (!block || !block.parentElement) return;
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'poloni-theme-toggle';
    btn.className = 'poloni-theme-toggle';
    btn.addEventListener('click', () => {
      dark = !dark;
      try { localStorage.setItem(KEY, dark ? 'dark' : 'light'); } catch (_) {}
      apply();
    });
    // Insere dentro do proprio bloco da Pesquisa, sem gerar uma segunda linha.
    // Espaco lateral de 42px e botao compacto controlados pelo CSS.
    block.classList.add('poloni-theme-search-anchor');
    // Se o bloco possuir ID de outro componente, preservar e usar a classe.
    block.appendChild(btn);
    labelButtons();
  }
  apply();
  function init() {
    mount();
    const mo = new MutationObserver(() => {
      if (!document.getElementById('poloni-theme-toggle')) mount();
      document.querySelectorAll('iframe').forEach(frame => {
        if (!frame.dataset.poloniThemeObserved) {
          frame.dataset.poloniThemeObserved = '1';
          frame.addEventListener('load', () => applyToFrame(frame));
          applyToFrame(frame);
        }
      });
    });
    mo.observe(document.body, {childList:true, subtree:true});
    document.querySelectorAll('iframe').forEach(frame => {
      frame.addEventListener('load', () => applyToFrame(frame));
      applyToFrame(frame);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
  else init();
  window.addEventListener('storage', event => {
    if (event.key !== KEY) return;
    dark = event.newValue === 'dark';
    apply();
  });
})();
