<?php

namespace App\Actions\Marketing;

use App\Models\MarketingContactMessage;
use Illuminate\Support\Facades\Mail;
use Throwable;

class StoreContactMessage
{
    /**
     * Save a website enquiry, then email it to the configured address. A mail failure is reported but never loses the message.
     *
     * @param  array<string, mixed>  $data  validated name, email, company, subject and message
     */
    public function execute(array $data): MarketingContactMessage
    {
        $entry = MarketingContactMessage::query()->create([
            'name' => (string) $data['name'],
            'email' => (string) $data['email'],
            'company' => isset($data['company']) ? (string) $data['company'] : null,
            'subject' => trim(str_replace(["\r", "\n"], ' ', (string) $data['subject'])),
            'message' => (string) $data['message'],
            'locale' => app()->getLocale(),
            'status' => 'new',
        ]);

        $this->notify($entry);

        return $entry;
    }

    private function notify(MarketingContactMessage $entry): void
    {
        $recipient = config('marketing.contact_email');

        if (! is_string($recipient) || trim($recipient) === '') {
            return;
        }

        try {
            $body = implode("\n", [
                'New AccoNova website enquiry',
                '',
                'Message ID: '.$entry->id,
                'Name: '.$entry->name,
                'Email: '.$entry->email,
                'Company: '.($entry->company ?: 'Not provided'),
                'Subject: '.$entry->subject,
                '',
                $entry->message,
            ]);

            Mail::raw($body, function ($mail) use ($recipient, $entry): void {
                $mail->to($recipient)->replyTo($entry->email, $entry->name)->subject('[AccoNova] '.$entry->subject);
            });
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
