<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\Journal\JournalService;
use DivingOS\Modules\Media\MediaService;

final class JournalController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $entries = JournalService::listForAccount($accountId);

        // Cover photo per entry: its own first photo, else the first photo of its dive.
        $own = MediaService::coverImages($accountId, 'journal_entry', array_column($entries, 'id'));
        $fromDive = MediaService::coverImages($accountId, 'dive', array_filter(array_column($entries, 'dive_id')));
        $covers = [];
        foreach ($entries as $entry) {
            $covers[(int) $entry['id']] = $own[(int) $entry['id']] ?? ($entry['dive_id'] ? ($fromDive[(int) $entry['dive_id']] ?? null) : null);
        }

        return Response::view('journal/index', [
            'title' => 'Journal',
            'entries' => $entries,
            'covers' => $covers,
        ]);
    }

    public function create(Request $request): Response
    {
        $diveId = $request->query('dive_id') ? (int) $request->query('dive_id') : null;
        $dive = $diveId !== null ? DiveService::find($diveId, (int) $request->accountId) : null;

        return Response::view('journal/create', [
            'title' => 'Write a journal entry',
            'values' => $dive !== null ? ['dive_id' => $dive['id']] : [],
            'dive' => $dive,
            'visibilities' => JournalService::VISIBILITIES,
        ]);
    }

    public function store(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('journal/create'));
        }

        $accountId = (int) $request->accountId;

        try {
            $input = $this->resolveDiveField($request->all(), $accountId);
            $entry = JournalService::create($accountId, (int) $request->user['id'], $input);
        } catch (\InvalidArgumentException $e) {
            return Response::view('journal/create', [
                'title' => 'Write a journal entry',
                'values' => $request->all(),
                'dive' => null,
                'visibilities' => JournalService::VISIBILITIES,
                'error' => $e->getMessage(),
            ]);
        }

        return Response::redirect(app_url('journal/' . $entry['id']));
    }

    public function show(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $entry = JournalService::find((int) $request->params['id'], $accountId);
        if ($entry === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('journal/show', [
            'title' => $entry['title'],
            'entry' => $entry,
            'species' => JournalService::speciesForEntry($entry, $accountId),
            'media' => MediaService::listForAccount($accountId, 'journal_entry', (int) $entry['id']),
            'shareUrl' => app_url('j/' . $entry['share_token']),
        ]);
    }

    public function edit(Request $request): Response
    {
        $entry = JournalService::find((int) $request->params['id'], (int) $request->accountId);
        if ($entry === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('journal/edit', [
            'title' => 'Edit entry',
            'entryId' => $entry['id'],
            'values' => $entry,
            'dive' => null,
            'visibilities' => JournalService::VISIBILITIES,
        ]);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('journal/' . $id . '/edit'));
        }

        try {
            $input = $this->resolveDiveField($request->all(), $accountId);
            $entry = JournalService::update($id, $accountId, (int) $request->user['id'], $input);
        } catch (\InvalidArgumentException $e) {
            return Response::view('journal/edit', [
                'title' => 'Edit entry',
                'entryId' => $id,
                'values' => $request->all(),
                'dive' => null,
                'visibilities' => JournalService::VISIBILITIES,
                'error' => $e->getMessage(),
            ]);
        }

        if ($entry === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::redirect(app_url('journal/' . $id));
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            JournalService::delete($id, (int) $request->accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url('journal'));
    }

    /** Public, unauthenticated — see JournalService class docblock. Not gated by RequireAuth/RequireModule. */
    public function share(Request $request): Response
    {
        $entry = JournalService::findByShareToken((string) $request->params['token']);
        if ($entry === null || !\DivingOS\Core\Modules\ModuleRegistry::isActive('journal')) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        // Photos aren't shown here: /media/{id}/thumb requires auth (Stage 4),
        // and a public-safe media route is its own bit of security-sensitive
        // work, not a quick add-on to this one. Public share currently
        // covers the written content; photos stay visible to the owner only.
        return Response::view('journal/public', [
            'title' => $entry['title'],
            'entry' => $entry,
        ]);
    }

    /**
     * Only lets a journal entry link to a dive the account actually owns —
     * same "controller validates the cross-module relationship" pattern as
     * DiveController::resolveSiteFields(), just checking ownership instead
     * of resolving a quick-create.
     */
    private function resolveDiveField(array $input, int $accountId): array
    {
        $diveId = (int) ($input['dive_id'] ?? 0);
        if ($diveId > 0 && DiveService::find($diveId, $accountId) === null) {
            $input['dive_id'] = null;
        }

        return $input;
    }
}
