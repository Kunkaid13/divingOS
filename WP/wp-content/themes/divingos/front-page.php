<?php
/**
 * Front page: a full-width underwater hero (the Customizer header image
 * when one is set, otherwise a CSS-drawn ocean), the dive-cycle strip,
 * photo tiles for each part of divingOS, then either the static front
 * page's own content (Settings → Reading) or the latest posts.
 */

defined('ABSPATH') || exit;

$has_app = divingos_theme_has_app();
$logged_in = is_user_logged_in();
$hero_image = get_header_image();

get_header();
?>

<main id="primary" class="container site-main">
  <section class="hero<?php echo $hero_image ? ' has-photo' : ''; ?>"<?php echo $hero_image ? ' style="background-image:url(' . esc_url($hero_image) . ')"' : ''; ?>>
    <?php if (!$hero_image) : ?><div class="hero-bubbles" aria-hidden="true"></div><?php endif; ?>
    <h1 class="hero-title"><?php echo wp_kses(__('Every dive, logged. Every detail, <em>remembered.</em>', 'divingos'), ['em' => []]); ?></h1>
    <p class="hero-sub">
      <?php
      $tagline = get_bloginfo('description');
      echo esc_html($tagline !== '' && $tagline !== 'Just another WordPress site'
          ? $tagline
          : __('Your personal diving logbook and expedition tracker.', 'divingos'));
      ?>
    </p>

    <?php if ($has_app) : ?>
      <div class="hero-actions">
        <?php if ($logged_in) : ?>
          <a href="<?php echo esc_url(divingos_url('dashboard')); ?>" class="btn btn-primary btn-lg"><?php esc_html_e('Open your logbook', 'divingos'); ?></a>
          <?php if (!function_exists('module_on') || module_on('dive.logging')) : ?>
          <a href="<?php echo esc_url(divingos_url('dives/create')); ?>" class="btn btn-secondary btn-lg"><?php esc_html_e('Log a dive', 'divingos'); ?></a>
          <?php endif; ?>
        <?php else : ?>
          <?php if (get_option('users_can_register')) : ?>
            <a href="<?php echo esc_url(wp_registration_url()); ?>" class="btn btn-primary btn-lg"><?php esc_html_e('Start your logbook', 'divingos'); ?></a>
          <?php endif; ?>
          <a href="<?php echo esc_url(wp_login_url(divingos_url('dashboard'))); ?>" class="btn btn-secondary btn-lg"><?php esc_html_e('Log in', 'divingos'); ?></a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>

  <div class="hero-flow" aria-label="<?php esc_attr_e('The dive cycle', 'divingos'); ?>">
    <?php
    $steps = [
        'compass' => __('Discover', 'divingos'),
        'map' => __('Plan', 'divingos'),
        'gear' => __('Prepare', 'divingos'),
        'dive' => __('Dive', 'divingos'),
        'book' => __('Record', 'divingos'),
        'tool' => __('Maintain', 'divingos'),
        'fish' => __('Learn', 'divingos'),
        'award' => __('Progress', 'divingos'),
    ];
    foreach ($steps as $icon_name => $step) :
        ?>
      <div class="flow-step"><span class="flow-icon"><?php echo divingos_theme_icon($icon_name); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?></span><?php echo esc_html($step); ?></div>
    <?php endforeach; ?>
  </div>

  <?php if ($has_app) : ?>
    <section class="front-section">
      <div class="feature-grid">
        <?php
        $features = [
            ['dives', 'dive', 'scene-reef', __('Dive Log', 'divingos'), __('Track every dive', 'divingos')],
            ['dive-sites', 'pin', 'scene-sand', __('Sites & Maps', 'divingos'), __('Explore locations', 'divingos')],
            ['trips', 'plane', 'scene-blue', __('Trips', 'divingos'), __('Plan adventures', 'divingos')],
            ['species', 'fish', 'scene-kelp', __('Marine Life', 'divingos'), __('Discover more', 'divingos')],
            ['equipment', 'gear', 'scene-wreck', __('Gear', 'divingos'), __('Manage your kit', 'divingos')],
            ['statistics', 'chart', 'scene-reef', __('Progress', 'divingos'), __('See your journey', 'divingos')],
        ];
        if (function_exists('module_on') && function_exists('nav_modules')) {
            $features = array_filter($features, static fn ($f) => module_on(nav_modules()[$f[0]] ?? ''));
        }
        foreach ($features as [$path, $icon_name, $scene, $heading, $text]) :
            $href = $logged_in ? divingos_url($path) : (get_option('users_can_register') ? wp_registration_url() : wp_login_url(divingos_url($path)));
            ?>
          <a class="tile scene <?php echo esc_attr($scene); ?>" href="<?php echo esc_url($href); ?>">
            <span class="tile-icon"><?php echo divingos_theme_icon($icon_name); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?></span>
            <span class="tile-caption"><strong><?php echo esc_html($heading); ?></strong><span><?php echo esc_html($text); ?></span></span>
          </a>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if (get_option('show_on_front') === 'page') : ?>
    <?php while (have_posts()) : the_post(); ?>
      <?php if (trim(get_the_content()) !== '') : ?>
        <section class="front-section card entry-content" style="max-width:860px;margin-left:auto;margin-right:auto">
          <?php the_content(); ?>
        </section>
      <?php endif; ?>
    <?php endwhile; ?>
  <?php else : ?>
    <?php
    $latest = new WP_Query(['posts_per_page' => 3, 'ignore_sticky_posts' => true, 'no_found_rows' => true]);
    if ($latest->have_posts()) :
        $posts_page = (int) get_option('page_for_posts');
        ?>
      <section class="front-section">
        <div class="section-head">
          <h2><?php esc_html_e('From the logbook', 'divingos'); ?></h2>
          <?php if ($posts_page) : ?><a href="<?php echo esc_url(get_permalink($posts_page)); ?>"><?php esc_html_e('View all posts', 'divingos'); ?> &rarr;</a><?php endif; ?>
        </div>
        <div class="post-grid">
          <?php
          while ($latest->have_posts()) :
              $latest->the_post();
              get_template_part('template-parts/content', 'card');
          endwhile;
          wp_reset_postdata();
          ?>
        </div>
      </section>
    <?php endif; ?>
  <?php endif; ?>

  <p class="front-tagline"><?php esc_html_e('Every descent tells a story.', 'divingos'); ?></p>
</main>

<?php
get_footer();
