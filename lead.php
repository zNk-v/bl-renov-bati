<?php
/* ===== Demande de rappel : SMS à Brian + copie par e-mail =====
   Reçoit le formulaire « Brian vous rappelle » (POST JSON depuis assets/rappel.js).
   1. Enregistre la demande dans ../leads/AAAA-MM.csv (hors du site public), pour ne jamais en perdre une.
   2. Envoie un SMS à Brian via l'API Brevo.
   3. Envoie une copie par e-mail (Brevo) pour le suivi.
   Les secrets (clé Brevo, numéros, e-mail) sont dans ../lead-config.php, hors du dépôt GitHub
   et hors du dossier public. Modèle : lead-config.example.php. */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reponse($code, $data) { http_response_code($code); echo json_encode($data); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reponse(405, ['ok' => false]);

$base = dirname(__DIR__);
$cfgFile = $base . '/lead-config.php';
if (!is_file($cfgFile)) reponse(503, ['ok' => false, 'raison' => 'config']);
$cfg = require $cfgFile;

// Même site uniquement.
$origine = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
if ($origine !== '' && !preg_match('#^https://(www\.)?lafleur-toiture\.fr(/|$)#', $origine)) reponse(403, ['ok' => false]);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) reponse(400, ['ok' => false]);

function champ($in, $k, $max) {
  $v = trim((string)($in[$k] ?? ''));
  $v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v);
  return mb_substr($v, 0, $max);
}
$nom = champ($in, 'nom', 60);
$tel = champ($in, 'telephone', 25);
$ville = champ($in, 'ville', 60);
$travaux = champ($in, 'type_travaux', 60);
$page = champ($in, 'page', 120);

// Robot : champ piège rempli -> faux succès, rien n'est envoyé.
if (champ($in, 'site_web', 200) !== '') reponse(200, ['ok' => true]);

// Téléphone français : 10 chiffres commençant par 0, ou +33.
$chiffres = preg_replace('/\D+/', '', $tel);
if (strpos($chiffres, '33') === 0 && strlen($chiffres) === 11) $chiffres = '0' . substr($chiffres, 2);
if ($nom === '' || !preg_match('/^0[1-9]\d{8}$/', $chiffres)) reponse(422, ['ok' => false, 'raison' => 'champs']);
$telAffiche = trim(chunk_split($chiffres, 2, ' '));

// Limites anti-abus : 3 demandes par heure et par adresse IP, plafond de SMS par jour.
$dossier = $base . '/leads';
if (!is_dir($dossier)) @mkdir($dossier, 0750, true);
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$ipFile = $dossier . '/.ip-' . md5($ip . date('YmdH'));
$nbIp = is_file($ipFile) ? (int)file_get_contents($ipFile) : 0;
if ($nbIp >= 3) reponse(429, ['ok' => false, 'raison' => 'limite']);
@file_put_contents($ipFile, $nbIp + 1);
$jourFile = $dossier . '/.sms-' . date('Ymd');
$nbJour = is_file($jourFile) ? (int)file_get_contents($jourFile) : 0;

// 1. Journal (sauvegarde).
$ligne = [date('Y-m-d H:i:s'), $nom, $telAffiche, $ville, $travaux, $page];
$fh = @fopen($dossier . '/' . date('Y-m') . '.csv', 'a');
if ($fh) { fputcsv($fh, $ligne, ';'); fclose($fh); }

function brevo($cfg, $chemin, $corps) {
  $ch = curl_init('https://api.brevo.com/v3/' . $chemin);
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 12,
    CURLOPT_HTTPHEADER => ['accept: application/json', 'content-type: application/json', 'api-key: ' . $cfg['brevo_api_key']],
    CURLOPT_POSTFIELDS => json_encode($corps),
  ]);
  $rep = curl_exec($ch);
  $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  return [$code >= 200 && $code < 300, $code, $rep];
}

// Texte SMS sans caractères hors alphabet GSM, pour tenir en un seul SMS.
function gsm($s) {
  $s = strtr($s, ['â'=>'a','ä'=>'a','ê'=>'e','ë'=>'e','î'=>'i','ï'=>'i','ô'=>'o','û'=>'u','ç'=>'c','œ'=>'oe','É'=>'E','È'=>'E','Ê'=>'E','À'=>'A','Â'=>'A','Î'=>'I','Ô'=>'O','Û'=>'U','’'=>"'",'–'=>'-','—'=>'-']);
  return preg_replace('/[^\x20-\x7EàéèùìòÇ]/u', '', $s);
}

// 2. SMS à Brian.
$smsOk = false;
if ($nbJour < (int)($cfg['max_sms_per_day'] ?? 20)) {
  $texte = gsm('A rappeler : ' . $nom . ' ' . $telAffiche
    . ($travaux !== '' ? ' - ' . $travaux : '')
    . ($ville !== '' ? ' - ' . $ville : '')
    . ' (site)');
  $texte = mb_substr($texte, 0, 155);
  [$smsOk, $smsCode, $smsRep] = brevo($cfg, 'transactionalSMS/sms', [
    'sender' => $cfg['sms_sender'],
    'recipient' => preg_replace('/\D+/', '', $cfg['sms_to']),
    'content' => $texte,
    'type' => 'transactional',
  ]);
  if ($smsOk) @file_put_contents($jourFile, $nbJour + 1);
  else error_log('lead.php SMS ' . $smsCode . ' ' . $smsRep);
}

// 3. Copie par e-mail.
$corps = "Nouvelle demande de rappel sur lafleur-toiture.fr\n\n"
  . "Nom : $nom\nTéléphone : $telAffiche\nVille : $ville\nTravaux : $travaux\nPage : $page\n\n"
  . ($smsOk ? "SMS envoyé à Brian." : "ATTENTION : le SMS à Brian n'est pas parti. Transmettez-lui ce contact.");
[$mailOk, $mailCode, $mailRep] = brevo($cfg, 'smtp/email', [
  'sender' => ['name' => 'Site Lafleur Toiture', 'email' => $cfg['email_from']],
  'to' => [['email' => $cfg['email_to']]],
  'subject' => ($smsOk ? '' : '[SMS NON ENVOYÉ] ') . 'Rappel demandé : ' . $nom . ($ville !== '' ? ' (' . $ville . ')' : ''),
  'textContent' => $corps,
]);
if (!$mailOk) error_log('lead.php mail ' . $mailCode . ' ' . $mailRep);

if (!$smsOk && !$mailOk) reponse(502, ['ok' => false, 'raison' => 'envoi']);
reponse(200, ['ok' => true]);
