<?php
declare(strict_types=1);

namespace Cvms\Notification;

/**
 * Pluggable transport abstraction for M-27 Email / SMS delivery.
 */
interface NotificationTransportInterface
{
    /**
     * @return array{status: string, code: string, detail: ?string}
     *   status in ('SENT', 'FAILED', 'SKIPPED_DISABLED')
     */
    public function send(string $channel, string $recipient, string $subject, array $templateData): array;
}
