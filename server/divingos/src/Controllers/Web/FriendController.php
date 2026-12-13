<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Social\FriendService;

final class FriendController
{
    public function index(Request $request): Response
    {
        $userId = (int) $request->user['id'];
        $query = trim((string) $request->query('q', ''));

        return Response::view('friends/index', [
            'title' => 'Friends',
            'friends' => FriendService::listFriends($userId),
            'incoming' => FriendService::pendingIncoming($userId),
            'outgoing' => FriendService::pendingOutgoing($userId),
            'query' => $query,
            'results' => $query !== '' ? FriendService::search($query, $userId) : [],
        ]);
    }

    public function request(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            $toUserId = (int) $request->input('user_id');
            try {
                FriendService::sendRequest((int) $request->user['id'], $toUserId);
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('friends') . '?friend_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect(app_url('friends'));
    }

    public function accept(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            FriendService::respond((int) $request->params['id'], (int) $request->user['id'], 'accept');
        }

        return Response::redirect(app_url('friends'));
    }

    public function decline(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            FriendService::respond((int) $request->params['id'], (int) $request->user['id'], 'decline');
        }

        return Response::redirect(app_url('friends'));
    }

    public function remove(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            FriendService::remove((int) $request->user['id'], (int) $request->params['userId']);
        }

        return Response::redirect(app_url('friends'));
    }
}
