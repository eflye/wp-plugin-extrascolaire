# Audit du 11/12/2026 — Facturation et SEPA

[Retour à la synthèse](../2026-12-11-audit.md)

## Synthèse du périmètre

Le cœur du calcul est sain : montants en centimes entiers de bout en bout, instantané et archivage des versions cohérents avec la décision « factures jamais réécrites », horodatages conformes à AGENTS §4.1, export pain.008 strict (validation XSD, aucun lot partiel) et contrôles IBAN/BIC identiques entre banking.js et helpers/banking.php (comparés ligne à ligne). Les défauts se concentrent autour du calcul, sur le cycle de vie de la facture : la régénération ignore les foyers dont les déclarations sont retombées à zéro, la rectification fait disparaître la version reçue du portail des familles (alors que la documentation dit l'inverse) et conserve le pointage « reçu » sur un montant modifié. Viennent ensuite des écarts entre ce que les formulaires acceptent et ce que l'export pain.008 exige, deux numérotations pour une même facture, des erreurs de génération avalées et un envoi possible sans PDF quand le chemin du fichier est vide. Les redondances sont modestes (helpers FPDF, tables de mois, validations SEPA copiées) et le code mort se limite à quelques branches. Non couvert : aucune exécution (tests, PHPStan, génération réelle de PDF), la bibliothèque FPDF elle-même, et Psc_Envois, Psc_Retention et Psc_Privacy, lus seulement à leurs points d'appel depuis la facturation ; le seul contrôle hors dépôt est la lecture de PHPMailer et de wp_mail() dans le conteneur de test local.

## Constats retenus (16)

| Réf. | Gravité | Catégorie | Effort | Vérification | Constat |
|---|---|---|---|---|---|
| [FAC-01](#fac-01) | haute | incohérence | M | confirmé | La régénération ne corrige jamais une facture dont les déclarations sont retombées à zéro |
| [FAC-02](#fac-02) | moyenne | incohérence | M | confirmé | Après rectification, la version reçue par la famille n'est plus consultable nulle part, contrairement à la documentation et à l'infobulle |
| [FAC-03](#fac-03) | moyenne | incohérence | M | confirmé | Le pointage « paiement reçu » survit à une rectification : le nouveau montant est compté comme payé |
| [FAC-04](#fac-04) | moyenne | incohérence | S | confirmé | Facture sans PDF : erreurs FPDF non interceptées, puis envoi « réussi » sans pièce jointe |
| [FAC-05](#fac-05) | moyenne | incohérence | M | confirmé | Les formulaires acceptent des coordonnées bancaires que l'export pain.008 refuse, et une seule famille bloque tout le lot |
| [FAC-06](#fac-06) | moyenne | incohérence | M | confirmé | Une facture émise est rectifiée pour un simple changement de nom ou de fratrie, hors des cas décidés |
| [FAC-07](#fac-07) | moyenne | incohérence | M | confirmé | État des comptes : « payé » dépend du mode de paiement du jour, modifiable sans habilitation Facturation |
| [FAC-08](#fac-08) | moyenne | incohérence | S | confirmé | Deux numérotations pour une même facture : PDF « AA-MM-NNN-Rn », exports « FC-AAAAMM-id » |
| [FAC-09](#fac-09) | moyenne | incohérence | M | confirmé | Les erreurs de génération par famille sont avalées : l'écran annonce toujours un succès |
| [FAC-10](#fac-10) | basse | incohérence | S | confirmé | Mandat SEPA : la documentation parle d'un téléchargement qui n'existe pas, et le mandat est omis en silence sans ICS |
| [FAC-11](#fac-11) | basse | incohérence | S | confirmé | Messages de l'écran Factures qui contredisent le comportement de la régénération |
| [FAC-12](#fac-12) | basse | incohérence | S | non vérifié | Export général et pain.008 : gestion d'erreur différente de l'export des prélèvements |
| [FAC-13](#fac-13) | basse | incohérence | S | non vérifié | Nom du créancier : valeur par défaut différente selon l'endroit |
| [FAC-14](#fac-14) | basse | incohérence | S | non vérifié | Règles bancaires (environ 70 Ko de JSON) injectées sur toutes les pages du portail |
| [FAC-15](#fac-15) | basse | redondance | M | non vérifié | Code dupliqué autour des PDF, des exports et des validations SEPA |
| [FAC-16](#fac-16) | basse | code mort | S | non vérifié | Variables, branches et méthodes jamais utilisées dans la facturation |

<a id="fac-01"></a>

### FAC-01 — La régénération ne corrige jamais une facture dont les déclarations sont retombées à zéro

**Gravité** : haute · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-invoices.php:80-88`, `includes/class-psc-invoices.php:93-98`, `includes/class-psc-invoices.php:131-134`, `includes/class-psc-invoices.php:266-268`, `includes/class-psc-admin-invoices.php:240-246`, `includes/class-psc-invoices.php:729-737`

**Constat.** generate_month() ne visite que les foyers actifs qui ont encore au moins une déclaration dans le mois, et generate_one() sort en erreur avant store_invoice() quand le calcul ne donne aucune ligne. Si toutes les déclarations d'un foyer sont retirées après une première génération (correction par la mairie, absences, foyer désactivé), sa facture n'est plus jamais recalculée. Un brouillon garde alors son ancien total et part avec « Envoyer toutes les factures non envoyées ». Une facture déjà envoyée n'est jamais rectifiée, et son ancien montant reste dans les exports de prélèvement (CSV, ODS, pain.008). Aucun autre code n'écrit dans psc_invoices hors suppression du mois et purges (grep sur includes/).

**Preuve.** generate_month() : « if (!in_array(true, $day, true)) continue; $parent_ids[$child_parent[$cid]] = true; » puis boucle sur array_keys($parent_ids) seulement. compute_lines() : « if (!$has_data) { return new WP_Error('no_data', …) } », renvoyé par generate_one() ligne 132-134, avant store_invoice() ligne 147. handle_send_all_invoices() : « if (!$inv->sent_at) { Psc_Envois::lancer('facture', …) » sans autre contrôle. sepa_rows() lit « i.total » de toute facture du mois.

**Correction proposée.** Dans generate_month(), ajouter aux foyers à traiter ceux qui ont déjà une facture pour le mois. Quand le calcul ne donne plus aucune ligne : supprimer le brouillon jamais envoyé (ligne et PDF) ; pour une facture émise, faire trancher la mairie (version rectifiée à 0 € ou avoir), puis l'implémenter par le chemin d'archivage existant. Couvrir le cas dans bin/verify-billing-rule.php ou tests/integration/invoice-snapshot.php.

**Contre-vérification (confirmé).** Le défaut existe tel que décrit : generate_month() ne retient que les foyers actifs ayant encore une déclaration (includes/class-psc-invoices.php:63-67 et 80-88) et generate_one() sort sur « no_data » (:131-134, :266-268) avant store_invoice() (:147), erreur que la boucle avale (:93-98) alors que le commentaire :47-50 promet que « la régénération corrige ». Aucun autre appelant ne recalcule une facture (generate_one n'est appelée que par generate_month, bin/ et tests/), handle_send_all_invoices envoie tout brouillon sans autre contrôle (includes/class-psc-admin-invoices.php:242-246) et sepa_rows() reprend i.total, brouillons compris (:729-737). Rien dans docs/feuille-de-route.md ne le liste ni ne l'assume (P2-02 ne vise que transactions et retours SQL). Nuance omise par l'auditeur : pour un brouillon, « Supprimer les factures non envoyées du mois » (delete_month, :651-658) offre un contournement manuel ; pour une facture déjà envoyée il n'en existe aucun hors mode debug, d'où la gravité maintenue. La correction est bonne à condition de traiter comme « émise » une facture sent_at NULL qui porte déjà une version archivée, et de faire trancher le cas des foyers désactivés (exclus de generate_month mais pas de l'envoi groupé).

<a id="fac-02"></a>

### FAC-02 — Après rectification, la version reçue par la famille n'est plus consultable nulle part, contrairement à la documentation et à l'infobulle

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-invoices.php:337-347`, `includes/class-psc-invoices.php:925-932`, `includes/class-psc-invoices.php:605-612`, `includes/class-psc-frontend-documents.php:116-119`, `templates/admin-factures.php:185`, `documentation/familles/factures-documents.md:12`, `includes/class-psc-privacy.php:256`

**Constat.** Une rectification remet sent_at à NULL sur la ligne de facture. Or « Mes factures » et le téléchargement côté famille exigent sent_at : la facture disparaît donc de l'espace de la famille jusqu'à l'envoi de la version -R2. La version 1 archivée (psc_invoice_versions et son PDF) n'est proposée sur aucun écran, ni au portail ni au backoffice : versions_for_invoice() n'est appelée que par les tests. L'export RGPD passe par la même requête et omet aussi la facture pendant cette période. La documentation des familles et l'infobulle du backoffice affirment le contraire.

**Preuve.** store_invoice() : « 'sent_at' => null, » (rectification). get_for_parent() : « WHERE parent_id = %d AND sent_at IS NOT NULL ». handle_parent_download_invoice() : « || empty($invoice->sent_at)) { wp_die(… 'Facture introuvable.' » . admin-factures.php:185 : « la version précédente est archivée et reste téléchargeable ». factures-documents.md:12 : « vous recevez une nouvelle facture sous un numéro distinct (se terminant par -R2), et l'ancienne reste consultable ». grep versions_for_invoice : seulement tests/integration/invoice-snapshot.php:165 et data-protection-contracts.php:105.

**Correction proposée.** Lister les versions archivées envoyées (psc_invoice_versions.sent_at non nul) dans get_for_parent() ou dans une méthode voisine, et les afficher dans templates/portal-factures.php avec un téléchargement qui vérifie l'appartenance au foyer. Ajouter au backoffice un lien « version n » sous la mention « Rectifiée ». Inclure ces versions dans l'export RGPD. Ajouter un scénario Playwright : la facture reste visible côté famille après rectification, et un autre foyer ne peut pas télécharger la version archivée.

**Contre-vérification (confirmé).** La rectification remet sent_at à NULL (includes/class-psc-invoices.php:338-347) et les deux accès famille exigent sent_at : get_for_parent() (:925-932, seul lecteur de templates/portal-factures.php via class-psc-frontend.php:693) et handle_parent_download_invoice() (includes/class-psc-frontend-documents.php:117) ; l'export RGPD passe par la même méthode (includes/class-psc-privacy.php:256). La table psc_invoice_versions n'est lue par aucun écran : hors class-psc-invoices.php, seuls class-psc-retention.php et le schéma la citent, et versions_for_invoice() (:605) n'a d'appelants que tests/integration/invoice-snapshot.php:165 et data-protection-contracts.php:105. L'infobulle (templates/admin-factures.php:185 « reste téléchargeable ») et documentation/familles/factures-documents.md:12 (« l'ancienne reste consultable ») sont donc fausses, et la décision §6 de la feuille de route (:126) n'exige que l'archivage, pas cette disparition. Gravité ramenée à moyenne : aucune perte de données (PDF archivé sur disque, déjà reçu par e-mail), pas d'erreur de montant ni de fuite ; le trou côté portail est transitoire jusqu'à l'envoi de la -R2. La correction proposée est adaptée ; le téléchargement d'une version archivée doit vérifier parent_id de la version côté serveur.

<a id="fac-03"></a>

### FAC-03 — Le pointage « paiement reçu » survit à une rectification : le nouveau montant est compté comme payé

**Gravité** : moyenne (annoncée : haute) · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-invoices.php:338-347`, `includes/class-psc-invoices.php:580-591`, `includes/class-psc-invoices.php:897-899`, `templates/admin-factures.php:192`

**Constat.** Quand une facture émise est rectifiée, total, version, lines_json, pdf_path, sent_at et created_at sont réécrits, mais payment_received_at est conservé et n'est pas recopié dans la version archivée. Une facture chèque ou espèces pointée « Reçu » pour 50 € puis rectifiée à 80 € reste « Reçu » ; l'état des comptes additionne 80 € en « payé » et 0 € en « dû ». L'écart ne ressort sur aucun écran.

**Preuve.** store_invoice(), branche $issued : « $wpdb->update($t_inv, array('total' => $total, 'version' => $version, 'lines_json' => …, 'pdf_path' => null, 'sent_at' => null, 'created_at' => current_time('mysql')), array('id' => $invoice_id)); », sans payment_received_at. archive_version() n'insère pas ce champ (la table psc_invoice_versions n'a pas la colonne). family_accounts() : « $paid = … || !empty($row->payment_received_at) || $cents === 0; $accounts[$id][$paid ? 'paid' : 'due'] += $cents; ».

**Correction proposée.** À la rectification, conserver la date de paiement avec la version archivée (colonne payment_received_at dans psc_invoice_versions : changement de schéma, point d'arrêt AGENTS §3.1) et remettre payment_received_at à NULL sur la nouvelle version quand le total change. À défaut, afficher « reçu pour la version n, écart de x € » sur l'écran Factures et dans l'état des comptes.

**Contre-vérification (confirmé).** Confirmé : la branche $issued de store_invoice() réécrit total, version, lines_json, pdf_path, sent_at et created_at sans toucher payment_received_at (includes/class-psc-invoices.php:338-347), archive_version() ne le recopie pas (:580-591) et la table psc_invoice_versions n'a pas la colonne (includes/migrations/schema.php:251-266). family_accounts() classe alors le nouveau total entier en « payé » (:897-899) et templates/admin-factures.php:192 continue d'afficher « Reçu » ; templates/admin-comptes-familles.php n'affiche aucun écart. Aucune décision de la feuille de route ne couvre ce cas. Gravité ramenée à moyenne : il faut la séquence envoi, pointage, puis rectification, uniquement pour chèque ou espèces, et la ligne porte tout de même « Rectifiée — version 2 » et « Non envoyée » (admin-factures.php:176, 184-187). La correction est incomplète : remettre payment_received_at à NULL ferait apparaître la totalité du nouveau montant comme due alors qu'une partie est encaissée (le modèle n'a pas de montant reçu) ; l'affichage « reçu pour la version n, écart de x € » ou un montant encaissé est préférable, et la colonne ajoutée relève du point d'arrêt schéma (AGENTS §3.1).

<a id="fac-04"></a>

### FAC-04 — Facture sans PDF : erreurs FPDF non interceptées, puis envoi « réussi » sans pièce jointe

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-invoices.php:298-308`, `includes/class-psc-invoices.php:390-393`, `includes/class-psc-invoices.php:1208-1209`, `includes/class-psc-invoices.php:984-988`, `includes/class-psc-invoices.php:1044-1048`, `includes/helpers/files.php:126`, `includes/fpdf/fpdf.php:267`, `includes/class-psc-sepa-mandate.php:26-30`

**Constat.** store_invoice() écrit la ligne avec pdf_path NULL avant la construction du PDF. build_pdf() annonce « true|WP_Error » mais ne renvoie jamais d'erreur : FPDF lève une Exception (logo PNG entrelacé ou 16 bits, GIF sans GD…) que rien n'intercepte, alors que le mandat SEPA, lui, l'intercepte. La requête meurt et laisse une facture sans PDF. Pour une telle ligne, psc_private_path(NULL) renvoie le répertoire privé lui-même et file_exists() répond vrai : le garde-fou « no_file » est contourné. wp_mail() ignore alors la pièce jointe (PHPMailer exige is_file(), exception avalée par WordPress), le message part sans PDF et sent_at est posé. Côté téléchargement, readfile() est appelé sur un répertoire.

**Preuve.** store_invoice() : « 'pdf_path' => null, » à l'insertion (ligne 304) et à la rectification (ligne 342). write_pdf() : « if (is_wp_error($build_ok)) » alors que build_pdf() se termine par « $pdf->Output('F', $path); return true; ». fpdf.php:267 : « throw new Exception('FPDF error: '.$msg); ». deliver() : « $pdf_path = psc_private_path($invoice->pdf_path); if (!file_exists($pdf_path)) { return new WP_Error('no_file' … ». files.php:126 : « $abs = $segs ? $root . '/' . implode('/', $segs) : $root; ». Vérifié dans le conteneur de test (WordPress 7.1) : PHPMailer::fileIsAccessible() fait « $readable = is_file($path); » et wp_mail() « catch ( PHPMailer\PHPMailer\Exception $e ) { continue; } ».

**Correction proposée.** Dans deliver() et download(), refuser tout pdf_path vide et tester is_file() au lieu de file_exists(). Entourer build_pdf() d'un try/catch qui renvoie un WP_Error, comme Psc_Sepa_Mandate::build_temp_pdf(). Contrôler le format des logos à l'enregistrement des réglages ou ignorer un logo illisible. Remonter l'erreur à l'écran (voir le constat sur les erreurs de génération avalées).

**Contre-vérification (confirmé).** Chaîne vérifiée maillon par maillon : pdf_path NULL à l'insertion et à la rectification (includes/class-psc-invoices.php:304, :342), build_pdf() ne renvoie que true (:1208-1209) alors que FPDF lève une Exception (includes/fpdf/fpdf.php:264-267, PNG entrelacé :1342, 16 bits :1327) sans try/catch ni dans write_pdf() (:390-393) ni dans handle_generate_invoices, contrairement à Psc_Sepa_Mandate (includes/class-psc-sepa-mandate.php:26-30) ; les logos ne sont filtrés que par extension (:1244-1252) et enregistrés par simple absint (includes/class-psc-admin-config.php:291-292). psc_private_path(NULL) renvoie la racine privée (includes/helpers/files.php:126, :140), donc file_exists() est vrai dans deliver() (:984-988) et download() (:1044-1048) ; dans le conteneur de test (WordPress 7.1), PHPMailer::fileIsAccessible() utilise is_file() (PHPMailer.php:2064) et wp_mail() avale l'exception (pluggable.php:562-566), si bien que le message part sans PDF et sent_at est posé (:1021-1029). bin/verify-envois.php:257 ne couvre que le fichier supprimé, pas le chemin NULL. Deux aggravations non relevées : l'échec mkdir_fail (:386-388) laisse la même ligne sans PDF en silence, et une fois la facture datée envoyée, la régénération ne reconstruit plus jamais le PDF (issued et inchangé, :319-321). La correction est bonne ; y ajouter la reconstruction du PDF manquant d'une facture émise inchangée.

<a id="fac-05"></a>

### FAC-05 — Les formulaires acceptent des coordonnées bancaires que l'export pain.008 refuse, et une seule famille bloque tout le lot

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/helpers/banking.php:43`, `assets/js/banking.js:14`, `includes/class-psc-sepa-export.php:98-100`, `includes/class-psc-sepa-export.php:114`, `includes/class-psc-admin-familles.php:517`, `templates/admin-parents.php:67-70`, `templates/admin-parents.php:105`, `includes/class-psc-invoices.php:748-753`, `documentation/facturation/mandats-sepa.md:27`

**Constat.** Quatre écarts entre la saisie et l'export. (1) psc_valid_iban() et banking.js acceptent les 89 pays de iban-patterns.json, dont 47 hors zone SEPA (TN, TR, BR…) ; l'export exige la zone SEPA. (2) Le backoffice permet de passer un foyer en « Prélèvement automatique (SEPA) » sans IBAN, sans référence de mandat et sans date d'acceptation ; ces deux derniers champs ne sont écrits que par l'inscription et par « Mon profil ». (3) Dans ce cas, l'export CSV/ODS affiche « ILLISIBLE — ressaisir (clé de chiffrement changée) » pour un IBAN qui n'a jamais été saisi, car psc_decrypt(NULL) renvoie NULL. (4) Le champ BIC du backoffice famille n'a pas le contrôle navigateur posé sur les trois autres formulaires. Comme l'export ne produit jamais de lot partiel, un seul de ces foyers empêche le prélèvement de tout le mois, alors que la documentation annonce un fichier limité aux foyers ayant un mandat valide.

**Preuve.** banking.php:43 : « if (!isset($rules['patterns'][$country])) return false; » (aucun contrôle de zone). sepa-export.php:98 : « if (!$debtor_iban || !self::in_area($debtor_iban, self::SEPA)) $errors[] = … 'IBAN absent, invalide, illisible ou hors zone SEPA.' », :99 « référence unique de mandat (RUM) absente ou invalide », :114 « if ($errors) return new WP_Error('sepa_invalid', …) ». admin-familles.php:517 : « 'payment_mode' => psc_post('payment_mode'), ». grep sepa_mandate_ref : écrit seulement dans class-psc-frontend-profil.php:150 et class-psc-requests.php:952. invoices.php:753 : « 'iban' => $iban !== null ? $iban : __('ILLISIBLE — ressaisir (clé de chiffrement changée)' ». mandats-sepa.md:27 : « contient uniquement les factures positives des foyers actifs disposant d'un mandat valide ».

**Correction proposée.** Exposer la liste SEPA de Psc_Sepa_Export dans psc_banking_rules() et refuser dès la saisie (PHP et JS) un IBAN hors zone pour un prélèvement. Dans handle_edit_parent, refuser « prélèvement » sans IBAN valide, ou générer la référence (psc_parent_sepa_mandate_ref) et demander la date de signature du mandat papier. Distinguer « aucun IBAN » de « illisible » dans sepa_rows(). Ajouter data-bank-validation="bic" au champ du backoffice. Aligner la documentation (un foyer invalide bloque l'export) ou faire trancher la mairie sur l'exclusion des foyers invalides avec un rapport.

**Contre-vérification (confirmé).** Les quatre écarts existent : iban-patterns.json compte 89 pays dont 47 hors de la liste Psc_Sepa_Export::SEPA (vérifié par script), acceptés par psc_valid_iban() (includes/helpers/banking.php:43) et assets/js/banking.js:14 mais refusés à l'export (includes/class-psc-sepa-export.php:98) ; handle_edit_parent passe payment_mode sans exiger IBAN, RUM ni date (includes/class-psc-admin-familles.php:517, Psc_Parents::write_update :1092-1094), ces deux champs n'étant alimentés que par class-psc-frontend-profil.php:150-151 et class-psc-requests.php:944-952 ; psc_decrypt(NULL) renvoie NULL (includes/helpers/crypto.php:146) d'où la mention « ILLISIBLE » pour un IBAN jamais saisi (class-psc-invoices.php:753) ; le BIC de templates/admin-parents.php:105 n'a pas data-bank-validation (présent dans guest-request.php:173, portal-profil.php:168, admin-settings.php:362), la validation serveur existant toutefois (psc_bad_bic). Deux nuances : le blocage de tout le lot est un choix documenté (docs/export-pain008.md : « Une erreur bloque toute la remise, sans export partiel silencieux » ; sepa-export.php:67), et documentation/facturation/mandats-sepa.md:27 décrit le fichier produit sans promettre l'exclusion des foyers invalides (l'étape 3, ligne 15, demande de vérifier les mandats avant). Le vrai défaut est donc la saisie qui laisse créer des états bloquants, surtout le passage en prélèvement depuis le backoffice que rien ne permet ensuite de régulariser côté mairie. La variante « générer la RUM et saisir la date du mandat papier » contredit mandats-sepa.md:13 (« la mairie ne la saisit pas à sa place ») et la décision sur DtOfSgntr, et touche P2-14 encore ouvert : préférer le refus de « prélèvement » sans mandat accepté, ou une décision de la mairie.

<a id="fac-06"></a>

### FAC-06 — Une facture émise est rectifiée pour un simple changement de nom ou de fratrie, hors des cas décidés

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-invoices.php:176-182`, `includes/class-psc-invoices.php:439-447`, `includes/class-psc-invoices.php:460-464`, `includes/class-psc-invoices.php:514-521`, `docs/feuille-de-route.md:126`

**Constat.** La décision du 26/09/2026 limite la rectification à un changement de déclarations ou à un tarif ou statut daté dans le mois. Or la signature comparée par snapshot_differs() contient la liste de tous les enfants du foyer avec leur nom (même sans ligne facturée), le nom de l'enfant sur chaque ligne et le libellé de la prestation. Corriger l'orthographe d'un prénom, ou ajouter un enfant au foyer, puis régénérer un mois déjà envoyé produit donc une version -R2 au montant identique : sent_at est remis à NULL et la facture disparaît du portail (constat précédent sur la rectification).

**Preuve.** load_family() : « SELECT \* FROM $t_child WHERE parent_id = %d » (tous les enfants). build_snapshot() : « $enfants[$cid] = array('nom' => $names[$cid], 'cantine_sans_repas' => … ); » et « 'libelle' => (string) $lines[$key]['label'], … 'enfant' => isset($names[$cid]) ? $names[$cid] : null, ». snapshot_signature() : « 'enfants' => … , 'lignes' => … ». Feuille de route §6 : « elle n'est déclenchée que par un changement de déclarations ou un tarif / statut daté dans le mois ».

**Correction proposée.** Réduire la signature aux éléments facturants : par ligne, code de prestation, identifiant de l'enfant, quantité et prix unitaire ; statut sans repas des seuls enfants facturés ; total. Laisser noms et libellés dans l'instantané pour la lecture, hors comparaison. Prévoir la compatibilité avec les instantanés déjà stockés (comparer sur la projection réduite des deux côtés) et un test : renommer un enfant ne rectifie pas.

**Contre-vérification (confirmé).** Confirmé : load_family() charge tous les enfants du foyer (includes/class-psc-invoices.php:179-182), build_snapshot() inscrit leur nom dans 'enfants' ainsi que le nom et le libellé sur chaque ligne (:439-447, :460-464), et snapshot_signature() compare 'enfants' et 'lignes' en entier (:514-521) ; un prénom corrigé, un enfant ajouté ou un libellé de prestation renommé fait donc différer la signature d'une facture émise et déclenche la branche de rectification (:331-347). Cela contredit la décision du 26/09/2026 (docs/feuille-de-route.md:126) et l'intention du code lui-même : pdf_fingerprint() range noms et coordonnées « hors signature » (:142-145, :486-501) et bin/verify-performance.php:271-278 exige qu'un changement d'adresse ne rectifie pas une facture envoyée ; aucun test n'établit le comportement inverse pour les noms. L'effet est d'autant plus plausible que la régénération n'existe qu'au niveau du mois entier (class-psc-admin-invoices.php:181) : corriger une famille rectifie toutes celles dont un nom a changé. Gravité moyenne maintenue (montant identique, mais -R2 inutile, renvoi et disparition temporaire du portail). La correction proposée est juste, y compris la comparaison sur projection réduite des deux côtés pour les instantanés déjà stockés ; le libellé « (à partir du jj/mm) » ajouté par order_lines() (:417) doit lui aussi sortir de la comparaison.

<a id="fac-07"></a>

### FAC-07 — État des comptes : « payé » dépend du mode de paiement du jour, modifiable sans habilitation Facturation

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-invoices.php:898`, `includes/class-psc-invoices.php:872`, `templates/admin-comptes-familles.php:5`, `includes/class-psc-admin-familles.php:517`, `templates/admin-parents.php:67-70`, `includes/helpers/core.php:90`

**Constat.** family_accounts() considère payée toute facture d'un foyer dont le mode de paiement actuel est le prélèvement, quel que soit le mode en vigueur quand la facture a été émise. L'écran l'annonce, mais l'effet reste faux sur l'historique : passer un foyer en prélèvement efface d'un coup ses impayés par chèque, et le repasser en chèque rend « non payées » toutes ses factures déjà prélevées. Par ailleurs le bouton radio « Mode de paiement » n'est pas réservé à l'habilitation Facturation, contrairement aux coordonnées bancaires : un agent habilité aux seules familles peut faire basculer ces totaux.

**Preuve.** invoices.php:898 : « $paid = $row->payment_mode === 'prelevement' || !empty($row->payment_received_at) || $cents === 0; ». admin-comptes-familles.php:5 : « Les prélèvements sont considérés comme payés par défaut selon le mode de paiement actuel de la famille. ». admin-parents.php:69-70 : boutons radio payment_mode placés avant le « if (current_user_can('psc_manage_billing')) » de la ligne 80. core.php:90 : « 'psc_edit_parent' => 'psc_manage_families', ».

**Correction proposée.** Enregistrer le mode de paiement sur la facture au moment de la génération (colonne ou champ de l'instantané ; changement de schéma, point d'arrêt AGENTS §3.1) et fonder family_accounts(), set_payment_received() et la colonne « Paiement » sur cette valeur. Réserver la modification du mode de paiement à psc_manage_billing, dans le gabarit et dans handle_edit_parent.

**Contre-vérification (confirmé).** Les deux volets existent tels que décrits. includes/class-psc-invoices.php:898 calcule « payé » d'après p.payment_mode du jour (la jointure de :885 ne lit aucun mode sur la facture), et set_payment_received() (:871-872) comme la colonne « Paiement » (templates/admin-factures.php:191) suivent la même valeur courante. Ce comportement est voulu par le développement (annoncé dans templates/admin-comptes-familles.php:5 et figé par tests/pain008.spec.ts:104, qui exige qu'un passage en prélèvement solde les impayés), mais aucune décision de la mairie ne le couvre dans docs/feuille-de-route.md §6 : ce n'est donc pas un choix assumé opposable. Côté droits, handle_edit_parent() n'exige que psc_manage_families (includes/helpers/core.php:90) et écrit payment_mode sans condition (includes/class-psc-admin-familles.php:517), alors que seuls les champs bancaires passent par bank_fields_from_request(current_user_can('psc_manage_billing')) (:520) ; le changement reste toutefois journalisé (includes/helpers/audit.php:682). Correction à compléter : sans habilitation Facturation il faut retirer la clé payment_mode de $data (sinon Psc_Parents::update() :1092-1093 la ramène à « autre »), et la reprise des factures existantes ne peut pas retrouver le mode historique (l'empreinte PDF de :496 est un HMAC illisible) : la valeur de reprise est à faire valider.

<a id="fac-08"></a>

### FAC-08 — Deux numérotations pour une même facture : PDF « AA-MM-NNN-Rn », exports « FC-AAAAMM-id »

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `includes/class-psc-invoices.php:1180-1184`, `includes/class-psc-invoices.php:762`, `includes/class-psc-invoices.php:780`, `includes/class-psc-sepa-export.php:148`, `includes/class-psc-sepa-export.php:163`

**Constat.** Le PDF remis à la famille porte un numéro de la forme 26-10-042, suivi de -R2 après rectification. Les exports de prélèvement (colonne « N° facture » du CSV et de l'ODS, référence de bout en bout et libellé du pain.008) utilisent FC-202610-42, sans suffixe de version. Le libellé qui apparaît sur le relevé bancaire de la famille ne correspond donc à aucun numéro imprimé sur sa facture, et la mairie ne peut pas rapprocher un prélèvement de la version -R2 par son numéro.

**Preuve.** build_pdf() : « $invoice_num = substr($year, 2) . '-' . $month_num . '-' . str_pad((string) $invoice_id, 3, '0', STR_PAD_LEFT); if ((int) $version > 1) $invoice_num .= '-R' . (int) $version; ». sepa_rows() : « 'invoice_ref' => 'FC-' . str_replace('-', '', $mois) . '-' . (int) $r->invoice_id, ». sepa-export.php:163 : « 'Periscolaire ' . $month . ' - ' . $tx['ref'] ».

**Correction proposée.** Créer une méthode unique Psc_Invoices::number($invoice_id, $mois, $version), l'utiliser dans build_pdf() et dans sepa_rows() (en lisant i.version) ; le format du PDF respecte déjà le jeu de caractères et les 35 caractères de la référence SEPA. L'afficher aussi dans la liste du backoffice et dans l'export général.

**Contre-vérification (confirmé).** Les deux formats coexistent : build_pdf() imprime « AA-MM-NNN » puis « -Rn » (includes/class-psc-invoices.php:1180-1184), tandis que sepa_rows() fabrique « FC-AAAAMM-id » sans lire i.version (:762, la requête de :731-738 ne sélectionne pas la version). Cette référence alimente la colonne « N° facture » du CSV et de l'ODS (:799, :834), l'EndToEndId (includes/class-psc-sepa-export.php:148) et le libellé de relevé (:163). Aucun autre appelant ni aucune décision de la feuille de route ne justifie l'écart, et le commentaire de :1181-1183 pose lui-même le principe que l'export enfreint (deux documents de montants différents ne doivent pas circuler sous la même référence). L'impact reste limité : le mois et l'identifiant sont présents dans les deux formats, le rapprochement manuel est possible. Correction recevable (« 26-10-042-R2 » passe reference() de sepa-export.php:45-49), mais elle oblige à adapter tests/invoices.spec.ts:381 et tests/unit/sepa-export.php, et change la référence des mois déjà exportés en cas de réexport.

<a id="fac-09"></a>

### FAC-09 — Les erreurs de génération par famille sont avalées : l'écran annonce toujours un succès

**Gravité** : moyenne · **Catégorie** : incohérence · **Effort** : M · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : P2-02 (feuille de route §3) : discipline transaction et retours SQL à étendre à la génération des factures. Nouveau : la branche gen_error inatteignable et les erreurs d'archivage masquées par le message de succès.

**Emplacements** : `includes/class-psc-invoices.php:93-98`, `includes/class-psc-admin-invoices.php:181-184`, `templates/admin-factures.php:8-10`, `includes/class-psc-invoices.php:298-308`, `includes/class-psc-invoices.php:338-347`

**Constat.** generate_month() ne compte que les réussites et jette les WP_Error de generate_one() : archive déjà existante, archivage du PDF impossible, répertoire non créé. La mairie lit « Factures générées avec succès » alors que des rectifications ont été refusées. La branche « gen_error » du contrôleur et sa notice sont inatteignables : generate_month() ne renvoie une erreur que pour un mois mal formé, déjà refusé par la même expression régulière une ligne plus haut. Les retours de $wpdb->insert() et update() de store_invoice() ne sont pas vérifiés.

**Preuve.** generate_month() : « $result = self::generate_one(…); if (!is_wp_error($result)) { $count++; } ». handle_generate_invoices() : « if (!preg_match('/^\d{4}-\d{2}$/', $mois)) { self::redirect('psc_factures', 'invalid'); } $count = Psc_Invoices::generate_month($mois); if (is_wp_error($count)) { self::redirect('psc_factures', 'gen_error'); } ». store_invoice() : « $wpdb->insert($t_inv, …); return array((int) $wpdb->insert_id, 1, false); ».

**Correction proposée.** Faire renvoyer par generate_month() le nombre de factures générées, le nombre d'inchangées et la liste des échecs (identifiant du foyer et code d'erreur, hors « no_data »). Afficher une notice d'avertissement et l'écrire dans le journal d'audit sans donnée personnelle. Vérifier les retours SQL de store_invoice().

**Contre-vérification (confirmé).** generate_month() ne fait que compter les retours non-erreur (includes/class-psc-invoices.php:93-98) ; les WP_Error de generate_one() — psc_archive_exists et psc_archive_failed (:568, :574, :594), mkdir_fail (:387) — ne sont ni renvoyés ni journalisés, et l'écran affiche « Factures générées avec succès » dès que $count > 0 (includes/class-psc-admin-invoices.php:192, templates/admin-factures.php:8). La branche gen_error (admin-invoices.php:182-184) est bien inatteignable : la seule WP_Error de generate_month() est le mois mal formé (:43-45), déjà rejeté par la même expression à admin-invoices.php:177. Les retours de $wpdb->insert()/update() de store_invoice() ne sont pas testés (:298-308, :338-347, :367-371) : un insert en échec donne un identifiant 0 compté comme une réussite. Seule cette partie SQL est déjà listée ouverte (P2-02 « partiel », docs/feuille-de-route.md:71) ; l'avalement des erreurs et la notice morte ne le sont pas. À noter aussi que le compteur inclut les factures inchangées, ce que la correction proposée traite correctement.

<a id="fac-10"></a>

### FAC-10 — Mandat SEPA : la documentation parle d'un téléchargement qui n'existe pas, et le mandat est omis en silence sans ICS

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Déjà à la feuille de route** : P2-14 (feuille de route §3) pour le circuit de signature et d'archivage du mandat. Nouveau : la contradiction entre la documentation et le code, et l'omission silencieuse du mandat sans ICS.

**Emplacements** : `documentation/facturation/mandats-sepa.md:13`, `includes/class-psc-sepa-mandate.php:19-21`, `includes/class-psc-frontend-profil.php:133-170`, `includes/class-psc-requests.php:620-631`, `documentation/familles/profil-paiement.md:18`, `includes/class-psc-frontend-profil.php:123-124`

**Constat.** La documentation indique que la famille « télécharge le mandat généré ». Aucun écran ne le propose : le mandat est un PDF temporaire joint à l'e-mail de confirmation, puis supprimé. Si la mairie n'a pas encore saisi son identifiant créancier (la documentation place cette étape après celle de la famille), build_temp_pdf() renvoie null sans trace : le prélèvement est activé, l'e-mail part sans mandat, et ni la famille ni la mairie ne sont averties. La page « Profil et paiement » demande « le titulaire et l'IBAN » alors que le BIC est obligatoire côté serveur.

**Preuve.** mandats-sepa.md:13 : « renseigne ses coordonnées bancaires et télécharge le mandat généré ». sepa-mandate.php:20-21 : « $ics = get_option('psc_billing_org_ics', ''); if ($ics === '') return null; ». frontend-profil.php:169 : « Psc_Mailer::send_sepa_enabled($parent, $mandate ? array($mandate) : array()); ». grep « mandat » dans templates/portal-profil.php et guest-request.php : seulement le texte de la case d'acceptation, aucun lien. frontend-profil.php:123-124 : « $bic = psc_valid_bic(psc_post('sepa_bic')); if (!$bic) self::parent_form_redirect('profil_sepa_bad_bic'); ».

**Correction proposée.** Corriger les deux pages de documentation (mandat reçu par e-mail, BIC requis, ICS à saisir avant d'ouvrir le prélèvement). Signaler sur le tableau de bord ou l'écran Factures l'absence d'ICS dès qu'un foyer est en prélèvement, et journaliser un mandat non généré (code d'audit sans donnée bancaire). Le circuit de signature lui-même reste le point ouvert P2-14.

**Contre-vérification (confirmé).** Les citations sont exactes : documentation/facturation/mandats-sepa.md:13 parle d'un mandat « téléchargé » alors que le PDF est temporaire, joint à l'e-mail puis supprimé (includes/class-psc-sepa-mandate.php:4-8, includes/class-psc-frontend-profil.php:169-170, includes/class-psc-requests.php:620-641), et aucun gabarit ne propose de lien (templates/portal-profil.php:204 et guest-request.php:205 ne portent que la case d'acceptation). Sans ICS, build_temp_pdf() renvoie null (sepa-mandate.php:20-21) et le prélèvement est tout de même activé sans trace ; le commentaire de :13-17 montre que ne pas bloquer est voulu, mais rien ne le signale, hormis l'erreur « ICS absent » qui n'apparaît qu'à l'export pain.008 (includes/class-psc-sepa-export.php:79). Le BIC est bien obligatoire côté serveur (frontend-profil.php:123-124) et dans le formulaire (portal-profil.php:167-168), contrairement à documentation/familles/profil-paiement.md:18. Gravité abaissée : erreurs de documentation et cas limite d'une installation dont l'ICS n'est pas saisi, le fond (validité du mandat) relevant de P2-14 déjà ouvert (docs/feuille-de-route.md:77). La correction proposée est adaptée.

<a id="fac-11"></a>

### FAC-11 — Messages de l'écran Factures qui contredisent le comportement de la régénération

**Gravité** : basse (annoncée : moyenne) · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : confirmé

**Emplacements** : `templates/admin-factures.php:79`, `includes/class-psc-invoices.php:103-106`, `includes/class-psc-invoices.php:316-329`, `templates/admin-factures.php:55`, `includes/class-psc-invoices.php:12-34`

**Constat.** La confirmation du bouton « Générer / Regénérer » annonce que les PDF existants seront remplacés et que le statut d'envoi est conservé. C'est faux dans les trois cas : une facture émise inchangée n'est pas touchée, un brouillon inchangé n'est pas reconstruit, et une facture émise dont le calcul change perd son statut d'envoi (elle repasse « Non envoyée »). Le commentaire d'en-tête de generate_one() répète la même promesse. Par ailleurs le message « Aucune inscription enregistrée… » s'affiche quand il n'existe aucune année scolaire ni facture : la liste des mois ne dépend pas des inscriptions.

**Preuve.** admin-factures.php:79 : « ? Les PDF existants seront remplacés ; le statut d'envoi est conservé. ». store_invoice() : « if ($issued && !$changed) { return array($invoice_id, $version, true); } » puis, pour une rectification, « 'sent_at' => null, ». admin-factures.php:55 sous « if (empty($all_months)) », alors que months_with_data() part de « foreach (Psc_School_Year::all() as $year) ».

**Correction proposée.** Réécrire la confirmation selon la règle réelle, déjà correctement décrite dans documentation/facturation/factures-pdf.md : brouillons recalculés, factures envoyées inchangées conservées, factures envoyées dont le calcul change archivées puis à renvoyer. Corriger le commentaire de generate_one() et le message de liste vide (« Aucune année scolaire »).

**Contre-vérification (confirmé).** Le texte de confirmation (templates/admin-factures.php:79) et le commentaire de generate_one() (includes/class-psc-invoices.php:103-106) décrivent un comportement périmé : store_invoice() ne touche pas une facture émise inchangée (:316-318), ne reconstruit pas un brouillon inchangé (:322-326) et remet sent_at à null lors d'une rectification (:338-347), comme l'explique correctement documentation/facturation/factures-pdf.md:17. Le constat exagère un peu en disant « faux dans les trois cas » : dans les deux premiers le statut d'envoi est bien conservé, seule la promesse de remplacement du PDF est inexacte ; l'erreur réelle porte sur la rectification. Son effet est atténué par la liste, qui affiche « Non envoyée » et « Rectifiée — version n » (admin-factures.php:176, :184-187) et recompte les factures à envoyer (:136-145), d'où la gravité basse. Le message de liste vide (:55) est lui aussi inexact puisque months_with_data() part des années scolaires et des factures existantes (invoices.php:15-29), mais il ne peut s'afficher que sans aucune année scolaire, cas absent de l'installation en production. Correction proposée correcte.

<a id="fac-12"></a>

### FAC-12 — Export général et pain.008 : gestion d'erreur différente de l'export des prélèvements

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-admin-invoices.php:40-49`, `includes/class-psc-admin-invoices.php:105-122`, `includes/class-psc-admin-invoices.php:156-160`, `includes/class-psc-admin-invoices.php:27`, `templates/admin-factures.php:13-15`

**Constat.** L'export des prélèvements conserve le mois dans sa redirection d'erreur, avec un commentaire qui explique pourquoi. L'export général ne le fait pas et retombe sur le premier mois de la liste, en affichant de surcroît des messages propres aux prélèvements. L'export pain.008 et le pointage d'un paiement répondent par une page wp_die au lieu d'une notice. Les en-têtes et valeurs de l'export général sont écrits en dur, non traduisibles, quand ceux de l'export des prélèvements passent par __(). Le format du mois est contrôlé par deux expressions différentes dans le même fichier.

**Preuve.** handle_download_general() : « if (!$rows) self::redirect('psc_factures', 'sepa_need_generate'); » (sans 'mois') et « fputcsv($stream, array('Année', 'Mois', 'Nom', 'Moyen de paiement', 'Montant'), … », avec « /^\d{4}-(0[1-9]|1[0-2])$/ ». handle_download_sepa() : « Le mois est préservé dans la redirection : retomber sur le premier mois de la liste … ferait croire à la mairie que c'est celui qu'elle a exporté » et « /^\d{4}-\d{2}$/ ». Notice sepa_need_generate : « l'export des prélèvements reprend leur montant ». handle_download_pain008() : « wp_die(nl2br(esc_html($xml->get_error_message())) … ».

**Correction proposée.** Factoriser une redirection vers l'écran Factures qui conserve le mois, l'utiliser dans les quatre contrôleurs, donner à l'export général ses propres codes de message, passer ses en-têtes par __() et valider le mois par une fonction unique.

<a id="fac-13"></a>

### FAC-13 — Nom du créancier : valeur par défaut différente selon l'endroit

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-invoices.php:1220`, `includes/class-psc-invoices.php:492`, `includes/class-psc-sepa-mandate.php:38`, `includes/class-psc-sepa-export.php:31`, `templates/admin-settings.php:308`, `templates/guest-request.php:156`, `templates/portal-profil.php:151`

**Constat.** Tant que l'option psc_billing_org_name n'a jamais été enregistrée, la facture PDF, le mandat et les formulaires des familles affichent le nom du site, alors que l'écran des réglages montre un champ vide et que l'export pain.008 refuse le lot pour nom de créancier manquant. L'empreinte qui décide de reconstruire un brouillon utilise elle aussi une valeur vide : un changement du nom du site ne reconstruit pas le PDF. Une fois les réglages enregistrés avec le champ vide, l'option vaut une chaîne vide et le défaut ne joue plus : l'en-tête de la facture sort sans nom.

**Preuve.** invoices.php:1220 : « 'name' => get_option('psc_billing_org_name', get_bloginfo('name')), ». invoices.php:492 : « $org[$opt] = (string) get_option($opt, ''); ». sepa-export.php:31 : « 'name' => get_option('psc_billing_org_name', ''), » puis ligne 78 « nom du créancier requis ». admin-settings.php:308 : « get_option('psc_billing_org_name', '') ».

**Correction proposée.** Créer une fonction unique psc_billing_org_name() (option non vide, sinon nom du site) et l'utiliser aux sept emplacements, empreinte comprise. Construire pdf_fingerprint() à partir de pdf_org_settings() pour supprimer la seconde liste d'options.

<a id="fac-14"></a>

### FAC-14 — Règles bancaires (environ 70 Ko de JSON) injectées sur toutes les pages du portail

**Gravité** : basse · **Catégorie** : incohérence · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-frontend.php:248`, `includes/helpers/banking.php:24-27`, `includes/data/uk-modulus.json`

**Constat.** psc_banking_assets() est appelée sans condition sur la page du portail : banking.js et l'objet PSC_BANK (motifs IBAN de 3 985 octets et table britannique de 65 785 octets) sont écrits dans le HTML de chaque vue (planning, factures, menus…), y compris pour un foyer déjà en prélèvement. Seuls le formulaire d'inscription et « Mon profil » d'un foyer hors prélèvement contiennent un champ bancaire. AGENTS §4.3 demande de ne charger les ressources que sur les pages qui en ont besoin ; le backoffice, lui, limite ce chargement aux écrans Familles et Réglages.

**Preuve.** frontend.php:248 : « psc_banking_assets(); » juste après le chargement de portal.css, avant tout test de vue. banking.php:26 : « wp_localize_script('psc-banking', 'PSC_BANK', psc_banking_rules()); ». class-psc-admin.php:410 : « if (strpos($hook, 'psc_parents') !== false || strpos($hook, 'psc_settings') !== false) psc_banking_assets(); ».

**Correction proposée.** N'appeler psc_banking_assets() que pour la vue invité (formulaire d'inscription) et pour la vue « Mon profil » d'un foyer hors prélèvement ; ou charger la table britannique à la demande, seulement quand l'IBAN saisi commence par GB.

<a id="fac-15"></a>

### FAC-15 — Code dupliqué autour des PDF, des exports et des validations SEPA

**Gravité** : basse · **Catégorie** : redondance · **Effort** : M · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-invoices.php:1097-1099`, `includes/class-psc-sepa-mandate.php:156-158`, `includes/class-psc-invoices.php:1192-1200`, `includes/class-psc-sepa-mandate.php:42-49`, `includes/class-psc-invoices.php:1069-1085`, `includes/class-psc-invoices.php:1126-1142`, `includes/class-psc-invoices.php:796-803`, `includes/class-psc-invoices.php:825-839`, `includes/class-psc-requests.php:522-548`, `includes/class-psc-frontend-profil.php:111-127`, `includes/class-psc-sepa-export.php:11-15`, `includes/helpers/request.php:38-51`, `includes/class-psc-tarifs.php:35-38`, `includes/class-psc-tarifs.php:105-108`, `includes/class-psc-admin-invoices.php:43-50`

**Constat.** Sept doublons. (1) enc() est identique dans Psc_Invoices et Psc_Sepa_Mandate, avec la même mise en page FPDF (marges 20/15/20, A4, saut de page), alors que includes/helpers/pdf.php existe pour le code PDF commun. (2) Deux tables de douze mois traduisibles (month_label, french_full_date) refont ce que date_i18n('F Y') fait ailleurs (Psc_School_Year::months(), admin-calendar-v2.php) ; months_with_data() recopie aussi la boucle de mois de Psc_School_Year::months(). (3) build_sepa_csv() et build_sepa_ods() construisent deux fois la même ligne de douze colonnes. (4) Le contrôle des coordonnées SEPA (règlement accepté, titulaire, IBAN, BIC, code postal) est copié entre l'inscription et « Mon profil ». (5) Psc_Sepa_Export::valid_date() double psc_valid_date(). (6) La fin d'un tarif est calculée par la même formule à la lecture et à l'écriture ; la colonne fin stockée n'est jamais lue telle quelle. (7) Le format AAAA-MM est revalidé par expression régulière à sept endroits du périmètre (dix-sept dans le dépôt), sans fonction commune.

**Preuve.** invoices.php:1098 et sepa-mandate.php:157 : « return iconv('UTF-8', 'ISO-8859-1//TRANSLIT', (string) $str); ». invoices.php:797-802 et 826-838 : même suite « $r['titulaire'], $r['email'], $r['iban'], $r['bic'], … sprintf(__('Périscolaire — %s' …) ». requests.php:534-545 et frontend-profil.php:121-125 : même séquence psc_valid_iban / psc_valid_bic / psc_valid_postcode ; le commentaire du profil dit « avec les contrôles de l'inscription initiale ». tarifs.php:37 et 106 : « gmdate('Y-m-d', strtotime(… . ' -1 day')) ». grep « \d{4}-\d{2}$ » : 17 occurrences dans includes/.

**Correction proposée.** Déplacer enc() et l'ouverture d'un document A4 dans includes/helpers/pdf.php. Remplacer les tables de mois par date_i18n() ou wp_date(), en gardant la majuscule initiale si la mairie y tient. Extraire une méthode sepa_export_row($r). Créer psc_validate_sepa_input() commune aux deux formulaires et psc_valid_month(). Faire appeler psc_valid_date() par Psc_Sepa_Export. Calculer la fin d'un tarif à un seul endroit.

<a id="fac-16"></a>

### FAC-16 — Variables, branches et méthodes jamais utilisées dans la facturation

**Gravité** : basse · **Catégorie** : code mort · **Effort** : S · **Contre-vérification** : non faite

**Emplacements** : `includes/class-psc-invoices.php:78`, `includes/class-psc-invoices.php:605-612`, `includes/class-psc-invoices.php:436`, `includes/class-psc-invoices.php:473`, `includes/class-psc-invoices.php:1399`, `includes/class-psc-invoices.php:390-393`, `includes/class-psc-invoices.php:730`, `includes/class-psc-admin-invoices.php:182-184`, `templates/admin-factures.php:10`, `includes/class-psc-privacy.php:882-886`

**Constat.** Huit éléments sans usage. (1) $forf est affectée dans generate_month() et jamais lue. (2) versions_for_invoice() n'est appelée que par deux fichiers de tests. (3) Le paramètre $regle = null de build_snapshot() et son repli ne servent pas : l'unique appelant passe toujours la règle. (4) Dans pdf_table(), le repli sur $svc['price'] est inatteignable : toutes les lignes viennent de compute_lines(), qui fixe 'centimes'. (5) Le test is_wp_error($build_ok) de write_pdf() ne peut pas être vrai. (6) sepa_rows() lit i.created_at sans le restituer. (7) La branche gen_error et sa notice sont inatteignables. (8) Psc_Privacy::mask_iban() n'est qu'un repli derrière function_exists('psc_mask_iban'), toujours vrai puisque helpers/banking.php est chargé avec le plugin, et son masquage diffère de celui du helper.

**Preuve.** invoices.php:78 : « $forf = psc_forfait_code(); » (seule occurrence de $forf dans le fichier). grep versions_for_invoice : tests/integration/invoice-snapshot.php:165 et data-protection-contracts.php:105. invoices.php:141 : « self::build_snapshot($children, $grid, $lines, $flags, $total, $regle); ». invoices.php:257 : « 'centimes' => $centimes, 'price' => $centimes / 100.0, » face à la ligne 1399 « isset($svc['centimes']) ? … : (int) round((float) $svc['price'] \* 100) ». privacy.php:493 et 807 : « function_exists('psc_mask_iban') ? psc_mask_iban($iban) : self::mask_iban($iban) ».

**Correction proposée.** Supprimer $forf, les deux replis et Psc_Privacy::mask_iban(). Retirer i.created_at de la requête. Donner un vrai usage à versions_for_invoice() (constat sur la rectification) et à gen_error (constat sur les erreurs avalées), ou les retirer. Le test is_wp_error($build_ok) redevient utile dès que build_pdf() intercepte les exceptions FPDF.
