<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

use DivingOS\Core\Database\Connection;

/** Settings → divingOS: mount path, health checks, and migrations. */
final class Admin
{
    private const PAGE = 'divingos';

    public static function boot(): void
    {
        add_action('admin_menu', static function (): void {
            add_options_page('divingOS', 'divingOS', 'manage_options', self::PAGE, [self::class, 'render']);
        });
        add_action('admin_init', [self::class, 'registerSettings']);
        add_action('admin_post_divingos_migrate', [self::class, 'handleMigrate']);
        add_action('admin_notices', [self::class, 'notices']);
        // Regenerate rewrite rules on the next request after the mount path changes.
        add_action('update_option_' . Plugin::OPTION_BASE, static fn () => delete_option('rewrite_rules'));
        add_filter('plugin_action_links_' . plugin_basename(DIVINGOS_PLUGIN_FILE), static function (array $links): array {
            array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=' . self::PAGE)) . '">Settings</a>');

            return $links;
        });
    }

    public static function registerSettings(): void
    {
        register_setting('divingos', Plugin::OPTION_BASE, [
            'type' => 'string',
            'default' => 'app',
            'sanitize_callback' => static function ($value): string {
                $value = sanitize_title((string) $value);

                return $value !== '' ? $value : 'app';
            },
        ]);
    }

    public static function notices(): void
    {
        if (!current_user_can('manage_options') || Migrator::isUpToDate()) {
            return;
        }
        $screen = get_current_screen();
        if ($screen !== null && $screen->id === 'settings_page_' . self::PAGE) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p><strong>divingOS</strong> has database updates to run. <a href="%s">Review and run them</a>.</p></div>',
            esc_url(admin_url('options-general.php?page=' . self::PAGE))
        );
    }

    public static function handleMigrate(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Not allowed.', 403);
        }
        check_admin_referer('divingos_migrate');

        Environment::ensureStorage();
        $result = Migrator::run();
        if (!$result['ok']) {
            update_option('divingos_last_migration_error', $result['output'], false);
        }
        set_transient('divingos_migrate_result', $result, 60);

        wp_safe_redirect(admin_url('options-general.php?page=' . self::PAGE));
        exit;
    }

    /** @return array<int, array{label: string, ok: bool, detail: string}> */
    private static function checks(): array
    {
        $checks = [];

        try {
            $count = (int) Connection::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn();
            $checks[] = ['label' => 'Database', 'ok' => true, 'detail' => sprintf('Connected to "%s" — %d divingOS member(s).', Environment::database()['database'], $count)];
        } catch (\Throwable $e) {
            $checks[] = ['label' => 'Database', 'ok' => false, 'detail' => $e->getMessage()];
        }

        $latest = Migrator::latestMigration();
        $checks[] = [
            'label' => 'Schema',
            'ok' => Migrator::isUpToDate(),
            'detail' => Migrator::isUpToDate()
                ? 'Up to date (' . $latest . ').'
                : 'Pending migrations — last applied: ' . (get_option(Migrator::OPTION_SCHEMA) ?: 'none') . ', latest: ' . $latest . '.',
        ];

        $storage = Environment::storagePath();
        $writable = is_dir($storage . '/media') && is_writable($storage . '/media') && is_writable($storage . '/logs');
        $checks[] = ['label' => 'Storage', 'ok' => $writable, 'detail' => $storage . ($writable ? ' (writable)' : ' — missing or not writable; run migrations to create it.')];

        $pretty = get_option('permalink_structure') !== '';
        $checks[] = ['label' => 'Permalinks', 'ok' => $pretty, 'detail' => $pretty ? 'Pretty permalinks enabled.' : 'Plain permalinks — the app needs pretty permalinks (Settings → Permalinks).'];

        $themed = current_theme_supports('divingos');
        $checks[] = ['label' => 'Theme', 'ok' => $themed, 'detail' => $themed
            ? 'Active theme wraps divingOS pages in its header/footer.'
            : 'Active theme does not declare divingOS support — app pages use the standalone divingOS layout. Activate the "divingOS" theme for an integrated site.'];

        return $checks;
    }

    private static function renderUpdates(): void
    {
        $head = Updater::latest();
        $error = Updater::lastError();
        $checked = (int) get_site_option('divingos_github_checked_at', 0);
        $themeVersion = Updater::installedThemeVersion();
        $pluginNew = Updater::pluginUpdateAvailable($head);
        $themeNew = Updater::themeUpdateAvailable($head);
        $repoUrl = 'https://github.com/' . Updater::repo();
        ?>
          <h2 id="updates">Updates</h2>
          <p>Updates come straight from the <code><?php echo esc_html(Updater::branch()); ?></code> branch of
            <a href="<?php echo esc_url($repoUrl); ?>" target="_blank" rel="noopener"><?php echo esc_html(Updater::repo()); ?></a>.
            When the version number there is higher than the one installed, it shows up in
            <a href="<?php echo esc_url(admin_url('update-core.php')); ?>">Dashboard → Updates</a>. WordPress checks about twice a day.</p>
          <table class="widefat striped" style="max-width:900px">
            <tbody>
              <tr><td style="width:180px"><strong>GitHub access</strong></td><td>
                <?php echo Updater::hasToken()
                    ? '<span style="color:#157a5c">&#10004;</span> Token set in wp-config.php'
                    : '<span style="color:#b23a2e">&#10008;</span> No token. The repository is private, so add <code>define(\'DIVINGOS_GITHUB_TOKEN\', \'github_pat_…\');</code> to wp-config.php.'; ?>
              </td></tr>
              <tr><td><strong>Latest on GitHub</strong></td><td>
                <?php if ($head !== null) : ?>
                  Plugin <?php echo esc_html($head['plugin_version']); ?>, theme <?php echo esc_html($head['theme_version']); ?>
                  &middot; commit <a href="<?php echo esc_url($head['url']); ?>" target="_blank" rel="noopener"><code><?php echo esc_html(substr($head['sha'], 0, 7)); ?></code></a>
                  <?php if ($head['date'] !== '') : ?><span class="description">(<?php echo esc_html(date_i18n(get_option('date_format'), strtotime($head['date']))); ?>)</span><?php endif; ?>
                <?php elseif ($error !== null) : ?>
                  <span style="color:#b23a2e"><?php echo esc_html($error); ?></span>
                <?php else : ?>
                  Not checked yet.
                <?php endif; ?>
              </td></tr>
              <tr><td><strong>Installed plugin</strong></td><td>
                <?php echo esc_html(Updater::installedPluginVersion()); ?>
                <?php echo $pluginNew ? ' — <strong>update available</strong>' : ($head !== null ? ' — up to date' : ''); ?>
              </td></tr>
              <tr><td><strong>Installed theme</strong></td><td>
                <?php echo $themeVersion !== null ? esc_html($themeVersion) : 'Not installed'; ?>
                <?php echo $themeNew ? ' — <strong>update available</strong>' : ($head !== null && $themeVersion !== null ? ' — up to date' : ''); ?>
              </td></tr>
              <tr><td><strong>Last checked</strong></td><td><?php echo $checked > 0 ? esc_html(human_time_diff($checked) . ' ago') : 'Never'; ?></td></tr>
            </tbody>
          </table>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:10px">
            <input type="hidden" name="action" value="divingos_check_updates">
            <?php wp_nonce_field('divingos_check_updates'); ?>
            <?php submit_button('Check for updates now', 'secondary', 'submit', false); ?>
            <?php if ($pluginNew || $themeNew) : ?>
              <a class="button button-primary" href="<?php echo esc_url(admin_url('update-core.php')); ?>">Go to updates</a>
            <?php endif; ?>
          </form>
        <?php
    }

    public static function render(): void
    {
        $result = get_transient('divingos_migrate_result');
        delete_transient('divingos_migrate_result');
        $lastError = get_option('divingos_last_migration_error');
        ?>
        <div class="wrap">
          <h1>divingOS</h1>
          <p>
            The app is live at <a href="<?php echo esc_url(divingos_url()); ?>"><?php echo esc_html(divingos_url()); ?></a>.
            WordPress accounts are divingOS accounts — members sign up and log in through WordPress
            (<a href="<?php echo esc_url(admin_url('options-general.php')); ?>">“Anyone can register”</a> controls public sign-up).
          </p>

          <?php if (is_array($result)) : ?>
            <div class="notice <?php echo $result['ok'] ? 'notice-success' : 'notice-error'; ?>">
              <p><?php echo $result['ok'] ? 'Migrations completed.' : 'Migrations failed — see the output below.'; ?></p>
            </div>
          <?php endif; ?>

          <h2>Status</h2>
          <table class="widefat striped" style="max-width:900px">
            <tbody>
            <?php foreach (self::checks() as $check) : ?>
              <tr>
                <td style="width:130px"><strong><?php echo esc_html($check['label']); ?></strong></td>
                <td style="width:30px"><?php echo $check['ok'] ? '<span style="color:#157a5c">&#10004;</span>' : '<span style="color:#b23a2e">&#10008;</span>'; ?></td>
                <td><?php echo esc_html($check['detail']); ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>

          <?php self::renderUpdates(); ?>

          <h2>Database migrations</h2>
          <p>Creates/updates the divingOS tables and seeds modules, roles, feature flags and the official species list. Safe to re-run.</p>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="divingos_migrate">
            <?php wp_nonce_field('divingos_migrate'); ?>
            <?php submit_button('Run migrations', 'secondary', 'submit', false); ?>
          </form>
          <?php $output = is_array($result) ? $result['output'] : ($lastError ?: ''); ?>
          <?php if ($output !== '') : ?>
            <pre style="max-width:900px;max-height:300px;overflow:auto;background:#fff;border:1px solid #ccd0d4;padding:10px"><?php echo esc_html($output); ?></pre>
          <?php endif; ?>

          <h2>Settings</h2>
          <form method="post" action="options.php">
            <?php settings_fields('divingos'); ?>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><label for="divingos_base">App path</label></th>
                <td>
                  <code><?php echo esc_html(trailingslashit(home_url())); ?></code>
                  <input name="<?php echo esc_attr(Plugin::OPTION_BASE); ?>" id="divingos_base" type="text" value="<?php echo esc_attr(Plugin::base()); ?>" class="regular-text" style="width:160px">
                  <p class="description">Where the app is mounted. Pick something no page or post uses.</p>
                </td>
              </tr>
            </table>
            <?php submit_button(); ?>
          </form>

          <h2>Platform administration</h2>
          <p>Switch features on or off under <a href="<?php echo esc_url(admin_url('admin.php?page=' . ModulesAdmin::PAGE)); ?>">divingOS → Modules</a>. Feature flags, audit log and species review live in the app's own admin:
            <a href="<?php echo esc_url(divingos_url('admin')); ?>">Open divingOS admin</a>.</p>
          <p class="description">
            To use a separate database (e.g. an existing standalone divingOS database), define
            <code>DIVINGOS_DB_NAME</code> (and optionally <code>DIVINGOS_DB_HOST</code>, <code>DIVINGOS_DB_USER</code>,
            <code>DIVINGOS_DB_PASSWORD</code>) in <code>wp-config.php</code>, then run migrations. Existing members are
            linked to WordPress users by email on their first visit.
          </p>
        </div>
        <?php
    }
}
