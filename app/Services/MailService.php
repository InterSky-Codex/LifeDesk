<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\MailerInterface;

final class MailService implements MailerInterface
{
    private ?string $host;
    private int $port;
    private ?string $username;
    private ?string $password;
    private string $fromEmail;
    private string $fromName;
    private string $encryption;

    public function __construct()
    {
        $this->host = !empty($_ENV['MAIL_HOST']) ? (string) $_ENV['MAIL_HOST'] : null;
        $this->port = !empty($_ENV['MAIL_PORT']) ? (int) $_ENV['MAIL_PORT'] : 587;
        $this->username = !empty($_ENV['MAIL_USERNAME']) ? (string) $_ENV['MAIL_USERNAME'] : null;
        $this->password = !empty($_ENV['MAIL_PASSWORD']) ? (string) $_ENV['MAIL_PASSWORD'] : null;
        $this->fromEmail = !empty($_ENV['MAIL_FROM_ADDRESS']) ? (string) $_ENV['MAIL_FROM_ADDRESS'] : 'noreply@lifedesk.local';
        $this->fromName = !empty($_ENV['MAIL_FROM_NAME']) ? (string) $_ENV['MAIL_FROM_NAME'] : 'LifeDesk';
        $this->encryption = !empty($_ENV['MAIL_ENCRYPTION']) ? (string) $_ENV['MAIL_ENCRYPTION'] : '';
    }

    public function isConfigured(): bool
    {
        return $this->host !== null && trim($this->host) !== '';
    }

    /**
     * @return array{success: bool, status: 'sent'|'failed'|'unconfigured', error: ?string}
     */
    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): array {
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'status' => 'unconfigured',
                'error' => 'Mail transport host is not configured.',
            ];
        }

        // Fast socket connection with 3-second timeout
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen((string) $this->host, $this->port, $errno, $errstr, 3.0);
        if (!$socket) {
            return [
                'success' => false,
                'status' => 'failed',
                'error' => "SMTP connection failed: {$errstr} ({$errno})",
            ];
        }

        stream_set_timeout($socket, 3);
        $response = fgets($socket, 512);
        if ($response === false || !str_starts_with($response, '220')) {
            fclose($socket);
            return [
                'success' => false,
                'status' => 'failed',
                'error' => 'SMTP server greeting invalid: ' . trim((string) $response),
            ];
        }

        try {
            $this->sendCommand($socket, 'HELO ' . gethostname());
            $this->sendCommand($socket, "MAIL FROM:<{$this->fromEmail}>");
            $this->sendCommand($socket, "RCPT TO:<{$toEmail}>");
            $this->sendCommand($socket, 'DATA');

            $boundary = md5((string) microtime(true));
            $headers = [
                "From: {$this->fromName} <{$this->fromEmail}>",
                "To: {$toName} <{$toEmail}>",
                "Subject: {$subject}",
                'MIME-Version: 1.0',
                "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
            ];

            $message = implode("\r\n", $headers) . "\r\n\r\n";
            $message .= "--{$boundary}\r\n";
            $message .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n";
            $message .= $textBody . "\r\n\r\n";
            $message .= "--{$boundary}\r\n";
            $message .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
            $message .= $htmlBody . "\r\n\r\n";
            $message .= "--{$boundary}--\r\n.";

            $this->sendCommand($socket, $message);
            $this->sendCommand($socket, 'QUIT');
            fclose($socket);

            return [
                'success' => true,
                'status' => 'sent',
                'error' => null,
            ];
        } catch (\Throwable $e) {
            if (is_resource($socket)) {
                fclose($socket);
            }
            return [
                'success' => false,
                'status' => 'failed',
                'error' => $e->getMessage(),
            ];
        }
    }

    private function sendCommand($socket, string $command): void
    {
        fwrite($socket, $command . "\r\n");
        $response = fgets($socket, 512);
        if ($response === false) {
            throw new \RuntimeException('SMTP server closed connection unexpectedly.');
        }

        $code = (int) substr($response, 0, 3);
        if ($code >= 400) {
            throw new \RuntimeException('SMTP command failed: ' . trim($response));
        }
    }
}
