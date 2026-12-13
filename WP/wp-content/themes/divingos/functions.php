<?php
/**
 * divingOS theme. Declares add_theme_support('divingos') so the divingOS
 * plugin renders its app pages inside this theme's header/footer. Every
 * plugin call is guarded, so the theme also works as a plain blog theme.
 */

defined('ABSPATH') || exit;

define('DIVINGOS_THEME_VERSION', '0.3.1');

add_action('after_setup_theme', static function (): void {
    add_theme_support('divingos');
    add_theme_support('title-tag');
    add_theme_support('automatic-feed-links');
    add_theme_support('post-thumbnails');
    add_theme_support('responsive-embeds');
    add_theme_support('align-wide');
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script', 'navigation-widgets']);
    add_theme_support('custom-logo', ['height' => 40, 'width' => 200, 'flex-height' => true, 'flex-width' => true]);
    // Appearance → Customize → Header Image: an underwater photo for the home page hero.
    add_theme_support('custom-header', ['width' => 1920, 'height' => 900, 'flex-width' => true, 'flex-height' => true, 'header-text' => false]);

    register_nav_menus([
        'primary' => __('Primary — site pages (shown in the header)', 'divingos'),
        'footer' => __('Footer', 'divingos'),
    ]);
});

add_action('wp_enqueue_scripts', static function (): void {
    // Prefer the plugin's copies so app pages and site pages share one stylesheet/script.
    if (wp_style_is('divingos-base', 'registered')) {
        $base = 'divingos-base';
    } else {
        wp_enqueue_style(
            'divingos-theme-fonts',
            'https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap',
            [],
            null
        );
        $base = 'divingos-theme-base';
        wp_register_style($base, get_theme_file_uri('assets/css/base.css'), ['divingos-theme-fonts'], DIVINGOS_THEME_VERSION);
    }
    wp_enqueue_style($base);
    wp_enqueue_style('divingos-theme', get_stylesheet_uri(), [$base], DIVINGOS_THEME_VERSION);

    if (wp_script_is('divingos-app', 'registered')) {
        wp_enqueue_script('divingos-app');
    } else {
        wp_enqueue_script('divingos-theme-nav', get_theme_file_uri('assets/js/app.js'), [], DIVINGOS_THEME_VERSION, true);
    }

    if (is_singular() && comments_open() && get_option('thread_comments')) {
        wp_enqueue_script('comment-reply');
    }
}, 20);

/** Is the divingOS plugin active (and its template API loaded)? */
function divingos_theme_has_app(): bool
{
    return function_exists('divingos_url');
}

/** Site title with the "diving|OS" two-tone treatment when the name starts with "diving". */
function divingos_theme_brand(): void
{
    if (has_custom_logo()) {
        the_custom_logo();

        return;
    }

    $name = get_bloginfo('name') ?: 'divingOS';
    $label = str_starts_with(strtolower($name), 'diving')
        ? '<span>' . esc_html(substr($name, 0, 6)) . '</span>' . esc_html(substr($name, 6))
        : esc_html($name);

    printf('<a class="brand" href="%s" rel="home">%s<span class="brand-name">%s</span></a>', esc_url(home_url('/')), divingos_theme_mark(), $label); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above
}

/** The fins-in-a-V logo mark (same artwork as the app's brand_mark()). */
function divingos_theme_mark(): string
{
    if (function_exists('brand_mark')) {
        return brand_mark();
    }

    return '<svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false">'
        . '<defs><linearGradient id="bmGrad" x1="0" y1="0" x2="1" y2="1">'
        . '<stop offset="0" stop-color="#6fd6ff"/><stop offset=".55" stop-color="#7d6cff"/><stop offset="1" stop-color="#b07cff"/>'
        . '</linearGradient></defs>'
        . '<path fill="url(#bmGrad)" d="M3 6c5 1 9.5 4.5 12.5 10L20 25l4.5-9C27.5 10.5 32 7 37 6c-2.8 4.2-5 9-6.8 14.6L26 34h-12L9.8 20.6C8 15 5.8 10.2 3 6z"/>'
        . '<path fill="#050a26" opacity=".55" d="M9 10.5c2.6 1.6 4.6 4 6 7.2l5 10.3 5-10.3c1.4-3.2 3.4-5.6 6-7.2-1.6 3-2.9 6.3-4 9.9L23.6 30h-7.2L13 20.4c-1.1-3.6-2.4-6.9-4-9.9z"/>'
        . '</svg>';
}

/** Small inline icon from the app's set, or nothing when the plugin is off. */
function divingos_theme_icon(string $name): string
{
    return function_exists('icon') ? icon($name) : '';
}

/**
 * Top-level items of a menu location as [url, title, current] — the header
 * renders them inside the app's own nav markup rather than wp_nav_menu()'s.
 *
 * @return array<int, array{url: string, title: string, current: bool}>
 */
function divingos_theme_menu_items(string $location): array
{
    $locations = get_nav_menu_locations();
    if (empty($locations[$location])) {
        return [];
    }

    $items = wp_get_nav_menu_items($locations[$location]) ?: [];
    $current = trailingslashit(home_url(add_query_arg([])));
    $out = [];
    foreach ($items as $item) {
        if ((int) $item->menu_item_parent !== 0) {
            continue;
        }
        $out[] = [
            'url' => (string) $item->url,
            'title' => (string) $item->title,
            'current' => trailingslashit((string) $item->url) === $current,
        ];
    }

    return $out;
}

function divingos_theme_posted_on(): void
{
    printf(
        '<div class="entry-meta"><time datetime="%1$s">%2$s</time> &middot; %3$s</div>',
        esc_attr(get_the_date(DATE_W3C)),
        esc_html(get_the_date()),
        esc_html(get_the_author())
    );
}

/* ---------- wp-login.php is the divingOS sign-in screen — styled by assets/css/login.css. ---------- */
add_action('login_enqueue_scripts', static function (): void {
    wp_enqueue_style('divingos-login-fonts', 'https://fonts.googleapis.com/css2?family=Outfit:wght@600&family=Inter:wght@400;500;600&display=swap', [], null);
    wp_enqueue_style('divingos-login', get_theme_file_uri('assets/css/login.css'), ['login'], DIVINGOS_THEME_VERSION);
});
add_filter('login_headerurl', static fn (): string => home_url('/'));
add_filter('login_headertext', static fn (): string => get_bloginfo('name') ?: 'divingOS');
