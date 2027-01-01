<?php

namespace Paymenter\Extensions\Others\BloxentCredit;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Paymenter\Extensions\Others\BloxentCredit\Models\Present;

/** Leads to the page of the present. The code itself never lies in a mailbox. */
class PresentMail extends Mailable
{
    public function __construct(public Present $present) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('bxcredit::w.mail_subject', ['from' => $this->present->from]));
    }

    public function content(): Content
    {
        return new Content(html: 'bxcredit::mail', with: ['one' => $this->present]);
    }
}
