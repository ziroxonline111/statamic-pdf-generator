<?php

namespace KareliaLabs\PdfGenerator\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use KareliaLabs\PdfGenerator\Document;
use KareliaLabs\PdfGenerator\Pdf;
use KareliaLabs\PdfGenerator\Settings;
use Statamic\Contracts\Forms\Form as FormContract;
use Statamic\Contracts\Forms\Submission;
use Statamic\Facades\Form;
use Statamic\Fields\Value;
use Statamic\Forms\Email;
use Throwable;

/**
 * Attaches a PDF of the submission to the emails of the forms listed in the
 * settings. Statamic's form emails go through Laravel's mailer like any other
 * mail, so this listens there and leaves every other email alone.
 *
 * If the PDF cannot be made, the email is sent without it and the error is
 * logged: a broken template must never stop a visitor's submission.
 */
class AttachSubmissionPdf
{
    /** A form with two emails makes its PDF once. */
    private static ?array $last = null;

    public function handle(MessageSending $event): void
    {
        $mailable = $event->data['__laravel_mailable'] ?? null;

        if (! is_string($mailable) || ! is_a($mailable, Email::class, true)) {
            return;
        }

        $form = $this->form($event->data['form'] ?? null);

        if (! $form || ! ($settings = Settings::form($form->handle()))) {
            return;
        }

        try {
            $submission = $this->submission($form, $event->data);
            $key = $form->handle().'|'.$submission->id().'|'.md5(serialize([$submission->data()->all(), $settings]));

            if ((self::$last['key'] ?? null) !== $key) {
                self::$last = ['key' => $key, 'document' => Pdf::submission($submission, $settings)];
            }

            /** @var Document $document */
            $document = self::$last['document'];
            $event->message->attach($document->content, $document->filename, 'application/pdf');
        } catch (Throwable $e) {
            Log::error('Karelia PDF Generator could not make the PDF of a form submission. The email was sent without it.', [
                'form' => $form->handle(),
                'exception' => $e,
            ]);
        }
    }

    private function form(mixed $form): ?FormContract
    {
        $form = $form instanceof Value ? $form->value() : $form;

        if (is_string($form)) {
            $form = Form::find($form);
        }

        return $form instanceof FormContract ? $form : null;
    }

    /**
     * Names the email uses for values of its own. A field with one of these
     * names is only found in the list of fields Statamic adds to the email.
     */
    private const RESERVED = ['message', 'mailer', 'date', 'now', 'today', 'site', 'locale', 'config', 'fields', 'pages', 'sections', 'site_url', 'email_config', 'form_config', 'id', 'form'];

    /**
     * A stored submission is read back as it was saved. A form that does not
     * store its submissions has nothing to read, so the submission is rebuilt
     * from the email's own data.
     */
    private function submission(FormContract $form, array $data): Submission
    {
        $id = $data['id'] ?? null;
        $id = $id instanceof Value ? $id->value() : $id;
        $id = is_string($id) || is_int($id) || is_float($id) ? (string) $id : null;

        if ($id !== null && $form->store() && ($stored = $form->submission($id))) {
            return $stored;
        }

        $handles = $form->blueprint()->fields()->all()->keys()->all();
        $values = collect($data)->only(array_diff($handles, self::RESERVED))->all();

        foreach (collect($data['fields'] ?? []) as $field) {
            if (is_array($field) && in_array($field['handle'] ?? null, $handles, true)) {
                $values[$field['handle']] = $field['value'] ?? null;
            }
        }

        $submission = $form->makeSubmission()->data(
            collect($values)->map(fn ($value) => $value instanceof Value ? $value->raw() : $value)->all()
        );

        if ($id !== null) {
            $submission->id($id);
        }

        if (is_string($data['site'] ?? null) && $data['site'] !== '') {
            $submission->site($data['site']);
        }

        return $submission;
    }
}
