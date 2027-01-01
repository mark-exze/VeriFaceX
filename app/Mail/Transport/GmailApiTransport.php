<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

class GmailApiTransport extends AbstractTransport
{
    private ?string $accessToken = null;

    private int $expiresAt = 0;

    protected function doSend(SentMessage $message): void
    {
        $sender = config('services.gmail.sender_email');
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        if (! is_string($sender) || ! filter_var($sender, FILTER_VALIDATE_EMAIL)
            || count($email->getFrom()) !== 1
            || strcasecmp($email->getFrom()[0]->getAddress(), $sender) !== 0
            || strcasecmp($message->getEnvelope()->getSender()->getAddress(), $sender) !== 0) {
            throw new TransportException('Gmail approved sender configuration is invalid.');
        }
        // Symfony renders the existing HTML and plain text as one MIME message.
        $raw = rtrim(strtr(base64_encode($message->toString()), '+/', '-_'), '=');
        $token = $this->token();
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                // No HTTP retry: timeouts/5xx/malformed successes may already have sent mail.
                $response = Http::withToken($token)->acceptJson()->connectTimeout(3)->timeout(15)
                    ->withOptions(['allow_redirects' => false])
                    ->post('https://gmail.googleapis.com/gmail/v1/users/'.rawurlencode($sender).'/messages/send', ['raw' => $raw]);
            } catch (Throwable) {
                throw new TransportException('Gmail API acceptance is unknown; do not automatically resend this invitation.');
            }
            if ($response->successful() && is_string($response->json('id')) && $response->json('id') !== '') {
                $message->setMessageId($response->json('id'));

                return; // API acceptance only; not recipient delivery.
            }
            // An explicit authentication rejection means no send was accepted. Refresh once.
            if ($response->status() === 401 && $attempt === 0) {
                $this->accessToken = null;
                $token = $this->token();

                continue;
            }
            if (in_array($response->status(), [400, 401, 403, 429], true)) {
                throw new TransportException('Gmail API rejected the invitation; check authorization, quota or configuration before a manual retry.');
            }
            throw new TransportException('Gmail API acceptance is unknown; do not automatically resend this invitation.');
        }
    }

    private function token(): string
    {
        if ($this->accessToken !== null && time() < $this->expiresAt) {
            return $this->accessToken;
        }
        $settings = config('services.gmail');
        foreach (['client_id', 'client_secret', 'refresh_token'] as $field) {
            if (! is_string($settings[$field] ?? null) || $settings[$field] === '') {
                throw new TransportException('Gmail OAuth is not configured.');
            }
        }
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(3)->timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $settings['client_id'],
                    'client_secret' => $settings['client_secret'],
                    'refresh_token' => $settings['refresh_token'],
                    'grant_type' => 'refresh_token',
                ]);
            $data = $response->json();
            $scopes = preg_split('/\s+/', trim($data['scope'] ?? ''));
            if (! $response->successful() || ! is_string($data['access_token'] ?? null)
                || $data['access_token'] === '' || ($data['token_type'] ?? '') !== 'Bearer'
                || ! is_numeric($data['expires_in'] ?? null) || (int) $data['expires_in'] <= 0
                || (isset($data['scope']) && $scopes !== ['https://www.googleapis.com/auth/gmail.send'])) {
                throw new \RuntimeException;
            }
            $this->accessToken = $data['access_token'];
            $this->expiresAt = time() + max(0, (int) $data['expires_in'] - 60);

            return $this->accessToken;
        } catch (Throwable) {
            // Do not chain HTTP exceptions: they can contain OAuth secrets or response bodies.
            throw new TransportException('Gmail authorization unavailable; check or reauthorize the approved sender. No invitation was submitted.');
        }
    }

    public function __toString(): string
    {
        return 'gmail_api';
    }
}
