<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Src\Notifications\CustomerNotices\Infrastructure\NoticeText;

final class CustomerNoticeMessage extends Mailable
{
    /** Carry the text of the notice. */
    public function __construct(public readonly NoticeText $text) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->text->title);
    }

    /** The body of the notice with a link to archivum-web, whose address comes from config/archivum.php. */
    public function content(): Content
    {
        $body = e($this->text->body);
        $action = e((string) __($this->text->url === null ? 'notices.open_app' : 'notices.open_waitlist', [], 'es'));
        $link = e($this->text->url ?? rtrim(config()->string('archivum.web_origin'), '/').'/');

        return new Content(htmlString: "<p>{$body}</p><p><a href=\"{$link}\">{$action}</a></p>");
    }
}
