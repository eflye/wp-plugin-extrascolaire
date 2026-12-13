<?php
/**
 * Template Name: Espace Familles
 * Sélectionnez ce modèle sur la page qui contient le shortcode [periscolaire_form]
 * pour afficher le bandeau "Espace familles" au-dessus du texte de la page
 * (sinon, le plugin l'affiche en haut du formulaire).
 */
if (!defined('ABSPATH')) exit;
get_header();
?>
<main class="site-main">
  <?php
  // Emplacement du bandeau « Service périscolaire » et de la bascule
  // Espace familles / Espace intervenants : le balisage et ses règles
  // (vue visiteur seulement, lien masqué quand la page n'existe pas)
  // appartiennent au plugin « Périscolaire - Inscriptions ».
  do_action('montgeroult_espaces_switch');
  ?>

  <?php while (have_posts()) : the_post(); ?>
    <div class="entry-content"><?php the_content(); ?></div>
  <?php endwhile; ?>
</main>
<?php get_footer(); ?>
