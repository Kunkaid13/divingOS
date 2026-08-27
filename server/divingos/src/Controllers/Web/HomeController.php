<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Accounts\AccountService;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Modules\ModuleRegistry;

final class HomeController
{
    public function index(Request $request): Response
    {
        if ($request->isAuthenticated()) {
            return Response::redirect(app_url('dashboard'));
        }

        return Response::view('home/landing');
    }

    public function dashboard(Request $request): Response
    {
        $account = AccountService::getPrimaryAccountForUser((int) $request->user['id']);
        $modules = ModuleRegistry::all();

        return Response::view('home/dashboard', [
            'title' => 'Dashboard',
            'account' => $account,
            'modules' => $modules,
        ]);
    }
}
