<?php
/* ===== Demande de rappel : e-mail gratuit (FormSubmit) à Sitaly, qui transmet à Brian =====
   Reçoit le formulaire « Brian vous rappelle » (POST JSON depuis assets/rappel.js).
   1. Enregistre la demande dans ../leads/AAAA-MM.csv (hors du site public), pour ne jamais en perdre une.
   2. Envoie un e-mail via FormSubmit (gratuit). Hostinger ne peut pas envoyer : le domaine n'a pas de boîte mail.
      L'e-mail contient un lien vers sms-brian.html, qui ouvre Messages avec le SMS pour Brian déjà écrit. */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const FORMSUBMIT_ID = '9cfbdbd5d17d71f9bc438f6d9e4e248a';

function reponse($code, $data) { http_response_code($code); echo json_encode($data); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reponse(405, ['ok' => false]);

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

// Limites anti-abus : 3 demandes par heure et par adresse IP, 30 par jour au total.
$dossier = dirname(__DIR__) . '/leads';
if (!is_dir($dossier)) @mkdir($dossier, 0750, true);
$ipFile = $dossier . '/.ip-' . md5(($_SERVER['REMOTE_ADDR'] ?? '') . date('YmdH'));
$nbIp = is_file($ipFile) ? (int)file_get_contents($ipFile) : 0;
if ($nbIp >= 3) reponse(429, ['ok' => false, 'raison' => 'limite']);
@file_put_contents($ipFile, $nbIp + 1);
$jourFile = $dossier . '/.mail-' . date('Ymd');
$nbJour = is_file($jourFile) ? (int)file_get_contents($jourFile) : 0;
if ($nbJour >= 30) reponse(429, ['ok' => false, 'raison' => 'limite']);

// 1. Journal (sauvegarde).
$fh = @fopen($dossier . '/' . date('Y-m') . '.csv', 'a');
if ($fh) { fputcsv($fh, [date('Y-m-d H:i:s'), $nom, $telAffiche, $ville, $travaux, $page], ';'); fclose($fh); }

// 2. E-mail via FormSubmit (gratuit). L'identifiant remplace l'adresse e-mail, qui reste hors du dépôt public.
//    Referer fixe : l'activation FormSubmit a été faite avec cette URL.
$smsBrian = 'A rappeler : ' . $nom . ' ' . $telAffiche
  . ($travaux !== '' ? ' - ' . $travaux : '')
  . ($ville !== '' ? ' - ' . $ville : '')
  . ' (site)';
$ch = curl_init('https://formsubmit.co/ajax/' . FORMSUBMIT_ID);
curl_setopt_array($ch, [
  CURLOPT_POST => true,
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_TIMEOUT => 15,
  CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json',
    'Origin: https://lafleur-toiture.fr', 'Referer: https://lafleur-toiture.fr/ramonage.html'],
  CURLOPT_POSTFIELDS => json_encode([
    '_subject' => 'Rappel demandé : ' . $nom . ($ville !== '' ? ' (' . $ville . ')' : '') . ' - ' . $telAffiche,
    '_template' => 'table',
    'Nom' => $nom,
    'Téléphone' => $telAffiche,
    'Ville' => $ville ?: '-',
    'Travaux' => $travaux ?: '-',
    'Page' => $page,
    'Transférer à Brian par SMS (appuyer sur le lien)' => 'https://lafleur-toiture.fr/sms-brian.html#' . rawurlencode($smsBrian),
    'Texte du SMS' => $smsBrian,
  ]),
]);
$rep = json_decode((string)curl_exec($ch), true);
curl_close($ch);
$ok = is_array($rep) && in_array($rep['success'] ?? '', [true, 'true'], true);
if (!$ok) { error_log('lead.php FormSubmit : ' . json_encode($rep)); reponse(502, ['ok' => false, 'raison' => 'envoi']); }
@file_put_contents($jourFile, $nbJour + 1);
reponse(200, ['ok' => true]);
