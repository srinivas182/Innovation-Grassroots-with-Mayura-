<?php

namespace App\Modules\Platform\Launch\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** S18.3 The daily hypercare report, emailed to the client and staff listed in Admin → Launch. */
class LaunchReportMail extends Mailable
{
    use Queueable;

    /** @param  list<array{title: string, attention: bool, lines: list<string>}>  $sections */
    public function __construct(public array $sections, public int $day, public int $attention) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Launch day '.$this->day.' of 14: '.($this->attention === 0 ? 'all clear' : $this->attention.' to look at'));
    }

    public function content(): Content
    {
        $html = '<div style="font-family:sans-serif;max-width:640px">';
        foreach ($this->sections as $section) {
            $html .= '<h3 style="margin:16px 0 4px">'.($section['attention'] ? '⚠ ' : '✓ ').e($section['title']).'</h3><ul style="margin:0">';
            foreach ($section['lines'] as $line) {
                $html .= '<li>'.e($line).'</li>';
            }
            $html .= '</ul>';
        }

        return new Content(htmlString: $html.'<p><a href="'.e(url('/admin/launch')).'">Open Admin → Launch</a></p></div>');
    }
}
