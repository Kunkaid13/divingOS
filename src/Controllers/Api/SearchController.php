<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Search\SearchService;

final class SearchController
{
    public function search(Request $request): Response
    {
        $query = (string) $request->query('q', '');
        $results = $request->accountId !== null
            ? SearchService::search($query, $request->accountId)
            : [];

        return Response::json(['query' => $query, 'results' => $results]);
    }
}
