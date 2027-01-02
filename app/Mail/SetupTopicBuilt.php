<?php

namespace App\Mail;

use App\View\Setups\SetupSays;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "You asked for this": the third mail of "Describe it", to those who ticked it (App\Actions\Setups\TellTopicIsBuilt). */
class SetupTopicBuilt extends Mailable
{
    use Queueable;

    /** @param  string  $topic  a key of SetupKeys::TOPICS */
    public function __construct(private string $topic, private string $link, private bool $few) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('messages.describe_mail3_subject', ['topic' => SetupSays::topic($this->topic)['title']]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.setup_topic_built', text: 'emails.setup_topic_built_text', with: [
            'topic' => SetupSays::topic($this->topic)['title'],
            'url' => $this->link,
            'few' => $this->few,
        ]);
    }
}
