/* Poloni V9.3a - diagnostic-safe field integration. */
(() => {
  'use strict';
  window.PoloniV93a = { loaded: true, mounted: 0, reason: '', version: '9.3a' };
  if (location.pathname !== '/front/ticket.form.php') {
    window.PoloniV93a.reason = 'Nao e a ficha de chamados';
    return;
  }
  const states = [
    {code:'novo', name:'Novo', color:'#249653', ids:[1]},
    {code:'em_andamento', name:'Em Andamento', color:'#F4C542', ids:[2,3]},
    {code:'pendente_usuario', name:'Pendente Usuário', color:'#F28C28', ids:[4]},
    {code:'pendente', name:'Pendente TI / Terceiros', color:'#8546B8', ids:[4]},
    {code:'solucionado', name:'Solucionado', color:'#2878CD', ids:[5]},
    {code:'fechado', name:'Fechado', color:'#202329', ids:[6]},
    {code:'cancelado', name:'Cancelado', color:'#D93636', ids:[6]}
  ];
  function mount() {
    let count = 0;
    for (const original of document.querySelectorAll('select[name="status"]')) {
      if (original.dataset.poloniV93a === '1') continue;
      const form = original.form || original.closest('form');
      if (!form) { window.PoloniV93a.reason = 'Campo nao pertence a um form'; continue; }
      const field = original.closest('.field-container') || original.parentElement;
      if (!field) { window.PoloniV93a.reason = 'Container nao encontrado'; continue; }
      const nativeValues = new Set(Array.from(original.options).map(o => Number(o.value)));
      const initial = Number(original.value);
      if (!nativeValues.size) { window.PoloniV93a.reason = 'Opcoes nativas nao carregadas'; continue; }
      const selection = document.createElement('select');
      selection.className = 'form-select';
      selection.setAttribute('aria-label', 'Status do chamado - Poloni');
      const hidden = document.createElement('input');
      hidden.name = 'poloni_status';
      hidden.type = 'hidden';
      hidden.value = '';
      for (const state of states) {
        const option = document.createElement('option');
        option.value = state.code;
        option.textContent = state.name;
        const allowed = state.ids.some(id => nativeValues.has(id));
        const terminal = ['solucionado','fechado','cancelado'].includes(state.code);
        const ticketIdOnPage = Number(new URLSearchParams(location.search).get('id') || 0);
        // Nao permitir finalizacao ao criar; respeitar transicoes nativas do perfil.
        const canFinish = state.code === 'fechado'
          ? (initial === 5 || initial === 6)
          : state.code === 'cancelado'
            ? (initial !== 5 || initial === 6)
            : true;
        option.disabled = !allowed || (terminal && ticketIdOnPage <= 0) || !canFinish;
        selection.appendChild(option);
      }
      const defaultCode = initial === 1 ? 'novo' : initial === 4 ? 'pendente'
        : initial === 5 ? 'solucionado' : initial === 6 ? 'fechado' : 'em_andamento';
      selection.value = defaultCode;
      const wrap = document.createElement('div');
      wrap.className = 'poloni-v93-status card p-3 mt-2';
      const label = document.createElement('label');
      label.className = 'form-label fw-bold';
      label.textContent = 'Status do chamado — Poloni';
      const note = document.createElement('div');
      note.className = 'small text-muted mt-2';
      note.textContent = 'Selecione uma situação e use Salvar/Adicionar. Opções indisponíveis dependem do ciclo de vida GLPI.';
      const recovery = document.createElement('button');
      recovery.type = 'button';
      recovery.className = 'btn btn-link btn-sm mt-2 p-0';
      recovery.textContent = 'Mostrar status nativo (recuperação)';
      wrap.append(label, selection);
      field.appendChild(wrap);
      form.appendChild(hidden);
      original.dataset.poloniV93a = '1';
      count++;
      const widget = field.querySelector('.select2-container');
      if (widget) widget.style.display = 'none';
      recovery.addEventListener('click', () => {
        if (widget) {
          const show = widget.style.display === 'none';
          widget.style.display = show ? '' : 'none';
          recovery.textContent = show ? 'Ocultar status nativo' : 'Mostrar status nativo (recuperação)';
        } else {
          original.style.display = '';
        }
      });
      function paint() {
        const state = states.find(x => x.code === selection.value);
        if (state) selection.style.borderLeft = `7px solid ${state.color}`;
      }
      function synchronize() {
        const state = states.find(x => x.code === selection.value);
        if (!state) { hidden.value = ''; return; }
        const target = state.code === 'em_andamento' && initial === 3 && nativeValues.has(3)
          ? 3 : state.ids.find(id => nativeValues.has(id));
        if (target === undefined) { hidden.value = ''; return; }
        hidden.value = state.code;
        if (Number(original.value) !== target) {
          original.value = String(target);
          original.dispatchEvent(new Event('change', { bubbles: true }));
          if (window.jQuery) window.jQuery(original).trigger('change.select2');
        }
        paint();
      }
      selection.addEventListener('change', synchronize);
      // Preenche a classificacao antes do envio normal do formulario GLPI.
      form.addEventListener('submit', synchronize, true);
      original.addEventListener('change', () => {
        const state = states.find(x => x.code === hidden.value);
        if (state && !state.ids.includes(Number(original.value))) hidden.value = '';
      });
      paint();
      const ticketId = new URLSearchParams(location.search).get('id');
      if (ticketId && /^\d+$/.test(ticketId)) {
        fetch('/plugins/poloniitsm/front/status_info.php?id=' + encodeURIComponent(ticketId), {credentials:'same-origin'})
          .then(r => r.ok ? r.json() : null)
          .then(data => {
            if (!data?.code || hidden.value) return;
            const option = Array.from(selection.options).find(x => x.value === data.code && !x.disabled);
            if (option) { selection.value = data.code; paint(); }
          }).catch(() => {});
      }
    }
    if (count) { window.PoloniV93a.mounted += count; window.PoloniV93a.reason = 'Seletor criado'; }
  }
  function safeMount() { try { mount(); } catch (error) { window.PoloniV93a.reason = String(error); console.error('Poloni V9.3a', error); } }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', safeMount);
  else safeMount();
  let scheduled = false;
  new MutationObserver(() => {
    if (scheduled) return;
    scheduled = true;
    queueMicrotask(() => { scheduled = false; safeMount(); });
  }).observe(document.documentElement, {childList:true, subtree:true});
})();
