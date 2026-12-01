<?php

namespace App\Mail;

use App\Models\Assessment;
use App\Scoring\ScimDefinition;
use App\Services\Export\AssessmentExporter;
use App\Support\Mail\EmailTemplates;
use App\Support\Mail\RenderedEmail;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AssessmentResultMail extends Mailable
{
    private ?RenderedEmail $tpl = null;

    public function __construct(public readonly Assessment $assessment) {}

    private function tpl(): RenderedEmail
    {
        return $this->tpl ??= EmailTemplates::render('assessment_result');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->tpl()->subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.assessment-result', with: [
            'definition' => ScimDefinition::for($this->assessment->scim_version),
            'tpl' => $this->tpl(),
        ]);
    }

    /**
     * The same PDF as the "Download PDF" button.
     *
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $name = 'scim-'.strtolower($this->assessment->scim_version->value).'-'.$this->assessment->assessed_on->format('Ymd').'.pdf';

        return [
            Attachment::fromData(fn () => app(AssessmentExporter::class)->pdfContent($this->assessment), $name)
                ->withMime('application/pdf'),
        ];
    }
}
