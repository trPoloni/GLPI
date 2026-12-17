(() => {
  const portal = 'https://intranet.trpoloni.com.br';
  const embedded = window.parent !== window;
  window.addEventListener('keydown', event => {
    if (embedded && event.ctrlKey && event.altKey && event.code === 'KeyG' && !event.repeat) {
      event.preventDefault();
      if (document.getElementById('poloni-office')) {
        location.assign('/index.php?noAUTO=1&poloni_local=1');
      } else {
        window.parent.postMessage('poloni:local', portal);
      }
    }
  }, true);
  document.addEventListener('click', event => {
    const anchor = event.target instanceof Element && event.target.closest('a[target="_blank"]');
    if (embedded && anchor && anchor.origin === location.origin) anchor.target = '_self';
  }, true);
  function init() {
    const office = document.getElementById('poloni-office');
    if (office && embedded) {
      office.addEventListener('click', event => {
        if (sessionStorage.getItem('poloniLocal') === '1' && sessionStorage.getItem('poloniFromPanel') === '1') {
          event.preventDefault();
          sessionStorage.removeItem('poloniLocal');
          sessionStorage.removeItem('poloniFromPanel');
          window.parent.postMessage('poloni:office', portal);
        }
      });
      const params = new URLSearchParams(location.search);
      if (document.referrer.startsWith(portal + '/') && params.get('poloni_local') === '1') sessionStorage.setItem('poloniFromPanel','1');
      if (params.get('poloni_local') === '1') sessionStorage.setItem('poloniLocal','1');
      if (sessionStorage.getItem('poloniLocal') !== '1') {
        // The portal starts SSO on launch. After logout wait for an explicit sign-in.
        const card = document.createElement('main');
        card.className = 'container py-5 text-center';
        const title = document.createElement('h1');
        title.textContent = 'GLPI • Portal Poloni';
        office.className = 'btn btn-primary my-3';
        card.append(title, office);
        document.body.replaceChildren(card);
      }
    } else if (!office) {
      sessionStorage.removeItem('poloniLocal');
    }
    const next = document.getElementById('poloni-next');
    if (next) next.requestSubmit();
    const all = document.getElementById('poloni-all');
    if (all) all.addEventListener('click', event => {
      if (!confirm(all.dataset.confirm)) event.preventDefault();
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
