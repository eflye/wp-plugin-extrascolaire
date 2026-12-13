# Tâches planifiées

## Objectif

Surveillez les tâches automatiques du plugin et vérifiez que WP-Cron les exécute régulièrement.

## Fonctionnement de WP-Cron

WP-Cron se déclenche lors des visites du site et non à une heure fixe. Sur un site peu fréquenté, configurez un vrai cron système qui appelle `wp-cron.php` afin de ne pas retarder les purges et les envois.

## Tâches récurrentes

| Tâche | Fréquence | Rôle |
|---|---|---|
| `psc_purge_audit_log` | quotidienne | efface le contenu des lignes du journal d'audit dont la durée de conservation est dépassée (seuls la date, le code d'action et les empreintes restent, pour la chaîne d'intégrité), puis supprime ces lignes dès qu'aucune ligne plus ancienne n'est conservée ; archive et supprime aussi le fichier de repli `journal-acces.log` |
| `psc_purge_conversations` | quotidienne | supprime les échanges avec les familles 395 jours après leur dernier message, pièces jointes comprises |
| `psc_cleanup_impersonations` | quotidienne | referme les consultations d'espace famille expirées et supprime celles de plus de 365 jours |
| `psc_send_scheduled_messages` | horaire | envoie les messages programmés arrivés à échéance |
| `psc_cleanup_message_receipts` | quotidienne | supprime les messages de la mairie (diffusions), avec leurs destinataires et accusés de lecture, un an après la fin de leur année scolaire ; un message envoyé entre deux années suit l'année suivante. Sa pièce jointe est retirée de la médiathèque si plus rien ne l'utilise |
| `psc_purge_departed_children` | quotidienne | supprime la fiche des enfants sortis depuis plus de 400 jours, puis les foyers sans enfant ni activité depuis 400 jours (fiche anonymisée s'il reste des factures), les attestations d'assurance des années terminées (à partir du 1er octobre qui suit) et, si la conservation des factures est activée dans Réglages › Confidentialité, les factures arrivées au terme de leur durée de conservation |
| `psc_cleanup_requests` | quotidienne | supprime les demandes d'inscription non confirmées (7 jours), traitées (90 jours) ou restées en attente (180 jours), ainsi que les liens de connexion expirés des e-mails de notification |
| `psc_envois_reprise` | toutes les 15 minutes | reprend les envois restés en attente (menus, factures, commandes et réponses au fournisseur, avis de fermeture du service ou d'une prestation, forfaits journée modifiés, e-mails des messages aux familles) depuis plus de 10 minutes (coupure de la messagerie, page interrompue) ; les échecs, eux, ne se relancent qu'à la main. Une fois par jour, supprime le suivi des envois de plus de 13 mois |

## Alerte de retard

Si une tâche récurrente du plugin a plus de six heures de retard, un avis rouge **« les tâches planifiées ne s'exécutent plus »** s'affiche sur le tableau de bord de WordPress et sur celui de Périscolaire. Il liste les tâches concernées et le retard de la plus ancienne. Tant que l'avis reste affiché, les purges prévues par la politique de conservation et la reprise des envois sont à l'arrêt.

C'est le cas typique d'un WordPress en conteneur : WP-Cron compte sur les visites et sur un appel du site vers lui-même, qui échoue souvent dans un conteneur. La solution est de faire appeler `wp-cron.php` par l'hébergement, par exemple toutes les cinq minutes depuis la machine hôte :

```bash
*/5 * * * * curl -fsS -o /dev/null https://votre-site.fr/wp-cron.php?doing_wp_cron
```

Ajoutez ensuite `define('DISABLE_WP_CRON', true);` à `wp-config.php` (ou la variable d'environnement équivalente de votre image) pour que les visites ne le déclenchent plus en double. L'avis disparaît au passage suivant du cron, une fois les tâches rattrapées.

## Tâches ponctuelles

Deux événements sont déclenchés à l'usage et ne sont pas récurrents : `psc_conversation_notify` regroupe les notifications d'un même échange, et `psc_envois_lot` traite par paquets un envoi de la file (menus, factures, fermetures, messages aux familles…). L'événement `psc_send_message_emails` ne sert plus qu'aux messages envoyés avant la version qui a fait passer leurs e-mails par la file : il les y verse, comme la tâche `psc_envois_reprise`.

## Résultat attendu

Les tâches récurrentes apparaissent dans le planificateur WordPress et s'exécutent dans les délais attendus, y compris sur un site peu visité grâce au cron système.

## Pour aller plus loin

- [Installation et activation](installation-activation.md)
- [Sauvegarde et mise à jour](sauvegarde-mise-a-jour.md)
- [Données personnelles (RGPD)](../rgpd.md)
