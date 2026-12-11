/* Poloni ITSM — exportação PDF via impressão nativa do navegador, v1 */
(() => {
  'use strict';
  if (window.__poloniPdfExportInstalled) return;
  window.__poloniPdfExportInstalled = true;

  const labels = {
    'chamados_atendentes.php': 'Chamados por Atendente e Categoria',
    'atendentes_projetos_chamados.php': 'Projetos e Chamados por Atendente',
    'projetos_atendentes.php': 'Gestão de Projetos'
  };
  const file = location.pathname.split('/').pop();
  if (!labels[file]) return;
  const title = labels[file];
  const sel = '.card, .poloni-card, .report-card, .dashboard-card, .stat-card, .chart-card, .kpi-card';
  const skipSel = '.poloni-pdf-toolbar, .poloni-pdf-action, .modal, .dropdown-menu, .offcanvas';

  const css = `
    .poloni-pdf-toolbar { display:flex; gap:8px; flex-wrap:wrap; justify-content:flex-end; margin:12px 0; z-index:2; }
    .poloni-pdf-toolbar button,.poloni-pdf-action { background:#215a87; color:#fff; border:0; border-radius:6px; padding:7px 12px; font-size:12px; cursor:pointer; }
    .poloni-pdf-toolbar button:hover,.poloni-pdf-action:hover { background:#174368; }
    .poloni-pdf-action { padding:5px 8px; font-size:11px; margin:4px; align-self:flex-start; }
    @media print { .poloni-pdf-toolbar,.poloni-pdf-action {display:none!important;} }
  `;
  const style = document.createElement('style');
  style.id = 'poloni-pdf-export-css';
  style.textContent = css;
  document.head.appendChild(style);

  function locateReport() {
    const candidates = [...document.querySelectorAll('.container-fluid, .container, main, #page, .page-body')]
      .filter(e => e.querySelectorAll(sel).length >= 2 && !e.closest('header, nav, aside'))
      .sort((a,b) => b.querySelectorAll(sel).length - a.querySelectorAll(sel).length);
    return candidates[0] || document.querySelector('main') || document.body;
  }

  function cardsIn(root) {
    return [...root.querySelectorAll(sel)].filter(el => {
      if (el.matches(skipSel) || el.closest(skipSel)) return false;
      if (el.closest('nav, aside, header, footer')) return false;
      if (el.getBoundingClientRect().width < 120) return false;
      // Somente cards folha: evita ações duplicadas em cards aninhados.
      if ([...el.children].some(child => child.matches?.(sel))) return false;
      return true;
    });
  }

  function cardLabel(card, i) {
    const h = card.querySelector('.card-header, .card-title, h1, h2, h3, h4, h5, h6, .title, .poloni-title');
    return (h?.textContent || `Indicador ${i + 1}`).replace(/\s+/g,' ').trim().slice(0,90);
  }

  function snapshot(node) {
    const clone = node.cloneNode(true);
    // Canvas (Chart.js, ApexCharts renderizado em canvas etc.) não é preservado por cloneNode.
    const originalCanvas = [...node.querySelectorAll('canvas')];
    const clonedCanvas = [...clone.querySelectorAll('canvas')];
    originalCanvas.forEach((canvas, i) => {
      try {
        const img = document.createElement('img');
        img.src = canvas.toDataURL('image/png');
        img.alt = 'Gráfico';
        img.style.cssText = `max-width:100%;height:auto;width:${Math.max(canvas.clientWidth,120)}px;`;
        clonedCanvas[i]?.replaceWith(img);
      } catch(err) {
        const text = document.createElement('p');
        text.textContent = 'Gráfico indisponível na exportação.';
        clonedCanvas[i]?.replaceWith(text);
      }
    });
    // Campos com estado dinâmico: preserva seleção e texto visível.
    const sourceFields = [...node.querySelectorAll('input,select,textarea')];
    const copyFields = [...clone.querySelectorAll('input,select,textarea')];
    sourceFields.forEach((f,i) => {
      const dest = copyFields[i];
      if (!dest) return;
      if (f.tagName === 'SELECT') [...dest.options].forEach((o,j)=>o.selected=f.options[j]?.selected || false);
      else if (f.type === 'checkbox' || f.type === 'radio') dest.checked=f.checked;
      else dest.value=f.value;
    });
    clone.querySelectorAll('.poloni-pdf-toolbar,.poloni-pdf-action,script,iframe,.modal,.offcanvas,.dropdown-menu').forEach(el=>el.remove());
    return clone;
  }

  function reportFilters() {
    const parts = [];
    for (const f of document.querySelectorAll('select,input[type="date"],input[type="text"]')) {
      if (f.closest('header,nav,aside,.modal') || f.offsetParent === null) continue;
      let val = f.tagName === 'SELECT' ? [...f.selectedOptions].map(x=>x.textContent.trim()).join(', ') : f.value;
      if (!val || /pesquisar|buscar/i.test(f.getAttribute('placeholder')||'')) continue;
      const lbl = f.id ? document.querySelector(`label[for="${CSS.escape(f.id)}"]`)?.textContent : null;
      parts.push(`${(lbl||f.name||'Filtro').replace(/\s+/g,' ').trim()}: ${val}`);
      if (parts.length >= 12) break;
    }
    return parts.join(' | ');
  }

  function exportPdf(element, partLabel) {
    const win = window.open('', '_blank', 'width=1080,height=820');
    if (!win) {
      alert('O navegador bloqueou a janela do PDF. Autorize pop-ups para este endereço e tente novamente.');
      return;
    }
    const doc = win.document;
    doc.open();
    doc.write('<!doctype html><html lang="pt-br"><head><meta charset="utf-8"><title></title></head><body></body></html>');
    doc.close();
    doc.title = `Poloni - ${title} - ${partLabel}`;
    // Apenas as folhas de estilo já carregadas pela própria aplicação (sem CDN ou bibliotecas externas).
    document.querySelectorAll('link[rel="stylesheet"]').forEach(l => {
      const c = doc.createElement('link'); c.rel='stylesheet'; c.href=l.href; doc.head.appendChild(c);
    });
    const styleTags = [...document.querySelectorAll('style')].filter(s=>s.id!=='poloni-pdf-export-css');
    styleTags.forEach(s=>{ const c=doc.createElement('style'); c.textContent=s.textContent;doc.head.appendChild(c); });
    const printStyle=doc.createElement('style');
    printStyle.textContent=`
      @page{size:A4 landscape;margin:12mm}
      html,body{background:#fff!important;color:#202b37!important;font:12px Arial,sans-serif!important}
      body{margin:0!important;padding:0!important;overflow:visible!important}
      .print-header{border-bottom:2px solid #245b85;margin:0 0 16px;padding-bottom:10px}
      .print-header h1{font-size:20px;margin:0 0 4px;color:#173d60}
      .print-header small{color:#555;font-size:11px}
      .print-content{display:block!important;width:100%!important;max-width:100%!important;position:static!important;overflow:visible!important}
      .print-content .card,.print-content .poloni-card,.print-content .report-card,.print-content .dashboard-card,.print-content .stat-card,.print-content .chart-card,.print-content .kpi-card{break-inside:avoid;page-break-inside:avoid;box-shadow:none!important}
      .print-content canvas,.print-content svg,.print-content img{max-width:100%!important}
      .print-content .table-responsive{overflow:visible!important}
      .print-content button,.print-content .btn,.print-content .poloni-pdf-action,.print-content .poloni-pdf-toolbar,.print-content nav,.print-content script,.print-content .dropdown,.print-content [role=button]{display:none!important}
      .print-content .collapse:not(.show),.print-content [hidden]{display:none!important}
      .print-content .row{display:flex;flex-wrap:wrap}
      .print-content a{color:#245b85;text-decoration:none}
      .print-footer{margin-top:12px;border-top:1px solid #ddd;padding-top:5px;color:#666;font-size:10px}
      @media print{*{-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;} }
    `;
    doc.head.appendChild(printStyle);
    const header = doc.createElement('div'); header.className='print-header';
    const h=doc.createElement('h1'); h.textContent=`Transportes Poloni | ${title}`;header.appendChild(h);
    const small=doc.createElement('small');
    small.textContent = `${partLabel} | Gerado em ${new Date().toLocaleString('pt-BR')} | ${reportFilters() || 'Filtros da visualização atual'}`;
    header.appendChild(small);doc.body.appendChild(header);
    const content=doc.createElement('div');content.className='print-content';
    const cp=snapshot(element);
    cp.style.maxWidth='100%';cp.style.margin='0';
    content.appendChild(doc.importNode(cp,true));doc.body.appendChild(content);
    const foot=doc.createElement('div');foot.className='print-footer';foot.textContent='Poloni ITSM — relatório gerado a partir dos dados exibidos na tela.';doc.body.appendChild(foot);
    // Aguarda carregamento de CSS e imagens antes de chamar impressão.
    const ready=()=>{
      const imgs=[...doc.images];
      return Promise.all(imgs.map(img=>img.complete?Promise.resolve():new Promise(resolve=>{img.onload=resolve;img.onerror=resolve;})));
    };
    ready().then(()=>setTimeout(()=>{win.focus();win.print();},650));
  }

  function install() {
    const root=locateReport();
    const toolbar=document.createElement('div');toolbar.className='poloni-pdf-toolbar';
    const btn=document.createElement('button');btn.type='button';btn.textContent='Exportar relatório completo em PDF';
    btn.addEventListener('click',()=>exportPdf(root,'Relatório completo'));
    toolbar.appendChild(btn);
    root.prepend(toolbar);
    const cards=cardsIn(root);
    cards.forEach((card,i)=>{
      if (card.querySelector(':scope > .poloni-pdf-action')) return;
      const b=document.createElement('button');b.type='button';b.className='poloni-pdf-action';
      b.textContent='PDF deste card';b.title=`Exportar somente: ${cardLabel(card,i)}`;
      b.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();exportPdf(card,cardLabel(card,i));});
      card.appendChild(b);
    });
    if (!cards.length) {
      const note=document.createElement('span');note.textContent='Cards não identificados automaticamente nesta página.';toolbar.appendChild(note);
    }
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',install,{once:true});
  else install();
})();
