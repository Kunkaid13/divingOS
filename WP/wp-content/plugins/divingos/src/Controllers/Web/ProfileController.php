<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;

final class ProfileController
{
    private const TIMEZONES = ['UTC', 'Europe/London', 'Europe/Malta', 'Africa/Johannesburg', 'America/New_York', 'America/Los_Angeles', 'Australia/Sydney', 'Pacific/Auckland'];
    private const CURRENCIES = ['USD', 'EUR', 'GBP', 'ZAR', 'AUD', 'CAD'];

    public function show(Request $request): Response
    {
        $pdo = \DivingOS\Core\Database\Connection::pdo();
        $stmt = $pdo->prepare('SELECT agency, name FROM certifications WHERE account_id = ? ORDER BY issue_date IS NULL, issue_date DESC, id DESC LIMIT 1');
        $stmt->execute([(int) $request->accountId]);
        $latestCert = $stmt->fetch() ?: null;
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM dives WHERE account_id = ?');
        $stmt->execute([(int) $request->accountId]);

        return Response::view('profile/show', [
            'title' => 'Profile & settings',
            'latestCert' => $latestCert,
            'diveCount' => (int) $stmt->fetchColumn(),
            'user' => $request->user,
            'timezones' => self::TIMEZONES,
            'currencies' => self::CURRENCIES,
        ]);
    }

    public function update(Request $request): Response
    {
        $userId = (int) $request->user['id'];

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('profile'));
        }

        $name = trim((string) $request->input('name', ''));
        $timezone = (string) $request->input('timezone', 'UTC');
        $measurementSystem = $request->input('measurement_system') === 'imperial' ? 'imperial' : 'metric';
        $currency = strtoupper((string) $request->input('currency', 'USD'));
        $locale = (string) $request->input('locale', 'en');

        if ($name === '') {
            return Response::view('profile/show', [
                'title' => 'Profile & settings',
                'user' => $request->user,
                'timezones' => self::TIMEZONES,
                'currencies' => self::CURRENCIES,
                'error' => 'Name cannot be empty.',
            ]);
        }

        Connection::pdo()->prepare(
            'UPDATE users SET name = ?, timezone = ?, measurement_system = ?, currency = ?, locale = ?, updated_at = NOW() WHERE id = ?'
        )->execute([$name, $timezone, $measurementSystem, $currency, $locale, $userId]);

        return Response::redirect(app_url('profile') . '?saved=1');
    }
}
