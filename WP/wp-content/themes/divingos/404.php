<?php defined('ABSPATH') || exit; ?>
<?php get_header(); ?>
<main id="primary" class="container site-main">
  <section class="hero">
    <h1 class="hero-title"><?php esc_html_e('Nothing at this depth.', 'divingos'); ?></h1>
    <p class="hero-sub"><?php esc_html_e("The page you were looking for doesn't exist or has moved.", 'divingos'); ?></p>
    <div class="hero-actions">
      <a class="btn btn-primary" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Back to the surface', 'divingos'); ?></a>
    </div>
    <div style="display:flex;justify-content:center"><?php get_search_form(); ?></div>
  </section>
</main>
<?php
get_footer();
