(() => {
  function init() {
    if (!document.body.classList.contains('helpdesk')) return;
    const type=document.getElementById("p-type"), category=document.getElementById("p-cat");
    if (type && category) {
      const tech=document.getElementById("p-tech");
      function preview() {
        if (tech) tech.value=category.value ? category.selectedOptions[0]?.dataset.tech || "A definir" : "";
      }
      category.addEventListener("change",preview);
      function filter() {
        for (const option of category.options) {
          if (!option.value) continue;
          option.disabled=option.hidden=!option.dataset.types.split(" ").includes(type.value);
          if (option.disabled && option.selected) category.value="";
        }
        preview();
      }
      type.addEventListener("change",filter);
      filter();
    }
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
    if (!tickets) {
      const nativeHome=document.querySelector(".helpdesk-home-container");
      if (nativeHome?.dataset) nativeHome.dataset.nativeHome="true";
      return;
    }
    if (/\/ServiceCatalog\/?$/i.test(location.pathname)) return location.replace(form);
    for (const a of document.querySelectorAll("a[href]")) {
      if (!a.href) continue;
      const url=new URL(a.href,location.origin);
      if (url.origin===location.origin && /\/ServiceCatalog\/?$/i.test(url.pathname)) a.href=form;
    }
    const home=document.querySelector('.helpdesk-home-container');
    if (!home?.classList?.contains('helpdesk-home-container') || home.dataset.poloni) return;
    const base=tickets.slice(0,-'/front/ticket.php'.length);
    const panel=document.createElement('section');
    panel.className='poloni-welcome';
    panel.setAttribute('aria-labelledby','poloni-title');
    panel.innerHTML=`<div class="poloni-hero">
      <div class="poloni-intro">
        <div class="poloni-kicker">TRANSPORTES POLONI</div>
        <h1 id="poloni-title">Central de atendimento</h1>
        <p>Abra um chamado ou acompanhe suas solicitações.</p>
      </div><span class="poloni-mark" aria-hidden="true"></span>
    </div><div class="poloni-actions"></div>`;
    const actions=panel.querySelector('.poloni-actions');
    for (const [title,description,icon,href] of [
      ['Chamados','Consulte o andamento e as respostas da equipe.','ticket',tickets],
      ['Criar Chamado','Informe o que aconteceu e inclua anexos.','plus',form],
      ['Relatórios Poloni','Consulte o resumo mensal dos seus chamados.','report',base+reportPath]
    ]) {
      const card=document.createElement('a');
      card.href=href;
      card.className='poloni-action';
      card.innerHTML=`<i class="ti ti-${icon}" aria-hidden="true"></i><strong>${title}</strong><span>${description}</span><i class="ti ti-arrow-right" aria-hidden="true"></i>`;
      actions.append(card);
    }
    home.before(panel);
    home.dataset.poloni='true';
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init, {once:true});
  else init();
})();
