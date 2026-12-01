<?php

declare(strict_types=1);

namespace App\Mail;

interface MailerInterface
{
    /**
     * Attempts to deliver an email.
     *
     * @return array{success: bool, status: 'sent'|'failed'|'unconfigured', error: ?string}
     */
    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): array;
}
