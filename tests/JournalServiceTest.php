<?php

declare(strict_types=1);

namespace DivingOS\Tests;

use DivingOS\Core\Database\Connection;
use DivingOS\Core\Support\Markdown;
use DivingOS\Modules\Journal\JournalService;
use PHPUnit\Framework\TestCase;

final class JournalServiceTest extends TestCase
{
    private ?int $accountId = null;
    private ?int $userId = null;
    private array $entryIds = [];

    protected function setUp(): void
    {
        $pdo = Connection::pdo();
        $email = 'journaltest+' . bin2hex(random_bytes(6)) . '@example.test';
        $pdo->prepare('INSERT INTO users (email, password_hash, name, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$email, password_hash('x', PASSWORD_DEFAULT), 'Journal Tester']);
        $this->userId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO accounts (name, type, owner_user_id, status, created_at) VALUES ('Test Account', 'individual', ?, 'active', NOW())")
            ->execute([$this->userId]);
        $this->accountId = (int) $pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        $pdo = Connection::pdo();
        foreach ($this->entryIds as $id) {
            $pdo->prepare('DELETE FROM journal_entries WHERE id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM accounts WHERE id = ?')->execute([$this->accountId]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$this->userId]);
    }

    public function test_create_requires_title(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        JournalService::create($this->accountId, $this->userId, ['title' => '', 'body' => 'x']);
    }

    public function test_rating_out_of_range_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        JournalService::create($this->accountId, $this->userId, ['title' => 'Test', 'body' => 'x', 'rating' => '6']);
    }

    public function test_create_generates_unique_share_token(): void
    {
        $a = JournalService::create($this->accountId, $this->userId, ['title' => 'A', 'body' => 'x']);
        $b = JournalService::create($this->accountId, $this->userId, ['title' => 'B', 'body' => 'x']);
        $this->entryIds[] = (int) $a['id'];
        $this->entryIds[] = (int) $b['id'];

        $this->assertNotEmpty($a['share_token']);
        $this->assertNotSame($a['share_token'], $b['share_token']);
    }

    public function test_defaults_to_private_visibility(): void
    {
        $entry = JournalService::create($this->accountId, $this->userId, ['title' => 'Test', 'body' => 'x']);
        $this->entryIds[] = (int) $entry['id'];

        $this->assertSame('private', $entry['visibility']);
    }

    public function test_private_entry_not_reachable_by_share_token(): void
    {
        $entry = JournalService::create($this->accountId, $this->userId, ['title' => 'Test', 'body' => 'x', 'visibility' => 'private']);
        $this->entryIds[] = (int) $entry['id'];

        $this->assertNull(JournalService::findByShareToken($entry['share_token']));
    }

    public function test_shared_entry_reachable_by_share_token_without_account_scope(): void
    {
        $entry = JournalService::create($this->accountId, $this->userId, ['title' => 'Test', 'body' => 'x', 'visibility' => 'shared']);
        $this->entryIds[] = (int) $entry['id'];

        $found = JournalService::findByShareToken($entry['share_token']);
        $this->assertNotNull($found);
        $this->assertSame('Test', $found['title']);
    }

    public function test_account_isolation(): void
    {
        $entry = JournalService::create($this->accountId, $this->userId, ['title' => 'Private', 'body' => 'x']);
        $this->entryIds[] = (int) $entry['id'];

        $this->assertNull(JournalService::find((int) $entry['id'], 999999));
    }

    public function test_markdown_renders_and_strips_raw_html(): void
    {
        // A block-level (own-line) tag is what an injection attempt would
        // realistically look like, and CommonMark's html_input:strip drops
        // the whole block, content included (verified live against the
        // app too). Inline HTML mid-paragraph only has the tags themselves
        // stripped — the surrounding text stays, which is fine: no <script>
        // tag survives in either case, so nothing executes.
        $html = Markdown::toHtml("**bold**\n\n<script>alert('xss')</script>\n\nafter");

        $this->assertStringContainsString('<strong>bold</strong>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('alert(', $html);
        $this->assertStringContainsString('after', $html);
    }
}
