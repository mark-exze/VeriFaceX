<?php

namespace App\Mail\Transport;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

class ResendHttpsTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        $key = config('services.resend.key');
        if (! is_string($key) || $key === '') {
            throw new TransportException('Email API is not configured.');
        }
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            $headers = $part->getPreparedHeaders();
            $item = [
                'filename' => $headers->getHeaderParameter('Content-Disposition', 'filename'),
                'content' => str_replace(["\r", "\n"], '', $part->bodyToString()),
                'content_type' => $part->getMediaType().'/'.$part->getMediaSubtype(),
            ];
            if ($part->getDisposition() === 'inline') {
                $item['content_id'] = $part->getContentId();
            }
            $attachments[] = $item;
        }
        $payload = [
            'from' => $message->getEnvelope()->getSender()->toString(),
            'to' => array_map(fn ($address) => $address->toString(), $email->getTo()),
            'subject' => $email->getSubject(),
            'html' => $email->getHtmlBody(),
            'text' => $email->getTextBody(),
            'attachments' => $attachments,
        ];
        foreach (['cc' => $email->getCc(), 'bcc' => $email->getBcc(), 'reply_to' => $email->getReplyTo()] as $field => $addresses) {
            if ($addresses !== []) {
                $payload[$field] = array_map(fn ($address) => $address->toString(), $addresses);
            }
        }
        // Stable for every retry of this exact rendered payload; never derived from credentials.
        $idempotencyKey = 'verifacex/'.Str::uuid();
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $response = Http::withToken($key)->acceptJson()->connectTimeout(2)->timeout(5)
                    ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                    ->post('https://api.resend.com/emails', $payload);
                if ($response->successful() && is_string($response->json('id')) && $response->json('id') !== '') {
                    $message->setMessageId($response->json('id'));

                    return; // Provider acceptance, not confirmed recipient delivery.
                }
                if (! in_array($response->status(), [429, 500, 502, 503, 504], true)) {
                    break;
                }
            } catch (ConnectionException) {
                // Ambiguous outcome: retry exactly the same payload/key within this call.
            } catch (Throwable) {
                break;
            }
            if ($attempt < 2) {
                usleep(250000 * ($attempt + 1));
            }
        }
        // Never include provider response bodies, request payloads or chained exceptions.
        throw new TransportException('Email API acceptance could not be confirmed.');
    }

    public function __toString(): string
    {
        return 'resend_https';
    }
}
