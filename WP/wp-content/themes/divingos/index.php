<?php
/** Blog index, archives and search results. */

defined('ABSPATH') || exit;

get_header();
?>
<main id="primary" class="container site-main">

  <?php if (is_home() && !is_front_page()) : ?>
    <header class="page-header"><h1><?php single_post_title(); ?></h1></header>
  <?php elseif (is_search()) : ?>
    <header class="page-header">
      <h1><?php printf(esc_html__('Search: %s', 'divingos'), '<span>' . esc_html(get_search_query()) . '</span>'); ?></h1>
      <?php get_search_form(); ?>
    </header>
  <?php elseif (is_archive()) : ?>
    <header class="page-header">
      <?php the_archive_title('<h1>', '</h1>'); ?>
      <?php the_archive_description('<div class="archive-description">', '</div>'); ?>
    </header>
  <?php endif; ?>

  <?php if (have_posts()) : ?>
    <div class="post-grid">
      <?php
      while (have_posts()) :
          the_post();
          get_template_part('template-parts/content', 'card');
      endwhile;
      ?>
    </div>
    <?php
    the_posts_pagination([
        'mid_size' => 1,
        'prev_text' => '&larr; ' . __('Newer', 'divingos'),
        'next_text' => __('Older', 'divingos') . ' &rarr;',
    ]);
    ?>
  <?php else : ?>
    <div class="card">
      <h2><?php esc_html_e('Nothing here yet', 'divingos'); ?></h2>
      <p class="muted"><?php echo is_search() ? esc_html__('No results matched your search.', 'divingos') : esc_html__('No posts have been published yet.', 'divingos'); ?></p>
      <?php get_search_form(); ?>
    </div>
  <?php endif; ?>

</main>
<?php
get_footer();
