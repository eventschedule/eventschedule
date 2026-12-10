<?php

namespace App\Services\Marketing;

/**
 * The data behind each replacement page (/replace/google-forms and its siblings), keyed by tool.
 * tests/fixtures/replacement_data.json pins the result byte for byte
 * (MarketingDataCharacterizationTest).
 *
 * GenerateSitemapLastmod dates each replacement page from its own `'<key>' => [` block, in the
 * method for() names for that key, so a tool's method returns it keyed by its name and the block
 * stays one literal entry there.
 */
class ReplacementData
{
    use PlanFigures;

    public static function for(string $tool): array
    {
        // Each tool is a method of its own, which returns it keyed by its name: the block keeps
        // the lines it has always had, so GenerateSitemapLastmod still dates the page from them.
        $tools = match ($tool) {
            'google-forms' => self::googleForms(),
            'mailchimp' => self::mailchimp(),
            'canva' => self::canva(),
            'linktree' => self::linktree(),
            'google-sheets' => self::googleSheets(),
            'calendly' => self::calendly(),
            'surveymonkey' => self::surveymonkey(),
            'doodle' => self::doodle(),
            'qr-code-generators' => self::qrCodeGenerators(),
            'squarespace' => self::squarespace(),
            'notion' => self::notion(),
            'trello' => self::trello(),
            default => [],
        };

        return array_merge($tools[$tool], [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    private static function googleForms(): array
    {
        return [
            'google-forms' => [
                'name' => 'Google Forms',
                'tagline' => 'A form collects answers. An event needs places counted, a ticket sent and a list that works at the door.',
                'meta_title' => 'Replace Google Forms for Event Registration | Event Schedule',
                'description' => 'How events really run on Google Forms, where the form stops, and what changes when a sign-up counts places, sends a QR ticket and scans at the door.',
                'keywords' => 'Google Forms alternative for events, Google Forms replacement, event registration form, event signup form',
                'audience_hint' => 'For organizers whose sign-up is a Google Form, a linked Sheet and a mail merge the night before.',
                'about' => 'Google Forms is the form builder in Google Workspace: questions on a page, answers in a Responses tab and, if you link one, a Google Sheet. For events it is the default sign-up tool because everyone has filled one in and a form for a workshop or a potluck is ready in ten minutes. It collects answers. What happens to a place, a payment or a door list after Submit is yours to arrange.',
                'pricing_note' => 'Google Forms is free, but payments and tickets have to come from other tools. Event Schedule does free registration, confirmation emails and door check-in on its free plan; paid tickets, at zero platform fees, are on Pro at '.plan_price(self::planPrice()).'/month.',
                'competitor_price' => 'Free (but $50+/mo with add-ons)',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'Sign-up form', 'competitor' => true, 'es' => 'Register button on the event page'],
                    ['feature' => 'Stops at capacity', 'competitor' => 'Response limit, counts submissions', 'es' => 'Limit per date, counts places'],
                    ['feature' => 'Waitlist when full', 'competitor' => false, 'es' => 'Free on registration, Pro on tickets'],
                    ['feature' => 'Confirmation to the guest', 'competitor' => 'Copy of their answers', 'es' => 'Email with a QR code'],
                    ['feature' => 'Reminder before the event', 'competitor' => false, 'es' => 'On every plan; on by default on paid plans'],
                    ['feature' => 'Guest cancels and frees the place', 'competitor' => false, 'es' => true],
                    ['feature' => 'Taking payment', 'competitor' => 'A link pasted into the form', 'es' => 'On Pro, no platform fee'],
                    ['feature' => 'Check-in at the door', 'competitor' => false, 'es' => 'QR scan from a phone browser'],
                    ['feature' => 'Your own questions', 'competitor' => true, 'es' => 'On Pro'],
                    ['feature' => 'Answers in a spreadsheet', 'competitor' => 'Live linked Sheet', 'es' => 'CSV export on Pro'],
                ],
                'tool_strengths' => [
                    'Many question types, from short answer to file upload, and sections that show or hide depending on an answer',
                    'Responses land in a linked Google Sheet as they arrive, ready to sort, filter and share with a co-organizer',
                    'Guests have filled one in before, and need no Google account unless you limit the form to one response or ask for a file',
                    'A form can close itself on a date or after a set number of responses',
                ],
                'keep_when' => [
                    'what you are collecting is answers, not places: a volunteer skills survey, a menu vote, a call for speakers',
                    'the form needs many questions that branch, a file upload or a quiz score',
                    'the event is inside a school or company on Google Workspace, the form is limited to your own domain, and nobody needs a ticket',
                ],
                'pain_points' => [
                    'The response limit counts submissions. One answer that says "me plus three" uses one of your 40 responses and four of your 40 chairs.',
                    'Someone emails on Thursday to say they cannot come. The form stays closed at its limit, and the person who found it full on Tuesday never hears that a place opened.',
                    'The receipt Google sends is a copy of the answers, and Google warns that it may not arrive. Guests write to ask whether they are in.',
                    'Payment lives in another tab. You paste a payment link into the description, then match names in the payment app against rows in the Sheet.',
                    'At the door the list is a printed Sheet. Finding Katherine, who registered as Kate, holds up the line, and nothing stops the same row being ticked twice.',
                    'The form link is not the event. The date, the address, parking and the poster live in a message somewhere else, and the form looks the same with five places left as with fifty.',
                ],
                'gaps_lead' => 'Forms does what it says: it asks and it stores. These are the moments in an event\'s life when asking and storing is not enough.',
                'gaps_close' => 'For a sign-up where being a row in a Sheet is the whole point, none of this matters, and Forms is the right amount of tool.',
                'today' => [
                    'title' => 'An event on Google Forms, start to finish',
                    'intro' => 'This is the usual routine for a free workshop with 40 places and an optional paid lunch. Each step works. The effort is in the joins between them.',
                    'steps' => [
                        ['title' => 'Build the form', 'description' => 'Name, email, number of guests, dietary needs. You turn on Collect email addresses and choose Responder input so people without a Google account can sign up, then write a confirmation message that says "You are registered" before you know whether there will be room.'],
                        ['title' => 'Link the Sheet', 'description' => 'On the Responses tab you press Link to Sheets. Every submission becomes a row, and that Sheet is now your attendee list, your waitlist and your door list at once.'],
                        ['title' => 'Cap the places', 'description' => 'You set a response limit of 40 so the form closes itself. It counts submissions, not people, so you either drop the guests question or add up the column yourself and close the form early.'],
                        ['title' => 'Confirm and remind', 'description' => 'Send responders a copy of their response gives each person their answers back, if it clears their spam filter. The real confirmation, with the address and the time, is a mail merge from the Sheet. So is the reminder two days before.'],
                        ['title' => 'Take the money', 'description' => 'Forms has no payment question. The lunch fee is a payment link in the form description, and afterwards you compare the payment app\'s list with the Sheet and fill in a Paid column.'],
                        ['title' => 'Run the door', 'description' => 'You sort the Sheet by name, print it and tick people off. Cancellations that came by email are crossed out by hand, and you decide on the spot whether a walk-in can have the place.'],
                    ],
                    'outro' => 'That is four tools and three manual joins: form to Sheet, Sheet to mail merge, Sheet to payment list. It holds for one event of 40. It gets heavy at the second date, the second ticket price or the first full house.',
                ],
                'native_lead' => 'The same sign-up, where the form, the count, the confirmation and the door list are one record instead of four.',
                'es_solutions' => [
                    ['title' => 'A Register button that counts places', 'description' => 'Switch an event to Free registration and its page gets a Register button that asks for a name and an email, and a phone number if you want one. Set a Registration Limit and the page shows how many places are left. On a repeating event the limit applies to each date on its own. Free on every plan, with no ceiling on sign-ups.', 'icon' => 'clipboard', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'A waitlist and a way to back out', 'description' => 'A full date shows Join Waitlist. When a guest cancels from the link in their confirmation, the place returns to the count and the next person in line is emailed, with 24 hours to take it. Free on registration events; on priced tickets the waitlist is on Pro.', 'icon' => 'ticket', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'A confirmation that is a ticket', 'description' => 'Each sign-up gets an email with a QR code and a ticket page of their own, carrying any notes you wrote: directions, parking, what to bring. A reminder follows before the event once reminders are on (the default on paid plans, one switch on Free), a day ahead unless you pick another time. There is no mail merge to run.', 'icon' => 'mail', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'Payment in the same step', 'description' => 'On Pro, put a price on a ticket type and guests pay as they book, through your own Stripe or PayPal account, a payment link or cash at the door, among others. Event Schedule adds no platform fee; the processor still charges its own. An order paid online through Stripe or PayPal is marked paid by the payment itself, so there are no two lists to match.', 'icon' => 'dollar', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'A door list that scans', 'description' => 'Open the Sales page on a phone, press Scan Ticket and point the camera at the code. Each registration admits once and a second scan warns you. Scanning is free and runs in the phone\'s browser, so it needs a connection. The live check-in dashboard with running counts is on Pro.', 'icon' => 'qr', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'One link that is the whole event', 'description' => 'The event page carries the date, the map, the description, the image and the Register button together, with an Add to Calendar menu. It sits on your schedule at your own address beside your other events, so the next sign-up does not start from a blank form.', 'icon' => 'globe', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'You keep the ten-minute setup. What changes is that a sign-up becomes a place with a holder, a date and a QR code, so the count, the emails and the door all work from the same record.',
                    'points' => [
                        'The sign-up itself: name, email and an optional phone number on every plan, your own questions on Pro',
                        'The cap, counted in places per date and reopened when someone cancels',
                        'The confirmation and the reminder, sent without a mail merge',
                        'The payment step, on Pro, paid into your own account',
                        'The door list, as a scan on a phone instead of a printout',
                    ],
                ],
                'switch_lead' => 'Leave past forms where they are. Move the next event, and point the old link at it.',
                'switch_steps' => [
                    ['title' => 'Rebuild the next event, not the archive', 'description' => 'Create a schedule, add the event and choose Free registration on its Tickets tab. Set the Registration Limit to the number your form\'s response limit stood at. If the form asked extra questions, add them as custom fields on Pro, or keep to name, email and phone on the free plan.'],
                    ['title' => 'Bring across anyone already signed up', 'description' => 'If the form already has responses, the simplest route is to ask those people to register again from the new link. The attendee import, on Pro, takes a CSV of up to 5,000 rows and can email each person a confirmation, but it files people under a ticket type, so it needs the event set to Sell tickets with a free ticket type, not Free registration.'],
                    ['title' => 'Close the form with a forwarding note', 'description' => 'Turn off Accepting responses and put the event page address in the message people see on a closed form, so an old link in a chat still leads somewhere. Then share the event link wherever the form link used to go.'],
                ],
                'faq' => [
                    ['question' => 'Can Google Forms limit the number of registrations?', 'answer' => 'It can limit the number of responses: a form can close itself on a date or after a set number of submissions. What it cannot do is count places: a response for a party of four is one response, a cancellation does not reopen the form, and there is no waitlist. Event Schedule counts one place per registration and per date (with Individual tickets on, each named guest in a party counts), gives a cancelled place back and offers it to the next person waiting.'],
                    ['question' => 'Can I take payment through a Google Form?', 'answer' => 'Not inside the form: Forms has no payment question. Organizers paste a payment link into the form or its confirmation message and reconcile the two lists afterwards. In Event Schedule a priced ticket is paid during booking through your own Stripe, PayPal or other connected account, which needs Pro at '.plan_price(self::planPrice()).' a month. Event Schedule charges no platform fee, and the processor\'s own fee still applies.'],
                    ['question' => 'What does it cost to move event sign-ups off Google Forms?', 'answer' => 'Nothing, if the event is free to attend. Registration, the capacity limit, the waitlist on a full registration date, confirmation and reminder emails and door scanning are all on the free plan at '.plan_price(0).', with no limit on sign-ups. Pro at '.plan_price(self::planPrice()).' a month is for priced tickets, your own questions on the form, the sales export and the live check-in dashboard.'],
                    ['question' => 'Can I ask the same questions I ask in my form?', 'answer' => 'Name, email and an optional or required phone number are built in on every plan. Your own questions, as text, a dropdown or a yes-or-no, are custom fields and need Pro. There is no file upload question and no branching between sections, so a long application form is still better as a Google Form.'],
                    ['question' => 'Can I keep using Google Forms alongside Event Schedule?', 'answer' => 'The two sit together well. You can take the sign-up on the event page and still send a Google Form for the things that are not a booking: a volunteer rota, a speaker questionnaire, a catering order. Put the form link in the event description or the registration notes and it reaches everyone who signs up.'],
                    ['question' => 'What does Google Forms still do better?', 'answer' => 'Long and conditional forms. It has more question types, sections that depend on an answer, file uploads, quizzes, and a linked Sheet that updates live and can be shared with anyone. Event Schedule is not a form builder or a survey tool: it asks a few questions at sign-up and puts its effort into the count, the ticket and the door.'],
                    ['question' => 'How do I move people who already filled in my form?', 'answer' => 'Download the responses as a CSV from the Responses tab. On Pro you can import that list as attendees of an event that uses ticket types (a free ticket type is enough), up to 5,000 rows at a time. An event on Free registration has no ticket type to import into, so there people register again from the new link. Past events do not need moving: their Sheets stay in your Drive, and you start with the next date.'],
                ],
                'cross_links' => [
                    ['name' => 'SurveyMonkey', 'route' => 'marketing.replace_surveymonkey', 'description' => 'For the survey after the event, and sign-ups built as surveys.'],
                    ['name' => 'Google Sheets', 'route' => 'marketing.replace_google_sheets', 'description' => 'The Sheet your form feeds is doing an attendee list\'s job.'],
                    ['name' => 'Mailchimp', 'route' => 'marketing.replace_mailchimp', 'description' => 'Confirmations and reminders without a second contact list.'],
                ],
                'related_features' => [
                    ['name' => 'Ticketing', 'route' => 'marketing.ticketing', 'description' => 'Priced ticket types paid into your own account, on Pro.'],
                    ['name' => 'Custom Fields', 'route' => 'marketing.custom_fields', 'description' => 'Your own questions on the sign-up form, on Pro.'],
                    ['name' => 'Check-in', 'route' => 'marketing.check_in', 'description' => 'Scan each QR code at the door from a phone browser, on every plan.'],
                ],
            ],
        ];
    }

    private static function mailchimp(): array
    {
        return [
            'mailchimp' => [
                'name' => 'Mailchimp',
                'tagline' => 'New events email your subscribers by themselves and ticket buyers are already a list, within a monthly allowance worth reading before you move.',
                'meta_title' => 'Replace Mailchimp for Event Newsletters | Event Schedule',
                'description' => 'Where Mailchimp stops for event email, what moves to Event Schedule, and the monthly allowance that decides whether your list should stay.',
                'keywords' => 'Mailchimp alternative for events, Mailchimp replacement, event email marketing, event newsletter',
                'audience_hint' => 'For venues, promoters and performers who keep a Mailchimp audience mainly to tell people what is on.',
                'about' => 'Mailchimp is an email marketing service built around an audience of contacts, with tags, segments, signup forms, a campaign builder and automation flows. Event people use it for the monthly what\'s-on email, the on-sale announcement and the last-tickets push, while the events themselves live somewhere else: a ticketing site, a website calendar or a spreadsheet. It reaches ticketing tools through integrations, such as the one Eventbrite offers.',
                'pricing_note' => 'Mailchimp starts at $13/month for 500 contacts and goes up from there. Event Schedule does not cap subscribers on any plan; what the plan sets is the newsletter allowance, counted in recipients: 10 a month free, 100 on Pro at '.plan_price(self::planPrice()).'/month, 1,000 on Enterprise. The automatic digest of new events is outside it. Free registration is unlimited, and selling paid tickets is on Pro.',
                'competitor_price' => 'From $13/mo',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'Newsletter builder with templates', 'competitor' => true, 'es' => 'Free, five designs'],
                    ['feature' => 'What the plan measures', 'competitor' => 'Contacts in the audience', 'es' => 'Recipients emailed per month'],
                    ['feature' => 'Events listed in an email', 'competitor' => 'Copied into each campaign', 'es' => 'Read from the schedule at send time'],
                    ['feature' => 'Email when new events are published', 'competitor' => 'With an RSS automation', 'es' => 'Automatic digest, free'],
                    ['feature' => 'Ticket buyers as a list', 'competitor' => 'Through an integration or import', 'es' => 'Built-in segment'],
                    ['feature' => 'Sign-up form with double opt-in', 'competitor' => true, 'es' => true],
                    ['feature' => 'A/B testing', 'competitor' => true, 'es' => 'Subject or opening content'],
                    ['feature' => 'Automation flows and drip series', 'competitor' => true, 'es' => 'Not available'],
                    ['feature' => 'SMS marketing', 'competitor' => true, 'es' => 'Not available'],
                    ['feature' => 'Event pages, registration and tickets', 'competitor' => false, 'es' => 'Free RSVP, priced tickets on Pro'],
                ],
                'tool_strengths' => [
                    'Automation flows that send a series of emails after a signup, a tag or a date',
                    'Tags and segments over one audience, with whatever fields you add to it',
                    'A drag-and-drop builder and template library for mail that has nothing to do with events',
                    'Lists in the thousands, written to several times a month, on its own sending infrastructure',
                ],
                'keep_when' => [
                    'your list is over a thousand people, you write to all of them more than once a month, and you do not want to run your own mail server',
                    'you depend on automation flows: a welcome series, a win-back sequence, anything started by a tag or a date',
                    'most of what you send is not about events: a shop, a blog, a fundraising appeal, a membership',
                ],
                'pain_points' => [
                    'The date moves on the ticketing page on Tuesday. The campaign scheduled for Thursday still says Friday, because the email holds a copy of the event and not the event.',
                    'Every what\'s-on email opens with the same half hour: each event\'s title, date, price, image and ticket link copied into a content block from wherever it is really kept.',
                    'To write only to the people coming on Saturday, you export the order list, import it, tag it and build a segment, on the day you have the least time.',
                    'A buyer who never joined the list and a subscriber who never bought sit in two systems, and unless an integration carries them across you cannot tell which is which.',
                    'People who unsubscribed keep counting toward the contact limit until you archive them, so the audience on the bill is larger than the one you can write to.',
                    'The email can link to an RSVP page but cannot be one: the capacity, the guest list and the door are another tool again.',
                ],
                'gaps_lead' => 'Mailchimp sends mail about anything, so it knows nothing about your events in particular. These are the moments where that shows.',
                'gaps_close' => 'None of this is a defect in Mailchimp: it is an email service, and to it an event is text in a campaign like any other text.',
                'today' => [
                    'title' => 'A what\'s-on email in Mailchimp, start to finish',
                    'intro' => 'The monthly routine of a venue or promoter whose audience is in Mailchimp and whose events are somewhere else.',
                    'steps' => [
                        ['title' => 'Collect the addresses', 'description' => 'A Mailchimp signup form, embedded, hosted or as a pop-up, sits on your website and feeds one audience. Double opt-in is a setting you switch on for that audience. The names from the clipboard at the door are typed in or imported afterwards.'],
                        ['title' => 'Bring the buyers across', 'description' => 'Ticket buyers are in the ticketing tool. Either its integration copies over the ones who agreed to marketing at checkout, or you export the orders and use Import contacts: upload the file, match the columns, add a tag for the event.'],
                        ['title' => 'Build the campaign', 'description' => 'Create an email, pick the template, then add a block per event: image, title, date, a button to the ticket page. Each one is copied by hand from the ticketing site or the website calendar.'],
                        ['title' => 'Choose who gets it', 'description' => 'Send to the whole audience, or build a segment from tags: last season\'s buyers, the jazz crowd, the people who came to the festival.'],
                        ['title' => 'Test, schedule, send', 'description' => 'Send yourself a test, fix the button that still points at last month\'s show, then schedule it. Where your plan has A/B testing, two subject lines go to part of the audience first.'],
                        ['title' => 'After it goes', 'description' => 'Opens and clicks arrive in the report. If an event then moves or sells out, the sent email stays as it was, and the correction is another campaign.'],
                    ],
                    'outro' => 'It works, and a great many rooms have been filled this way. The cost is that every event exists twice, once where it is sold and once as text in an email, and you are what keeps the two in step.',
                ],
                'native_lead' => 'The same email, written in the place where the events, the buyers and the sign-up form already are.',
                'es_solutions' => [
                    ['title' => 'New events announce themselves', 'description' => 'Publish public events and your confirmed subscribers get one digest listing them, at most one every 72 hours. It is free on every plan and does not come out of the newsletter allowance. You can turn it off per schedule.', 'icon' => 'mail', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'An Events block that fills itself', 'description' => 'The Events block lists your events with day, time, price and link, worked out when the newsletter is sent and not when you wrote it. Set a newsletter to repeat on the first of each month, with the Events block set to the rest of that month, and it carries the month\'s programme without being rebuilt.', 'icon' => 'calendar', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'Buyers are already a segment', 'description' => 'Ticket buyers is a built-in segment, for every event or for one. Waitlist, sub-schedule, followers and email subscribers are segments too, so writing to Saturday\'s crowd involves no export.', 'icon' => 'ticket', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'The allowance, stated plainly', 'description' => 'A newsletter counts every recipient: 10 a month on Free, 100 on Pro, 1,000 on Enterprise, and a send that would go over is refused whole. Connect your own mail server on any plan and the cap comes off, because the mail then leaves through your provider.', 'icon' => 'dollar', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'Sign-up where the events are', 'description' => 'A sign-up panel on your schedule and event pages, the same form embedded on your own website, a tick box at checkout and a QR code for the door. The panel and the embedded form confirm by email before anyone is added.', 'icon' => 'globe', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'A/B tests and who opened', 'description' => 'Try two subject lines, or two openings, on 5 to 50 percent of the list; after the wait you set, the better one goes to everyone else. Each newsletter then shows opens, clicks, failures and unsubscribes. All of it is on the free plan.', 'icon' => 'chart', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'Move the event mail if your list fits the allowance, or if you will send through your own mail server. If neither is true, keep Mailchimp for the campaigns and let the schedule do the listing, the sign-ups and the tickets.',
                    'points' => [
                        'Your subscribed contacts, imported up to 10,000 addresses at a time into a segment',
                        'The monthly what\'s-on email, as a repeating newsletter with an Events block',
                        'The "new dates announced" campaign, as the automatic digest',
                        'Buyer follow-ups, through the Ticket buyers segment',
                        'The signup form on your website, as the embedded sign-up form',
                    ],
                ],
                'switch_lead' => 'Count your list against the allowance first, then move the audience, then the form.',
                'switch_steps' => [
                    ['title' => 'Export the audience from Mailchimp', 'description' => 'In Audience, choose Export audience, then Export CSV. The download holds separate files for subscribed, unsubscribed and cleaned contacts. Bring across the subscribed file only, so nobody who opted out hears from you again.'],
                    ['title' => 'Import it and swap the form', 'description' => 'On the Import Emails tab of Newsletters, upload the CSV, map the email and name columns and save it as a segment. Then take the Mailchimp form off your website and paste in the code from Embed Signup Form on your Followers tab.'],
                    ['title' => 'Send the next what\'s-on email from here', 'description' => 'Build it with an Events block and send yourself a test. Review and send shows how many people it reaches and what is left of the month\'s allowance before anything goes. Say in that email that event news now comes from this address.'],
                ],
                'faq' => [
                    ['question' => 'Is Event Schedule a Mailchimp alternative for event emails?', 'answer' => 'For telling a small or mid-sized list what is on, it does the job with less copying: events are pulled into the email, buyers are a ready segment, and new events reach subscribers as an automatic digest. It is not a general email marketing tool. There are no drip sequences, no tags and no SMS, and the monthly allowance is small unless you connect your own mail server.'],
                    ['question' => 'How many emails can I send a month, and what does it cost?', 'answer' => 'The allowance counts recipients, not newsletters: 10 a month on the free plan at '.plan_price(0).', 100 on Pro at '.plan_price(self::planPrice()).' a month and 1,000 on Enterprise at '.plan_price(self::planPrice(true)).' a month. One newsletter to 300 people uses 300, and a send that would pass the limit is refused whole, never delivered in part. The automatic digest of new events is outside the count. A schedule that sends through its own mail server has no cap on any plan, and neither does a selfhosted install.'],
                    ['question' => 'My list has 5,000 people. Should I switch?', 'answer' => 'Not for the newsletters, unless you connect your own mail server. The largest hosted allowance is 1,000 newsletter emails a month, each recipient counting as one, so one newsletter to 5,000 people cannot go out on it. With your own SMTP provider entered in the schedule\'s Email Settings the cap is lifted, and deliverability becomes yours to look after. If that does not appeal, keep Mailchimp for campaigns and use the schedule for event pages, sign-ups and tickets.'],
                    ['question' => 'Can I keep using Mailchimp alongside Event Schedule?', 'answer' => 'You can, and for a large list it is the sensible arrangement. There is no built-in Mailchimp sync. Every schedule publishes an RSS feed of its upcoming events, and Mailchimp\'s RSS automation sends from a feed on the schedule you set. On Pro, the Sales page exports orders as a CSV that you can import into your Mailchimp audience.'],
                    ['question' => 'What does Mailchimp still do better?', 'answer' => 'Automation, list structure and design freedom. Mailchimp has automation flows, tags and custom fields, SMS, and a far larger template library. The newsletter builder here has five designs, a short list of email-safe fonts and no free-form HTML, and a newsletter goes out when you send or schedule it, weekly or monthly repeats included.'],
                    ['question' => 'How do I move my Mailchimp subscribers across?', 'answer' => 'Export the audience from Mailchimp as a CSV and upload the subscribed file on the Import Emails tab, up to 10,000 addresses at a time on any plan. They land in a segment you can send newsletters to; no account is created for anyone and nobody is added to your followers. Imported addresses do not receive the automatic digest, which goes only to people who signed up on your pages or ticked the box at checkout.'],
                    ['question' => 'Is signing up double opt-in, as it can be in Mailchimp?', 'answer' => 'On the sign-up panel and the embedded form it always is: a visitor gives a name and an email address and joins only after opening the confirmation link. The tick box at checkout is single opt-in, because the ticket is already being sent to that address. Someone still awaiting confirmation is never emailed.'],
                ],
                'cross_links' => [
                    ['name' => 'Google Forms', 'route' => 'marketing.replace_google_forms', 'description' => 'Registration with a capacity limit, without a form and a response sheet.'],
                    ['name' => 'Canva', 'route' => 'marketing.replace_canva', 'description' => 'The weekly line-up image, made from the flyers you already have.'],
                    ['name' => 'Linktree', 'route' => 'marketing.replace_linktree', 'description' => 'A link in bio that lists your dates by itself.'],
                ],
                'related_features' => [
                    ['name' => 'Newsletters', 'route' => 'marketing.newsletters', 'description' => 'The builder, the allowance and the automatic digest in detail.'],
                    ['name' => 'Ticketing', 'route' => 'marketing.ticketing', 'description' => 'Free registration, and priced tickets on Pro with no platform fee.'],
                    ['name' => 'Event Graphics', 'route' => 'marketing.event_graphics', 'description' => 'One image and caption of your upcoming events, for the social post.'],
                ],
            ],
        ];
    }

    private static function canva(): array
    {
        return [
            'canva' => [
                'name' => 'Canva',
                'tagline' => 'Design the poster once in Canva, then let the line-up image, the sizes and the caption be generated from your events.',
                'meta_title' => 'Replace Canva for Event Flyers and Graphics | Event Schedule',
                'description' => 'How event graphics get made in Canva, which of them Event Schedule generates from your flyers for free, and why the poster itself stays in Canva.',
                'keywords' => 'Canva alternative for events, Canva replacement, event flyer maker, event graphic generator',
                'audience_hint' => 'For venues, promoters and bands who rebuild the same what\'s-on graphic in Canva every week.',
                'about' => 'Canva is a browser-based design tool with templates for posters, flyers and social posts. Event people use it to make a poster for each show, resize it for the feed and the story, and build a weekly or monthly line-up image by typing the dates into a saved design. It also exports print-ready files, holds brand assets and can schedule posts to social accounts.',
                'pricing_note' => 'Canva Pro costs $15/month for premium design features. Event Schedule generates event graphics automatically on every plan, the free one included; Pro at '.plan_price(self::planPrice()).'/month adds paid ticket sales and raises the newsletter allowance, and AI flyers are on Enterprise.',
                'competitor_price' => 'From $15/mo (Pro)',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'Design a poster from a template or a blank page', 'competitor' => true, 'es' => 'Not a design tool'],
                    ['feature' => 'A flyer drawn by AI from the event details', 'competitor' => 'AI design tools', 'es' => 'On Enterprise'],
                    ['feature' => 'One image of all upcoming events', 'competitor' => 'Built by hand', 'es' => 'Free, from your flyers'],
                    ['feature' => 'Date on the image follows the event', 'competitor' => false, 'es' => 'Optional date strip'],
                    ['feature' => 'Caption text for the post', 'competitor' => 'Written per post', 'es' => 'Filled from the events'],
                    ['feature' => 'Feed, story and link-preview sizes', 'competitor' => 'Resize tool', 'es' => 'Four fixed shapes'],
                    ['feature' => 'QR code to the event page', 'competitor' => 'QR code app', 'es' => 'On each flyer in the image'],
                    ['feature' => 'Print-ready PDF with bleed and crop marks', 'competitor' => true, 'es' => 'PNG only'],
                    ['feature' => 'Schedule posts to social accounts', 'competitor' => 'Content Planner', 'es' => 'Not available'],
                    ['feature' => 'Ticket sales and check-in', 'competitor' => false, 'es' => 'Free RSVP, priced tickets on Pro'],
                ],
                'tool_strengths' => [
                    'A template for nearly every format, from a gig poster to a story, that someone who is not a designer can finish',
                    'Full control of the layout: the type, the photo, the colour and where each thing sits',
                    'Print output, including PDF Print with crop marks and bleed',
                    'Brand Kits that keep your logos, colours and fonts in one place',
                ],
                'keep_when' => [
                    'each show needs its own designed poster: nothing here designs one, short of the AI flyer on Enterprise',
                    'you print posters, table cards or banners, since the image made here is a PNG for screens',
                    'the graphics are your brand work, with a look you control down to the letter spacing',
                ],
                'pain_points' => [
                    'The headliner moves from Friday to Saturday. The poster, the square post, the story and the weekly line-up each hold the old date as typed text, and each is a separate file to open, correct, download and post again.',
                    'Every Monday the line-up image is rebuilt from the calendar: seven names and seven times typed into last week\'s design, and the show you left out gets noticed on Wednesday.',
                    'A static QR code on the poster opens the link you pasted the day you made it. When the ticket page changes, the posters already on the wall keep sending people to the old one.',
                    'The caption is written apart from the picture, so sooner or later the post says 8pm under an image that says 7.30.',
                    'The finished image cannot say Sold Out, take a booking or count who is coming. It is a picture of the details, and the details live somewhere else.',
                ],
                'gaps_lead' => 'Canva is where the poster gets made, and it does that well. The gaps open after the poster exists, when the same details have to be repeated across sizes, weeks and changes.',
                'gaps_close' => 'Canva is a design tool doing design work; keeping a file in step with an event was never its job.',
                'today' => [
                    'title' => 'A show\'s graphics in Canva, start to finish',
                    'intro' => 'One gig at a venue that posts a poster for each night and a line-up for each week.',
                    'steps' => [
                        ['title' => 'Start from a template', 'description' => 'Search the templates for a concert poster or event flyer, pick one, swap in the act\'s photo and type the name, date, door time, venue and price over the placeholder text.'],
                        ['title' => 'Make it yours', 'description' => 'Apply the Brand Kit if your plan has one, or set the venue\'s colours and fonts by hand and drop in the logo from your uploads.'],
                        ['title' => 'Resize for each place', 'description' => 'The poster becomes a square post, a story and a print size. Canva\'s Resize makes the copies, and from then on each copy is a design of its own to check and keep up to date.'],
                        ['title' => 'Add the way in', 'description' => 'Paste the ticket link into a QR code from Canva\'s QR code app and place it in a corner. The same link goes into the caption, which you write in the social app.'],
                        ['title' => 'Download and post', 'description' => 'Share, then Download: PNG for social, PDF Print for the printer. Upload each file to each account yourself, or schedule it in Content Planner on the plans that include it, one platform per design.'],
                        ['title' => 'Then the weekly line-up', 'description' => 'Open last week\'s line-up design, delete seven rows of text and type the next seven from the calendar. When a date changes midweek, every file above is opened again.'],
                    ],
                    'outro' => 'The first step is design, and Canva is the right place for it. The other five are the same facts retyped, and every retyping is a chance for the image and the event to disagree.',
                ],
                'native_lead' => 'Keep the designing where it is. The repeating can come from the events themselves.',
                'es_solutions' => [
                    ['title' => 'The line-up image, generated', 'description' => 'Events graphic lays the flyers of your upcoming events into one PNG, up to 20 of them, as a grid, as rows or as a list with names and times. It is free on every plan and is drawn fresh from the schedule each time you open it.', 'icon' => 'image', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'Dates drawn from the event', 'description' => 'In the Grid and Rows layouts, switch on the date strip and each flyer carries its date from the event record, in your own wording if you set one; the List layout writes each date beside the name. Move the event, generate again, and the picture is right without opening a design.', 'icon' => 'calendar', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'Four shapes, nothing to re-flow', 'description' => 'Square, Portrait, Story and Wide are fixed sizes the image is fitted into and padded with your schedule\'s background, so no flyer is cropped. Natural lets the image grow with the number of events.', 'icon' => 'layout', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'A caption that matches the picture', 'description' => 'Beside the image is a caption built from a template you control: day, time, name, venue and link by default, with price and other details as variables you can add, once per event. It is read from the same events as the image, so the two cannot give different times.', 'icon' => 'clipboard', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'A QR code that leads to a live page', 'description' => 'Every flyer in the image carries a QR code to that event\'s own page, where the time and place are whatever they are today. Registration there is free on every plan; a ticket with a price is on Pro.', 'icon' => 'qr', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'A flyer when you have none', 'description' => 'On Enterprise, the AI Generator on the event form draws a flyer from the event\'s details and a style you describe. On Free and Pro you upload the one you made in Canva, a JPG or PNG under 2.5 MB.', 'icon' => 'ai', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'Keep designing posters in Canva. Move the graphics that are only the same details arranged again: the line-up, its sizes, its caption and its link.',
                    'points' => [
                        'The weekly or monthly line-up image, composed from the flyers on your events',
                        'The caption under it, written from the event data',
                        'The feed, story and link-preview versions of that line-up',
                        'The QR code, which now opens a page that stays current',
                        'Your finished posters themselves, uploaded once to each event',
                    ],
                ],
                'switch_lead' => 'Nothing leaves Canva except the posters you have already made.',
                'switch_steps' => [
                    ['title' => 'Download your current posters from Canva', 'description' => 'For each upcoming show, download the poster as a PNG or JPG. Leave the designs where they are: you will open Canva again for the next poster.'],
                    ['title' => 'Turn each poster into an event', 'description' => 'On the import page, drop in a poster and its name, date, venue and price are read into an event you check before adding. Make sure each event has its flyer attached, because only events with a flyer are drawn in the line-up image.'],
                    ['title' => 'Retire the line-up design', 'description' => 'Open Events graphic from the schedule\'s Actions menu, pick a layout and a shape, then download the image and copy the caption. Next week it is the same: open, download, copy. The saved line-up design in Canva can be archived.'],
                ],
                'faq' => [
                    ['question' => 'Can Event Schedule replace Canva for event flyers?', 'answer' => 'Partly, and it depends which graphic you mean. It does not design a poster: there is no canvas, no templates and no text tools. What it replaces is everything made by arranging existing details again, which for most venues is the line-up image, its social sizes and the caption. The one exception is the AI flyer on Enterprise.'],
                    ['question' => 'Does it make a flyer for a single event?', 'answer' => 'On Enterprise it can: the AI Generator on the event form draws one from the event\'s details, following a style you describe. On Free and Pro it does not. You upload a flyer you already have, and the event page, the link preview and the line-up image all use that file.'],
                    ['question' => 'Is the events graphic free, and what do the paid plans add?', 'answer' => 'Generating, downloading and copying the image and its caption costs '.plan_price(0).' on every plan, and so does uploading a flyer to an event. Enterprise at '.plan_price(self::planPrice(true)).' a month adds the AI flyer, an AI rewrite of the caption and the image emailed on a schedule to addresses you list. Pro at '.plan_price(self::planPrice()).' a month is the ticket-selling plan and adds nothing here. On eventschedule.com every image carries a small eventschedule.com credit in one corner, on every plan.'],
                    ['question' => 'Can I keep using Canva alongside Event Schedule?', 'answer' => 'That is the expected arrangement. Canva makes the poster, the poster is uploaded to the event, and from there the line-up image, the caption and the event page take over. Nothing here opens or edits a Canva design.'],
                    ['question' => 'What does Canva still do better?', 'answer' => 'Design, print and posting. Canva gives you templates, free placement of every element and a print-ready PDF, and its Content Planner can schedule a post to a social account. Here the layouts are three fixed arrangements, the text on the image is set in built-in fonts, the output is a PNG, and nothing is posted for you: you download the image and paste the caption.'],
                    ['question' => 'What happens to the image when an event changes?', 'answer' => 'The next image you generate is right, because nothing is stored as a finished picture. A file you downloaded and posted yesterday is still yesterday\'s file. The event page behind the QR code and the link shows the current time and place straight away.'],
                    ['question' => 'How do I bring my existing Canva designs across?', 'answer' => 'Download each one from Canva as a PNG or JPG and upload it as the event\'s flyer, which takes a file under 2.5 MB. The import page can also read a poster image and fill in the event from it. Your Canva fonts and Brand Kit do not carry over, except as they appear inside the flyer images themselves.'],
                ],
                'cross_links' => [
                    ['name' => 'QR Code Generators', 'route' => 'marketing.replace_qr_code_generators', 'description' => 'A code on every ticket, scanned at the door in a phone browser.'],
                    ['name' => 'Linktree', 'route' => 'marketing.replace_linktree', 'description' => 'Somewhere for the QR code on the poster to lead.'],
                    ['name' => 'Squarespace', 'route' => 'marketing.replace_squarespace', 'description' => 'A calendar to embed in the site you already have.'],
                ],
                'related_features' => [
                    ['name' => 'Event Graphics', 'route' => 'marketing.event_graphics', 'description' => 'Layouts, shapes, the date strip and the caption template in full.'],
                    ['name' => 'AI Features', 'route' => 'marketing.ai', 'description' => 'Reading a poster into an event on every plan, and drawing one on Enterprise.'],
                    ['name' => 'Newsletters', 'route' => 'marketing.newsletters', 'description' => 'An Events block that shows each event with its flyer.'],
                ],
            ],
        ];
    }

    private static function linktree(): array
    {
        return [
            'linktree' => [
                'name' => 'Linktree',
                'tagline' => 'Put your calendar behind the link in your bio, so the next show is listed without a link being added or taken down.',
                'meta_title' => 'Replace Linktree for Your Event Link in Bio | Event Schedule',
                'description' => 'What a Linktree does for events, where it leaves you adding and removing links by hand, and when a schedule page is the better link in bio.',
                'keywords' => 'Linktree alternative for events, Linktree replacement, event link in bio, event landing page',
                'audience_hint' => 'For DJs, bands, venues and promoters whose bio link mostly exists to say where the next date is.',
                'about' => 'Linktree is a link-in-bio page: one address that opens a stack of titled buttons, each leading somewhere else. Performers and venues use it to hold a ticket link per show next to their music, merch and socials, and a touring act can add a Tour and Events link that shows upcoming dates from a Seated or Bandsintown profile. It also collects sign-ups, counts clicks and sells downloads and courses.',
                'pricing_note' => 'Linktree Pro costs $9/month for analytics and customization on what is still a list of links. On Event Schedule the schedule page, subscriber sign-ups, newsletters, link click counts and unlimited free registration are all on the free plan; selling paid tickets is on Pro at '.plan_price(self::planPrice()).'/month.',
                'competitor_price' => 'From $9/mo (Pro)',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'What the bio link opens', 'competitor' => 'A stack of links', 'es' => 'Your events, by date'],
                    ['feature' => 'Upcoming dates on the page', 'competitor' => 'From Seated or Bandsintown', 'es' => 'From the schedule itself'],
                    ['feature' => 'A page for each event', 'competitor' => 'Opens another site', 'es' => true],
                    ['feature' => 'Month calendar and add to calendar', 'competitor' => false, 'es' => true],
                    ['feature' => 'Where the ticket is bought', 'competitor' => 'On the ticketing site', 'es' => 'On your page, on Pro'],
                    ['feature' => 'Email sign-ups', 'competitor' => true, 'es' => 'Confirmed by email'],
                    ['feature' => 'Click counts per link', 'competitor' => true, 'es' => 'Free, with a short address'],
                    ['feature' => 'Titled buttons for any link', 'competitor' => true, 'es' => 'Icons only'],
                    ['feature' => 'Timed links that appear and disappear', 'competitor' => true, 'es' => 'Not available'],
                    ['feature' => 'Selling downloads and courses', 'competitor' => true, 'es' => 'Not available'],
                ],
                'tool_strengths' => [
                    'One page for every kind of link: a release, a merch store, a video, a booking page',
                    'Titled buttons you reorder by dragging, and can set to go live and disappear on a date',
                    'A Tour and Events link that previews upcoming shows from a Seated or Bandsintown profile',
                    'Downloads and courses sold from the page, and click counts for every link',
                ],
                'keep_when' => [
                    'most of your links are not dates: releases, merch, a shop, a podcast, affiliate links',
                    'you tour, your dates already live on Bandsintown or Seated, and the Tour and Events link shows them well enough',
                    'you sell downloads or courses from the page itself',
                ],
                'pain_points' => [
                    'Saturday\'s show is over, and on Tuesday its ticket link is still the first thing in your bio, because taking it down was a job for Sunday morning.',
                    'A link title holds a name and a date. The door time, the address, the support act and the price are on the far side of a tap, on a site with someone else\'s header.',
                    'Six dates next month means six links to add, title, put in order and later remove, each pasted from the ticketing site.',
                    'A visitor arriving from your bio wants to see what is on this weekend. A stack of links is ordered by what you dragged to the top, not by date.',
                    'The click count says forty people tapped the ticket link. Whether any of them bought is in another dashboard.',
                ],
                'gaps_lead' => 'A Linktree points at things. That is its strength for a release or a shop and its limit for a calendar, because an event is more than a destination.',
                'gaps_close' => 'For links, Linktree is the right shape; these gaps only appear once the thing behind the link has a date.',
                'today' => [
                    'title' => 'A run of shows on Linktree, start to finish',
                    'intro' => 'A performer or small venue with a handful of dates coming up and one link in the Instagram bio.',
                    'steps' => [
                        ['title' => 'One link per show', 'description' => 'Add a link, title it with the date and the room, paste the ticket page address and drag it to the top. Repeat for the next date, and the one after.'],
                        ['title' => 'Time it, or remember it', 'description' => 'Where your plan has Schedule, set when the link goes live and when it disappears. Otherwise the link comes down when you remember to take it down.'],
                        ['title' => 'If you tour, connect a tour page', 'description' => 'A Tour and Events link takes your Seated or Bandsintown artist address and shows a preview of your next shows. Fans go through to that tour page to buy.'],
                        ['title' => 'Everything else is one tap away', 'description' => 'The button says what and when. The line-up, the door time, the map and the price are on the ticketing site, which may be a different site for each promoter you play for.'],
                        ['title' => 'Collect the addresses', 'description' => 'A contact form on the Linktree gathers emails into its Audience page. From there you export a CSV, or sync the list to an email tool when there is something to announce.'],
                        ['title' => 'Read the clicks', 'description' => 'Analytics show views and the clicks on each link, and where the traffic came from. What happened after the click is the ticketing site\'s to report.'],
                    ],
                    'outro' => 'A Linktree is a good front door. For anyone with more than one date it is also a list tended by hand, where each show is added, titled, ordered and removed, and what a fan wants to know sits one tap further on.',
                ],
                'native_lead' => 'Put the calendar itself behind the bio link, and the list tends itself.',
                'es_solutions' => [
                    ['title' => 'The bio link is the calendar', 'description' => 'Your schedule address opens your events in date order, as a list or a month, with search and filters. Every event also has its own page and link, for the posts about that one night.', 'icon' => 'globe', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'One entry per event, not one link', 'description' => 'Add an event once. Change its time later and the page, the calendar feed and the embed on your website follow. A weekly residency is a single recurring event, with no link to renew each week.', 'icon' => 'calendar', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'The page answers the tap', 'description' => 'Time, place, description and flyer are on the event page. Free registration with a capacity limit is on every plan. A ticket with a price is on Pro, paid into your own Stripe or PayPal account with no platform fee; the processor\'s own fee still applies.', 'icon' => 'ticket', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'Your other links, as short addresses', 'description' => 'Instagram, Spotify, a merch store or any other site go on the schedule as links, shown as icons beside your name. Each gets a short address on your own URL, such as /instagram, and its clicks are counted, free.', 'icon' => 'link', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'Fans who hear about the next date', 'description' => 'Visitors leave a name and an email on the page and confirm it. When you publish new events they get one digest, at most every 72 hours, without you writing anything. Newsletters you write yourself count recipients: 10 a month on Free, 100 on Pro, 1,000 on Enterprise.', 'icon' => 'mail', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'Your look, and what Free carries', 'description' => 'Profile image, header, background, accent colour and font are free. A free page shows Event Schedule branding, which Pro removes. Your own domain is on Enterprise.', 'icon' => 'image', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'Switch the bio link if dates are the main thing you promote. If they are one thing among many, keep Linktree and make your schedule its first button.',
                    'points' => [
                        'Your show links, as events with pages of their own',
                        'Instagram, Spotify and the rest, as icons with short addresses and click counts',
                        'Your YouTube videos, in a panel on the page',
                        'Your sign-ups, imported up to 10,000 addresses at a time',
                        'The QR code on your posters, as one that opens the schedule with the sign-up form ready',
                    ],
                ],
                'switch_lead' => 'Start with the dates, then the links, then the bio.',
                'switch_steps' => [
                    ['title' => 'Turn each show link into an event', 'description' => 'For every date on your Linktree, paste the ticket page address, the announcement text or the flyer on the import page, and check the event it reads back before adding it. Choose Tickets elsewhere to keep the link to the site that already sells the show, or take registration on your own page.'],
                    ['title' => 'Bring the other links and the sign-ups', 'description' => 'In the schedule\'s Page content, use Add Link for each profile and site. Export your sign-ups from Linktree\'s Audience page as a CSV and upload it on the Import Emails tab.'],
                    ['title' => 'Change the address in your bio', 'description' => 'Replace the Linktree address with your schedule address on Instagram, TikTok and anywhere else it appears. If you are keeping Linktree for its other links, add the schedule as the top button and delete the per-show links.'],
                ],
                'faq' => [
                    ['question' => 'Can I use Event Schedule as my link in bio?', 'answer' => 'The schedule address is an ordinary web link, so it goes in any bio field that takes one. It opens your upcoming events with their dates, each leading to its own page. What it does not give you is a stack of titled buttons: links to other places appear as icons beside your name.'],
                    ['question' => 'What happens to my other links, like Instagram or my merch store?', 'answer' => 'Add them to the schedule and each one is shown as an icon and given a short address on your own URL: /instagram for a platform the app recognises, or the site\'s brand name for anything else. Clicks on those addresses are counted in Analytics on every plan, with your own clicks left out. There is no title, thumbnail or timer on a link, so a page that is mostly links reads better on Linktree.'],
                    ['question' => 'Can I keep Linktree and use both?', 'answer' => 'If dates are only part of what you link to, that is the better arrangement. Make the schedule the first button on your Linktree, titled something like All dates and tickets, and stop adding a link per show. Linktree keeps the releases, the merch and the rest; the schedule keeps the calendar.'],
                    ['question' => 'What does Linktree still do better?', 'answer' => 'Anything that is a link and not a date. It gives every link a titled button, lets you time links to appear and disappear, sells downloads and courses, and for touring acts shows dates from a Seated or Bandsintown profile. A schedule page is built around events and treats other links as a row of icons.'],
                    ['question' => 'Is it free, and what does a free page look like?', 'answer' => 'The schedule page, unlimited events, free registration, email sign-ups, short links and analytics cost '.plan_price(0).'. A free page shows Event Schedule branding. Pro at '.plan_price(self::planPrice()).' a month removes the branding and adds tickets with a price; your own domain is on Enterprise at '.plan_price(self::planPrice(true)).' a month.'],
                    ['question' => 'How do I move my existing dates and sign-ups across?', 'answer' => 'Dates come in through the import page, which reads a link, pasted text or a flyer image into events you review first; it is free within a daily allowance. Sign-ups come out of Linktree as a CSV and go in on the Import Emails tab, up to 10,000 addresses at a time. Imported addresses can be sent newsletters, but only people who sign up on your own page get the automatic digest of new events.'],
                    ['question' => 'Can visitors buy tickets without leaving my page?', 'answer' => 'On Pro they can: the event page takes the order and the money goes to your own Stripe, PayPal or other connected account, with no platform fee on top of the processor\'s. On the free plan the page takes free registrations with a capacity limit, or shows a button to the ticketing site you already use.'],
                ],
                'cross_links' => [
                    ['name' => 'Squarespace', 'route' => 'marketing.replace_squarespace', 'description' => 'When the bio link was standing in for a website.'],
                    ['name' => 'Canva', 'route' => 'marketing.replace_canva', 'description' => 'The line-up post that sends people to the link.'],
                    ['name' => 'Mailchimp', 'route' => 'marketing.replace_mailchimp', 'description' => 'Where the sign-ups from your bio page go next.'],
                ],
                'related_features' => [
                    ['name' => 'Analytics', 'route' => 'marketing.analytics', 'description' => 'Page views, where visitors came from and clicks on each of your links.'],
                    ['name' => 'Ticketing', 'route' => 'marketing.ticketing', 'description' => 'Registration and tickets on the page the bio link opens.'],
                    ['name' => 'Newsletters', 'route' => 'marketing.newsletters', 'description' => 'The digest of new events, and what the monthly allowance covers.'],
                ],
            ],
        ];
    }

    private static function googleSheets(): array
    {
        return [
            'google-sheets' => [
                'name' => 'Google Sheets',
                'tagline' => 'The guest list stops being a sheet you keep up by hand: each registration, payment and door scan writes its own row.',
                'meta_title' => 'Replace Google Sheets for Event Guest Lists | Event Schedule',
                'description' => 'How an event really runs from a Google Sheets guest list, where the sheet lets you down at the door, and what writes the list for you.',
                'keywords' => 'Google Sheets alternative for events, Google Sheets replacement, event tracking spreadsheet, Excel alternative for events',
                'audience_hint' => 'For organizers whose sign-ups land in a response sheet and whose door list is a printout of it.',
                'about' => 'Google Sheets is the spreadsheet in Google Workspace, and for many small events it is the whole back office: one tab of dates and venues, and one tab of names that a Google Form fills a row at a time. It is shared with a link, edited by several people at once, and bent to any shape with a formula. What it holds is a record of the event, so the page people sign up on, the money and the door all live somewhere else.',
                'pricing_note' => 'Google Sheets is free, but tracking events by hand costs time. Event Schedule records sales, attendees and refunds as they happen. Free registration is unlimited, and selling paid tickets is on the Pro plan at '.plan_price(self::planPrice()).'/month, which also adds the sales export.',
                'competitor_price' => 'Free (manual effort)',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'A page the public signs up on', 'competitor' => 'Needs a form', 'es' => true],
                    ['feature' => 'Guest list that fills itself', 'competitor' => 'From a linked form', 'es' => 'From registration and checkout'],
                    ['feature' => 'Free registration capped at a number', 'competitor' => false, 'es' => 'Yes, with a waitlist'],
                    ['feature' => 'Taking payment', 'competitor' => false, 'es' => 'On Pro, zero platform fees'],
                    ['feature' => 'Confirmation with a QR code', 'competitor' => 'Mail merge, no code', 'es' => true],
                    ['feature' => 'Reminder before the event', 'competitor' => 'By hand', 'es' => 'Sent for you'],
                    ['feature' => 'Marking arrivals at the door', 'competitor' => 'Checkbox column', 'es' => 'QR scan in a phone browser'],
                    ['feature' => 'Several people in the list at once', 'competitor' => true, 'es' => 'On Enterprise, up to 5'],
                    ['feature' => 'Your own columns and formulas', 'competitor' => true, 'es' => 'Custom fields and CSV export on Pro'],
                    ['feature' => 'Public calendar of every event', 'competitor' => 'Publish to the web', 'es' => true],
                ],
                'tool_strengths' => [
                    'Any column you can think of, added in a second, with no field to configure first',
                    'Several people in one list at the same time, each with a filter view of their own that leaves everyone else\'s screen alone',
                    'Formulas for the questions nobody planned for: a COUNTIF of vegetarian meals, a sum of what each table owes',
                    'Version history and a per-cell edit history, so a deleted guest can be traced and put back',
                ],
                'keep_when' => [
                    'the list is private and has no public side: a wedding seating chart, a budget, a run of show',
                    'guests are invited by name and nobody signs up, so a registration page has nothing to do',
                    'the job is working the numbers afterwards. On Pro, export the sales from Event Schedule and do that part in a sheet',
                ],
                'pain_points' => [
                    'A helper at the second door filters the list to L through Z, and the first door\'s list changes with it, because an ordinary filter belongs to the whole sheet and not to the person who set it.',
                    'The sheet counts rows and cannot refuse one. Whatever feeds it keeps adding names after the room is full, and you learn about it when you scroll down.',
                    'Someone pays by bank transfer and the Paid box gets ticked later, from memory. On the night three people say they paid and the column says they did not.',
                    'The same person signs up twice under two spellings, and the head count you gave the caterer is high by however many of those there are.',
                    'A guest cancels by email. You delete the row, but the list at the door was printed yesterday and their chair is still set.',
                    'Protecting the header row prevents accidents, not copying. Google\'s help says a protected range should not be used as a security measure, and everyone the sheet is shared with can copy every email address in it.',
                ],
                'gaps_lead' => 'A sheet is a very good place to keep a list and a poor place to make one. These are the moments the difference shows.',
                'gaps_close' => 'In each of these the spreadsheet is doing what it was made for, which is storing what you type. An event also needs something to act on it.',
                'today' => [
                    'title' => 'An event on Google Sheets, start to finish',
                    'intro' => 'Most events that live in a spreadsheet go through the same six moves. If this reads like your last one, the rest of the page is written for you.',
                    'steps' => [
                        ['title' => 'Two tabs', 'description' => 'One tab lists the events: date, venue, capacity, status. The other is the guest list, with columns for name, email, places, Paid and Arrived, the last two as checkboxes.'],
                        ['title' => 'A form fills the list', 'description' => 'Nobody outside the team can type into the sheet, so sign-up goes through a Google Form with a spreadsheet chosen as the destination for responses. Each answer becomes a row, and the columns you add beside them are yours to fill.'],
                        ['title' => 'Places counted by formula', 'description' => 'A COUNTA or a SUM in the top row shows how many places are taken. When it reaches the limit you close the form yourself: the formula can report the number and cannot act on it.'],
                        ['title' => 'Payment matched by hand', 'description' => 'For a paid event a payment link sits in the form or in the confirmation text. The money arrives in another account, and someone ticks Paid row by row against the statement.'],
                        ['title' => 'Confirmations by mail merge', 'description' => 'Gmail can run a mail merge from the first tab of a sheet, with the column headers as merge tags, on the Workspace editions that include it. Otherwise it is an add-on or a BCC. The reminder two days before is the same job again, sent to whoever is on the list by then.'],
                        ['title' => 'The door', 'description' => 'The list is sorted by surname and printed, or opened on a phone with the Arrived column. Late sign-ups are written at the bottom in pen, and the ticks are typed back into the sheet the next morning.'],
                    ],
                    'outro' => 'It works, and a great many events run this way. But every join in it is a person: closing the form, matching the payments, sending the merge, reprinting the list. Miss one and the sheet goes on looking correct.',
                ],
                'native_lead' => 'The steps are the same ones. A registration now writes the row, sends the confirmation and makes the door entry by itself.',
                'es_solutions' => [
                    ['title' => 'A page people sign up on', 'description' => 'Each event has a public page with a Register or Buy button, and your schedule shows all of them on one calendar. Free registration is unlimited on every plan, so the form and the published list of dates become a single address.', 'icon' => 'globe', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'A limit that closes sign-up', 'description' => 'Give free registration a capacity and it stops at that number without anyone watching a formula. Later arrivals can join a waitlist, which is free for registration events and on Pro for priced tickets.', 'icon' => 'ticket', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'Paid, according to the payment', 'description' => 'On Pro, a ticket with a price is bought at checkout through your own Stripe, PayPal, Payfast, Razorpay or Invoice Ninja account, or recorded against a payment link or cash. A Stripe or PayPal payment marks its own sale as paid. Event Schedule takes no platform fee; the processor still charges its own.', 'icon' => 'dollar', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'Confirmation and reminder, sent', 'description' => 'A guest who registers gets a confirmation carrying a QR code. Everyone holding a ticket or a registration also gets a reminder email before the event once reminders are on (the default on paid plans, one switch on Free), a day ahead unless you choose 3 hours, 2 days or 3 days. No merge tags involved.', 'icon' => 'mail', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'The door list is the scanner', 'description' => 'Open the scan page in a phone browser and read the QR on each ticket or registration, free on every plan. A ticket admits once and a second scan warns. The page needs a connection and there is no app to install. The live check-in dashboard, with arrivals by ticket type, is on Pro.', 'icon' => 'qr', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'A sheet when you want one', 'description' => 'On Pro, export sales to CSV: buyer, event and date, ticket types and quantities, amount, payment status, check-in status and time, and one column for each custom field. Open it in Google Sheets and the formulas run on rows that nobody typed.', 'icon' => 'chart', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'You keep the habit of looking at one list. What changes is who writes it: the guest, the payment and the scanner, where it used to be you.',
                    'points' => [
                        'The events tab: paste its rows into the import box, and each event comes back for you to review before it is added',
                        'An open guest list: imported from CSV on Pro, up to 5,000 rows at a time, and each guest imported as paid can be emailed a confirmation',
                        'The Paid column: set by the payment on Pro, and refundable in full or in part from the Sales page for Stripe, PayPal and Razorpay sales',
                        'The Arrived column: written by the scan at the door',
                        'Your extra columns, such as dietary needs: questions on the registration form, on Pro',
                    ],
                ],
                'switch_lead' => 'Leave past events in the spreadsheet. Move the events tab now, and move a guest list only if that event is already filling.',
                'switch_steps' => [
                    ['title' => 'Paste the events tab', 'description' => 'Copy the rows of upcoming events out of the sheet and paste them into the import box on a free schedule. Several events come back as a list you tick and add, and nothing is public until you add it. Enter a weekly or monthly event once, as a recurring event.'],
                    ['title' => 'Bring the open list, or let it run out', 'description' => 'For an event people have already signed up to, download that tab as a CSV and import it on Pro, matching each column to a field. Email is the only required one. For anything further out, close the form and put the event page link where the form link was.'],
                    ['title' => 'Retire the sheet to the archive', 'description' => 'Rename the spreadsheet with the year and stop editing it. Tell whoever worked in it that the list now lives on the Sales page. One thing to plan for: a schedule has a single login until Enterprise, which carries up to five team members.'],
                ],
                'faq' => [
                    ['question' => 'Can I keep using Google Sheets alongside Event Schedule?', 'answer' => 'You can, and for analysis you probably should. On Pro the Sales page exports to CSV, which Sheets opens, and the REST API and webhooks let your own script or automation tool add a row for each sale. The part that stops is typing the list in.'],
                    ['question' => 'What does Google Sheets still do better?', 'answer' => 'Anything that is not a registration. A seating chart, a budget, a volunteer rota and a run of show all want a free-form grid with formulas, and Event Schedule has neither; it does not handle volunteer shifts at all. Sheets also lets a whole committee into one list by sharing a link, where a second team member here needs Enterprise.'],
                    ['question' => 'How do I move the guest list I already have in a spreadsheet?', 'answer' => 'Download the tab as a CSV and import it from the Sales page, on Pro, onto an event that uses ticket types (a free ticket type is enough; Free registration has none to import into). You match each column to a field, only email is required, and one import takes up to 5,000 rows. Duplicate emails inside the file are skipped, and you choose whether guests imported as paid are emailed a confirmation.'],
                    ['question' => 'Is Event Schedule free the way Google Sheets is?', 'answer' => 'The Free plan, at '.plan_price(0).', covers unlimited events, public pages, free registration with a capacity limit and scanning at the door. A ticket with a price, the CSV export, the attendee import and your own questions on the form are Pro, at '.plan_price(self::planPrice()).' a month. More than one team member is Enterprise, at '.plan_price(self::planPrice(true)).' a month. No plan takes a platform fee on sales; the payment processor charges its own.'],
                    ['question' => 'Can several people work the door from the same list?', 'answer' => 'On Enterprise, up to five team members can sign in, and a viewer can scan tickets without seeing any sales. A ticket admits once, so one shown at a second entrance comes up as already used. On Free and Pro the schedule has a single login.'],
                    ['question' => 'Can I add my own columns, like dietary needs or T-shirt size?', 'answer' => 'On Pro, custom fields put your own questions on the registration or checkout form, and each one is a column in the CSV export. There is no formula column, though: counts and sums beyond the built-in totals are done in the export.'],
                    ['question' => 'Does the scanner work without a signal, like a printed list does?', 'answer' => 'No. The scanner is a page in the phone\'s browser and needs a connection to check each code. For a venue with no signal, print the guest list from the CSV export on Pro and tick names in pen. That is the one place the paper list still wins.'],
                ],
                'cross_links' => [
                    ['name' => 'Google Forms', 'route' => 'marketing.replace_google_forms', 'description' => 'The form that feeds the sheet, and what a registration page does differently.'],
                    ['name' => 'SurveyMonkey', 'route' => 'marketing.replace_surveymonkey', 'description' => 'When the sign-up is a survey and the answers are exported to a sheet.'],
                    ['name' => 'Doodle', 'route' => 'marketing.replace_doodle', 'description' => 'When the first tab of the sheet was a poll to pick the date.'],
                ],
                'related_features' => [
                    ['name' => 'Analytics', 'route' => 'marketing.analytics', 'description' => 'Page views, followers and sales per schedule, without a formula.'],
                    ['name' => 'Integrations', 'route' => 'marketing.integrations', 'description' => 'The REST API and webhooks on Pro, for sending sales to a sheet of your own.'],
                    ['name' => 'Ticketing', 'route' => 'marketing.ticketing', 'description' => 'Priced tickets on Pro, with every sale recorded as it is paid.'],
                ],
            ],
        ];
    }

    private static function calendly(): array
    {
        return [
            'calendly' => [
                'name' => 'Calendly',
                'tagline' => 'Keep bookable hours for one-to-one time, and give classes, workshops and tours a dated page with places and tickets.',
                'meta_title' => 'Replace Calendly for Bookings and Events | Event Schedule',
                'description' => 'Where Calendly stops for classes and public events, how organizers work around it, and what bookings, registration and tickets on one schedule change.',
                'keywords' => 'Calendly alternative for events, Calendly replacement, event scheduling tool, public event scheduling',
                'audience_hint' => 'For teachers, coaches, studios and guides who take one-to-one bookings and also fill classes, workshops or tours.',
                'about' => 'Calendly is a scheduling tool: you publish your availability, an invitee picks a slot, and the meeting lands on both calendars. Event people stretch it with the Group event type, which lets many invitees book the same slot up to an invitee limit, to fill classes, tours and webinars. It handles the booking well and leaves the public listing, the tickets and the door to other tools.',
                'pricing_note' => 'Calendly charges $10/month per user for its Standard plan. Event Schedule is free for unlimited events, public pages and one appointment type. Free registration is unlimited, and more types, putting a price on a ticket or a booking, and the advanced scheduling rules are on Pro at '.plan_price(self::planPrice()).'/month, with no per-user fees.',
                'competitor_price' => 'From $10/mo per user',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'One-to-one booking from your weekly hours', 'competitor' => true, 'es' => 'Free, one type'],
                    ['feature' => 'Several booking types', 'competitor' => true, 'es' => 'On Pro'],
                    ['feature' => 'Many people booking the same session', 'competitor' => 'Group event type', 'es' => 'Registration, capped per date'],
                    ['feature' => 'A public calendar and a page for each dated event', 'competitor' => false, 'es' => true],
                    ['feature' => 'Several places in one order', 'competitor' => 'One payment per booking', 'es' => 'On Pro'],
                    ['feature' => 'Refunds issued inside the tool', 'competitor' => 'In Stripe or PayPal', 'es' => 'On Pro, from Sales'],
                    ['feature' => 'A QR code scanned at the door', 'competitor' => false, 'es' => 'Free, on events'],
                    ['feature' => 'Reminders by text message', 'competitor' => 'Workflows', 'es' => 'Email only'],
                    ['feature' => 'A new video link for each booking', 'competitor' => 'With Zoom', 'es' => 'Your own link'],
                    ['feature' => 'Newsletter to guests and followers', 'competitor' => false, 'es' => 'Free, 10 emails a month'],
                ],
                'tool_strengths' => [
                    'Finding a time without the email back-and-forth: people see only the slots your availability allows and pick one',
                    'Team scheduling, with round robin and collective event types that share bookings across several hosts',
                    'Video meetings: with Zoom as the location, each booking is given its own newly made link',
                    'Workflows that send reminders and follow-ups around a booking, by email or by text message',
                ],
                'keep_when' => [
                    'your work is meetings: sales calls, interviews and client sessions, shared between several colleagues',
                    'you need a fresh Zoom link created for every booking, or reminders sent by text message',
                    'nothing you run is public: no timetable to publish, no tickets, nobody to count at a door',
                ],
                'pain_points' => [
                    'Your Saturday workshop exists only as a slot inside a booking flow. There is no page with the flyer, the venue and the date that someone can find, share, or see listed beside your other dates.',
                    'A parent wants three places in the pottery class. Payment is taken once per booking, so that is three bookings, or one booking and a payment request for the other two.',
                    'Someone cancels the day before and asks for their money back. You leave Calendly and make the refund in Stripe or PayPal, because refunds are not issued from Calendly.',
                    'A one-off evening does not fit weekly availability. You add date-specific hours for that single date, and they apply to the whole event type, so the rest of the week has to be closed around it.',
                    'At the door you read names from the Invitees list on your phone. The guest holds a calendar entry, not a ticket, and nothing records who has already walked in.',
                    'Next term opens and there is nothing in Calendly to announce it with. The people who came are invitees on past meetings, and the mailing happens in another tool.',
                ],
                'gaps_lead' => 'Calendly answers one question well: when are you both free. A class, a tour or a show asks different ones: what is on, how many places are left, who paid for how many, and who came.',
                'gaps_close' => 'That is not a flaw in Calendly, which was designed around a meeting between people who are already in touch, not around an audience buying places.',
                'today' => [
                    'title' => 'A workshop on Calendly, start to finish',
                    'intro' => 'This is how a teacher or a guide usually fills a class with a tool that was built to book meetings.',
                    'steps' => [
                        ['title' => 'Create a Group event type', 'description' => 'One-on-One is the usual starting point, so you choose Group and set the invitee limit to the size of the room. Turn on Display remaining spots and each time slot shows how many places are left.'],
                        ['title' => 'Bend availability into a timetable', 'description' => 'The event type offers every slot your availability allows. For a class on Tuesdays at 18:00 you narrow the weekly hours to that one hour; for a single workshop you add date-specific hours for that day and close everything else.'],
                        ['title' => 'Attach payment', 'description' => 'Connect your own Stripe or PayPal account and require payment to book. Each invitee pays when they book their spot, one payment per booking, and the money goes straight to your account.'],
                        ['title' => 'Share the booking link', 'description' => 'The link goes on your site, in your bio and on a flyer made somewhere else. Calendly\'s landing page lists your event types, not next month\'s dates, so there is no calendar of sessions to point people to.'],
                        ['title' => 'Let the confirmations run', 'description' => 'Each invitee gets a confirmation email with a calendar file, and a Workflow can send a reminder the day before. If the class is online with Zoom as the location, the invitation carries the link.'],
                        ['title' => 'Run the day from the Invitees list', 'description' => 'You open the scheduled meeting, read its Invitees section and tick people off on paper. Anyone who asks for their money back is refunded from Stripe or PayPal.'],
                    ],
                    'outro' => 'It works, and for a weekly class of twelve it is fine. What you have built is a meeting with many guests: no page for the event, no order holding several places, no ticket, and no record of who walked in.',
                ],
                'native_lead' => 'One schedule holds both halves: hours that people book, and dated events that people register for or buy.',
                'es_solutions' => [
                    ['title' => 'Bookable hours, one type free', 'description' => 'Set weekly hours, a duration and how often a start time is offered, and guests book from a public page in their own timezone. One appointment type is free. More types, a price on a booking, buffers, minimum notice, date overrides and an approval step are on Pro.', 'icon' => 'calendar', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'A dated page for every class', 'description' => 'A class or a workshop is an event with a page of its own: flyer, description, venue with a map, date and time. A weekly class is one recurring event, and every date shows on your public schedule. Free on every plan.', 'icon' => 'globe', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'Places counted per date', 'description' => 'Free registration takes sign-ups up to a limit for each date and opens a waitlist when it fills, on every plan. Ticket types with a price are on Pro, a buyer can take several in one order, and no platform fee is added; your payment processor still charges its own.', 'icon' => 'ticket', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'A ticket the door can scan', 'description' => 'Every registration and ticket for an event carries a QR code. A phone browser scans it at the door on any plan, admits the order once and warns on a second scan. A booked appointment is different: it has no QR code, only a confirmation, a calendar invite and a private link.', 'icon' => 'qr', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'Reminders, and a way to announce next term', 'description' => 'A confirmed booking gets a reminder email about a day ahead, once the schedule has its own email settings, and ticket holders get one before their event. Everyone who booked or bought can be sent a newsletter: the monthly allowance is 10 recipients on Free, 100 on Pro and 1,000 on Enterprise. All of it is email. There are no text messages.', 'icon' => 'mail', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'Paid bookings, moved and refunded in one place', 'description' => 'On Pro a booking can be paid by Stripe, PayPal, Payfast, Razorpay, a payment link or cash. A guest moves a booking from their private link and the payment carries over. A Stripe, PayPal or Razorpay payment is refunded from the Sales page, in full or in part.', 'icon' => 'dollar', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'Your hours and your booking link have an equivalent here. What does not come with you is the meeting machinery: bookings shared across a team, text reminders and a new video link per booking stay Calendly\'s territory.',
                    'points' => [
                        'One booking type with its weekly hours, free; your other types on Pro',
                        'Classes run as Group event types, re-created as recurring events with a limit on places per date',
                        'Paid sessions, taken through your own Stripe or PayPal account on Pro',
                        'Your Google or Outlook calendar, synced both ways, so what is already in it blocks slots',
                        'The link in your bio and email signature, pointed at the new booking page',
                    ],
                ],
                'switch_lead' => 'Move the classes first, since they gain the most, and the one-to-one hours when the diary allows.',
                'switch_steps' => [
                    ['title' => 'Rebuild the hours and set up email', 'description' => 'Create a schedule, set its timezone, and add an appointment type with the same duration and weekly hours as your Calendly event type. On eventschedule.com, add the schedule\'s email settings before you share it: booking confirmations and reminders are not sent until you do.'],
                    ['title' => 'Turn each class into an event', 'description' => 'Make the class a recurring event on its real dates and switch on registration, with the old invitee limit as the cap, or add ticket types with a price on Pro. Bookings already made in Calendly stay there; honour them and take new ones on the new page.'],
                    ['title' => 'Swap the links and wind down', 'description' => 'Replace the Calendly link on your site, in your bio and in your signature with your booking page and your schedule. Leave the old event types on until the last booked date has passed, then turn them off.'],
                ],
                'faq' => [
                    ['question' => 'Can Event Schedule replace Calendly for one-to-one bookings?', 'answer' => 'For one person with weekly hours, largely. One appointment type is free: guests pick a slot in their own timezone, get a confirmation with a calendar invite and a reminder once the schedule has its own email settings, and can move or cancel from a private link. It does not rotate bookings across a team, send text messages or create a new video link for each booking. On Enterprise a type can name one team member as its host.'],
                    ['question' => 'How do I run a class with limited places?', 'answer' => 'As an event, not as a bookable slot. Create the class on its dates, weekly if it repeats, and turn on registration with a limit per date. People sign up on the event page, receive a QR code, and can join a waitlist when the date is full. That part is free; charging for a place is on Pro.'],
                    ['question' => 'What does it cost compared with paying per seat?', 'answer' => 'One appointment type, unlimited events, free registration and door scanning are on the Free plan at '.plan_price(0).'. More appointment types, a price on a booking or a ticket, and the scheduling rules (buffers, minimum notice, booking window, date overrides, approval) are on Pro at '.plan_price(self::planPrice()).' a month. Enterprise at '.plan_price(self::planPrice(true)).' a month adds up to five team members and a host per appointment type. No platform fee is taken on any plan; the payment processor charges its own.'],
                    ['question' => 'Can I keep Calendly and use Event Schedule beside it?', 'answer' => 'Plenty of people should. Keep Calendly for meetings and team scheduling, and put the public classes, workshops and shows on a schedule. The two do not need to know about each other: one arranges meetings, the other holds what the public can attend.'],
                    ['question' => 'What does Calendly still do better?', 'answer' => 'Meetings between busy people. Round robin and collective scheduling across a team, text message reminders through Workflows, and a fresh Zoom link for every booking are things Event Schedule does not do. Its appointments are email only, with a meeting link you enter yourself.'],
                    ['question' => 'Can I move my existing Calendly bookings across?', 'answer' => 'No, there is no import for bookings, and moving them would mean asking each person to book again. Let the ones already made run their course in Calendly and send new people to the new page. Classes are quicker to move, because the event is created once and people sign up afresh.'],
                    ['question' => 'What happens when a guest needs to move or cancel a paid booking?', 'answer' => 'The guest moves it from the private link in their confirmation and the payment stays attached, so nobody pays twice. To give money back, refund from the Sales page: a Stripe, PayPal or Razorpay payment is returned through the provider, in full or in part. Refund before you cancel, because cancelling on its own moves no money.'],
                ],
                'cross_links' => [
                    ['name' => 'Doodle', 'route' => 'marketing.replace_doodle', 'description' => 'From a date poll to an event people can sign up for.'],
                    ['name' => 'Google Forms', 'route' => 'marketing.replace_google_forms', 'description' => 'Sign-up forms that know how many places are left.'],
                    ['name' => 'Linktree', 'route' => 'marketing.replace_linktree', 'description' => 'One link that lists every date and takes the booking.'],
                ],
                'related_features' => [
                    ['name' => 'Calendar Sync', 'route' => 'marketing.calendar_sync', 'description' => 'Two-way sync with Google Calendar, Outlook and CalDAV.'],
                    ['name' => 'Appointments', 'route' => 'marketing.appointments', 'description' => 'One bookable appointment type free; more types and paid bookings on Pro.'],
                    ['name' => 'Ticketing', 'route' => 'marketing.ticketing', 'description' => 'Ticket types with a price on Pro, with no platform fee.'],
                ],
            ],
        ];
    }

    private static function surveymonkey(): array
    {
        return [
            'surveymonkey' => [
                'name' => 'SurveyMonkey',
                'tagline' => 'Ask how it went without uploading a list, and take sign-ups on a page that knows the date.',
                'meta_title' => 'Replace SurveyMonkey for Event Feedback | Event Schedule',
                'description' => 'What running event sign-ups and feedback surveys on SurveyMonkey involves, where the exports take over, and which parts an event page does by itself.',
                'keywords' => 'SurveyMonkey alternative for events, SurveyMonkey replacement, event registration, event signup',
                'audience_hint' => 'For organizers who build a registration survey before each event and a satisfaction survey after it.',
                'about' => 'SurveyMonkey is a survey platform: you design a questionnaire, send it through a collector such as a web link or an email invitation, and read the charts and exports in Analyze. Event people use it at both ends of an event. Beforehand it is a registration form, with event templates and a Stripe or PayPal payment option on paid plans; afterwards it is the feedback survey. The event in between happens where SurveyMonkey cannot see it.',
                'pricing_note' => 'SurveyMonkey charges $25+/month for features like payment collection and custom branding. Event Schedule registration is free and unlimited; paid tickets, at zero platform fees, are on Pro at '.plan_price(self::planPrice()).'/month, which also adds feedback, polls and custom fields.',
                'competitor_price' => 'From $25+/mo',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'Post-event feedback', 'competitor' => 'Any survey you design', 'es' => 'Rating and comment, on Pro'],
                    ['feature' => 'Who is asked', 'competitor' => 'A contact list you upload', 'es' => 'Everyone who booked that date'],
                    ['feature' => 'When it is sent', 'competitor' => 'When you send it', 'es' => 'After the event, on a delay you set'],
                    ['feature' => 'Skip logic and NPS questions', 'competitor' => true, 'es' => 'No, it is not a survey tool'],
                    ['feature' => 'Registration form', 'competitor' => 'A survey from an event template', 'es' => 'A Register button on the event'],
                    ['feature' => 'Capacity', 'competitor' => 'Response limit per collector', 'es' => 'Places per date, with a waitlist'],
                    ['feature' => 'Taking payment', 'competitor' => 'Stripe or PayPal, on paid plans', 'es' => 'On Pro, no platform fee'],
                    ['feature' => 'QR ticket and door scan', 'competitor' => false, 'es' => 'Scan free, live dashboard on Pro'],
                    ['feature' => 'Quick question on the event page', 'competitor' => false, 'es' => 'Event polls, on Pro'],
                    ['feature' => 'Getting results out', 'competitor' => 'CSV, XLS, PDF, PPT, SPSS', 'es' => 'CSV, API and webhook, on Pro'],
                ],
                'tool_strengths' => [
                    'Question skip logic and page logic that route each respondent by what they answered',
                    'A Net Promoter Score question that sorts answers into Detractors, Passives and Promoters for you',
                    'Email invitation collectors that record one response per address and can remind the people who have not answered',
                    'Exports to CSV, XLS, PDF, PPT and SPSS for a report or a board pack',
                ],
                'keep_when' => [
                    'you need to learn something that takes fifteen questions: a member survey, a sponsor report, research for next season',
                    'the answers must be anonymous, which its Anonymous Responses setting handles collector by collector',
                    'you are surveying people who never booked: a mailing list, the neighbours, your staff',
                ],
                'pain_points' => [
                    'After the event you export the attendee list from wherever it lives, tidy it, upload it as contacts and write the invitation. By the time it goes out, the evening is four days old.',
                    'A web link dropped in the chat can be answered by people who were not there, and for a weekly event nothing ties an answer to the Tuesday it is about unless you add a question for it.',
                    'A registration survey has a response limit, not a room. It closes at the number you set, a few late responses can still slip in, and a cancellation does not reopen it.',
                    'Registrants get a thank-you page or a copy of their answers. On the night there is nothing for them to show and nothing to scan, so the door works from an export.',
                    'Paid registration puts the money in Stripe or PayPal and the answers in Analyze. A refund is made in the payment account, not in the survey.',
                    'Every event starts with a new survey and a new link, and last month\'s registrants stay in last month\'s results.',
                ],
                'gaps_lead' => 'A survey tool sees the questionnaire. It does not see the booking, the date or the door, and that is where the exporting comes from.',
                'gaps_close' => 'As a way to ask well-built questions and analyse the answers, SurveyMonkey goes far past anything on this page, and nothing here says otherwise.',
                'today' => [
                    'title' => 'One event, two surveys and the gap between',
                    'intro' => 'An evening course or a conference day run on SurveyMonkey has a survey in front of it and a survey behind it. This is the full loop.',
                    'steps' => [
                        ['title' => 'Build the registration survey', 'description' => 'You start from an event registration template, add questions for session choice and dietary needs, and use skip logic so only the people who pick the dinner see the menu question.'],
                        ['title' => 'Set up the collector', 'description' => 'You create a web link collector and give it a cutoff date and a response limit to match the room. On a paid plan you can add a payment step that sends the fee to your own Stripe or PayPal account.'],
                        ['title' => 'Turn responses into a guest list', 'description' => 'Registrations arrive as responses in Analyze. You export them to a spreadsheet, send the joining details from your own email and print the sheet for the door.'],
                        ['title' => 'Run the event from the export', 'description' => 'Whatever changes after the export is yours to track: the person who cancels by email, the colleague added by phone, the walk-in. The survey knows none of it.'],
                        ['title' => 'Send the feedback survey', 'description' => 'The next morning you copy the last feedback survey, change the event name, upload the attendee addresses to an email invitation collector and send. One automated reminder can follow for those who have not answered.'],
                        ['title' => 'Read the results', 'description' => 'Analyze gives you a chart per question and an export. Linking a low score to what that person booked, or comparing this month with last, means matching addresses across two surveys and a spreadsheet.'],
                    ],
                    'outro' => 'The surveys are the quick part. The slow part is carrying the list of people from the first survey to the door, and from the door to the second survey, by export, every time.',
                ],
                'native_lead' => 'Here the booking is the record: registration creates it, the door scans it, and the feedback request is addressed to it.',
                'es_solutions' => [
                    ['title' => 'Feedback sent to the people who booked', 'description' => 'On Pro, once an event date has ended, everyone who held a booking for it is emailed a private link: a rating from one to five, which is required, and a comment of up to 2,000 characters, which is not. You choose the delay, from 1 to 48 hours, and there is no list to upload. On eventschedule.com the request goes out through your schedule\'s own email settings.', 'icon' => 'chart', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'One answer per booking, tied to its date', 'description' => 'The link belongs to one booking, so nobody outside the event can answer and nobody answers twice. On a weekly event each date collects its own answers. Read them on the Feedback tab under an average and a response rate, export them as CSV, or receive each one by webhook or API. All on Pro.', 'icon' => 'mail', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'Registration without building a survey', 'description' => 'Switch an event to Free registration and its page takes sign-ups with a name and an email, a Registration Limit per date and a waitlist when it fills. That is unlimited on the free plan. Your own questions, such as session choice or dietary needs, are custom fields on Pro.', 'icon' => 'ticket', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'A code to scan, not a row to find', 'description' => 'Each registration or ticket is confirmed by email with a QR code. At the door a team member scans it from a phone browser, free on every plan, and a second scan of the same code warns them. The live check-in dashboard is on Pro.', 'icon' => 'qr', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'A poll for the one quick question', 'description' => 'On Pro an event can carry up to five polls of two to ten choices each. Signed-in guests mark one choice and see the count once they have voted. The poll sits on the event page, so there is no second link to send. It is a vote, not a survey: one question and a short list of choices.', 'icon' => 'globe', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'Payment and refunds on one page', 'description' => 'On Pro, priced tickets are paid during booking into your own Stripe, PayPal or other connected account, with no platform fee from Event Schedule on top of the processor\'s own. A Stripe, PayPal or Razorpay sale is refunded from the Sales page, in full or in part.', 'icon' => 'dollar', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'Move the two jobs that depend on knowing who booked: taking the sign-up and asking how it went. Leave the research surveys where they are.',
                    'points' => [
                        'Sign-ups, with a place count per date and a waitlist',
                        'The guest list, as bookings with QR codes instead of an export',
                        'The post-event request, sent to that date\'s bookings with no list to upload, on Pro',
                        'An average rating and a response rate without building a report, on Pro',
                        'Payment for priced places, on Pro',
                    ],
                ],
                'switch_lead' => 'Start with the next event\'s sign-up, then let its feedback request send itself.',
                'switch_steps' => [
                    ['title' => 'Export what you want to keep', 'description' => 'In Analyze, export past results as CSV or XLS, and as PDF if you report to a board. Event Schedule does not import survey responses, so those files are your archive.'],
                    ['title' => 'Put the next event on a page', 'description' => 'Create a schedule, add the event and choose Free registration or tickets. Recreate the registration questions you really use as custom fields on Pro. Then close the old collector and share the event link in its place.'],
                    ['title' => 'Switch on feedback before the night', 'description' => 'On Pro, save your schedule\'s email settings, turn on Feedback under the schedule\'s Engagement settings, pick the delay and send yourself the test email. Tell your regulars the question is now a rating and an optional comment.'],
                ],
                'faq' => [
                    ['question' => 'Can Event Schedule replace my post-event SurveyMonkey survey?', 'answer' => 'It replaces the short one. On Pro, each person who booked is emailed after the event for a one-to-five rating and an optional comment, and the answer is tied to that event date. It does not replace a questionnaire: there are no extra feedback questions, no skip logic and no NPS calculation. If your post-event survey is twelve questions for a funder, keep sending it from SurveyMonkey.'],
                    ['question' => 'Who receives the feedback request, and when?', 'answer' => 'Everyone who holds a paid or free booking for that date, once per booking, so a person who booked six seats is asked once. It goes out after the date has ended plus a delay you choose from 1, 2, 6, 12, 24 or 48 hours, worked out in your schedule\'s timezone. Bookings refunded in full, passes and followers are not asked.'],
                    ['question' => 'Is the feedback anonymous?', 'answer' => 'No. Each answer is tied to a booking, so you see the attendee\'s name and email beside the rating. If you choose to publish reviews on the event page, only first names are shown, and attendees are told so on the form. For anonymous answers, SurveyMonkey\'s Anonymous Responses option is the right tool.'],
                    ['question' => 'Can I take event registrations here instead of a registration survey?', 'answer' => 'For most events, and for free ones at no cost. A registration takes a name, an email and optionally a phone number, counts against a limit per date, joins a waitlist when the date is full and is confirmed with a QR code. Extra questions are custom fields on Pro. What you give up is skip logic.'],
                    ['question' => 'What does SurveyMonkey still do better, and can I use both?', 'answer' => 'Survey design and analysis: skip logic, a wide range of question types, an NPS question that scores itself, anonymous collectors and exports to PDF, PPT and SPSS are beyond what Event Schedule attempts. The two work side by side. Take the booking and the quick rating in Event Schedule, and send a SurveyMonkey link once or twice a year for the long questions.'],
                    ['question' => 'How much does Event Schedule cost for this?', 'answer' => 'Free registration, its waitlist, confirmation emails and door scanning are on the free plan at '.plan_price(0).'. Feedback, polls, custom fields and priced tickets are on Pro at '.plan_price(self::planPrice()).' a month, and nothing is charged per response. Whether that replaces a SurveyMonkey plan depends on whether you still need one for research surveys.'],
                    ['question' => 'Can I import my old survey results or registrant lists?', 'answer' => 'Survey results stay as exports; there is nothing here to import them into. A registrant list is different: on Pro, the attendee import takes a CSV of up to 5,000 rows and adds each person to an event that uses ticket types, a free ticket type included. It does not import into a Free registration event. Past events can stay in SurveyMonkey as a record while the next one starts on its own page.'],
                ],
                'cross_links' => [
                    ['name' => 'Google Forms', 'route' => 'marketing.replace_google_forms', 'description' => 'The same sign-up problem, with a linked Sheet instead of Analyze.'],
                    ['name' => 'Doodle', 'route' => 'marketing.replace_doodle', 'description' => 'For the poll that picks the date before any of this starts.'],
                    ['name' => 'Google Sheets', 'route' => 'marketing.replace_google_sheets', 'description' => 'Where the exported registrant list usually ends up.'],
                ],
                'related_features' => [
                    ['name' => 'Ticketing', 'route' => 'marketing.ticketing', 'description' => 'Priced tickets and refunds from one Sales page, on Pro.'],
                    ['name' => 'Custom Fields', 'route' => 'marketing.custom_fields', 'description' => 'The registration questions you used to ask in a survey, on Pro.'],
                    ['name' => 'Feedback', 'route' => 'marketing.feedback', 'description' => 'A rating and a comment from each booking after the event, on Pro.'],
                ],
            ],
        ];
    }

    private static function doodle(): array
    {
        return [
            'doodle' => [
                'name' => 'Doodle',
                'tagline' => 'Doodle finds the date. This is for everything that comes after the date is booked.',
                'meta_title' => 'Replace Doodle for Event Scheduling | Event Schedule',
                'description' => 'What happens after a Doodle poll picks the date: the announcement, the headcount, the reminders and the door, and which of those an event page handles.',
                'keywords' => 'Doodle alternative for events, Doodle replacement, event scheduling poll, event date scheduling',
                'audience_hint' => 'For clubs, bands, classes and committees that poll for a date and then run the event from a chat thread.',
                'about' => 'Doodle is a scheduling tool best known for the group poll: you propose times, share one link, people mark the ones that suit them without creating an account, and you book the winner. It also has a Booking Page and 1:1s for appointments, and Sign-up Sheets for sessions with a seat limit. Organizers use the poll to settle a date for a rehearsal, a board meeting or a reunion, and the sign-up sheet as a light registration list.',
                'pricing_note' => 'Doodle charges $7+/month per user for its Pro plan. Event Schedule is free for unlimited events with a public schedule. Free registration is unlimited, and selling paid tickets is on Pro at '.plan_price(self::planPrice()).'/month, and nothing here is priced per user.',
                'competitor_price' => 'From $7+/mo per user',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'Poll invitees for a date', 'competitor' => true, 'es' => 'No availability poll'],
                    ['feature' => 'Event page with details, map and image', 'competitor' => 'A poll or sheet link', 'es' => true],
                    ['feature' => 'Sign-ups with a place limit', 'competitor' => 'Sign-up Sheets, per session', 'es' => 'Free registration, per date'],
                    ['feature' => 'Paid tickets for an event', 'competitor' => 'Payments on Booking Page only', 'es' => 'On Pro, no platform fee'],
                    ['feature' => 'QR code and door scan', 'competitor' => false, 'es' => 'Free scan from a phone browser'],
                    ['feature' => 'Recurring events', 'competitor' => 'Not created directly', 'es' => 'Weekly, monthly and more'],
                    ['feature' => 'Your own calendar', 'competitor' => 'Adds the booked time', 'es' => 'Two-way Google, Outlook, CalDAV'],
                    ['feature' => 'Getting the date into other calendars', 'competitor' => 'Invite to those who responded', 'es' => 'Add to Calendar and a live feed'],
                    ['feature' => 'Reminder before the event', 'competitor' => 'For sign-up sheet participants', 'es' => 'For everyone registered'],
                    ['feature' => 'Booking a time slot with you', 'competitor' => 'Booking Page and 1:1', 'es' => 'One appointment type free, more on Pro'],
                ],
                'tool_strengths' => [
                    'One link to share, and participants vote without creating an account',
                    'A booked time goes into your connected calendar, and Doodle uses that calendar to keep you from being double-booked',
                    'Calendar invites go to everyone who responded as soon as you book the time',
                    'Sign-up Sheets cover several sessions with a seat limit on each',
                ],
                'keep_when' => [
                    'the date is still open and depends on eight particular people being free',
                    'you are arranging meetings and not events: interviews, a committee, a call across time zones',
                    'a sign-up sheet with a few sessions and a seat count is all the registration you need',
                ],
                'pain_points' => [
                    'The poll closes with a winner and the organizing moves to a chat thread: where, what to bring, who is in. People who never voted are not told the final time.',
                    'A poll asks the people you invited whether they can make it. It gives the public nothing to find, share or sign up on.',
                    'A weekly class or a monthly meetup needs no vote after the first one, and Doodle does not create recurring meetings directly, so the repeat lives in a calendar invite.',
                    'A sign-up sheet gives you names against sessions. On the night that is a list to print, with nothing for a guest to show and nothing to scan.',
                    'If the evening costs money, the poll has no way to take it. Payment goes by bank transfer or cash and is tracked in the same chat.',
                    'Next month the same people get a new link, and anyone who has joined since has to be found and added.',
                ],
                'gaps_lead' => 'Doodle answers one question, when, for a known set of people. An event raises the next five.',
                'gaps_close' => 'Picking a time among busy people is a real problem and Doodle handles it well. It was never meant to be the event\'s home.',
                'today' => [
                    'title' => 'An event on Doodle, from poll to the day',
                    'intro' => 'Take a choir\'s summer concert or a club\'s annual dinner. The date is the first decision, and Doodle is where it gets made.',
                    'steps' => [
                        ['title' => 'Propose the dates', 'description' => 'You create a group poll, add four or five candidate evenings and copy the link. Sharing that link is how people are invited, so it goes to the email list and into the chat.'],
                        ['title' => 'Chase the votes', 'description' => 'Answers come in over a week. You nudge the ones who have not voted, or on a paid plan let automatic reminders do it, and watch for the evening most people can make.'],
                        ['title' => 'Book the winner', 'description' => 'You pick the final time. Doodle adds it to your connected calendar and sends invites to the people who responded. Anyone who did not vote hears nothing, so you write to them yourself.'],
                        ['title' => 'Announce it somewhere else', 'description' => 'The poll was for the members. The audience still needs somewhere to read the date, the venue and the programme, so you make a social post, a page on the website or an email.'],
                        ['title' => 'Collect who is coming', 'description' => 'For numbers you open a second thing: a Doodle sign-up sheet with a seat limit, a form, or a count of replies to an email. Money, if there is any, is collected separately.'],
                        ['title' => 'Hold the event', 'description' => 'On the day you work from a printed list of names. Afterwards the poll, the sheet and the thread are finished, and next year starts with a new link.'],
                    ],
                    'outro' => 'The poll took one link and a few days. Everything after it, the announcement, the headcount, the money and the door, was put together by hand from other tools.',
                ],
                'native_lead' => 'Once the date exists, it goes on a page that takes the sign-ups, sends the reminders and feeds everyone\'s calendar.',
                'es_solutions' => [
                    ['title' => 'A page for the date you picked', 'description' => 'Add the event to your schedule and it has its own address with the time, the venue map, the description and an image. Your schedule page lists every upcoming date, so members and the public look in one place. Events are unlimited on the free plan.', 'icon' => 'globe', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'RSVPs with a headcount', 'description' => 'Free registration puts a Register button on the event page, with a limit per date and a waitlist when it fills. Each person gets a confirmation with a QR code and, once you switch reminders on, a reminder before the event. That is all on the free plan. A ticket with a price needs Pro and is paid into your own payment account, with no platform fee.', 'icon' => 'ticket', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'Dates that repeat without a new poll', 'description' => 'A rehearsal every Tuesday or a meetup on the second Thursday is one recurring event: daily, weekly on chosen days, every few weeks, monthly by date or by weekday, or yearly, with single dates added or skipped. Each date takes its own registrations. Free on every plan.', 'icon' => 'calendar', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'Into every calendar, voters or not', 'description' => 'Each event page has an Add to Calendar menu, and your schedule has a live calendar feed. Someone who subscribes once sees each new date appear and a moved date update itself, without giving an email address. Your own Google, Outlook or CalDAV calendar syncs both ways.', 'icon' => 'calendar', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'A list that hears about the next one', 'description' => 'Visitors can follow your schedule or leave an email address. Confirmed subscribers get an automatic digest when you publish new events, so next month does not begin with collecting addresses. Newsletters you write to that list draw on a monthly allowance of emails, each recipient counting as one: 10 on Free, 100 on Pro, 1,000 on Enterprise.', 'icon' => 'mail', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'Bookable slots, if that is what you polled for', 'description' => 'If your Doodle was a Booking Page for lessons or consultations, appointment booking covers it: you set weekly hours and guests pick an open time on a public page. The free plan includes one appointment type, which cannot carry a price, and on eventschedule.com its emails need the schedule\'s own email settings. More types, paid bookings and rules such as buffers need Pro.', 'icon' => 'clipboard', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'Nothing here picks a date among busy people. What moves is the part of the job that starts once the date is known, and the events that never needed a poll.',
                    'points' => [
                        'The announcement: one event page instead of a message in three places',
                        'The headcount: registrations with a limit per date instead of a sign-up sheet',
                        'The calendar entry: an Add to Calendar menu and a feed that reach people who never voted',
                        'The repeat dates: one recurring event instead of a link per month',
                        'The door: a QR code scanned from a phone browser',
                    ],
                ],
                'switch_lead' => 'Keep your Doodle account for the next undecided date. Move what is already decided.',
                'switch_steps' => [
                    ['title' => 'Copy the booked dates across', 'description' => 'Open your finished polls and sign-up sheets and note the final dates, then add each one as an event on a new schedule. If Doodle booked them into your Google Calendar, the import page can read that calendar and offer its coming events as a list to add.'],
                    ['title' => 'Turn the sign-up sheet into registration', 'description' => 'For each event that needs numbers, choose Free registration and set the Registration Limit to the seat count the sheet had. People already on the sheet register again from the new link.'],
                    ['title' => 'Send one last message to the poll\'s audience', 'description' => 'Post the schedule address where the poll link used to go, and ask people to subscribe to the calendar feed or leave their email on the page. From then on a new date reaches them without a new link.'],
                ],
                'faq' => [
                    ['question' => 'Can Event Schedule run a date poll like Doodle?', 'answer' => 'No, it has no availability poll where invitees mark the times that suit them. The nearest thing is an event poll, on Pro: a question with two to ten choices on an existing event\'s page, which signed-in guests answer once. That suits asking regulars which of two dates they prefer for the next session, not finding a free evening among ten busy people.'],
                    ['question' => 'So when would I use it, and can I keep Doodle alongside?', 'answer' => 'Use it when the date is already set, or was never in question. A public concert, a weekly class or a monthly meetup is announced, not voted on, and needs a page, sign-ups and reminders more than a poll. Keeping Doodle for the one decision and Event Schedule for everything after it is a sensible split.'],
                    ['question' => 'Does it replace Doodle\'s Sign-up Sheets and Booking Page?', 'answer' => 'Sign-up sheets for events, in most cases: free registration gives each date a limit, a waitlist, a QR confirmation and a reminder on the free plan. A sheet of thirty short slots on one evening maps less neatly, since each session would be its own event. For bookable time slots there is appointment booking: one appointment type on the free plan, more types, paid bookings and scheduling rules on Pro, with its emails sent through your schedule\'s own email settings on eventschedule.com.'],
                    ['question' => 'Can my team mark when they are unavailable?', 'answer' => 'Only as whole days away. On Enterprise, each member of an event schedule\'s team, viewers included, can mark the whole days they are not free, and everyone on the team sees those days on the schedule\'s calendar. It is a private note with no times and no voting, so it tells a band who is away in August and does not find the evening everyone is free.'],
                    ['question' => 'What does Doodle still do better?', 'answer' => 'Finding a time. The group poll, voting without an account, scheduling that checks your calendar and invites to everyone who responded are its core, and Event Schedule does not attempt them. Keep Doodle for meetings and for any date that depends on particular people.'],
                    ['question' => 'What does Event Schedule cost for a club or a class?', 'answer' => 'A schedule, unlimited events, free registration, reminders, calendar sync and the calendar feed are on the free plan at '.plan_price(0).'. Pro at '.plan_price(self::planPrice()).' a month adds priced tickets, event polls and more appointment types. Enterprise at '.plan_price(self::planPrice(true)).' a month adds up to five team members and availability marking.'],
                    ['question' => 'How do I move my existing Doodle polls?', 'answer' => 'You move their results, not the polls. Add each booked date as an event, or import the dates from the Google Calendar they were booked into, and set each sign-up sheet\'s seat count as a Registration Limit. Old polls can stay in Doodle as a record.'],
                ],
                'cross_links' => [
                    ['name' => 'Calendly', 'route' => 'marketing.replace_calendly', 'description' => 'For time slots people book with you, one at a time.'],
                    ['name' => 'Google Forms', 'route' => 'marketing.replace_google_forms', 'description' => 'If your headcount after the poll is a form.'],
                    ['name' => 'Google Sheets', 'route' => 'marketing.replace_google_sheets', 'description' => 'If the list of who is coming lives in a spreadsheet.'],
                ],
                'related_features' => [
                    ['name' => 'Calendar Sync', 'route' => 'marketing.calendar_sync', 'description' => 'Two-way sync with Google, Outlook and CalDAV calendars.'],
                    ['name' => 'Polls', 'route' => 'marketing.polls', 'description' => 'A question with a short list of choices on an event page, on Pro.'],
                    ['name' => 'Recurring Events', 'route' => 'marketing.recurring_events', 'description' => 'One event for every Tuesday, with dates you can skip or add.'],
                ],
            ],
        ];
    }

    private static function qrCodeGenerators(): array
    {
        return [
            'qr-code-generators' => [
                'name' => 'QR Code Generators',
                'short_name' => 'QR Code',
                'plural' => true,
                'stay_name' => 'a plain QR generator',
                'tagline' => 'A generated QR code opens a web address for anyone who scans it. A ticket code belongs to one order and is checked at the door.',
                'meta_title' => 'Replace QR Code Generators for Check-in | Event Schedule',
                'description' => 'What a QR code generator can and cannot do for an event poster or a ticket, how a door is run with one, and what a code per order changes.',
                'keywords' => 'QR code alternative for events, QR code generator replacement, event QR code, QR code check-in',
                'audience_hint' => 'For organizers who put a QR code on the poster and are wondering whether the same trick can work as a ticket.',
                'about' => 'A QR code generator turns a piece of text, usually a web address, into a square image you can print. A static code holds the address in its own pattern, so it cannot be edited once made and keeps working for as long as the address does. A dynamic code holds a short redirect address run by the generator, which lets you change the destination later and count scans. Organizers put them on posters and flyers, and some try to use them as tickets.',
                'pricing_note' => 'Many QR generators charge $5 to $15/month for dynamic QR codes. Event Schedule puts a QR code on every ticket and free registration, and scanning them at the door is free on every plan, including tickets you sold before. Pro at '.plan_price(self::planPrice()).'/month adds the live check-in dashboard.',
                'competitor_price' => '$5 to $15/mo',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'A code on a poster that opens a page', 'competitor' => true, 'es' => 'Schedule code, free'],
                    ['feature' => 'A different code for each order', 'competitor' => 'If you supply each value', 'es' => 'Issued with the order'],
                    ['feature' => 'Sends the code to the guest', 'competitor' => false, 'es' => 'In the confirmation email'],
                    ['feature' => 'Knows a code was already used', 'competitor' => false, 'es' => true],
                    ['feature' => 'Checks the order is paid and for this date', 'competitor' => false, 'es' => true],
                    ['feature' => 'Refuses a refunded or cancelled order', 'competitor' => false, 'es' => true],
                    ['feature' => 'What door staff scan with', 'competitor' => 'The phone camera', 'es' => 'A page in the phone browser'],
                    ['feature' => 'A count of scans', 'competitor' => 'Dynamic codes', 'es' => 'Live by ticket type, on Pro'],
                    ['feature' => 'Change the destination after printing', 'competitor' => 'Dynamic codes', 'es' => 'Edit the page behind it'],
                    ['feature' => 'Colours and a logo in the code', 'competitor' => 'On many generators', 'es' => 'Plain image only'],
                ],
                'tool_strengths' => [
                    'A static code needs nothing behind it: it has no expiry date and works for as long as the address it holds is online',
                    'It is general purpose, so the same tool covers a menu, a sign-up form and a poster that opens your event page',
                    'A dynamic code can be pointed somewhere new after the poster is printed, and reports how often it was scanned',
                    'Many generators let you set colours and place a logo in the code for print',
                ],
                'keep_when' => [
                    'the code only has to open a page: a poster, a table card, the last slide of a talk',
                    'you want a styled code with your logo and colours, which Event Schedule does not make',
                    'the event is open to all, and nobody is counted or turned away at the door',
                ],
                'pain_points' => [
                    'You make one code and print it on every ticket. At the door it scans, and so does the copy a guest forwarded to four friends, because the code only holds an address.',
                    'To make tickets unique you generate a code per guest, name the files and attach each to the right email. At forty guests that is an evening, and one swapped file sends a stranger someone else\'s ticket.',
                    'The volunteer on the door scans a code with the phone camera and a web page opens. Nothing says whether this person paid, and nothing is written down, so the second scan looks exactly like the first.',
                    'Two doors, two volunteers, one printed list. Both tick off the same forwarded ticket a minute apart, and neither can know.',
                    'A guest was refunded on Tuesday. Their code still scans on Saturday, because a printed pattern cannot be told about a refund.',
                    'The dynamic code on five hundred posters runs through the generator\'s redirect. If that redirect stops working, the posters lead nowhere.',
                ],
                'gaps_lead' => 'A QR code is a way of writing an address so that a camera can read it. A ticket needs something a picture cannot hold: a record of whether it has been used.',
                'gaps_close' => 'A generator does what it says, and for a poster that is all you need. Being a ticket was never its job.',
                'today' => [
                    'title' => 'A door run on generated QR codes',
                    'intro' => 'There are two versions of this job. The code on the poster works. The code as a ticket is where the evenings go.',
                    'steps' => [
                        ['title' => 'Make the poster code', 'description' => 'Paste the address of your event page or sign-up form into a generator and download the image. A static code is fixed from that moment, so a typo in the address means a new code and a reprint.'],
                        ['title' => 'Take sign-ups somewhere else', 'description' => 'The code only opens a page. Names and payments are collected by a form, a payment link or a ticketing site, and the generator never learns who signed up.'],
                        ['title' => 'Decide what the ticket code holds', 'description' => 'Either every guest gets the same code, which proves nothing, or you invent a value per guest, such as an order number, and make a code for each. Some generators take a spreadsheet and produce them in bulk.'],
                        ['title' => 'Send each guest their code', 'description' => 'The right image goes into the right email, by mail merge or by hand. When a guest loses theirs, you find the file and send it again.'],
                        ['title' => 'Scan at the door with the camera', 'description' => 'A phone camera reads the code and shows its value or opens its link. A person then finds that value on the list and marks it used, because the camera checks nothing.'],
                        ['title' => 'Reconcile the next morning', 'description' => 'Attendance is whatever was ticked on the sheet. Duplicates, refunds and people who paid at the door are sorted out from memory.'],
                    ],
                    'outro' => 'The generator finished its part in step one. Everything after that is a verification system built by hand from a spreadsheet, a mail merge and a volunteer\'s eyesight.',
                ],
                'native_lead' => 'Here the code is issued with the order, and the record behind it decides who gets in.',
                'es_solutions' => [
                    ['title' => 'A code issued with every order', 'description' => 'When someone registers or buys, the confirmation email and their ticket page carry a QR code that belongs to that order alone. Free registrations get one too, on every plan. Nobody generates, names or attaches a file.', 'icon' => 'qr', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'A scanner that checks, not only reads', 'description' => 'Open Scan Ticket on a phone and point the camera. The answer comes back green, amber or red with the name on the order; the first scan admits, and a second says already checked in and when. Free on every plan. It is a page in the browser, not an app, and each scan needs a connection.', 'icon' => 'ticket', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'Refunds and wrong nights are caught', 'description' => 'The scanner asks the server whether the order is paid, for this event and for tonight. A cancelled or refunded order is refused, and a ticket for another date stops in amber so that a person decides.', 'icon' => 'dollar', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'A running count, on Pro', 'description' => 'The check-in dashboard shows how many people are in, broken down by ticket type, and finds a guest by name or email. That dashboard is the Pro part of check-in. Scanning itself has no plan attached.', 'icon' => 'chart', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'The poster code is covered too', 'description' => 'Each schedule has a QR code to download on every plan, which opens the schedule with its sign-up form ready, and the events graphic prints a code on each flyer that leads to that event\'s page. They are plain codes. For one with your logo in it, a generator is still the right tool.', 'icon' => 'globe', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'Guest lists and comps get codes', 'description' => 'On Pro, import a guest list from a CSV file or type it in, up to 5,000 rows at a time, and each person can be emailed a confirmation with a code of their own. Tickets with a price are also on Pro, with no platform fee; the payment processor charges its own.', 'icon' => 'mail', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'Nothing you made in a generator has to be thrown away. The poster code keeps pointing where it points. What changes is that the ticket stops being a picture you made and becomes a record the door can ask.',
                    'points' => [
                        'The poster code: keep it if the address behind it still leads somewhere useful, or make a new one for the event page',
                        'Your guest list, typed in or imported from CSV on Pro, with a code for each row',
                        'The door: the same phones, opening a scanner page in place of the camera app',
                        'The tally: checked in or not is recorded per order at the moment of the scan',
                        'Free sign-ups, which get a code and a place on the list on every plan',
                    ],
                ],
                'switch_lead' => 'Start with the next event that has a door.',
                'switch_steps' => [
                    ['title' => 'Put the event on a schedule', 'description' => 'Create the event and turn on free registration with a limit, or ticket types with a price on Pro. From then on, every sign-up is emailed a code of its own.'],
                    ['title' => 'Repoint or reprint the poster code', 'description' => 'A dynamic code can be edited in your generator to open the new event page. A static one cannot, so keep the old page online with a link across, or make a new code from the event address for the next print run.'],
                    ['title' => 'Rehearse the door once', 'description' => 'Register yourself, sign in on the door phone, open Sales and tap Scan Ticket where the door will be. Check there is signal or wifi, and tell guests that the code in their confirmation email is the ticket.'],
                ],
                'faq' => [
                    ['question' => 'Can I use a free QR code generator to make event tickets?', 'answer' => 'You can make the codes, but not the check. A generator hands you an image; knowing that a code belongs to a paid order and has not been used takes a record that every scan is compared with. Without one, a screenshot of a single ticket admits as many people as receive it.'],
                    ['question' => 'What is the difference between a QR code on a poster and a QR code on a ticket?', 'answer' => 'A poster code is the same for everyone and opens a page. A ticket code belongs to one order and is looked up when scanned: is it paid, is it for this event and date, has it been used. The first is a link, and the second is a key to a record.'],
                    ['question' => 'Do I still need a QR code generator if I use Event Schedule?', 'answer' => 'Not for tickets, since a code is issued with each registration or sale. For print you may still want one. Event Schedule gives each schedule a plain QR image to download, and a generator is the better tool for a code in your colours with a logo, or one that points at something other than your schedule.'],
                    ['question' => 'What does scanning tickets cost?', 'answer' => 'Scanning tickets and free registrations at the door is on the Free plan, at '.plan_price(0).'. Putting a price on a ticket, the live check-in dashboard and importing a guest list are on Pro at '.plan_price(self::planPrice()).' a month. No platform fee is taken on ticket sales on any plan; the payment processor still charges its own fee.'],
                    ['question' => 'Do door staff need an app or a scanner gun?', 'answer' => 'Neither: the scanner is a page in the phone browser that uses the camera. It needs a connection for every scan, because each one is checked against a single shared record, and there is no offline mode. Door staff with a sign-in of their own are team members, which is Enterprise, up to five people.'],
                    ['question' => 'What happens when someone shows a screenshot of another person\'s ticket?', 'answer' => 'The first scan of that code admits the order. The next scan, from any phone at any door, shows already checked in with the time of the first one, and the person on the door decides what to do. A screenshot is fine for the real guest, and it opens with no signal.'],
                    ['question' => 'I already sent out codes from a generator. Can I move those guests across?', 'answer' => 'The old codes cannot be brought in, because they are images with no order behind them. The guests can: on Pro, import the list from CSV onto an event with ticket types, with Send Email on, and each person imported as paid receives a confirmation with a code that scans. Tell them the new email replaces the old one.'],
                ],
                'cross_links' => [
                    ['name' => 'Canva', 'route' => 'marketing.replace_canva', 'description' => 'The flyer the code gets printed on.'],
                    ['name' => 'Google Forms', 'route' => 'marketing.replace_google_forms', 'description' => 'The sign-up form the poster code usually opens.'],
                    ['name' => 'Google Sheets', 'route' => 'marketing.replace_google_sheets', 'description' => 'The list that gets ticked at the door.'],
                ],
                'related_features' => [
                    ['name' => 'Ticketing', 'route' => 'marketing.ticketing', 'description' => 'A QR code on every ticket, with no platform fee on sales.'],
                    ['name' => 'Check-in', 'route' => 'marketing.check_in', 'description' => 'How to staff and run the door; scanning is free, the live dashboard is Pro.'],
                    ['name' => 'Event Graphics', 'route' => 'marketing.event_graphics', 'description' => 'A shareable image of your upcoming events, on every plan.'],
                ],
            ],
        ];
    }

    private static function squarespace(): array
    {
        return [
            'squarespace' => [
                'name' => 'Squarespace',
                'tagline' => 'Keep the website. Move the events off hand-built calendar entries and onto a schedule that repeats, takes sign-ups and sells tickets.',
                'meta_title' => 'Replace Squarespace for Event Pages | Event Schedule',
                'description' => 'How events are run on a Squarespace calendar page, where the copying and ticket workarounds begin, and how a schedule embeds in the same site.',
                'keywords' => 'Squarespace alternative for events, Squarespace replacement, event website builder, event landing page',
                'audience_hint' => 'For venues, studios and bands whose site is on Squarespace and whose events are entered one by one on a calendar page.',
                'about' => 'Squarespace is a website builder. Its calendar page, called an events page on version 7.0 sites, shows events as a list or a month, and each event has a title, a start and end time, a location with a map pin, an excerpt and a featured image. Organizers use it as the What\'s On page of their site and add registration with a form, a service product or an outside ticketing service.',
                'pricing_note' => 'Squarespace costs $16+/month for a basic site, plus extra for third-party ticketing. Event Schedule is free for event pages. Free registration is unlimited, and selling paid tickets is on Pro at '.plan_price(self::planPrice()).'/month, with zero platform fees.',
                'competitor_price' => 'From $16+/mo',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'A page per event with date, place and map', 'competitor' => true, 'es' => true],
                    ['feature' => 'Repeating events', 'competitor' => 'Duplicate each date', 'es' => 'One series'],
                    ['feature' => 'Free sign-up counted against a limit', 'competitor' => 'A form you add', 'es' => 'Free, limit per date'],
                    ['feature' => 'Tickets with a price', 'competitor' => 'Service product, Tock or Eventbrite', 'es' => 'On Pro'],
                    ['feature' => 'A ticket scanned at the door', 'competitor' => 'Only via an outside service', 'es' => 'Free scanning'],
                    ['feature' => 'Add to calendar links', 'competitor' => 'Google and iCal', 'es' => true],
                    ['feature' => 'Sits inside your Squarespace site', 'competitor' => 'Native', 'es' => 'Embed in a Code block'],
                    ['feature' => 'Block-by-block page design', 'competitor' => true, 'es' => 'Colours and fonts; CSS on Pro'],
                    ['feature' => 'The rest of the site: pages, blog, shop', 'competitor' => true, 'es' => 'Not a website builder'],
                    ['feature' => 'Events included in a site export', 'competitor' => false, 'es' => 'Calendar feed'],
                ],
                'tool_strengths' => [
                    'The whole site in one place: home page, about, blog, shop and events share one design and one navigation',
                    'Layout freedom: an event description is built from blocks, so it can hold a gallery, a video, a form or a product',
                    'Calendar and summary blocks that show upcoming events on the home page or any other page',
                    'Built-in commerce, so a workshop can be sold as a service product with its stock as the capacity',
                ],
                'keep_when' => [
                    'you host a handful of one-off events a year, and a title, a date and a paragraph is all each one needs',
                    'events are a small corner of a site that mainly sells products, shows a portfolio or runs a blog',
                    'you want every event page laid out by hand, differently each time',
                ],
                'pain_points' => [
                    'Your Thursday open mic runs every week. Calendar pages have no repeating events, so each Thursday is a duplicate you make and re-date by hand, and a new start time is an edit to every copy.',
                    'A workshop is sold as a service product with stock set to the number of places. That is a product to create beside every event, with a matching title and the date typed into its name.',
                    'The buyer of that product has a shop order, not a ticket. At the door you work down the orders list on a laptop, with nothing to scan.',
                    'For a ticketed show you send people to Eventbrite or Tock and list the event on the calendar page as well. Each event now lives in two systems, and a changed date has to be changed in both.',
                    'A free talk needs a headcount, so a form goes into the event description. The sign-ups arrive as form submissions, apart from the event, and someone has to keep count.',
                    'The day you want to move, the events are the part that stays behind: Squarespace\'s site export does not include calendar pages.',
                ],
                'gaps_lead' => 'A calendar page is a list of dated entries. It shows an event well and stops there: repeating it, counting places, issuing a ticket and checking it at the door fall to other blocks and other services.',
                'gaps_close' => 'Squarespace says as much in its own help pages, which send bookings to Acuity Scheduling and tickets to Tock or Eventbrite. It is a website builder doing what a website builder does.',
                'today' => [
                    'title' => 'Events on a Squarespace site, start to finish',
                    'intro' => 'Most Squarespace sites that list events are run the same way, by whoever also looks after everything else on the site.',
                    'steps' => [
                        ['title' => 'Add a calendar page', 'description' => 'It becomes the What\'s On page. You choose the list or the month view; on a version 7.0 site the same thing is called an events page.'],
                        ['title' => 'Enter each event', 'description' => 'Title, start and end time (an end time is required), the address, which drops a pin on a map, an excerpt and a featured image. The featured image is the thumbnail only, so the poster goes in a second time as an image block in the description.'],
                        ['title' => 'Duplicate for every repeat', 'description' => 'There is no repeating event. For a weekly class you open the event\'s menu, choose Duplicate and change the date, once for each week you want listed.'],
                        ['title' => 'Bolt on a way to sign up', 'description' => 'For a paid workshop, Squarespace\'s own guide is a service product per session, stock set to the number of places, and a product block in the event description. For ticketed events it points to Tock or Eventbrite, with a link from the event.'],
                        ['title' => 'Turn on the calendar links', 'description' => 'Show Export Links adds Google Calendar and iCal links to each event. Times are shown in the site\'s time zone.'],
                        ['title' => 'Run the night from a list', 'description' => 'Who is coming is a list of shop orders, form submissions or the other service\'s attendee report. Afterwards the event drops into past events, and the product behind it stays in the store until you take it down.'],
                    ],
                    'outro' => 'The page looks right, because Squarespace is good at pages. The event itself is spread over a calendar entry, a product or an outside ticket page, and whichever list you check names against.',
                ],
                'native_lead' => 'The site stays where it is. The events move to a schedule that sits inside it.',
                'es_solutions' => [
                    ['title' => 'An event page with nothing to assemble', 'description' => 'Enter the event once and its page has the flyer, the date and time, the venue with a map, add to calendar buttons and a register or buy button. Free on every plan. On the Free plan the public pages carry Event Schedule branding, which Pro removes.', 'icon' => 'globe', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'A weekly night is one event', 'description' => 'A recurring event repeats daily, weekly on chosen days, every few weeks, monthly or yearly, with single dates added or skipped. You edit the series, not fifty-two copies. Free on every plan.', 'icon' => 'calendar', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'Sign-ups and tickets on the event itself', 'description' => 'Free registration counts places against a limit for each date and is unlimited on every plan. Ticket types with a price are on Pro, paid into your own Stripe, PayPal or other connected account with no platform fee; the processor still charges its own. There is no product to keep in step with the event.', 'icon' => 'ticket', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'The calendar goes in a Code block', 'description' => 'Copy the Iframe Code from the Embed dialog and paste it into a Code block on your Squarespace page. On the Free plan the snippet carries a small Powered by Event Schedule line under the frame. It shows your live schedule, so a date you move is already right on the site. The calendar embed is free; the widget that sells tickets inside your page is on Pro. Which Squarespace plans allow an iframe in a Code block is Squarespace\'s decision, so check yours.', 'icon' => 'code', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'A ticket that scans', 'description' => 'Each registration and each ticket is emailed with a QR code of its own. A phone browser scans it at the door on any plan, and an order admits once. The live check-in dashboard is on Pro.', 'icon' => 'qr', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'Your look, within limits', 'description' => 'Colours, fonts, backgrounds and a header image are free. Custom CSS and removing Event Schedule branding are on Pro, and your own domain, such as events.yourdomain.com, is on Enterprise. It is not a page builder: there are no free-form layouts, and no blog or shop.', 'icon' => 'image', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'You are not replacing the website. You are replacing the calendar page and the workarounds hung off it, and leaving the home page, the blog and the shop exactly where they are.',
                    'points' => [
                        'Upcoming events, entered once each: paste the text or a link and the details are read for you, within a daily limit',
                        'Repeating events, which collapse from many duplicates into one series',
                        'Workshop places, which become registration or tickets on the event in place of a service product',
                        'The What\'s On page, which keeps its address and its spot in the navigation and now holds the embed',
                        'Email sign-ups, which can stay in Squarespace or be collected on the schedule as well',
                    ],
                ],
                'switch_lead' => 'Nothing imports from a calendar page, so move forward from the next date and leave the archive where it is.',
                'switch_steps' => [
                    ['title' => 'Re-enter what is coming up', 'description' => 'Squarespace\'s export leaves calendar pages out, so copy each upcoming event across by hand, or paste its page link into the import and check what was read. Make each repeating event once, as a series.'],
                    ['title' => 'Swap the calendar page for the embed', 'description' => 'On your What\'s On page, put a Code block holding the iframe tag from the Embed dialog where the event list was. Keep the page address and the navigation label, so links and search results still land there. The old calendar page can move to Not linked if you want to keep the archive.'],
                    ['title' => 'Retire the stand-ins', 'description' => 'Once their dates have passed, unpublish the service products that stood in for workshop places and remove the sign-up forms. Tell your list that sign-up now happens on the event page and that the confirmation email is the ticket.'],
                ],
                'faq' => [
                    ['question' => 'Can I keep my Squarespace site and move only the events?', 'answer' => 'That works. The site stays on Squarespace, and the calendar goes into a Code block as an iframe that shows your live schedule. A click on an event opens its page in a new tab, where people register or buy.'],
                    ['question' => 'Does Squarespace have recurring events?', 'answer' => 'Not on calendar pages: its help centre says repeating events are not supported and suggests duplicating an event instead. On Event Schedule a recurring event is one entry that repeats daily, weekly, monthly or yearly, with single dates added or skipped, on every plan.'],
                    ['question' => 'How do people sell event tickets on Squarespace today?', 'answer' => 'By one of two routes. For workshops, Squarespace\'s guide is a service product for each session, with stock as the capacity and a product block in the event description. For ticketed events it suggests Tock or Eventbrite, with the event promoted on a calendar page. Either way the ticket and the event are separate things to keep in step.'],
                    ['question' => 'Is Event Schedule a website builder?', 'answer' => 'No. It gives you a schedule page, a page for each event and a calendar you can embed, and that is the extent of it: no free-form pages, no blog, no shop. If you need a full site, keep Squarespace for that and use the schedule for the events part.'],
                    ['question' => 'What does it cost on top of a Squarespace plan?', 'answer' => 'If you keep the site it is an addition, not a swap. Event pages, the calendar embed, recurring events, free registration and door scanning are on the Free plan at '.plan_price(0).'. Tickets with a price, the ticket widget and pages without our branding are on Pro at '.plan_price(self::planPrice()).' a month, and a custom domain is on Enterprise at '.plan_price(self::planPrice(true)).' a month. No platform fee is taken on sales; your payment processor charges its own.'],
                    ['question' => 'What does Squarespace still do better?', 'answer' => 'Design, and everything that is not an event. You lay out each page block by block, and the events sit in the same navigation and style as the rest of the site. An embedded calendar is a frame whose height you set yourself, and it arrives in the schedule\'s own colours and fonts, which you match to the site by hand.'],
                    ['question' => 'Can my existing Squarespace events be imported?', 'answer' => 'There is no importer for a calendar page, and Squarespace\'s own site export does not include calendar pages. Upcoming events are entered again: paste an event\'s text or its link and the details are read for you, within a daily limit, then check them. Moving only the coming dates, and leaving past events on the old page, is the short route.'],
                ],
                'cross_links' => [
                    ['name' => 'Linktree', 'route' => 'marketing.replace_linktree', 'description' => 'The link in your bio, listing every date.'],
                    ['name' => 'Canva', 'route' => 'marketing.replace_canva', 'description' => 'The image you post for each week of events.'],
                    ['name' => 'Mailchimp', 'route' => 'marketing.replace_mailchimp', 'description' => 'The email that tells your list what is on.'],
                ],
                'related_features' => [
                    ['name' => 'Embed Calendar', 'route' => 'marketing.embed_calendar', 'description' => 'One iframe tag that puts your live calendar on a Squarespace page.'],
                    ['name' => 'Ticketing', 'route' => 'marketing.ticketing', 'description' => 'Ticket types with a price on Pro, with no platform fee.'],
                    ['name' => 'PayPal', 'route' => 'marketing.paypal', 'description' => 'Take ticket payments through your own PayPal account.'],
                ],
            ],
        ];
    }

    private static function notion(): array
    {
        return [
            'notion' => [
                'name' => 'Notion',
                'tagline' => 'A published Notion calendar shows people your events. Registering, paying and saving the date all happen somewhere else.',
                'meta_title' => 'Replace Notion for Event Planning | Event Schedule',
                'description' => 'What a published Notion events database can and cannot do for visitors, and how to move the public calendar while the planning stays put.',
                'keywords' => 'Notion alternative for events, Notion replacement, Notion event planning, event management workspace',
                'audience_hint' => 'For collectives, studios and communities whose public events page is a Notion database published to the web.',
                'about' => 'Notion is a workspace of pages and databases. Event people use it in two ways: privately, as the planning wiki, and publicly, as an events database with a calendar view that is published to the web and linked from a bio. This page is about the second use. The first is something Notion does well and Event Schedule does not do at all.',
                'pricing_note' => 'Notion Plus costs $10/month per user. Event Schedule is free for unlimited events and public pages. Free registration is unlimited on every plan, and selling paid tickets is on Pro at '.plan_price(self::planPrice()).'/month. Nothing is charged per user either way: a team of up to five is the Enterprise plan, not five seats.',
                'competitor_price' => 'From $10/mo per user',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'Public page listing your events', 'competitor' => 'Published database', 'es' => true],
                    ['feature' => 'Calendar and list views for visitors', 'competitor' => true, 'es' => true],
                    ['feature' => 'Sign-up that closes at a set number', 'competitor' => 'Form, closed by hand', 'es' => 'Free registration'],
                    ['feature' => 'Selling tickets', 'competitor' => false, 'es' => 'On Pro, zero platform fees'],
                    ['feature' => 'Visitors save an event to their calendar', 'competitor' => false, 'es' => 'Per event, or a live feed'],
                    ['feature' => 'Sync with Google, Outlook and CalDAV', 'competitor' => 'Dates stay in Notion Calendar', 'es' => 'Two-way'],
                    ['feature' => 'Repeating events', 'competitor' => 'Repeating template', 'es' => 'One event with a rule'],
                    ['feature' => 'Email when new events are published', 'competitor' => false, 'es' => 'Automatic digest'],
                    ['feature' => 'Docs, tasks and wikis around the event', 'competitor' => true, 'es' => 'Not a planning tool'],
                    ['feature' => 'Several editors', 'competitor' => true, 'es' => 'On Enterprise, up to 5'],
                ],
                'tool_strengths' => [
                    'One database shown as a table, a board, a timeline, a calendar, a list or a gallery, each view with filters of its own',
                    'Every event is a full page, so the running order, the rider and the budget can sit inside the event they belong to',
                    'Database templates that lay out a new event in one click, and can repeat daily, weekly, monthly or yearly',
                    'Publishing is a switch: Share, then Publish, and the page with its subpages is on the web and updates as you edit',
                ],
                'keep_when' => [
                    'the page is for your team or your members, and nobody has to register or pay',
                    'the events are one corner of a larger published site, such as a handbook or a community wiki, and belong inside it',
                    'what you need is the planning side: tasks, owners, documents and deadlines around the date',
                ],
                'pain_points' => [
                    'Someone opens your published calendar on a phone, finds Thursday\'s workshop and looks for the button. The event is a document, and the way to sign up is whichever link you remembered to paste into it.',
                    'A Notion form takes answers from anyone with the link, but it is either open or closed. Holding a class to twelve means watching the Responses view and setting access to No access yourself.',
                    'The dates in your database show up in Notion Calendar, for you. Notion\'s help says a database can be viewed there and not in Google or iCloud calendar, so a visitor who wants your event in theirs types it in.',
                    'You move the venue. The published page changes the moment you edit it, and nobody who read it last week is told.',
                    'Payment is a link to another service, kept in a URL property or the page body. Who has paid is known to that service and not to the row.',
                    'A weekly class built on a repeating template is a new row every week, so the series is as many separate pages as there have been weeks, each with a link of its own.',
                ],
                'gaps_lead' => 'Publishing a database makes it visible. It does not make it an events page, and the gap opens at the moment a visitor wants to do something.',
                'gaps_close' => 'Notion publishes documents and databases faithfully, which is all it says it does. Registration, tickets and calendars for the public are a different product.',
                'today' => [
                    'title' => 'A public events page on Notion, start to finish',
                    'intro' => 'This is the usual build, give or take a property. Anyone who has made one will recognise the order.',
                    'steps' => [
                        ['title' => 'The Events database', 'description' => 'A database with a Date property, a Select for the type or the venue, a Status, a URL property for the sign-up link and a cover image. Each row opens as a page, and the description is written there.'],
                        ['title' => 'Views for the public', 'description' => 'A Calendar view for the month, a List or Gallery view filtered to upcoming dates, sometimes a Board by type. A filter on Status keeps anything not yet confirmed out of sight, which is how drafts are handled.'],
                        ['title' => 'Publish', 'description' => 'Share, then Publish. The page and all of its subpages go live, visitors can switch between the views and open each event, and the Discoverable on the web toggle decides whether search engines may list it.'],
                        ['title' => 'Sign-ups through a form', 'description' => 'A form connected to a Registrations database, open to anyone on the web with the link, with a question that says which event. Answers land in its Responses view. Registration closes when you set the form to No access.'],
                        ['title' => 'Money and tickets elsewhere', 'description' => 'For a paid event the URL property points at a payment link or a ticketing site. Who paid is checked over there and, on a careful day, copied back into the row.'],
                        ['title' => 'Telling people', 'description' => 'The page link goes in the bio. The published page sends nothing, so each new event is announced by hand in whatever channel you use, and a changed date is announced a second time.'],
                    ],
                    'outro' => 'The result looks good. It is also a brochure: whatever a visitor does after reading it happens in another tool, and the join between the two is you.',
                ],
                'native_lead' => 'The same public calendar, with the buttons the visitor was looking for.',
                'es_solutions' => [
                    ['title' => 'A calendar made for visitors', 'description' => 'Your schedule is a public calendar at its own address, with a month view, a list, and a panel to search and filter. Each event has a page that sets out its date, venue, image and description. Free, with unlimited events.', 'icon' => 'globe', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'Register on the event page', 'description' => 'Free registration sits on the event itself, with an optional capacity that closes sign-up at your number and a waitlist behind it. Unlimited on every plan. Adding your own questions to the form is on Pro.', 'icon' => 'ticket', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'Into their calendar, and yours', 'description' => 'A visitor adds one event to their calendar or subscribes to the schedule\'s live feed, which follows a date when it moves. On your side, two-way sync with Google Calendar, Outlook and CalDAV is free and is set up by the schedule\'s owner.', 'icon' => 'calendar', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'Read in, not retyped', 'description' => 'Paste the rows of your Events database, or a screenshot of its calendar view, into the import box. The events come back as a list with name, date, venue and description filled in, and you tick the ones to add. On Free and Pro a schedule gets 50 of these reads a day.', 'icon' => 'ai', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'New events announce themselves', 'description' => 'Visitors follow the schedule or leave an email address, and confirmed subscribers get an automatic digest when you publish new events. For anything else there is a newsletter builder, whose monthly allowance counts recipients: 10 on Free, 100 on Pro, 1,000 on Enterprise.', 'icon' => 'mail', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'Sub-schedules for filtered views', 'description' => 'Split one schedule into strands such as Workshops, Socials and Talks. A sub-schedule has a color, an address of its own and a filter button on the calendar. It sorts events and never hides them: a draft is hidden by the event\'s own visibility.', 'icon' => 'layout', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'Leave the wiki where it is. The part that moves is the page the public sees, and it moves without being rebuilt row by row.',
                    'points' => [
                        'The Events database: pasted in as text or a screenshot, and reviewed before anything is added',
                        'The filtered views: sub-schedules, categories and the visitor\'s own filter panel',
                        'The sign-up form: free registration with a capacity, on the event page',
                        'The repeating template: one recurring event with a rule such as the 2nd Tuesday, with single dates added or skipped',
                        'The link in your bio: one schedule address, or your own domain on Enterprise',
                    ],
                ],
                'switch_lead' => 'The database can stay in Notion as your planning record. Only the published half changes address.',
                'switch_steps' => [
                    ['title' => 'Take the upcoming rows out', 'description' => 'Filter a table view to upcoming events and export it as Markdown and CSV from the page menu. Paste the contents of the CSV into the import box on a free schedule, up to 10,000 characters at a time. Events come back as a list to tick, and nothing is public until you add it.'],
                    ['title' => 'Turn views into sub-schedules', 'description' => 'Make a sub-schedule or a category for each Select value you used to filter by. Switch on registration for the events that had a form and set the capacity. For a paid event, add a priced ticket on Pro in place of the payment link.'],
                    ['title' => 'Point the old page at the new one', 'description' => 'Replace the published database with a line of text and a link to your schedule, or unpublish it, and change the link in your bio. Tell your audience they can now follow the schedule or subscribe to its calendar, which the old page had no way to offer.'],
                ],
                'faq' => [
                    ['question' => 'Can I keep planning in Notion and publish with Event Schedule?', 'answer' => 'That split works well. Notion keeps the tasks, documents and budgets, and Event Schedule carries the public calendar, registration and tickets. On Pro the REST API and webhooks let a script or an automation tool write a sale or a new event back to a Notion database, though there is no ready-made Notion connector.'],
                    ['question' => 'What does Notion still do better?', 'answer' => 'The whole planning side. Event Schedule has no documents, no task lists and no relations between databases, and custom fields on events are a Pro feature. A Notion page can also be laid out however you like, where an event page here keeps one structure and takes your accent color, font and images.'],
                    ['question' => 'Can visitors add my events to Google Calendar from a published Notion page?', 'answer' => 'Not from the published page. Notion\'s help says a database can be viewed in Notion Calendar and not in Google or iCloud calendar. On Event Schedule an event page has an Add to Calendar menu, and the schedule has a live feed that a calendar app can subscribe to.'],
                    ['question' => 'How do I move my events out of a Notion database?', 'answer' => 'Export the view as CSV and paste its contents into the import box, or add a screenshot of the view. One read can return several events for review, and nothing is added until you tick it. The longer notes inside each page stay in Notion, which is usually where they belong.'],
                    ['question' => 'Do I pay for each team member?', 'answer' => 'No plan is priced by the seat. Free is '.plan_price(0).' with one login per schedule, Pro is '.plan_price(self::planPrice()).' a month and adds priced tickets, and Enterprise is '.plan_price(self::planPrice(true)).' a month and carries up to five team members as admins or viewers. If more than five people edit your Notion database today, that ceiling is the thing to weigh.'],
                    ['question' => 'Can I hide draft events the way a filtered view does?', 'answer' => 'Every plan has two states, Public and Draft, and a draft is seen only by the schedule\'s own people. Unlisted events, reached by a direct link with an optional password, and Internal events for the team are on Enterprise. A sub-schedule is not a way to hide anything.'],
                    ['question' => 'Can I put the calendar on my own website?', 'answer' => 'The snippet from the Embed dialog places the live calendar on a site that accepts an iframe, free on every plan, and it updates when your events change. The ticket purchase form can be embedded as well, on Pro.'],
                ],
                'cross_links' => [
                    ['name' => 'Trello', 'route' => 'marketing.replace_trello', 'description' => 'When each event is a card on a board, not a row in a database.'],
                    ['name' => 'Google Sheets', 'route' => 'marketing.replace_google_sheets', 'description' => 'When the events list and the guest list are tabs in a spreadsheet.'],
                    ['name' => 'Calendly', 'route' => 'marketing.replace_calendly', 'description' => 'When the thing to publish is bookable time slots, not dated events.'],
                ],
                'related_features' => [
                    ['name' => 'Team Scheduling', 'route' => 'marketing.team_scheduling', 'description' => 'Admins and viewers on one schedule, up to five on Enterprise.'],
                    ['name' => 'AI Import', 'route' => 'marketing.ai', 'description' => 'How pasted text, a link or an image becomes events you review.'],
                    ['name' => 'Calendar Sync', 'route' => 'marketing.calendar_sync', 'description' => 'Two-way sync with Google Calendar, Outlook and CalDAV, on every plan.'],
                ],
            ],
        ];
    }

    private static function trello(): array
    {
        return [
            'trello' => [
                'name' => 'Trello',
                'tagline' => 'A card can plan an event. It cannot publish it, take a registration for it or sell a ticket to it.',
                'meta_title' => 'Replace Trello for Event Management | Event Schedule',
                'description' => 'How events are run as cards on a Trello board, where the board stops at the public, and what to move off it without giving up the planning.',
                'keywords' => 'Trello alternative for events, Trello replacement, Trello event planning, event management board',
                'audience_hint' => 'For venue bookers, promoters and committees who track each event as a card moving from Ideas to Confirmed to Done.',
                'about' => 'Trello is a kanban board: lists from left to right, and cards that move between them. Event teams tend to keep one card per event, with a due date for the night and a checklist of everything to do before it, or one board for a large event with a card per task. It is a planning tool and a good one. Event Schedule is not a planning tool: it has no tasks, no checklists and no board.',
                'pricing_note' => 'Trello Standard costs $5 per user a month billed annually ($6 monthly). Event Schedule is free for unlimited events and public pages. Free registration is unlimited, and selling paid tickets is on Pro at '.plan_price(self::planPrice()).'/month, and nothing here is charged per user; a team of five is the Enterprise plan rather than five subscriptions.',
                'competitor_price' => 'From $5/mo per user',
                'es_price' => 'From '.plan_price(0).'/mo (Pro '.plan_price(self::planPrice()).'/mo)',
                'comparison_rows' => [
                    ['feature' => 'Tasks and checklists before the event', 'competitor' => true, 'es' => 'Not a task tool'],
                    ['feature' => 'Public page for each event', 'competitor' => 'Public board, view only', 'es' => true],
                    ['feature' => 'Open to search engines', 'competitor' => false, 'es' => true],
                    ['feature' => 'Registration with a capacity limit', 'competitor' => false, 'es' => 'Free'],
                    ['feature' => 'Ticket sales', 'competitor' => false, 'es' => 'On Pro, zero platform fees'],
                    ['feature' => 'Events on a calendar', 'competitor' => 'Cards with due dates', 'es' => 'Public calendar'],
                    ['feature' => 'Google, Outlook and CalDAV', 'competitor' => 'iCalendar feed of due dates', 'es' => 'Two-way sync'],
                    ['feature' => 'Email to your audience', 'competitor' => false, 'es' => 'Digest and newsletters'],
                    ['feature' => 'Guest list and door check-in', 'competitor' => false, 'es' => 'QR scan in a phone browser'],
                    ['feature' => 'Team members', 'competitor' => true, 'es' => 'On Enterprise, up to 5'],
                ],
                'tool_strengths' => [
                    'The whole season on one screen: a list per stage, a card per event, and dragging the card is the status update',
                    'A checklist inside each card for the jobs before the night, and template cards so every new event starts from the same one',
                    'Automation and Power-Ups that move cards and connect other tools without anyone writing code',
                    'A Calendar Power-Up that sets cards with due dates on a week or a month, with an iCalendar feed for your own calendar app',
                ],
                'keep_when' => [
                    'the work is the preparation: booking the room, chasing the rider, ordering the banner',
                    'the event is internal, and nobody outside the team has to find it, sign up or pay',
                    'a large event wants a board to itself with a card per task. Keep that board, and publish the event from a schedule',
                ],
                'pain_points' => [
                    'The card reaches Confirmed and nothing happens outside the board. Someone still writes the event up for the website, the socials and the ticket page, copying the date off the card each time.',
                    'You make the board public so people can see what is on. They get lists to scroll through, and Trello\'s help says public boards are not indexed by search engines, so nobody arrives by searching.',
                    'The due date stands in for the show. Start date and duration are only available within Trello, so in an outside calendar the night arrives as a single moment with no end.',
                    'The band emails a later start. You change the card. The website, the ticket page and the poster still say eight.',
                    'A card has no place for a stranger to register, so sign-up is a link in the description to some other form, and the head count comes back to the board only if someone types it into a comment.',
                    'After the night the card is dragged to Done and archived. It was the only record of the event, and it never held a list of who came.',
                ],
                'gaps_lead' => 'A board tracks work your team does. An event also has an audience, and the audience never sees the board.',
                'gaps_close' => 'Trello makes no claim to be a box office or a listings page. It is a board for work, and the public half of an event sits outside it.',
                'today' => [
                    'title' => 'An event on a Trello board, from card to doors',
                    'intro' => 'One card per event is the common setup for a venue or a series. This is the life of that card.',
                    'steps' => [
                        ['title' => 'A card in Ideas', 'description' => 'Someone adds a card with the act or a working title. It gathers comments, a few links and a rough month.'],
                        ['title' => 'A date and a checklist', 'description' => 'Once the night is agreed the card gets a due date and a checklist from the template card: contract, deposit, artwork, listing, tickets, sound check. The date is set by hand, since a template card does not carry dates over. The card moves to Confirmed.'],
                        ['title' => 'The calendar', 'description' => 'With the Calendar Power-Up enabled, dated cards sit on a month grid, and its iCalendar feed shows those due dates in the team\'s own calendar apps. It is the nearest the board comes to a program of events, and only the team sees it.'],
                        ['title' => 'Publishing by copy and paste', 'description' => 'Three of the checklist items are really publishing: write the listing, open the tickets, post the graphic. Each is done in a different tool, with the title, date and price retyped from the card.'],
                        ['title' => 'Changes', 'description' => 'When something moves, the card is edited first and the checklist grows: update the website, update the ticket page, tell the buyers. Whether those happen depends on who opens the card.'],
                        ['title' => 'Doors, then Done', 'description' => 'On the night the guest list comes from wherever the tickets were sold. Next morning the card is dragged to Done.'],
                    ],
                    'outro' => 'The board knew everything about the event and could tell nobody outside the team. Each public fact was copied out of a card by hand, and each change had to be copied out again.',
                ],
                'native_lead' => 'What the Confirmed list was waiting for: the event published once, in the place the public and the calendars read it from.',
                'es_solutions' => [
                    ['title' => 'Confirmed means published', 'description' => 'Add the event to your schedule and it has a public page and a square on your calendar. Hold it as a Draft until the contract is signed, then set it to Public. Events are unlimited on the free plan.', 'icon' => 'globe', 'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30', 'border' => 'border-emerald-200 dark:border-emerald-500/20', 'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20', 'icon_color' => 'text-emerald-600 dark:text-emerald-400'],
                    ['title' => 'Registration and tickets on the event', 'description' => 'Free registration with a capacity limit is on every plan. Priced tickets are on Pro, paid through your own Stripe, PayPal, Payfast, Razorpay or Invoice Ninja account, a payment link or cash. Event Schedule adds no platform fee, and the processor\'s own fee still applies.', 'icon' => 'ticket', 'gradient' => 'from-blue-50 to-blue-50 dark:from-blue-900/30 dark:to-blue-900/30', 'border' => 'border-blue-200 dark:border-blue-500/20', 'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20', 'icon_color' => 'text-blue-600 dark:text-blue-400'],
                    ['title' => 'One edit, every copy', 'description' => 'Change the start time on the event and the page, the calendar embedded on your website, the feed people subscribed to and a connected Google, Outlook or CalDAV calendar carry the new time. Two-way sync is free, and the schedule\'s owner sets it up.', 'icon' => 'calendar', 'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30', 'border' => 'border-amber-200 dark:border-amber-500/20', 'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20', 'icon_color' => 'text-amber-600 dark:text-amber-400'],
                    ['title' => 'A queue for incoming events', 'description' => 'Turn on Accept requests and bands, promoters or neighbors send an event through a public form. Each waits on the Requests tab until you accept or decline it: an Ideas list where the person asking does the typing. Free, and your own questions on the form are on Pro.', 'icon' => 'clipboard', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                    ['title' => 'A guest list that exists', 'description' => 'Each registration and sale is on the Sales page, and each ticket carries a QR code read at the door from a phone browser, free on every plan. The live check-in dashboard is on Pro. The morning after, you know who came.', 'icon' => 'qr', 'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30', 'border' => 'border-cyan-200 dark:border-cyan-500/20', 'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20', 'icon_color' => 'text-cyan-600 dark:text-cyan-400'],
                    ['title' => 'A team, at one plan', 'description' => 'Free and Pro have a single login per schedule. Enterprise carries up to five team members: an admin adds events, answers requests and sees sales, and a viewer browses the calendar and scans tickets. Nothing is priced by the seat.', 'icon' => 'globe', 'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30', 'border' => 'border-sky-200 dark:border-sky-500/20', 'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20', 'icon_color' => 'text-sky-600 dark:text-sky-400'],
                ],
                'why_switch' => [
                    'intro' => 'Nothing about the board has to change. What goes away is the copying between the board and the outside world.',
                    'points' => [
                        'Dated cards: read in as events from pasted text, a screenshot of the board or a calendar feed, and reviewed before any is added',
                        'The "write the listing" item: the event page is the listing',
                        'The "open the tickets" item: registration or tickets on that same page',
                        'The "post the graphic" item: a shareable image of upcoming events, generated from the schedule on every plan',
                        'The update chores after a change: one edit, carried to the page, the embed, the feed and the synced calendar',
                    ],
                ],
                'switch_lead' => 'Start with the Confirmed list. An idea can stay a card until it is real.',
                'switch_steps' => [
                    ['title' => 'Read the Confirmed list in', 'description' => 'If the board uses the Calendar Power-Up, copy its iCalendar feed address and paste it on the import page of a free schedule: a calendar link is read directly, and upcoming entries come back as a list to tick. Otherwise paste the card titles and dates as text, or add a screenshot. Check every time, because a due date has no end.'],
                    ['title' => 'Shorten the template checklist', 'description' => 'Swap the listing, ticket and graphic items on your template card for one: publish on the schedule. When the event page exists, put its link on the card, so the board points at the public version and stops being the source of it.'],
                    ['title' => 'Change the public links', 'description' => 'If a public board was how people saw what is on, put your schedule address in its place and embed the calendar on your website. Tell your audience they can follow the schedule or subscribe to its calendar feed, which a board never gave them.'],
                ],
                'faq' => [
                    ['question' => 'Can I keep using Trello alongside Event Schedule?', 'answer' => 'Running both is the sensible setup. Trello holds the tasks, and Event Schedule holds the published event, the registrations and the tickets. On Pro, webhooks fire on sales, events and check-ins and the REST API can create events, so an automation tool or a short script can tie a card to its event. There is no ready-made Trello Power-Up.'],
                    ['question' => 'What does Trello still do better?', 'answer' => 'Planning. Event Schedule has no boards, no task cards, no checklists and nobody to assign a job to. It does not manage volunteers, speakers or exhibitors either. When the hard part of your event is the preparation, that work stays on the board.'],
                    ['question' => 'Does Event Schedule have a kanban or pipeline view of events?', 'answer' => 'No. Events appear on a calendar and in lists, and every plan has two states for them, Draft and Public. The nearest thing to a pipeline is the Requests tab, where submitted events wait until you accept or decline each one.'],
                    ['question' => 'How do I get my events off the board and onto a schedule?', 'answer' => 'Paste them. The import box reads pasted text, an image such as a screenshot of the board, or a link to a calendar feed, and returns the events as a list for you to review. One link read brings back up to 100 events, and an import can be undone for 24 hours.'],
                    ['question' => 'What does it cost compared with paying per member?', 'answer' => 'Plans are flat. Free is '.plan_price(0).', Pro is '.plan_price(self::planPrice()).' a month for priced tickets and the API, and Enterprise is '.plan_price(self::planPrice(true)).' a month for up to five team members and your own domain. The catch for a large team is that five is the ceiling. Ticket sales carry no platform fee, only the payment processor\'s.'],
                    ['question' => 'Can my whole committee see the events in their own calendars?', 'answer' => 'Anyone can subscribe to the schedule\'s public calendar feed without an account, so a committee of any size can follow what is published. Team members on Enterprise can also send the schedule\'s events to a Google calendar of their own. It is editing that is limited to the team.'],
                    ['question' => 'Can performers or partners send me events the way they would add a card?', 'answer' => 'With Accept requests on, anyone can submit an event from your schedule page without being invited to a board. By default each submission waits for your approval, and schedules you name as approved skip the queue. This is free on every plan; adding your own questions to the form needs Pro.'],
                ],
                'cross_links' => [
                    ['name' => 'Notion', 'route' => 'marketing.replace_notion', 'description' => 'When the events live in a published database instead of on a board.'],
                    ['name' => 'Doodle', 'route' => 'marketing.replace_doodle', 'description' => 'When the card started life as a poll to find the date.'],
                    ['name' => 'Google Forms', 'route' => 'marketing.replace_google_forms', 'description' => 'The sign-up form that the card\'s description links to.'],
                ],
                'related_features' => [
                    ['name' => 'Team Scheduling', 'route' => 'marketing.team_scheduling', 'description' => 'What an admin and a viewer can each do, on Enterprise.'],
                    ['name' => 'Ticketing', 'route' => 'marketing.ticketing', 'description' => 'Priced tickets on Pro, with a QR code scanned at the door.'],
                    ['name' => 'AI Import', 'route' => 'marketing.ai', 'description' => 'Turning pasted card titles, a screenshot or a feed link into events.'],
                ],
            ],
        ];
    }
}
