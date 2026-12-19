<?php

namespace KareliaLabs\PdfGenerator\Tests;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Form;
use Symfony\Component\Mime\Email;

/**
 * A PDF of each form submission, attached to the form's emails.
 */
class FormEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Blueprint::make('booking')->setNamespace('forms')->setContents(['tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'name', 'field' => ['type' => 'text', 'display' => 'Your name']],
            ['handle' => 'email', 'field' => ['type' => 'text', 'input_type' => 'email', 'display' => 'Email']],
            ['handle' => 'trip', 'field' => ['type' => 'select', 'display' => 'Trip', 'options' => ['lakeland' => 'Five days by canoe in the Lakeland']]],
            ['handle' => 'extras', 'field' => ['type' => 'checkboxes', 'display' => 'Extras', 'options' => ['single_room' => 'Single room', 'rental_gear' => 'Rental gear']]],
            ['handle' => 'message', 'field' => ['type' => 'textarea', 'display' => 'Message']],
        ]]]]]])->save();

        Form::make('booking')->title('Booking request')->honeypot('winnie')->store(true)->email([
            ['to' => 'bookings@example.com', 'from' => 'website@example.com', 'subject' => 'New booking request'],
            ['to' => '{{ email }}', 'from' => 'bookings@example.com', 'subject' => 'We have your booking request'],
        ])->save();
    }

    private function submit(array $data = [])
    {
        return $this->post('/!/forms/booking', array_merge([
            'name' => 'Test Traveller',
            'email' => 'traveller@example.com',
            'trip' => 'lakeland',
            'extras' => ['single_room', 'rental_gear'],
            'message' => "Two of us.\nWe would like the July departure.",
        ], $data));
    }

    /** @return array<int, Email> */
    private function sent(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()
            ->map(fn ($sent) => $sent->getOriginalMessage())
            ->values()
            ->all();
    }

    /** @return array<string, string> The PDF attachments of an email, by file name. */
    private function pdfs(Email $email): array
    {
        return collect($email->getAttachments())
            ->filter(fn ($part) => $part->getMediaType().'/'.$part->getMediaSubtype() === 'application/pdf')
            ->mapWithKeys(fn ($part) => [$part->getFilename() => $part->getBody()])
            ->all();
    }

    #[Test]
    public function every_email_of_the_form_gets_a_pdf_of_the_submission()
    {
        $this->settings(forms: [['form' => 'booking']]);

        $this->submit()->assertRedirect();

        $emails = $this->sent();
        $this->assertCount(2, $emails);
        $this->assertSame('bookings@example.com', $emails[0]->getTo()[0]->getAddress());
        $this->assertSame('traveller@example.com', $emails[1]->getTo()[0]->getAddress());

        foreach ($emails as $email) {
            $this->assertCount(1, $email->getAttachments());
            $pdfs = $this->pdfs($email);
            $this->assertCount(1, $pdfs);
            $this->assertMatchesRegularExpression('/^booking-\d{4}-\d{2}-\d{2}-\d{6}\.pdf$/', array_key_first($pdfs));

            $text = $this->text(reset($pdfs));

            foreach ([
                'Booking request',
                'Your name Test Traveller',
                'Email traveller@example.com',
                'Trip Five days by canoe in the Lakeland',
                'Extras Single room, Rental gear',
                'Two of us. We would like the July departure.',
            ] as $expected) {
                $this->assertStringContainsString($expected, $text);
            }
        }

        // The submission the PDF shows is the one that was stored.
        $submission = Form::find('booking')->submissions()->first();
        $this->assertStringContainsString('Reference '.$submission->id(), $this->text(reset($pdfs)));
    }

    #[Test]
    public function the_template_chosen_for_the_form_is_used()
    {
        $this->settings(forms: [['form' => 'booking', 'template' => 'pdf/booking']]);

        $this->submit();

        $text = $this->text(collect($this->pdfs($this->sent()[0]))->first());

        $this->assertStringContainsString('Booking for Test Traveller', $text);
        $this->assertStringContainsString('Booking request received '.now()->format('Y'), $text);
    }

    #[Test]
    public function forms_that_do_not_store_submissions_still_get_the_pdf()
    {
        Form::find('booking')->store(false)->save();
        $this->settings(forms: [['form' => 'booking']]);

        $this->submit();

        $this->assertSame(0, Form::find('booking')->submissions()->count());

        $text = $this->text(collect($this->pdfs($this->sent()[0]))->first());
        $this->assertStringContainsString('Your name Test Traveller', $text);
        $this->assertStringContainsString('Extras Single room, Rental gear', $text);
        // Laravel gives every email a value called message; the field of that name still shows.
        $this->assertStringContainsString('Message Two of us. We would like the July departure.', $text);
    }

    #[Test]
    public function other_forms_send_their_emails_unchanged()
    {
        $this->submit();

        $this->assertCount(2, $this->sent());
        $this->assertSame([], $this->pdfs($this->sent()[0]));
        $this->assertSame([], $this->pdfs($this->sent()[1]));
    }

    #[Test]
    public function what_visitors_type_is_shown_as_text_and_never_loaded()
    {
        $this->settings(forms: [['form' => 'booking']]);

        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        stream_set_blocking($server, false);
        $address = 'http://'.stream_socket_get_name($server, false);

        $this->submit([
            'name' => '<b>Bold</b> <img src="'.$address.'/name.png">',
            'message' => '<style>@import url("'.$address.'/x.css");</style><a href="'.$address.'">click</a>',
        ]);

        $this->assertFalse(@stream_socket_accept($server, 0.5), 'A value typed by a visitor made the PDF engine connect to another host.');
        fclose($server);

        $pdf = collect($this->pdfs($this->sent()[0]))->first();
        $text = $this->text($pdf);

        $this->assertStringContainsString('<b>Bold</b> <img src="'.$address.'/name.png">', $text);
        $this->assertStringContainsString('<a href="'.$address.'">click</a>', $text);
        $this->assertSame(0, $this->images($pdf));
        $this->assertStringNotContainsString('/URI', $pdf);
    }

    #[Test]
    public function the_emails_are_still_sent_when_the_pdf_cannot_be_made()
    {
        $this->settings(forms: [['form' => 'booking', 'template' => 'pdf/gone']]);
        Log::spy();

        $this->submit()->assertRedirect();

        $this->assertCount(2, $this->sent());
        $this->assertSame([], $this->pdfs($this->sent()[0]));

        Log::shouldHaveReceived('error')
            ->withArgs(fn ($message) => $message === 'Karelia PDF Generator could not make the PDF of a form submission. The email was sent without it.')
            ->twice();
    }

    #[Test]
    public function it_works_without_statamic_pro()
    {
        config(['statamic.editions.pro' => false]);
        $this->settings(forms: [['form' => 'booking']]);

        $this->submit();

        $this->assertCount(1, $this->pdfs($this->sent()[0]));
    }
}
