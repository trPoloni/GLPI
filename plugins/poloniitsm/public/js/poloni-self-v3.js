(() => {
  function init() {
    if (!document.body.classList.contains('helpdesk')) return;
    const reportPath = '/plugins/poloniitsm/front/meus-relatorios';
    const profile = document.querySelector('[data-testid="current-entity"]')?.previousElementSibling?.textContent?.trim();
    const menus = document.querySelectorAll('ul.navbar-nav[id^="menu_"]');
    let tickets, form;
    for (const nav of menus) {
      const link = nav.querySelector('a[href$="/front/ticket.php"]');
      if (!link || new URL(link.href).origin !== location.origin) continue;
      const existing = nav.querySelector('a[href$="'+reportPath+'"]');
      if (!existing && profile !== 'Self-Service') continue;
      tickets=link.href;
      form=tickets.slice(0,-"/front/ticket.php".length)+"/plugins/poloniitsm/front/novo-chamado";
      if (existing) continue;
      const create = nav.querySelector('a[href*="/ServiceCatalog"]');
      const base = tickets.slice(0,-'/front/ticket.php'.length);
      const li = document.createElement('li');
      li.className='nav-item dropdown';
      li.innerHTML='<button type="button" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti ti-headset" aria-hidden="true"></i><span class="menu-label">Assistência</span></button><div class="dropdown-menu"></div>';
      const list=li.querySelector('.dropdown-menu');
      for (const [text,href] of [['Chamados',tickets],['+ Criar Chamado',create && form],['Relatórios Poloni',base+reportPath]]) {
        if (!href || new URL(href).origin!==location.origin) continue;
        const a=document.createElement('a');
        a.className='dropdown-item'; a.href=href; a.textContent=text;
        list.append(a);
      }
      nav.replaceChildren(li);
    }
    if (!tickets) return;
    if (/\/ServiceCatalog\/?$/i.test(location.pathname)) return location.replace(form);
    for (const a of document.querySelectorAll("a[href]")) {
      if (!a.href) continue;
      const url=new URL(a.href,location.origin);
      if (url.origin===location.origin && /\/ServiceCatalog\/?$/i.test(url.pathname)) a.href=form;
    }
    const type=document.getElementById("p-type"), category=document.getElementById("p-cat");
    if (type && category) {
      function filter() {
        for (const option of category.options) {
          if (!option.value) continue;
          option.disabled=option.hidden=!option.dataset.types.split(" ").includes(type.value);
          if (option.disabled && option.selected) category.value="";
        }
      }
      type.addEventListener("change",filter);
      filter();
    }
    document.getElementById("poloni-print")?.addEventListener("click", () => window.print());
    if (/\/Helpdesk\/?$/i.test(location.pathname) && !location.search && !location.hash) location.replace(tickets);
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init, {once:true});
  else init();
})();
