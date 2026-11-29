<?php
/* ===== Demande de rappel : e-mail gratuit à Sitaly, qui transmet à Brian =====
   Reçoit le formulaire « Brian vous rappelle » (POST JSON depuis assets/rappel.js).
   1. Enregistre la demande dans ../leads/AAAA-MM.csv (hors du site public), pour ne jamais en perdre une.
   2. Envoie un e-mail via la fonction mail() de l'hébergeur (gratuit, sans compte ni clé).
      L'e-mail contient un bouton qui ouvre Messages sur l'iPhone avec le SMS pour Brian déjà écrit. */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const DESTINATAIRE = 'contact@sitaly.fr';
const EXPEDITEUR = 'site@lafleur-toiture.fr';
const PORTABLE_BRIAN = '+33643142297';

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

// 2. E-mail.
function h($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
$smsBrian = 'A rappeler : ' . $nom . ' ' . $telAffiche
  . ($travaux !== '' ? ' - ' . $travaux : '')
  . ($ville !== '' ? ' - ' . $ville : '')
  . ' (site)';
$lienSms = 'sms:' . PORTABLE_BRIAN . '&body=' . rawurlencode($smsBrian);
$lienTel = 'tel:+33' . substr($chiffres, 1);
$bouton = 'display:inline-block;padding:14px 20px;margin:6px 6px 6px 0;border-radius:10px;text-decoration:none;font-weight:700;font-size:16px';

$html = '<div style="font-family:-apple-system,Helvetica,Arial,sans-serif;font-size:16px;color:#1d1d1b;line-height:1.5">'
  . '<p style="margin:0 0 12px"><b>Nouvelle demande de rappel</b> sur lafleur-toiture.fr</p>'
  . '<table style="border-collapse:collapse;margin:0 0 16px">'
  . '<tr><td style="padding:3px 14px 3px 0;color:#777">Nom</td><td><b>' . h($nom) . '</b></td></tr>'
  . '<tr><td style="padding:3px 14px 3px 0;color:#777">Téléphone</td><td><b>' . h($telAffiche) . '</b></td></tr>'
  . '<tr><td style="padding:3px 14px 3px 0;color:#777">Ville</td><td>' . h($ville ?: '-') . '</td></tr>'
  . '<tr><td style="padding:3px 14px 3px 0;color:#777">Travaux</td><td>' . h($travaux ?: '-') . '</td></tr>'
  . '<tr><td style="padding:3px 14px 3px 0;color:#777">Page</td><td>' . h($page) . '</td></tr>'
  . '</table>'
  . '<a href="' . h($lienSms) . '" style="' . $bouton . ';background:#c0492c;color:#fff">Transférer à Brian par SMS</a>'
  . '<a href="' . h($lienTel) . '" style="' . $bouton . ';background:#fff;color:#1d1d1b;border:1.5px solid #1d1d1b">Appeler le client</a>'
  . '<p style="margin:14px 0 0;color:#777;font-size:14px">Le premier bouton ouvre Messages avec le SMS pour Brian déjà écrit : il suffit d’appuyer sur Envoyer.<br>'
  . 'Texte du SMS : ' . h($smsBrian) . '</p>'
  . '</div>';

$sujet = 'Rappel demandé : ' . $nom . ($ville !== '' ? ' (' . $ville . ')' : '') . ' - ' . $telAffiche;
$entetes = implode("\r\n", [
  'MIME-Version: 1.0',
  'Content-Type: text/html; charset=UTF-8',
  'Content-Transfer-Encoding: 8bit',
  'From: =?UTF-8?B?' . base64_encode('Site Lafleur Toiture') . '?= <' . EXPEDITEUR . '>',
  'Reply-To: ' . EXPEDITEUR,
]);
$ok = @mail(DESTINATAIRE, '=?UTF-8?B?' . base64_encode($sujet) . '?=', $html, $entetes, '-f' . EXPEDITEUR);
if (!$ok) { error_log('lead.php mail() a échoué'); reponse(502, ['ok' => false, 'raison' => 'envoi']); }
@file_put_contents($jourFile, $nbJour + 1);
reponse(200, ['ok' => true]);
