<?php

declare(strict_types=1);

namespace DivingOS\Core\Notifications;

interface Notifier
{
    public function send(int $userId, string $type, array $payload = []): void;
}
