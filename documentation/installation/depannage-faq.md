# Dépannage et FAQ

## Pourquoi l'alerte indique-t-elle que le dossier des documents est inutilisable ?

Le répertoire privé n'existe pas ou n'est pas accessible en écriture. Vérifiez `PSC_PRIVATE_DIR` dans `wp-config.php`, le dossier parent et les droits du processus PHP. Tant que ce point n'est pas corrigé, les justificatifs et les factures ne peuvent ni être enregistrés ni téléchargés.

## Pourquoi les documents des familles semblent-ils accessibles sans connexion ?

L'hébergement expose probablement le répertoire privé à partir d'une URL publique, ou le serveur ignore les garde-fous `.htaccess`/`web.config`. Déplacez `PSC_PRIVATE_DIR` hors de la racine web ou ajoutez une règle équivalente dans la configuration du serveur, puis testez une URL de document en navigation privée.

## L'alerte indique que la mise à jour de la base de données est incomplète

Une étape de la mise à jour du schéma a rencontré une erreur SQL. Les étapes précédentes sont conservées, et la version n'avance pas au-delà de la dernière étape réussie. Une nouvelle tentative reprend à l'étape indiquée à chaque ouverture du backoffice. L'alerte donne l'étape, la nature de la requête et la table, sans aucune donnée personnelle. Si elle persiste, vérifiez avec l'hébergeur les droits de modification des tables (`ALTER`, `CREATE`), le quota et les délais d'exécution. Le **Journal d'audit** trace l'arrêt (« systeme.montee_de_version_echec ») puis la réussite (« systeme.montee_de_version »).

## L'alerte indique que la base de données est trop ancienne pour cette version

La base est à un schéma antérieur à 4.15.0 (extension antérieure à 5.28.0). Cette version ne porte plus les migrations correspondantes : rien n'a été modifié. Réinstallez la **5.32.1**, laissez-la mettre la base à jour (**Périscolaire › Maintenance**), puis installez de nouveau la version courante. Voir [Notes de mise à jour](notes-mise-a-jour.md).

## L'alerte indique que des documents n'ont pas pu être déplacés

Après un changement de `PSC_PRIVATE_DIR`, certains fichiers sont restés à l'ancien emplacement. Aucun fichier n'est supprimé, mais ces documents ne peuvent pas être téléchargés tant qu'ils ne sont pas au nouvel emplacement. Deux causes possibles :

- **Même nom, contenu différent aux deux endroits :** comparez les deux fichiers, conservez le bon au nouvel emplacement et supprimez l'autre copie.
- **Droits insuffisants :** le processus PHP doit pouvoir modifier les deux dossiers.

Rechargez ensuite une page du backoffice : le déplacement reprend et l'alerte disparaît dès qu'il est complet.

## Pourquoi l'alerte indique-t-elle que les contraintes de base de données ne sont pas posées ?

L'hébergement a refusé une modification de schéma, ou des données existantes empêchent la pose d'une contrainte. Consultez la liste affichée dans l'alerte, corrigez les données concernées et vérifiez les quotas et le moteur de table. Le plugin retente automatiquement à chaque ouverture du backoffice.

## L'alerte signale « Unicité de l'e-mail du second parent » : que faire ?

Plusieurs foyers partagent la même adresse de second parent. Or cette adresse sert au second parent à se connecter, elle doit donc désigner un seul foyer. Ouvrez **Périscolaire › Fiches familles**, retrouvez les foyers concernés et corrigez ou retirez l'adresse en double. L'alerte disparaît d'elle-même à l'ouverture suivante du backoffice.

## Un agent ne voit plus le menu Périscolaire, ou seulement une partie

Depuis la version 5.20.0, l'accès se donne par habilitations sur le profil de chaque agent, et le rôle Éditeur n'a plus aucun accès. Cochez les habilitations de l'agent, cf. [Accès des agents de la mairie](acces-agents.md). Le tableau de bord reste réservé aux administrateurs.

## Des allergies affichent « Accès restreint »

L'agent n'a pas l'habilitation **Données de santé**. C'est voulu : accordez-la uniquement aux personnes qui en ont besoin pour la sécurité des enfants.

## Un menu, une facture, une commande fournisseur ou un message est indiqué « en échec »

L'e-mail n'a pas été accepté par le serveur d'envoi. Vérifiez d'abord la messagerie ([Envoi des e-mails (SMTP)](emails-smtp.md)), puis relancez depuis l'écran concerné : **Relancer les échecs** pour un menu, **Envoyer toutes les factures non envoyées** pour les factures, **Relancer l'envoi** pour une commande fournisseur, **Relancer les échecs d'envoi** sur l'écran de suivi d'un message aux familles. Seuls les envois en échec repartent, sans doublon.

Sur le suivi d'un message, **Relancer les non-lecteurs** est un rappel : il renvoie l'e-mail à toutes les familles qui n'ont pas encore lu le message, y compris celles qui l'ont déjà reçu.

## Une famille ne parvient pas à déposer son attestation d'assurance

Le fichier est vérifié sur son contenu : il doit s'agir d'un vrai PDF, JPEG ou PNG, complet, de 1 Mo au plus. Un fichier renommé, abîmé, trop lourd, ou un PDF contenant du JavaScript est refusé. Demandez à la famille de réenregistrer le document en PDF, ou de le photographier.

## L'adresse du calendrier scolaire n'est pas enregistrée

Elle doit être une adresse web publique (`http` ou `https`). Une adresse qui désigne le serveur lui-même ou un réseau interne est refusée, et l'adresse précédente est conservée. Laissez le champ vide pour utiliser l'adresse officielle du ministère.

## Une correction faite dans « Présences déclarées » n'apparaît ni dans le planning ni sur la facture

Avant la version 5.39.0, la correction manuelle de la mairie (cocher ou décocher une prestation, puis **Enregistrer et notifier la famille**) n'était jamais enregistrée, sans message d'erreur. Mettez l'extension à jour, puis refaites les corrections concernées, cf. [Notes de mise à jour](notes-mise-a-jour.md). Depuis la 5.39.0, la correction s'applique et se relit aussitôt à l'écran.

## Le passage d'année affiche « rien n'a été modifié »

Une écriture a échoué et le passage a été entièrement annulé : aucun enfant n'est à moitié promu. Réglez la cause (base de données, hébergement), puis confirmez de nouveau depuis le récapitulatif, qui est resté disponible.

## Les familles lisent « Collectivité (à adapter) »

Le responsable du traitement n'est pas renseigné. Ouvrez **Périscolaire › Réglages**, rubrique **Confidentialité**, et remplissez au moins **Responsable du traitement**. Contrôlez l'**Aperçu** avant d'enregistrer.

## Pourquoi certaines factures ne sont-elles pas supprimées ?

Une facture déjà envoyée à une famille, ou rectifiée après envoi, ne se supprime pas : seules les factures jamais envoyées le sont. Pour un environnement de test, voir le mode debug décrit dans [Factures PDF](../facturation/factures-pdf.md).

## Une alerte rouge signale le « mode debug de la facturation »

L'option WP-CLI `psc_invoice_debug_delete` est active (`wp option get psc_invoice_debug_delete` affiche `1`) : les factures envoyées peuvent être supprimées. Sur un site de production, désactivez-la avec `wp option delete psc_invoice_debug_delete`.

## Pourquoi le journal d'audit signale-t-il un problème ?

Une écriture du journal a échoué, une écriture a eu lieu sans le verrou de chaînage ou une action n'est pas classée dans le registre. Cliquez sur **Voir le journal** (ou **Voir les actions non classées dans le journal**), vérifiez le fichier de repli `journal-acces.log` (dans le répertoire privé du plugin) et corrigez la cause d'accès à la base ou l'action inconnue avant de remettre le compteur à zéro avec **Remettre le compteur à zéro**.

Une écriture sans verrou de chaînage survient quand plusieurs actions sont journalisées au même instant et que l'attente du verrou dépasse deux secondes : la ligne est écrite quand même, mais la vérification de la section **Intégrité** (**Vérifier la chaîne sur les 1 000 dernières entrées**) peut alors signaler une rupture de chaîne qui n'est pas une altération. Tant que l'alerte en signale, une rupture n'est donc pas à elle seule la preuve d'une modification directe en base. **Remettre le compteur à zéro** remet à zéro les écritures en échec, les verrous manqués et la liste des actions non classées ; les valeurs précédentes sont notées dans le journal.

Le fichier de repli ne contient que l'heure (UTC), le code de l'action et un message technique dont les valeurs sont masquées : jamais les détails de l'action. Au-delà de 256 Ko, il est archivé en `journal-acces.log.1`, et la purge quotidienne supprime chaque fichier resté sans écriture pendant la durée de conservation « normal » du journal.

## Pourquoi un avis dit-il que les tâches planifiées ne s'exécutent plus ?

Au moins une tâche récurrente du plugin (purges, reprise des envois, messages programmés) a plus de six heures de retard : WP-Cron ne tourne plus. Faites appeler `wp-cron.php` régulièrement par l'hébergement, comme décrit dans [Tâches planifiées](taches-planifiees.md#alerte-de-retard).

## Pourquoi les e-mails ne partent-ils pas ?

Vérifiez le relais et le test réel décrits dans [Envoi des e-mails (SMTP)](emails-smtp.md). Sans transport fonctionnel, les liens de connexion, les notifications et les factures ne peuvent pas parvenir aux familles.
