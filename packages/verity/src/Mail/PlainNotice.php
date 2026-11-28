<?php

namespace RaffleLabs\Verity\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use RaffleLabs\Verity\Tenancy\Tenancy;

/**
 * The engine's only email: plain text, no template, so the host's mail branding never touches it.
 * Used for audit-chain anchors, close and redraw witnesses, and operator alerts. On a multi-operator
 * platform the subject and body name the operator (spec §19), so a recipient who watches several can tell
 * which chain an anchor or alert belongs to.
 */
class PlainNotice extends Mailable
{
    public string $subjectLine;

    public string $body;

    public function __construct(string $subjectLine, string $body)
    {
        $tenant = Tenancy::key();
        $this->subjectLine = $tenant === null ? $subjectLine : "[{$tenant}] {$subjectLine}";
        $this->body = $tenant === null ? $body : "Operator: {$tenant}\n\n{$body}";
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(htmlString: '<pre style="font-family:monospace;white-space:pre-wrap">'.e($this->body).'</pre>');
    }
}
