<?php

namespace App\Console\Commands;

use App\Actions\Ticketing\SendFeedbackRequests as AskForFeedback;
use Illuminate\Console\Command;

class SendFeedbackRequests extends Command
{
    protected $signature = 'app:send-feedback-requests';

    protected $description = 'Send post-event feedback request emails to attendees';

    public function handle(AskForFeedback $askForFeedback): void
    {
        $askForFeedback->handle();
    }
}
