/* ===== Consentement cookies (RGPD/CNIL) + Google Analytics 4 =====
   Chargé sur toutes les pages. Aucun cookie Google n'est déposé tant que le
   visiteur n'a pas cliqué « Accepter ». Le choix est redemandé au bout de
   13 mois (accord) ou 6 mois (refus), comme le recommande la CNIL.

   Événements envoyés à GA4 (après accord uniquement) :
   - clic_appel      : clic sur un lien tel:
   - clic_email      : clic sur un lien mailto:
   - generate_lead   : envoi du formulaire de devis (appelé depuis index.html)
   À marquer comme « événements clés » dans GA4 > Administration > Événements. */
(function(){
  var GA_ID = 'G-W5XMHPL8M0';
  // ID Google Ads du compte 184-625-5531 (balise « Lafleur Toiture »).
  // Les appels et les demandes de rappel remontent dans Google Ads par
  // l'import GA4 (clic_appel, generate_lead) : pas de conversion Ads en double ici.
  var ADS_ID = 'AW-18599794170';
  var KEY = 'cookieConsent';
  var MOIS = 30 * 24 * 3600 * 1000;
  var loaded = false;

  function lireChoix(){
    try{
      var v = JSON.parse(localStorage.getItem(KEY) || 'null');
      if(!v || !v.choix || !v.date) return null;
      var duree = v.choix === 'accept' ? 13 * MOIS : 6 * MOIS;
      return (Date.now() - v.date) < duree ? v.choix : null;
    }catch(e){ return null; }
  }
  function ecrireChoix(choix){
    try{ localStorage.setItem(KEY, JSON.stringify({choix: choix, date: Date.now()})); }catch(e){}
  }

  function chargerGA(){
    if(loaded) return;
    loaded = true;
    window.dataLayer = window.dataLayer || [];
    window.gtag = function(){ dataLayer.push(arguments); };
    // Mode consentement v2 (mode basique) : la balise ne se charge qu'après
    // « Accepter » et transmet à Google l'état du consentement, exigé pour
    // les annonceurs Google Ads dans l'UE.
    gtag('consent', 'default', {
      ad_storage: 'denied', ad_user_data: 'denied',
      ad_personalization: 'denied', analytics_storage: 'denied'
    });
    gtag('consent', 'update', {
      ad_storage: 'granted', ad_user_data: 'granted',
      ad_personalization: 'denied', analytics_storage: 'granted'
    });
    var s = document.createElement('script');
    s.async = true;
    s.src = 'https://www.googletagmanager.com/gtag/js?id=' + GA_ID;
    document.head.appendChild(s);
    gtag('js', new Date());
    gtag('config', GA_ID);
    if(ADS_ID) gtag('config', ADS_ID);
  }

  function supprimerCookiesGA(){
    document.cookie.split(';').forEach(function(c){
      var nom = c.split('=')[0].trim();
      if(nom.indexOf('_ga') === 0 || nom.indexOf('_gcl') === 0){
        var d = '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
        document.cookie = nom + d;
        document.cookie = nom + d + '; domain=.' + location.hostname.replace(/^www\./, '');
      }
    });
  }

  // Suivi : n'envoie rien tant que GA n'est pas chargé (donc sans accord).
  window.blTrack = function(action, params){
    if(loaded && typeof window.gtag === 'function'){
      gtag('event', action, Object.assign({page_path: location.pathname}, params || {}));
    }
  };

  document.addEventListener('click', function(e){
    var a = e.target.closest && e.target.closest('a[href]');
    if(!a) return;
    var href = a.getAttribute('href');
    if(href.indexOf('tel:') === 0) window.blTrack('clic_appel', {emplacement: a.className || 'lien'});
    else if(href.indexOf('mailto:') === 0) window.blTrack('clic_email', {emplacement: a.className || 'lien'});
  });

  // ----- Bandeau -----
  var css =
    '.bl-ck{position:fixed;left:16px;right:16px;bottom:16px;z-index:1000;background:var(--surface,#fff);border:1px solid var(--line,#E2D8C8);border-radius:14px;box-shadow:0 18px 50px rgba(15,39,71,.18);padding:18px 20px;display:none;gap:18px;align-items:center;justify-content:space-between;flex-wrap:wrap;max-width:780px;margin:0 auto;font-family:var(--f-body,Inter,system-ui,sans-serif)}' +
    '.bl-ck.show{display:flex}' +
    '.bl-ck strong{font-family:var(--f-head,system-ui,sans-serif);color:var(--ink,#0F2747);font-size:1rem;display:block;margin-bottom:4px}' +
    '.bl-ck p{font-size:.9rem;line-height:1.5;color:var(--muted,#6B6256);max-width:540px;margin:0}' +
    '.bl-ck a{color:var(--brick-dark,#9E3A22);text-decoration:underline}' +
    '.bl-ck-btns{display:flex;gap:10px;flex:none}' +
    '.bl-ck button{font-family:var(--f-head,system-ui,sans-serif);font-weight:700;font-size:.95rem;padding:12px 22px;border-radius:10px;cursor:pointer;min-height:46px;border:2px solid var(--brick,#C0492C)}' +
    '.bl-ck .ck-refuse{background:var(--surface,#fff);color:var(--brick-dark,#9E3A22)}' +
    '.bl-ck .ck-accept{background:var(--brick,#C0492C);color:#fff}' +
    '.bl-ck .ck-short{display:none}' +
    // Mobile : bandeau sur une ligne, posé AU-DESSUS de la barre d'appel (.mbar)
    // pour que le bouton « Appeler » reste visible avant tout choix.
    '@media(max-width:760px){.bl-ck{left:8px;right:8px;bottom:8px;padding:10px 12px;gap:10px;flex-wrap:nowrap;border-radius:12px;box-shadow:0 8px 24px rgba(15,39,71,.16)}' +
    '.bl-ck strong,.bl-ck .ck-long{display:none}.bl-ck .ck-short{display:block;font-size:.8rem;line-height:1.35}' +
    '.bl-ck-btns{gap:6px}.bl-ck button{padding:7px 11px;min-height:40px;font-size:.85rem;border-width:2px}}';

  var box;
  function construireBandeau(){
    if(box) return box;
    var st = document.createElement('style');
    st.textContent = css;
    document.head.appendChild(st);
    box = document.createElement('div');
    box.className = 'bl-ck';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-live', 'polite');
    box.setAttribute('aria-label', 'Gestion des cookies');
    box.innerHTML =
      '<div><strong>Cookies de mesure d\'audience</strong>' +
      '<p class="ck-long">Avec votre accord, nous utilisons Google Analytics et Google Ads pour compter les visites et savoir quelles pages et quelles annonces amènent des demandes de devis. Aucun cookie n\'est déposé si vous refusez. <a href="/confidentialite.html">En savoir plus</a></p>' +
      '<p class="ck-short">Cookies de mesure Google, rien sans accord. <a href="/confidentialite.html">Détails</a></p></div>' +
      '<div class="bl-ck-btns"><button type="button" class="ck-refuse">Refuser</button><button type="button" class="ck-accept">Accepter</button></div>';
    document.body.appendChild(box);
    box.querySelector('.ck-accept').onclick = function(){
      ecrireChoix('accept'); box.classList.remove('show'); chargerGA();
    };
    box.querySelector('.ck-refuse').onclick = function(){
      ecrireChoix('refuse'); box.classList.remove('show');
      if(loaded){ supprimerCookiesGA(); location.reload(); }
    };
    return box;
  }

  // Sur mobile, le bandeau se cale juste au-dessus de la barre d'appel fixe.
  function placer(){
    if(!box) return;
    var bar = document.querySelector('.mbar'), h = 0;
    if(bar){
      var cs = getComputedStyle(bar);
      if(cs.display !== 'none' && cs.position === 'fixed') h = bar.offsetHeight;
    }
    box.style.bottom = h ? (h + 8) + 'px' : '';
  }
  function montrer(){
    construireBandeau().classList.add('show');
    placer();
    window.addEventListener('resize', placer);
  }

  // Rouvre le bandeau (lien « Gérer les cookies »).
  window.blCookies = montrer;

  function init(){
    var choix = lireChoix();
    if(choix === 'accept'){ chargerGA(); return; }
    if(choix === 'refuse') return;
    montrer();
  }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
