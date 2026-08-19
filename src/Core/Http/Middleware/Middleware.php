<?php

declare(strict_types=1);

namespace DivingOS\Core\Http\Middleware;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;

interface Middleware
{
    /** Return null to continue to the next middleware/handler, or a Response to short-circuit. */
    public function handle(Request $request): ?Response;
}
