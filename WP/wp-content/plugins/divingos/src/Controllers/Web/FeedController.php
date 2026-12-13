<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Social\FeedService;

final class FeedController
{
    public function index(Request $request): Response
    {
        $userId = (int) $request->user['id'];
        $posts = FeedService::timelineFor($userId, $request->user['measurement_system']);
        foreach ($posts as &$post) {
            $post['comments'] = FeedService::comments((int) $post['id']);
        }

        return Response::view('feed/index', [
            'title' => 'Feed',
            'posts' => $posts,
            'currentUserId' => $userId,
            'suggestions' => \DivingOS\Modules\Social\FriendService::suggestions($userId),
            'friendCount' => count(\DivingOS\Modules\Social\FriendService::listFriends($userId)),
        ]);
    }

    public function share(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            try {
                FeedService::share(
                    (int) $request->user['id'],
                    (int) $request->accountId,
                    (string) $request->input('post_type', ''),
                    (int) $request->input('entity_id'),
                    $request->input('caption') !== null ? (string) $request->input('caption') : null,
                    (string) $request->input('visibility', 'public')
                );
            } catch (\InvalidArgumentException $e) {
                return Response::redirect($request->input('redirect_to', app_url('feed')) . '?share_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect((string) $request->input('redirect_to', app_url('feed')) . '?shared=1');
    }

    public function store(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            try {
                FeedService::post(
                    (int) $request->user['id'],
                    (int) $request->accountId,
                    (string) $request->input('body', ''),
                    (string) $request->input('visibility', 'public')
                );
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('feed') . '?post_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect(app_url('feed'));
    }

    public function like(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            try {
                FeedService::toggleLike((int) $request->params['id'], (int) $request->user['id']);
            } catch (\InvalidArgumentException $e) {
                return Response::view('errors/404', [], 'layouts/app', 404);
            }
        }

        return Response::redirect(app_url('feed'));
    }

    public function comment(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            try {
                FeedService::comment(
                    (int) $request->params['id'],
                    (int) $request->user['id'],
                    (string) $request->input('body', '')
                );
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('feed') . '?comment_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect(app_url('feed'));
    }

    public function deleteComment(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            FeedService::deleteComment((int) $request->params['commentId'], (int) $request->user['id']);
        }

        return Response::redirect(app_url('feed'));
    }

    public function destroy(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            FeedService::deletePost((int) $request->params['id'], (int) $request->user['id']);
        }

        return Response::redirect(app_url('feed'));
    }
}
