<?php

namespace App\Mail;

use App\Support\Mail\EmailTemplates;
use App\Support\Mail\RenderedEmail;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Reminder to administrators that a contact form message arrived. Deliberately carries no
 * part of the message or the sender's address: those are read in the admin panel only.
 */
class SupportNotificationMail extends Mailable
{
    private ?RenderedEmail $tpl = null;

    private function tpl(): RenderedEmail
    {
        return $this->tpl ??= EmailTemplates::render('support_notification');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->tpl()->subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.email-changed', with: ['tpl' => $this->tpl()]);
    }
}
