/* ===== Formulaire « Brian vous rappelle » (toutes les pages) =====
   Envoie la demande à /lead.php (journal), puis par e-mail à Sitaly via FormSubmit ; Sitaly la transmet à Brian par SMS.
   Anti-spam : champ piège « site_web » + délai minimum de 3 s.
   En cas d'échec, on affiche le numéro à appeler : aucune demande ne doit rester sans réponse. */
(function(){
  var DELAI_MIN_MS = 3000;
  var FORMSUBMIT_ID = '9cfbdbd5d17d71f9bc438f6d9e4e248a'; // identifiant FormSubmit de Sitaly (remplace l'adresse e-mail)
  var ouverture = Date.now();

  function val(form, name){ var el = form.elements[name]; return el ? String(el.value || '').trim() : ''; }

  function afficher(form, ok){
    var box = form.parentNode.querySelector('.rappel-ok');
    if(!box) return;
    box.querySelector('strong').textContent = ok ? 'C’est noté !' : 'Oups, l’envoi n’a pas fonctionné';
    box.querySelector('p').textContent = ok
      ? 'Votre demande est bien partie. Brian vous rappelle dans la journée, du lundi au samedi.'
      : 'Appelez directement Brian au 06 43 14 22 97, il vous répond.';
    if(ok) form.style.display = 'none';
    box.style.display = 'block';
  }

  function brancher(form){
    form.addEventListener('submit', function(e){
      e.preventDefault();
      if(!form.reportValidity()) return;
      var chiffres = val(form, 'telephone').replace(/\D+/g, '').replace(/^33/, '0');
      if(!/^0[1-9]\d{8}$/.test(chiffres)){
        form.elements.telephone.setCustomValidity('Entrez un numéro à 10 chiffres, par exemple 06 12 34 56 78.');
        form.reportValidity();
        form.elements.telephone.setCustomValidity('');
        return;
      }
      // Robot détecté : faux succès, rien n'est envoyé.
      if(val(form, 'site_web') || Date.now() - ouverture < DELAI_MIN_MS){ afficher(form, true); return; }

      var btn = form.querySelector('button[type=submit]');
      if(btn){ btn.disabled = true; btn.dataset.label = btn.textContent; btn.textContent = 'Envoi en cours…'; }

      var nom = val(form, 'nom'), ville = val(form, 'ville'), travaux = val(form, 'type_travaux');
      var tel = chiffres.replace(/(\d{2})(?=\d)/g, '$1 ');
      var sms = 'A rappeler : ' + nom + ' ' + tel + (travaux ? ' - ' + travaux : '') + (ville ? ' - ' + ville : '') + ' (site)';

      function envoyerEmail(){
        // E-mail à Sitaly via FormSubmit (gratuit), avec le lien qui prépare le SMS pour Brian.
        // keepalive : l'envoi continue même si le visiteur quitte la page (FormSubmit répond parfois en 30 à 60 s).
        // FormData (et pas JSON) : pas de requête préalable CORS, plus sûr avec keepalive.
        var fd = new FormData();
        fd.append('_subject', 'Rappel demandé : ' + nom + (ville ? ' (' + ville + ')' : '') + ' - ' + tel);
        fd.append('_template', 'table');
        fd.append('Nom', nom);
        fd.append('Téléphone', tel);
        fd.append('Ville', ville || '-');
        fd.append('Travaux', travaux || '-');
        fd.append('Page', location.pathname);
        fd.append('Transférer à Brian par SMS (appuyer sur le lien)', 'https://lafleur-toiture.fr/sms-brian.html#' + encodeURIComponent(sms));
        fd.append('Texte du SMS', sms);
        return fetch('https://formsubmit.co/ajax/' + FORMSUBMIT_ID, {
          method: 'POST', keepalive: true, headers: {'Accept': 'application/json'}, body: fd
        })
        .then(function(r){ return r.json(); })
        .then(function(d){ return d.success === true || d.success === 'true'; })
        .catch(function(){ return false; });
      }
      function succes(){
        afficher(form, true);
        if(window.blTrack) window.blTrack('generate_lead', {formulaire: 'rappel', canal: 'email'});
      }

      // 1. Journal sur le serveur (et contrôle anti-abus).
      fetch('/lead.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
          nom: nom, telephone: val(form, 'telephone'), ville: ville,
          type_travaux: travaux, site_web: val(form, 'site_web'), page: location.pathname
        })
      })
      .then(function(r){
        if(r.status === 422 || r.status === 429){ afficher(form, false); return; }
        var email = envoyerEmail();
        // Demande enregistrée sur le serveur : on confirme tout de suite, l'e-mail suit en arrière-plan.
        if(r.ok){ succes(); return; }
        // Serveur en panne : on attend l'e-mail pour savoir si la demande est bien partie.
        return email.then(function(ok){ if(ok) succes(); else afficher(form, false); });
      })
      .catch(function(){
        return envoyerEmail().then(function(ok){ if(ok) succes(); else afficher(form, false); });
      })
      .finally(function(){ if(btn){ btn.disabled = false; btn.textContent = btn.dataset.label || 'Être rappelé'; } });
    });
  }

  function init(){ document.querySelectorAll('form[data-rappel]').forEach(brancher); }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
