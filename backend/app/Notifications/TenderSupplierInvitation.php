<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TenderSupplierInvitation extends Notification
{
    public function __construct(public string $invitationUrl, public string $deadline, public string $number, public bool $reminder, public string $language) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $ar = $this->language === 'ar';

        return (new MailMessage)
            ->subject($this->reminder ? ($ar ? 'تذكير بطلب عرض' : 'Tender response reminder') : ($ar ? 'دعوة لتقديم عرض' : 'Invitation to submit a tender response'))
            ->line(($ar ? 'رقم الطلب: ' : 'Request number: ').$this->number)
            ->line(($ar ? 'آخر موعد: ' : 'Response deadline: ').$this->deadline)
            ->action($ar ? 'فتح الطلب الخاص' : 'Open private request', $this->invitationUrl)
            ->line($ar ? 'هذا الرابط خاص؛ لا تشاركه. يلغي أي رابط سابق لهذا الطلب.' : 'This link is private; do not share it. It supersedes previous links for this request.');
    }
}
