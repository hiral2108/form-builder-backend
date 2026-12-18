<?php

namespace App\Mail;

use App\Models\ClientMailLog;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LeadMailTemplate extends Mailable
{
    use Queueable, SerializesModels;

    public string $newContent;

    public string $newSubject;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public array $emailSettings,
        public array $emailFields,
        public ?string $pageUrl = null,
        public ?string $storeIdentifier = null,
        public array $allFormFields = []
    ) {
        $rawSubject = $this->emailSettings['subject'] ?: 'New Form Submission';
        $rawBody = $this->emailSettings['emailBody'] ?? '';

        $placeholderSource = ! empty($this->allFormFields) ? $this->allFormFields : $this->emailFields;
        [$plainMap, $htmlMap] = $this->buildPlaceholderMaps($placeholderSource);

        $this->newSubject = $plainMap ? str_ireplace(array_keys($plainMap), array_values($plainMap), $rawSubject) : $rawSubject;

        // Replace {field_key} placeholders with HTML-escaped submitted values
        $body = $htmlMap ? str_ireplace(array_keys($htmlMap), array_values($htmlMap), $rawBody) : $rawBody;

        $this->newContent = $body;

        // Log email
        ClientMailLog::create([
            'to_mail' => $this->emailSettings['sendToEmail'] ?: '',
            'subject' => $this->newSubject,
            'content' => $this->newContent,
            'unique_id' => $this->storeIdentifier,
        ]);
    }

    /**
     * Build case-insensitive {placeholder} => value replacement maps.
     *
     * @param  array<int, mixed>  $fields
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function buildPlaceholderMaps(array $fields): array
    {
        $plainMap = [];
        $htmlMap = [];
        $firstName = null;
        $lastName = null;

        foreach ($fields as $field) {
            if (! is_array($field) || ! is_string($field['field_name'] ?? null)) {
                continue;
            }

            $rawName = trim($field['field_name']);
            if ($rawName === '') {
                continue;
            }

            $val = $field['value'] ?? '';
            if (is_array($val)) {
                $val = implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $val));
            }
            $plainVal = is_scalar($val) ? (string) $val : '';
            $htmlVal = nl2br(htmlspecialchars($plainVal, ENT_QUOTES, 'UTF-8'));

            if (strcasecmp($rawName, 'First Name') === 0) {
                $firstName = $plainVal;
            } elseif (strcasecmp($rawName, 'Last Name') === 0) {
                $lastName = $plainVal;
            }

            $keyRaw = strtolower((string) preg_replace('/\s+/', '_', $rawName));
            $keyClean = strtolower((string) preg_replace('/\s+/', '_', trim((string) preg_replace('/[^a-zA-Z0-9 ]/', '', $rawName))));

            foreach (array_unique(array_filter([$keyRaw, $keyClean])) as $slug) {
                $token = '{'.$slug.'}';
                $plainMap[$token] = $plainVal;
                $htmlMap[$token] = $htmlVal;
            }
        }

        if (($firstName !== null || $lastName !== null) && ! isset($plainMap['{name}'])) {
            $fullName = trim(($firstName ?? '').' '.($lastName ?? ''));
            $plainMap['{name}'] = $fullName;
            $htmlMap['{name}'] = nl2br(htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'));
        }

        return [$plainMap, $htmlMap];
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $fromEmail = config('mail.from.address', 'contact@klaxon.app');
        $fromName = $this->emailSettings['name'] ?: config('mail.from.name', 'Form Builder');

        $envelope = new Envelope(
            from: new Address($fromEmail, $fromName),
            subject: $this->newSubject,
        );

        $replyTo = trim((string) ($this->emailSettings['replyTo'] ?? ''));
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL) !== false) {
            $envelope->replyTo = [new Address($replyTo)];
        }

        if (! empty($this->emailSettings['cc'])) {
            $ccEmails = array_filter(
                array_map('trim', explode(',', (string) $this->emailSettings['cc'])),
                fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            );
            if (! empty($ccEmails)) {
                $envelope->cc = array_map(fn ($email) => new Address($email), $ccEmails);
            }
        }

        if (! empty($this->emailSettings['bcc'])) {
            $bccEmails = array_filter(
                array_map('trim', explode(',', (string) $this->emailSettings['bcc'])),
                fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            );
            if (! empty($bccEmails)) {
                $envelope->bcc = array_map(fn ($email) => new Address($email), $bccEmails);
            }
        }

        return $envelope;
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'user.email-template',
            with: [
                'mailMessage' => $this->newContent,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        return [];
    }
}
