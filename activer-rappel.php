<?php
/* ===== Page d'activation du formulaire de rappel =====
   Remplace la création manuelle de lead-config.php dans le gestionnaire de fichiers.
   On colle la clé API Brevo et le numéro qui reçoit les SMS ; la page écrit
   ../lead-config.php (hors du site public) et envoie un SMS + un e-mail d'essai.
   Protégée par un code d'activation : seule son empreinte SHA-256 est dans ce fichier public. */

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

const CODE_SHA256 = '6c1682e0c7180414a3d8930b7ccc0251434c8bf9de951b3560280d4f87e8a74e';

$base = dirname(__DIR__);
$cfgFile = $base . '/lead-config.php';
$dossier = $base . '/leads';
if (!is_dir($dossier)) @mkdir($dossier, 0750, true);
$cfg = is_file($cfgFile) ? (require $cfgFile) : null;
if (!is_array($cfg)) $cfg = null;

function brevo_req($cle, $methode, $chemin, $corps = null) {
  $ch = curl_init('https://api.brevo.com/v3/' . $chemin);
  $opts = [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 12,
    CURLOPT_CUSTOMREQUEST => $methode,
    CURLOPT_HTTPHEADER => ['accept: application/json', 'content-type: application/json', 'api-key: ' . $cle],
  ];
  if ($corps !== null) $opts[CURLOPT_POSTFIELDS] = json_encode($corps);
  curl_setopt_array($ch, $opts);
  $rep = curl_exec($ch);
  $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  return [$code >= 200 && $code < 300, $code, json_decode((string)$rep, true)];
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$messages = [];   // [type, texte] avec type = ok | ko | info
$fini = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // 5 essais par heure, pour bloquer qui tenterait de deviner le code.
  $essaisFile = $dossier . '/.activation-' . date('YmdH');
  $essais = is_file($essaisFile) ? (int)file_get_contents($essaisFile) : 0;
  if ($essais >= 5) {
    $messages[] = ['ko', 'Trop d’essais. Attendez une heure puis recommencez.'];
  } else {
    @file_put_contents($essaisFile, $essais + 1);
    $code = strtoupper(trim((string)($_POST['code'] ?? '')));
    $cle = trim((string)($_POST['cle'] ?? ''));
    $tel = preg_replace('/\D+/', '', (string)($_POST['tel'] ?? ''));
    if (strpos($tel, '33') === 0 && strlen($tel) === 11) $tel = '0' . substr($tel, 2);

    if (!hash_equals(CODE_SHA256, hash('sha256', $code))) {
      $messages[] = ['ko', 'Le code d’activation n’est pas le bon.'];
    } elseif ($cle === '' && !$cfg) {
      $messages[] = ['ko', 'Collez la clé API Brevo.'];
    } elseif (!preg_match('/^0[67]\d{8}$/', $tel)) {
      $messages[] = ['ko', 'Entrez un numéro de portable à 10 chiffres, par exemple 06 12 34 56 78.'];
    } else {
      if ($cle === '') $cle = $cfg['brevo_api_key'];
      [$ok, $http, $compte] = brevo_req($cle, 'GET', 'account');
      if (!$ok) {
        $messages[] = ['ko', 'Brevo refuse cette clé (code ' . $http . '). Vérifiez que vous avez copié la clé en entier, elle commence par « xkeysib- ».'];
      } else {
        $credits = null;
        foreach (($compte['plan'] ?? []) as $p) if (($p['type'] ?? '') === 'sms') $credits = (float)($p['credits'] ?? 0);
        $nouveau = [
          'brevo_api_key'   => $cle,
          'sms_to'          => '+33' . substr($tel, 1),
          'sms_sender'      => $cfg['sms_sender'] ?? 'Lafleur',
          'email_to'        => $cfg['email_to'] ?? 'contact@sitaly.fr',
          'email_from'      => $cfg['email_from'] ?? 'contact@sitaly.fr',
          'max_sms_per_day' => $cfg['max_sms_per_day'] ?? 20,
        ];
        $php = "<?php\n// Écrit par activer-rappel.php le " . date('d/m/Y H:i') . "\nreturn " . var_export($nouveau, true) . ";\n";
        if (@file_put_contents($cfgFile, $php, LOCK_EX) === false) {
          $messages[] = ['ko', 'Impossible d’écrire la configuration sur l’hébergement.'];
        } else {
          @chmod($cfgFile, 0640);
          $cfg = $nouveau;
          $fini = true;
          $messages[] = ['ok', 'Clé Brevo acceptée et configuration enregistrée.'];
          $messages[] = $credits === null || $credits < 1
            ? ['ko', 'Le compte Brevo n’a aucun crédit SMS. Achetez un pack de SMS, puis revenez ici relancer l’essai.']
            : ['ok', 'Crédits SMS disponibles : ' . (int)$credits . '.'];

          $tel2 = trim(chunk_split($tel, 2, ' '));
          [$smsOk, $smsHttp, $smsRep] = brevo_req($cle, 'POST', 'transactionalSMS/sms', [
            'sender' => $nouveau['sms_sender'],
            'recipient' => '33' . substr($tel, 1),
            'content' => 'Essai Lafleur Toiture : les demandes de rappel du site arriveront sur ce numero.',
            'type' => 'transactional',
          ]);
          $messages[] = $smsOk
            ? ['ok', 'SMS d’essai envoyé au ' . $tel2 . '. Il arrive en moins d’une minute.']
            : ['ko', 'Le SMS d’essai n’est pas parti (code ' . $smsHttp . ' : ' . ($smsRep['message'] ?? 'erreur inconnue') . ').'];

          [$mailOk, $mailHttp, $mailRep] = brevo_req($cle, 'POST', 'smtp/email', [
            'sender' => ['name' => 'Site Lafleur Toiture', 'email' => $nouveau['email_from']],
            'to' => [['email' => $nouveau['email_to']]],
            'subject' => 'Essai : formulaire de rappel activé',
            'textContent' => "Le formulaire de rappel de lafleur-toiture.fr est activé.\nLes SMS partent vers le $tel2.\nChaque demande vous arrivera aussi en copie ici.",
          ]);
          $messages[] = $mailOk
            ? ['ok', 'E-mail d’essai envoyé à ' . $nouveau['email_to'] . '.']
            : ['ko', 'L’e-mail d’essai n’est pas parti (code ' . $mailHttp . ' : ' . ($mailRep['message'] ?? 'erreur inconnue') . ').'];
        }
      }
    }
  }
}

$telActuel = $cfg ? '0' . substr(preg_replace('/\D+/', '', $cfg['sms_to']), 2) : '';
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Activer le formulaire de rappel</title>
<style>
  body{margin:0;background:#f6f3ee;color:#1d1d1b;font:17px/1.5 system-ui,-apple-system,sans-serif}
  main{max-width:520px;margin:40px auto;padding:28px;background:#fff;border-radius:16px;box-shadow:0 2px 14px rgba(0,0,0,.06)}
  h1{font-size:1.4rem;margin:0 0 6px}
  p.sous{margin:0 0 22px;color:#666}
  label{display:block;font-weight:600;margin:16px 0 6px}
  small{display:block;color:#777;font-weight:400;margin-top:4px}
  input{display:block;width:100%;box-sizing:border-box;padding:13px;border:1px solid #ccc;border-radius:10px;font:inherit}
  button{margin-top:22px;width:100%;padding:15px;border:0;border-radius:12px;background:#c0492c;color:#fff;font:700 1.05rem system-ui,sans-serif;cursor:pointer}
  .msg{padding:12px 14px;border-radius:10px;margin:0 0 10px}
  .ok{background:#e7f5ea;color:#1e5e2f}.ko{background:#fdecea;color:#8a1f11}
  .etat{margin:0 0 18px;color:#444}
</style>
</head>
<body>
<main>
  <h1>Activer le formulaire de rappel</h1>
  <p class="sous">Collez la clé Brevo et le portable qui doit recevoir les SMS, puis cliquez sur Activer.</p>
  <?php foreach ($messages as [$t, $m]): ?><p class="msg <?= $t ?>"><?= e($m) ?></p><?php endforeach; ?>
  <?php if ($cfg && !$fini): ?><p class="etat">Déjà activé. Les SMS partent vers le <?= e(trim(chunk_split($telActuel, 2, ' '))) ?>. Vous pouvez changer le numéro ci-dessous.</p><?php endif; ?>
  <form method="post" autocomplete="off">
    <label>Code d’activation<input name="code" required value="<?= e($_POST['code'] ?? '') ?>"></label>
    <label>Clé API Brevo
      <input name="cle" <?= $cfg ? '' : 'required' ?> placeholder="xkeysib-…">
      <?php if ($cfg): ?><small>Laissez vide pour garder la clé déjà enregistrée.</small><?php endif; ?>
    </label>
    <label>Portable qui reçoit les SMS
      <input name="tel" type="tel" inputmode="tel" required value="<?= e($_POST['tel'] ?? $telActuel) ?>" placeholder="06 12 34 56 78">
      <small>Pour l’essai, mettez votre propre numéro. Ensuite, revenez mettre celui de Brian : 06 43 14 22 97.</small>
    </label>
    <button type="submit">Activer et envoyer un essai</button>
  </form>
</main>
</body>
</html>
