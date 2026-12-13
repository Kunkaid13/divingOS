<?php
/** Single posts and pages. */

defined('ABSPATH') || exit;

get_header();
?>
<main id="primary" class="container site-main is-narrow">
  <?php
  while (have_posts()) :
      the_post();
      ?>
    <article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>
      <header class="entry-header">
        <?php if (is_singular('post')) : ?>
          <?php divingos_theme_posted_on(); ?>
        <?php endif; ?>
        <?php the_title('<h1 class="entry-title">', '</h1>'); ?>
      </header>

      <?php if (has_post_thumbnail()) : ?>
        <figure class="entry-thumbnail"><?php the_post_thumbnail('large'); ?></figure>
      <?php endif; ?>

      <div class="entry-content">
        <?php
        the_content();
        wp_link_pages(['before' => '<nav class="pagination"><div class="nav-links">', 'after' => '</div></nav>']);
        ?>
      </div>

      <?php if (is_singular('post')) : ?>
        <footer class="entry-footer">
          <?php the_tags('<div class="tag-links">', '', '</div>'); ?>
          <div class="entry-meta"><?php esc_html_e('Filed under', 'divingos'); ?> <?php the_category(', '); ?></div>
        </footer>
        <?php
        the_post_navigation([
            'prev_text' => '<span class="nav-subtitle">' . esc_html__('Previous', 'divingos') . '</span> %title',
            'next_text' => '<span class="nav-subtitle">' . esc_html__('Next', 'divingos') . '</span> %title',
        ]);
        ?>
      <?php endif; ?>
    </article>

      <?php
      if (comments_open() || get_comments_number()) {
          comments_template();
      }
  endwhile;
  ?>
</main>
<?php
get_footer();
