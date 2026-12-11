/* Poloni V9.3 - controlled pilot: native form remains authoritative. */
(() => {
  'use strict';
  if (!/\/front\/ticket\.form\.php(?:$|\?)/.test(location.pathname + location.search)) return;

  const STATES = [
    ['novo', 'Novo', '#249653', [1]],
    ['em_andamento', 'Em Andamento', '#F4C542', [2, 3]],
    ['pendente_usuario', 'Pendente Usuário', '#F28C28', [4]],
    ['pendente', 'Pendente TI / Terceiros', '#8546B8', [4]],
    ['solucionado', 'Solucionado', '#2878CD', [5]],
    ['fechado', 'Fechado', '#202329', [6]],
    ['cancelado', 'Cancelado', '#D93636', [6]]
  ];

  function init() {
    for (const native of document.querySelectorAll('select[name="status"]')) {
      if (native.dataset.poloniV93) continue;
      const form = native.closest('form');
      if (!form) continue;
      const field = native.closest('.field-container') || native.parentElement;
      if (!field) continue;
      // Keep the existing GLPI field fully functional during pilot.
      const values = new Set([...native.options].map(o => Number(o.value)));
      const initial = Number(native.value);
      const select = document.createElement('select');
      select.className = 'form-select';
      select.setAttribute('aria-label', 'Situação Poloni');
      const hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = 'poloni_status';
      let canSelect = 0;
      for (const [code, label, color, ids] of STATES) {
        const option = document.createElement('option');
        option.value = code;
        option.textContent = label;
        option.dataset.color = color;
        const allowed = ids.some(i => values.has(i));
        const terminal = ['solucionado', 'fechado', 'cancelado'].includes(code);
        option.disabled = !allowed || (terminal && !ids.includes(initial));
        if (!option.disabled) canSelect++;
        select.appendChild(option);
      }
      if (!canSelect) continue;
      const wrapper = document.createElement('div');
      wrapper.className = 'poloni-v93-status border rounded p-2 mt-2';
      const label = document.createElement('label');
      label.className = 'form-label fw-bold';
      label.textContent = 'Situação Poloni';
      const hint = document.createElement('div');
      hint.className = 'small text-muted mt-1';
      hint.textContent = 'Usa o botão Salvar do GLPI. Opções que exigem solução/encerramento devem seguir o fluxo nativo.';
      const recovery = document.createElement('button');
      recovery.type = 'button';
      recovery.className = 'btn btn-link btn-sm mt-1 p-0';
      recovery.textContent = 'Mostrar status técnico (recuperação)';
      wrapper.append(label, select, hint, recovery);
      field.append(wrapper);
      form.append(hidden);
      native.dataset.poloniV93 = '1';
      // Hide only the visual Select2 widget once the replacement is ready.
      // Keep the original SELECT active, named 'status', for GLPI to validate and save.
      const nativeWidget = field.querySelector('.select2-container');
      if (nativeWidget) nativeWidget.style.display = 'none';
      // Do not hide a native select when Select2 is not initialized.
      recovery.addEventListener('click', () => {
        if (nativeWidget) {
          const showing = nativeWidget.style.display !== 'none';
          nativeWidget.style.display = showing ? 'none' : '';
          recovery.textContent = showing ? 'Mostrar status técnico (recuperação)' : 'Ocultar status técnico';
        } else {
          native.style.display = '';
        }
      });

      const sync = () => {
        const state = STATES.find(s => s[0] === select.value);
        if (!state) { hidden.value = ''; return; }
        const [code, , color, ids] = state;
        select.style.borderLeft = '7px solid ' + color;
        const mapped = code === 'em_andamento' && initial === 3 && values.has(3)
          ? 3 : ids.find(i => values.has(i));
        if (mapped === undefined) { hidden.value = ''; return; }
        hidden.value = code;
        if (String(native.value) !== String(mapped)) {
          native.value = String(mapped);
          native.dispatchEvent(new Event('change', { bubbles: true }));
          if (window.jQuery) window.jQuery(native).trigger('change.select2');
        }
      };
      const defaultCode = initial === 1 ? 'novo' : initial === 4 ? 'pendente'
        : initial === 5 ? 'solucionado' : initial === 6 ? 'fechado' : 'em_andamento';
      // Avoid accidentally writing an imprecise label when the user did not choose a new one.
      select.value = defaultCode;
      select.style.borderLeft = '7px solid ' + STATES.find(s => s[0] === defaultCode)[2];
      hidden.value = '';
      const ticketId = new URLSearchParams(location.search).get('id');
      if (ticketId && /^\d+$/.test(ticketId)) {
        fetch('/plugins/poloniitsm/front/status_info.php?id=' + encodeURIComponent(ticketId),
          { credentials:'same-origin' })
          .then(r => r.ok ? r.json() : null)
          .then(info => {
            if (!info || !info.code || hidden.value) return;
            const valid = [...select.options].find(o => o.value === info.code && !o.disabled);
            if (valid) {
              select.value = info.code;
              select.style.borderLeft = '7px solid ' + STATES.find(s => s[0] === info.code)[2];
            }
          }).catch(() => {});
      }
      select.addEventListener('change', sync);
      native.addEventListener('change', () => {
        if (hidden.value && !STATES.find(s => s[0] === hidden.value)?.[3].includes(Number(native.value))) {
          hidden.value = '';
        }
      });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
  let pending = false;
  new MutationObserver(() => {
    if (pending) return;
    pending = true;
    queueMicrotask(() => { pending = false; init(); });
  }).observe(document.documentElement, {childList:true, subtree:true});
})();
