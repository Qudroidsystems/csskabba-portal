<?php

namespace App\Mail;

use App\Models\MessagingSetting;
use App\Services\Website\WebsiteContent;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** E-mail to an applicant (with a button to their application page) or to the admissions office. */
class AdmissionMail extends Mailable
{
    public function __construct(public string $subjectLine, public string $text, public ?string $trackUrl = null, public ?string $number = null) {}

    public function envelope(): Envelope
    {
        $s = MessagingSetting::for('email');
        $reply = $s->value('reply_to') ?: WebsiteContent::school()->email;
        $from = config('mail.from.address');
        return new Envelope(
            from: $from ? new Address($from, $s->value('from_name') ?: WebsiteContent::school()->name) : null,
            replyTo: $reply && filter_var($reply, FILTER_VALIDATE_EMAIL) ? [new Address($reply)] : [],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.admission', text: 'emails.admission-text', with: [
            'school' => WebsiteContent::school(), 'text' => $this->text, 'colour' => WebsiteContent::get('primary_color', '#AE152D'),
        ]);
    }
}
