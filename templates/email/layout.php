<?php if (!defined('ABSPATH')) exit; ?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<title><?php echo esc_html($title); ?></title>
</head>
<body style="margin:0;padding:0;background-color:#FAF6F1;font-family:Helvetica,Arial,sans-serif;-webkit-text-size-adjust:100%;">

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#FAF6F1;padding:32px 16px;">
<tr><td align="center">

  <?php /* Conteneur principal : coins droits partout, pas d'ombre ni de dégradé. */ ?>
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:100%;background-color:#ffffff;">

    <tr>
      <td style="background-color:#24405C;padding:22px 32px;">
        <p style="margin:0;color:#E08A5F;font-family:Helvetica,Arial,sans-serif;font-size:11px;font-weight:bold;letter-spacing:0.28em;text-transform:uppercase;">
          <?php echo esc_html($site_name); ?>
        </p>
      </td>
    </tr>

    <?php // Objet repris en titre, sans le préfixe « [{{site}}] » des modèles : le bandeau porte déjà l'émetteur. ?>
    <?php $psc_email_title = preg_replace('/^\[[^\]]+\]\s*/', '', (string) $title); ?>
    <?php if ($psc_email_title !== ''): ?>
    <tr>
      <td style="background-color:#ffffff;padding:28px 32px 0;">
        <h1 style="margin:0;color:#24405C;font-family:Georgia,'Times New Roman',serif;font-weight:bold;font-size:22px;line-height:1.3;">
          <?php echo esc_html($psc_email_title); ?>
        </h1>
      </td>
    </tr>
    <?php endif; ?>

    <tr>
      <td style="background-color:#ffffff;padding:20px 32px 32px;font-family:Helvetica,Arial,sans-serif;color:#1A1A1A;font-size:14px;line-height:1.5;">
        <?php echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé par chaque modèle ?>
      </td>
    </tr>

    <tr>
      <td style="background-color:#FAF6F1;padding:18px 32px;border-top:1px solid #E5DCC3;">
        <p style="margin:0;color:#8B8279;font-family:Helvetica,Arial,sans-serif;font-size:11px;line-height:1.6;">
          <?php if (!empty($replies_reach_mairie)): ?>
          <?php echo esc_html(sprintf(/* translators: %s: libellé de l'émetteur (psc_emetteur_label()) */ __('Ce message vous est envoyé par %s. Vos réponses à cet e-mail parviennent à la mairie.', 'periscolaire-registration'), $site_name)); ?><br>
          <?php else: ?>
          <?php esc_html_e('Ce message est envoyé automatiquement par', 'periscolaire-registration'); ?> <?php echo esc_html($site_name); ?> <?php esc_html_e('— merci de ne pas y répondre directement.', 'periscolaire-registration'); ?><br>
          <?php endif; ?>
          © <?php echo esc_html(wp_date('Y')); ?> <?php echo esc_html($site_name); ?>
        </p>
      </td>
    </tr>

  </table>
</td></tr>
</table>
</body>
</html>
