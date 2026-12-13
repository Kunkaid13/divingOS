<?php defined('ABSPATH') || exit; ?>
<article id="post-<?php the_ID(); ?>" <?php post_class('card post-card'); ?>>
  <?php if (has_post_thumbnail()) : ?>
    <a class="post-card-thumb" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true">
      <?php the_post_thumbnail('medium_large'); ?>
    </a>
  <?php else : ?>
    <?php $divingos_scenes = ['scene-reef', 'scene-blue', 'scene-kelp', 'scene-wreck', 'scene-sand']; ?>
    <a class="post-card-thumb scene <?php echo esc_attr($divingos_scenes[get_the_ID() % 5]); ?>" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true"></a>
  <?php endif; ?>
  <div class="post-card-body">
    <?php if (get_post_type() === 'post') : ?>
      <?php divingos_theme_posted_on(); ?>
    <?php endif; ?>
    <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
    <div class="entry-summary"><?php the_excerpt(); ?></div>
    <a class="read-more" href="<?php the_permalink(); ?>"><?php esc_html_e('Read more', 'divingos'); ?> &rarr;<span class="screen-reader-text"> <?php the_title(); ?></span></a>
  </div>
</article>
