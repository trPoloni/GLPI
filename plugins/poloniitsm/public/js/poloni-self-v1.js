(() => {
  function init() {
    const reports = document.querySelector('body.helpdesk a[href*="/poloniitsm/front/meus-relatorios"]');
    if (!reports) return;
    document.getElementById("poloni-print")?.addEventListener("click", () => window.print());
    if (/\/Helpdesk\/?$/i.test(location.pathname) && !location.search) {
      const link = reports.closest('.dropdown-menu')?.querySelector('a[href$="/front/ticket.php"]');
      if (link) location.replace(link.href);
    }
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init, {once:true});
  else init();
})();
