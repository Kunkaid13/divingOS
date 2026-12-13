<?php
/**
 * Site header — same markup/classes as the app's layouts/app nav so
 * base.css and app.js drive both. Signed-in members get the app's grouped
 * nav; the "primary" menu location adds the site's own pages.
 */

defined('ABSPATH') || exit;

$has_app = divingos_theme_has_app();
$logged_in = is_user_logged_in();
$site_items = divingos_theme_menu_items('primary');
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link screen-reader-text" href="#primary"><?php esc_html_e('Skip to content', 'divingos'); ?></a>

<header class="site-header">
  <div class="container">
    <?php divingos_theme_brand(); ?>

    <button type="button" class="nav-toggle" id="navToggle" aria-label="<?php esc_attr_e('Menu', 'divingos'); ?>" aria-expanded="false" aria-controls="navLinks">
      <span></span><span></span><span></span>
    </button>

    <ul class="nav-links" id="navLinks">
      <?php if ($has_app && $logged_in) : ?>

        <?php foreach (divingos_nav_groups() as $group_label => $links) : ?>
          <li class="nav-group">
            <button type="button" class="nav-group-trigger" aria-haspopup="true" aria-expanded="false">
              <?php echo esc_html($group_label); ?> <span class="arrow">&#9660;</span>
            </button>
            <div class="nav-dropdown" role="menu">
              <?php foreach ($links as $path => $label) : ?>
                <a href="<?php echo esc_url(divingos_url($path)); ?>" role="menuitem"><?php echo esc_html($label); ?></a>
              <?php endforeach; ?>
            </div>
          </li>
        <?php endforeach; ?>

        <?php if ($site_items) : ?>
          <li class="nav-group">
            <button type="button" class="nav-group-trigger" aria-haspopup="true" aria-expanded="false">
              <?php esc_html_e('Site', 'divingos'); ?> <span class="arrow">&#9660;</span>
            </button>
            <div class="nav-dropdown" role="menu">
              <?php foreach ($site_items as $item) : ?>
                <a href="<?php echo esc_url($item['url']); ?>" role="menuitem"<?php echo $item['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html($item['title']); ?></a>
              <?php endforeach; ?>
            </div>
          </li>
        <?php endif; ?>

        <li class="nav-group align-right">
          <?php $divingos_me = wp_get_current_user(); ?>
          <button type="button" class="nav-group-trigger nav-avatar-trigger" aria-haspopup="true" aria-expanded="false" aria-label="<?php esc_attr_e('Account', 'divingos'); ?>">
            <span class="avatar"><?php echo esc_html(function_exists('initials') ? initials($divingos_me->display_name) : strtoupper(substr((string) $divingos_me->display_name, 0, 1))); ?></span> <span class="arrow">&#9660;</span>
          </button>
          <div class="nav-dropdown" role="menu">
            <a href="<?php echo esc_url(divingos_url('dashboard')); ?>" role="menuitem"><?php esc_html_e('Dashboard', 'divingos'); ?></a>
            <a href="<?php echo esc_url(divingos_url('profile')); ?>" role="menuitem"><?php esc_html_e('Profile & settings', 'divingos'); ?></a>
            <a href="<?php echo esc_url(get_edit_profile_url()); ?>" role="menuitem"><?php esc_html_e('Account & password', 'divingos'); ?></a>
            <?php if (divingos_is_platform_admin()) : ?>
              <a href="<?php echo esc_url(divingos_url('admin')); ?>" role="menuitem"><?php esc_html_e('divingOS admin', 'divingos'); ?></a>
            <?php endif; ?>
            <?php if (current_user_can('edit_posts')) : ?>
              <a href="<?php echo esc_url(admin_url()); ?>" role="menuitem"><?php esc_html_e('WordPress admin', 'divingos'); ?></a>
            <?php endif; ?>
            <div class="dropdown-divider"></div>
            <a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" class="dropdown-link logout" role="menuitem"><?php esc_html_e('Log out', 'divingos'); ?></a>
          </div>
        </li>

      <?php else : ?>

        <?php foreach ($site_items as $item) : ?>
          <li><a href="<?php echo esc_url($item['url']); ?>"<?php echo $item['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html($item['title']); ?></a></li>
        <?php endforeach; ?>

        <?php if ($logged_in) : ?>
          <li><a href="<?php echo esc_url(admin_url()); ?>"><?php esc_html_e('Dashboard', 'divingos'); ?></a></li>
          <li><a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>"><?php esc_html_e('Log out', 'divingos'); ?></a></li>
        <?php else : ?>
          <?php $after_login = $has_app ? divingos_url('dashboard') : home_url('/'); ?>
          <li><a href="<?php echo esc_url(wp_login_url($after_login)); ?>"><?php esc_html_e('Log in', 'divingos'); ?></a></li>
          <?php if (get_option('users_can_register')) : ?>
            <li><a href="<?php echo esc_url(wp_registration_url()); ?>" class="btn btn-sm btn-primary"><?php esc_html_e('Sign up', 'divingos'); ?></a></li>
          <?php endif; ?>
        <?php endif; ?>

      <?php endif; ?>
    </ul>
  </div>
</header>
