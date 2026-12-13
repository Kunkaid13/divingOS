<?php defined('ABSPATH') || exit; ?>

<footer class="site-footer">
  <div class="container">
    <?php
    $footer_items = divingos_theme_menu_items('footer');
    if ($footer_items) :
        ?>
      <ul class="footer-menu">
        <?php foreach ($footer_items as $item) : ?>
          <li><a href="<?php echo esc_url($item['url']); ?>"><?php echo esc_html($item['title']); ?></a></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div>&copy; <?php echo esc_html(wp_date('Y')); ?> <?php bloginfo('name'); ?><?php
    $tagline = get_bloginfo('description');
    if ($tagline) {
        echo ' — ' . esc_html($tagline);
    }
    ?></div>
  </div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
