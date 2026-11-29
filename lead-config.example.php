<?php
/* Modèle de configuration pour lead.php.
   NE PAS remplir ce fichier-ci : il est public sur GitHub.
   Sur Hostinger, créer une copie nommée lead-config.php dans le dossier
   domains/lafleur-toiture.fr/ (le dossier qui CONTIENT public_html, pas dedans),
   puis y coller la clé API Brevo. */
return [
  'brevo_api_key'   => 'COLLER_ICI_LA_CLE_API_BREVO',
  'sms_to'          => '+33643142297',      // portable qui reçoit les SMS (Brian)
  'sms_sender'      => 'Lafleur',           // nom affiché, 3 à 11 lettres, sans espace
  'email_to'        => 'contact@sitaly.fr', // copie de chaque demande
  'email_from'      => 'contact@sitaly.fr', // expéditeur validé dans Brevo
  'max_sms_per_day' => 20,                  // plafond anti-abus
];
