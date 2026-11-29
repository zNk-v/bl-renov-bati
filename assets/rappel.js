/* ===== Formulaire « Brian vous rappelle » (toutes les pages) =====
   Envoie la demande à /lead.php, qui l'envoie par e-mail à Sitaly (transmise à Brian par SMS).
   Anti-spam : champ piège « site_web » + délai minimum de 3 s.
   En cas d'échec, on affiche le numéro à appeler : aucune demande ne doit rester sans réponse. */
(function(){
  var DELAI_MIN_MS = 3000;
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

      fetch('/lead.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
          nom: val(form, 'nom'), telephone: val(form, 'telephone'), ville: val(form, 'ville'),
          type_travaux: val(form, 'type_travaux'), site_web: val(form, 'site_web'), page: location.pathname
        })
      })
      .then(function(r){ return r.json().catch(function(){ return {ok:false}; }); })
      .then(function(d){
        afficher(form, !!d.ok);
        if(d.ok && window.blTrack) window.blTrack('generate_lead', {formulaire: 'rappel', canal: 'email'});
      })
      .catch(function(){ afficher(form, false); })
      .finally(function(){ if(btn){ btn.disabled = false; btn.textContent = btn.dataset.label || 'Être rappelé'; } });
    });
  }

  function init(){ document.querySelectorAll('form[data-rappel]').forEach(brancher); }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
