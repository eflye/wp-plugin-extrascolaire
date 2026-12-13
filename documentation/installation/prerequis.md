# Prérequis

## Objectif

Vérifiez l'environnement WordPress et PHP avant d'installer le plugin sur un site d'hébergement.

## Avant de commencer

Vous devez pouvoir administrer le site WordPress, installer une extension et configurer son hébergement HTTPS. Préparez également un transport d'e-mails fiable pour les liens de connexion des familles.

## Étapes

1. Vérifiez que WordPress est en version **5.8** ou ultérieure. Le plugin déclare `Requires at least: 5.8`.
2. Vérifiez que PHP est en version **7.4** ou ultérieure, conformément à `Requires PHP: 7.4` et à la contrainte du projet. C'est un minimum de compatibilité : en production, utilisez une version de PHP encore maintenue (8.2 ou 8.3), cf. [Versions et dépendances](versions-dependances.md).
3. Vérifiez que les extensions PHP **mbstring** et **iconv** sont actives : elles servent aux factures, au mandat SEPA, aux menus et à l'import du calendrier. Les images PHP courantes les embarquent ; sans elles, le plugin refuse de s'activer.
4. Activez une primitive de chiffrement PHP : **libsodium** (`sodium_crypto_secretbox`) est utilisée en priorité ; **OpenSSL** (`openssl_encrypt` en AES-256-GCM) constitue le repli accepté. Au moins l'une des deux extensions doit être disponible pour enregistrer les IBAN ; sinon le plugin refuse l'enregistrement plutôt que de stocker une donnée bancaire en clair.
5. Servez le site exclusivement en HTTPS. Les liens de connexion sans mot de passe et les données personnelles transitent par le navigateur ; un certificat TLS valide est donc obligatoire avant l'ouverture aux familles.
6. Vérifiez les extensions complémentaires nécessaires aux fonctions que vous activerez : **ZipArchive** pour les exports ODS, **DOM/libxml** pour l'export bancaire `pain.008`, et les deux pour lire et remplir le fichier Excel de [choix des menus du fournisseur](../gestion-quotidienne/choix-menus-fournisseur.md) et lire ses [notes de changement](../gestion-quotidienne/notes-changement-fournisseur.md). Elles ne sont pas requises pour afficher les écrans de base, mais les fonctions correspondantes échoueront sans elles.
7. Configurez un transport d'e-mails fiable (SMTP ou équivalent chez l'hébergeur) et testez-le avant toute mise en service. Le plugin s'appuie sur `wp_mail()` ; la page [Envoi des e-mails (SMTP)](emails-smtp.md) détaille ce point.
8. Derrière un proxy inverse (Nginx Proxy Manager, répartiteur de charge, CDN), vérifiez que PHP voit l'adresse IP du visiteur et non celle du proxy. Les limites de débit (demandes de lien de connexion, d'inscription, écran des intervenants) se comptent par adresse IP : avec l'adresse du proxy, tous les visiteurs partagent le même compteur, et quelques requêtes suffisent à bloquer la connexion de toutes les familles.
    - L'image Docker officielle `wordpress` (Apache) active `mod_remoteip`, qui lit déjà l'en-tête `X-Forwarded-For` d'un proxy sur un réseau privé : rien à faire.
    - Sinon (nginx et PHP-FPM, Apache sans `mod_remoteip`), déclarez dans `wp-config.php` l'en-tête posé par le proxy : `define( 'PSC_CLIENT_IP_HEADER', 'HTTP_X_FORWARDED_FOR' );`. Le plugin en lit le dernier maillon, celui que le proxy ajoute ; si plusieurs proxys se succèdent, ajoutez `define( 'PSC_TRUSTED_PROXIES', 2 );` (leur nombre). Ne déclarez pas cette constante sans proxy : l'en-tête serait alors fourni par le visiteur lui-même.
    - Pour vérifier, exportez le journal d'audit (**Périscolaire › Journal d'audit**) après quelques connexions depuis des réseaux différents : la colonne `ip` doit montrer des adresses différentes, pas toujours la même adresse privée.
9. Laissez le type d'environnement WordPress à **production** (valeur par défaut) : ne posez ni la constante ni la variable d'environnement `WP_ENVIRONMENT_TYPE` à `local` ou `development`, valeurs réservées aux postes de développement et aux tests. Elles coupent la limitation de fréquence des formulaires publics (essais de codes des intervenants, demandes de lien de connexion, demandes d'inscription). **Périscolaire › Maintenance** le signale à l'étape des réglages.

## Résultat attendu

Le serveur respecte les versions minimales, dispose de mbstring, d'iconv et de libsodium ou OpenSSL, sert WordPress en HTTPS et possède les extensions nécessaires aux exports prévus.

## Pour aller plus loin

- [Installation et activation](installation-activation.md)
- [Versions et dépendances](versions-dependances.md)
- [Envoi des e-mails (SMTP)](emails-smtp.md)
- [Sauvegarde et mise à jour](sauvegarde-mise-a-jour.md)
