<?php

declare(strict_types=1);

namespace DivingOS\WordPress;

use DivingOS\Core\Modules\ModuleRegistry;

/**
 * divingOS → Modules: switch whole features on or off for every member.
 *
 * A switched-off module disappears from menus, dashboards and cross-links,
 * and its pages/API return "not available". Nothing is deleted — turning it
 * back on brings members' data straight back.
 */
final class ModulesAdmin
{
    public const PAGE = 'divingos-modules';

    /** What each module controls, in plain words for the admin screen. */
    private const AREAS = [
        'Logbook' => [
            'dive.logging' => 'Dive Log, Log a dive, Import, the dashboard dive stats',
            'dive.sites' => 'Dive Sites pages and site links',
            'maps' => 'The Map page and "View map" button',
            'statistics' => 'Progress → Overview (charts and totals)',
            'divecomputer.import' => 'Direct dive-computer import (not built yet)',
        ],
        'Planning' => [
            'trip.planning' => 'Trips, trip planner, expedition albums',
            'tides' => 'Tide panels on dive sites and trips',
            'weather' => 'Weather panels on dive sites and trips',
        ],
        'Gear' => [
            'equipment.inventory' => 'Equipment pages and gear picks on dives',
            'equipment.maintenance' => 'Maintenance page and service due dates',
        ],
        'Explore & record' => [
            'species.tracking' => 'Marine Life, species stats and goals, species on dives',
            'journal' => 'Field Journal and public journal share links',
            'media.storage' => 'Media library and photo uploads (existing photos still show)',
        ],
        'Progress' => [
            'certifications' => 'Certifications pages',
            'goals' => 'Goals page',
            'bucket.list' => 'Bucket list page',
        ],
        'Social' => [
            'social.friends' => 'Friends page and friend requests',
            'social.feed' => 'Social Feed and "Share to feed" buttons',
        ],
        'System' => [
            'notifications' => 'In-app notifications',
        ],
    ];

    public static function boot(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_post_divingos_modules', [self::class, 'handleSave']);
    }

    public static function menu(): void
    {
        add_menu_page('divingOS modules', 'divingOS', 'manage_options', self::PAGE, [self::class, 'render'], 'dashicons-admin-site-alt3', 58);
        add_submenu_page(self::PAGE, 'divingOS modules', 'Modules', 'manage_options', self::PAGE, [self::class, 'render']);
        add_submenu_page(self::PAGE, 'divingOS settings', 'Settings', 'manage_options', 'options-general.php?page=divingos');
    }

    public static function handleSave(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Not allowed.', 403);
        }
        check_admin_referer('divingos_modules');

        $wanted = array_map('strval', (array) ($_POST['modules'] ?? []));
        $adminId = self::divingosUserId();
        $changes = [];

        foreach (ModuleRegistry::all() as $module) {
            if (!in_array($module['status'], ['active', 'disabled'], true)) {
                continue; // 'planned' modules aren't built yet and can't be switched on
            }
            $newStatus = in_array($module['key'], $wanted, true) ? 'active' : 'disabled';
            if ($newStatus !== $module['status']) {
                ModuleRegistry::setStatus($module['key'], $newStatus, $adminId);
                $changes[] = $module['name'] . ($newStatus === 'active' ? ' on' : ' off');
            }
        }

        set_transient('divingos_modules_saved_' . get_current_user_id(), $changes, 60);
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE));
        exit;
    }

    private static function divingosUserId(): ?int
    {
        try {
            $user = UserBridge::current();
        } catch (\Throwable) {
            return null;
        }

        return $user !== null ? (int) $user['id'] : null;
    }

    public static function render(): void
    {
        try {
            $modules = array_column(ModuleRegistry::all(), null, 'key');
        } catch (\Throwable $e) {
            echo '<div class="wrap"><h1>Modules</h1><div class="notice notice-error"><p>Could not read modules: '
                . esc_html($e->getMessage())
                . '. Run the database migrations under <a href="' . esc_url(admin_url('options-general.php?page=divingos')) . '">Settings → divingOS</a> first.</p></div></div>';

            return;
        }

        $saved = get_transient('divingos_modules_saved_' . get_current_user_id());
        delete_transient('divingos_modules_saved_' . get_current_user_id());

        // Anything in the database but not in our area list still gets shown.
        $areas = self::AREAS;
        $listed = array_merge(...array_map('array_keys', array_values($areas)));
        foreach (array_diff(array_keys($modules), $listed) as $key) {
            $areas['Other'][$key] = (string) ($modules[$key]['description'] ?? '');
        }
        ?>
        <div class="wrap divingos-modules">
          <h1>Modules</h1>
          <p style="max-width:760px">
            Switch whole features on or off for every member. When a module is off, its menu links, dashboard tiles,
            buttons and pages disappear, and visiting its pages shows “not available yet”.
            <strong>Nothing is deleted</strong>: switching it back on brings members' data straight back.
          </p>

          <?php if (is_array($saved)) : ?>
            <div class="notice notice-success is-dismissible">
              <p><?php echo $saved === [] ? 'No changes.' : esc_html('Saved: ' . implode(', ', $saved) . '.'); ?></p>
            </div>
          <?php endif; ?>

          <style>
            .divingos-modules table { max-width: 980px; }
            .divingos-modules td, .divingos-modules th { vertical-align: middle; }
            .divingos-modules .area th { background: #f0f0f1; font-weight: 600; padding: 8px 10px; }
            .divingos-modules .dos-switch { position: relative; display: inline-block; width: 44px; height: 24px; }
            .divingos-modules .dos-switch input { opacity: 0; width: 0; height: 0; position: absolute; }
            .divingos-modules .dos-slider { position: absolute; inset: 0; cursor: pointer; background: #c3c4c7; border-radius: 24px; transition: background .15s; }
            .divingos-modules .dos-slider::before { content: ""; position: absolute; width: 18px; height: 18px; left: 3px; top: 3px; background: #fff; border-radius: 50%; transition: transform .15s; box-shadow: 0 1px 2px rgba(0,0,0,.3); }
            .divingos-modules .dos-switch input:checked + .dos-slider { background: #6d5cff; }
            .divingos-modules .dos-switch input:checked + .dos-slider::before { transform: translateX(20px); }
            .divingos-modules .dos-switch input:focus-visible + .dos-slider { outline: 2px solid #2271b1; outline-offset: 2px; }
            .divingos-modules .dos-switch input:disabled + .dos-slider { cursor: not-allowed; opacity: .5; }
            .divingos-modules .state { font-weight: 600; }
            .divingos-modules .state-on { color: #157a5c; }
            .divingos-modules .state-off { color: #b23a2e; }
            .divingos-modules .state-wait { color: #996800; }
            .divingos-modules .key { color: #646970; font-size: 12px; }
          </style>

          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="divingos_modules">
            <?php wp_nonce_field('divingos_modules'); ?>
            <table class="widefat">
              <thead>
                <tr><th style="width:70px">On</th><th>Module</th><th>What it controls</th><th style="width:220px">Status</th></tr>
              </thead>
              <tbody>
              <?php foreach ($areas as $area => $keys) : ?>
                <?php $keys = array_filter($keys, static fn ($k) => isset($modules[$k]), ARRAY_FILTER_USE_KEY); ?>
                <?php if ($keys === []) { continue; } ?>
                <tr class="area"><th colspan="4"><?php echo esc_html($area); ?></th></tr>
                <?php foreach ($keys as $key => $controls) : ?>
                  <?php
                  $m = $modules[$key];
                  $planned = $m['status'] === 'planned';
                  $on = $m['status'] === 'active';
                  $missing = [];
                  foreach (ModuleRegistry::dependencies($m) as $dep) {
                      if (!ModuleRegistry::isActive($dep)) {
                          $missing[] = $modules[$dep]['name'] ?? $dep;
                      }
                  }
                  $id = 'mod-' . sanitize_html_class(str_replace('.', '-', $key));
                  ?>
                  <tr>
                    <td>
                      <label class="dos-switch" for="<?php echo esc_attr($id); ?>">
                        <input type="checkbox" id="<?php echo esc_attr($id); ?>" name="modules[]" value="<?php echo esc_attr($key); ?>" <?php checked($on); ?> <?php disabled($planned); ?>>
                        <span class="dos-slider"></span>
                        <span class="screen-reader-text"><?php echo esc_html($m['name']); ?></span>
                      </label>
                    </td>
                    <td>
                      <label for="<?php echo esc_attr($id); ?>"><strong><?php echo esc_html($m['name']); ?></strong></label><br>
                      <span class="key"><?php echo esc_html($key); ?></span>
                    </td>
                    <td><?php echo esc_html($controls); ?></td>
                    <td>
                      <?php if ($planned) : ?>
                        <span class="state state-wait">Not built yet</span>
                      <?php elseif (!$on) : ?>
                        <span class="state state-off">Off</span>
                      <?php elseif ($missing !== []) : ?>
                        <span class="state state-wait">Off: needs <?php echo esc_html(implode(', ', $missing)); ?></span>
                      <?php else : ?>
                        <span class="state state-on">On</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endforeach; ?>
              </tbody>
            </table>
            <?php submit_button('Save changes'); ?>
          </form>
        </div>
        <?php
    }
}
