(() => {
  const fold = text => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
  function matches(text, query) {
    const haystack = fold(text);
    return fold(query.trim()).split(/\s+/).every(word => haystack.includes(word));
  }

  // Use GLPI's own query, including its entity, type and authorization parameters.
  async function readCategories(select, adapter) {
    if (!adapter?.ajaxOptions) {
      return Array.from(select.options)
        .filter(o => Number(o.value) > 0 && !o.disabled && !o.hidden && !o.parentElement?.disabled)
        .map(o => ({id:o.value, text:o.text, title:o.title}));
    }
    const source = Object.create(adapter);
    source._request = null;
    source._queryTimeout = null;
    source.trigger = () => {};
    const rows = new Map();
    function collect(list) {
      for (const row of list) {
        if (row.disabled) continue;
        if (row.children) collect(row.children);
        else if (Number(row.id) > 0) rows.set(String(row.id), row);
      }
    }
    for (let page = 1; select.isConnected; page++) {
      const data = await new Promise((resolve, reject) => {
        const timeout = setTimeout(() => reject(Error('timeout')), 15000);
        source.trigger = event => {
          if (event === 'results:message') { clearTimeout(timeout); reject(Error('query')); }
        };
        source.query({term:'', page}, result => { clearTimeout(timeout); resolve(result); });
      });
      const before = rows.size;
      collect(data.results);
      if (!data.pagination?.more) break;
      if (before === rows.size) throw Error('pagination');
    }
    return [...rows.values()];
  }

  if (typeof document === 'undefined') { module.exports = {matches, readCategories}; return; }
  const installed = new WeakSet();
  function install(select) {
    if (installed.has(select) || !select.form || select.disabled) return;
    const self = select.id === 'p-cat';
    const form = select.form;
    if (!self && (!/\/ticket\.form\.php$/i.test(new URL(form.action, location.href).pathname)
        || Number(form.elements.namedItem('id')?.value) > 0)) return;
    const anchor = self ? select : select.closest('.input-group') || select;
    const box = document.createElement('div');
    box.className = 'poloni-cat-search w-100 mb-2';
    box.innerHTML = '<input type="search" autocomplete="off" class="form-control" aria-label="Pesquisar categoria" placeholder="Pesquisar categoria por nome ou caminho"><small role="status" class="text-muted"></small><div class="list-group overflow-auto" role="group" aria-label="Categorias encontradas"></div>';
    const [input, status, results] = box.children;
    results.style.maxHeight = '15rem';
    anchor.before(box);
    installed.add(select);
    let pending;
    let version = 0;
    function clear() {
      version++;
      input.value = '';
      results.replaceChildren();
      status.textContent = '';
    }
    function choose(row) {
      if (!select.isConnected || select.disabled) return;
      const id = String(row.id);
      let option = Array.from(select.options).find(o => o.value === id);
      if (!option && !self) {
        option = new Option(row.selection_text || row.text, id);
        select.add(option);
      }
      if (!option || option.hidden || option.disabled) return;
      clear();
      select.value = id;
      select.dispatchEvent(new Event('change', {bubbles:true}));
      input.focus();
    }
    async function render() {
      const query = input.value.trim();
      if (!query) return clear();
      const current = ++version;
      results.replaceChildren();
      status.textContent = 'Buscando…';
      try {
        const adapter = window.jQuery?.(select).data('select2')?.dataAdapter;
        if (!self && !adapter && select.options.length <= 1) throw Error('init');
        pending ??= readCategories(select, adapter);
        const rows = await pending;
        if (current !== version || !select.isConnected) return;
        const filtered = rows.filter(r => matches([r.text,r.selection_text,r.title].join(' '),query));
        status.textContent = !filtered.length ? 'Nenhuma categoria encontrada' :
          filtered.length === 1 ? '1 categoria' : filtered.length+' categorias';
        for (const row of filtered) {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'list-group-item list-group-item-action text-start text-wrap';
          button.textContent = row.title?.includes(' > ') ? row.title : row.selection_text || row.text;
          button.addEventListener('click', () => choose(row));
          results.append(button);
        }
      } catch {
        if (current !== version) return;
        pending = null;
        status.textContent = 'Busca indisponível. Use a lista de categorias abaixo.';
      }
    }
    function reset() { pending = null; clear(); }
    input.addEventListener('input', render);
    box.addEventListener('keydown', e => {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); clear(); input.focus(); }
      if (e.key === 'Enter' && e.target === input) {
        e.preventDefault();
        if (results.childElementCount === 1) results.firstChild.click();
        else results.firstChild?.focus();
      }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (e.target === input) results.firstChild?.focus();
        else if (e.key === 'ArrowDown') e.target.nextElementSibling?.focus();
        else (e.target.previousElementSibling || input).focus();
      }
    });
    form.addEventListener('change', e => {
      if (['type','entities_id','itilcategories_id'].includes(e.target.name)) reset();
    });
    if (!self && window.jQuery) window.jQuery(form).on('change.poloniCat', '[name="type"],[name="entities_id"],[name="itilcategories_id"]',reset);
  }
  function scan() {
    document.querySelectorAll('select[name="itilcategories_id"]').forEach(install);
  }
  function start() {
    scan();
    new MutationObserver(changes => {
      if (changes.some(c => [...c.addedNodes].some(n => n.nodeType === 1 &&
        (n.matches('select[name="itilcategories_id"]') || n.querySelector('select[name="itilcategories_id"]'))))) scan();
    }).observe(document.body,{childList:true,subtree:true});
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
