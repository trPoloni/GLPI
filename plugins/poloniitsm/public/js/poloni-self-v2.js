(() => {
  function init() {
    if (!document.body.classList.contains('helpdesk')) return;
    const reportPath = '/plugins/poloniitsm/front/meus-relatorios';
    const profile = document.querySelector('[data-testid="current-entity"]')?.previousElementSibling?.textContent?.trim();
    const menus = document.querySelectorAll('ul.navbar-nav[id^="menu_"]');
    let tickets;
    for (const nav of menus) {
      const link = nav.querySelector('a[href$="/front/ticket.php"]');
      if (!link || new URL(link.href).origin !== location.origin) continue;
      const existing = nav.querySelector('a[href$="'+reportPath+'"]');
      if (!existing && profile !== 'Self-Service') continue;
      tickets=link.href;
      if (existing) continue;
      const create = nav.querySelector('a[href*="/ServiceCatalog"]');
      const base = tickets.slice(0,-'/front/ticket.php'.length);
      const li = document.createElement('li');
      li.className='nav-item dropdown';
      li.innerHTML='<button type="button" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti ti-headset" aria-hidden="true"></i><span class="menu-label">Assistência</span></button><div class="dropdown-menu"></div>';
      const list=li.querySelector('.dropdown-menu');
      for (const [text,href] of [['Chamados',tickets],['+ Criar Chamado',create?.href],['Relatórios Poloni',base+reportPath]]) {
        if (!href || new URL(href).origin!==location.origin) continue;
        const a=document.createElement('a');
        a.className='dropdown-item'; a.href=href; a.textContent=text;
        list.append(a);
      }
      nav.replaceChildren(li);
    }
    if (!tickets) return;
    document.getElementById("poloni-print")?.addEventListener("click", () => window.print());
    if (/\/Helpdesk\/?$/i.test(location.pathname) && !location.search && !location.hash) location.replace(tickets);
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init, {once:true});
  else init();
})();
