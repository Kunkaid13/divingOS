<?php
/**
 * Replaces the app's layouts/app when the active theme declares
 * add_theme_support('divingos'): the theme supplies <head>, header/nav and
 * footer; divingOS supplies the page body. Receives the same variables as
 * layouts/app ($content, $title, ...).
 *
 * @var string $content
 */

\DivingOS\WordPress\App::setPageTitle(isset($title) ? (string) $title : null);

get_header('divingos');
?>
<main id="primary" class="container divingos-main" style="padding-top: var(--space-4); padding-bottom: var(--space-4);">
  <?= $content ?>
</main>
<?php
get_footer('divingos');
