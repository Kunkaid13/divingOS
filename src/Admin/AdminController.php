<?php

declare(strict_types=1);

namespace DivingOS\Admin;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Modules\FeatureFlagService;
use DivingOS\Core\Modules\ModuleRegistry;

/**
 * Admin backend foundation (brief §19). Full user/account/content
 * management is Stage 12 — this is the dashboard shell: counts, module
 * enable/disable, feature flag toggles, recent audit log, system health.
 */
final class AdminController
{
    public function dashboard(Request $request): Response
    {
        $pdo = Connection::pdo();

        return Response::view('admin/dashboard', [
            'title' => 'Admin',
            'userCount' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'accountCount' => (int) $pdo->query('SELECT COUNT(*) FROM accounts')->fetchColumn(),
            'modules' => ModuleRegistry::all(),
            'flags' => FeatureFlagService::all(),
            'auditLog' => AuditLogger::recent(25),
            'health' => $this->systemHealth(),
        ], 'layouts/admin');
    }

    public function toggleModule(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('admin'));
        }

        $key = $request->params['key'];
        $module = ModuleRegistry::find($key);
        if ($module !== null) {
            $newStatus = $module['status'] === 'active' ? 'disabled' : 'active';
            ModuleRegistry::setStatus($key, $newStatus, (int) $request->user['id']);
        }

        return Response::redirect(app_url('admin') . '#modules');
    }

    public function toggleFlag(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('admin'));
        }

        $key = $request->params['key'];
        $flags = array_column(FeatureFlagService::all(), null, 'key');
        if (isset($flags[$key])) {
            FeatureFlagService::setGlobal($key, !$flags[$key]['enabled_global'], (int) $request->user['id']);
        }

        return Response::redirect(app_url('admin') . '#flags');
    }

    private function systemHealth(): array
    {
        $dbOk = true;
        try {
            Connection::pdo()->query('SELECT 1');
        } catch (\Throwable) {
            $dbOk = false;
        }

        return [
            'php_version' => PHP_VERSION,
            'db_connected' => $dbOk,
            'media_writable' => is_writable(dirname(__DIR__, 2) . '/storage/media'),
            'logs_writable' => is_writable(dirname(__DIR__, 2) . '/storage/logs'),
        ];
    }
}
