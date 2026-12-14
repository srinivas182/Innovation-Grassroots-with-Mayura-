<?php

namespace App\Modules\Platform\Integrations\Admin;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/** S21.4 Sends platform email through the Brevo transactional API (no SMTP port needed on the server). */
class BrevoTransport extends AbstractTransport
{
    public const URL = 'https://api.brevo.com/v3/smtp/email';

    public function __construct(private readonly string $key)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        if (! $original instanceof Message) {
            throw new TransportException('Brevo can only send complete email messages.');
        }
        $email = MessageConverter::toEmail($original);
        $from = $email->getFrom()[0] ?? null;
        $addresses = fn (array $list): array => array_map(fn (Address $a): array => array_filter(['email' => $a->getAddress(), 'name' => $a->getName() ?: null]), $list);

        $payload = array_filter([
            'sender' => $from ? array_filter(['email' => $from->getAddress(), 'name' => $from->getName() ?: null]) : null,
            'to' => $addresses($email->getTo()),
            'cc' => $email->getCc() ? $addresses($email->getCc()) : null,
            'bcc' => $email->getBcc() ? $addresses($email->getBcc()) : null,
            'replyTo' => ($reply = $email->getReplyTo()[0] ?? null) ? ['email' => $reply->getAddress()] : null,
            'subject' => (string) $email->getSubject(),
            'htmlContent' => $email->getHtmlBody() !== null ? (string) $email->getHtmlBody() : null,
            'textContent' => $email->getTextBody() !== null ? (string) $email->getTextBody() : null,
            'attachment' => array_values(array_map(fn ($p): array => ['name' => $p->getFilename() ?? 'attachment', 'content' => base64_encode($p->getBody())], $email->getAttachments())) ?: null,
        ], fn ($v): bool => $v !== null && $v !== []);

        $response = Http::withHeaders(['api-key' => $this->key])->acceptJson()->timeout(20)->post(self::URL, $payload);
        if ($response->failed()) {
            throw new RuntimeException('Brevo refused the email ('.$response->status().'): '.mb_strimwidth((string) $response->json('message', $response->body()), 0, 200));
        }
        $message->setMessageId((string) $response->json('messageId', $message->getMessageId()));
    }

    public function __toString(): string
    {
        return 'brevo';
    }
}
