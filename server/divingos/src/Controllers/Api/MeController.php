<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Accounts\AccountService;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;

final class MeController
{
    public function show(Request $request): Response
    {
        return Response::json([
            'user' => $request->user,
            'account' => AccountService::getPrimaryAccountForUser((int) $request->user['id']),
        ]);
    }
}
