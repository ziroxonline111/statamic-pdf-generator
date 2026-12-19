# Changelog

## 1.0.0 (2026-12-19)

First release.

- *Download PDF* action for the entries of the collections you choose, in the entry listing and in the menu on each entry's page, for everyone who may view the entry. Drafts can be downloaded too.
- PDF templates are Antlers views in `resources/views/pdf`, with every field of the entry, the site and the globals. Template, paper size (A4, A5, Letter, Legal) and orientation are chosen per collection and per form.
- Built-in templates for entries and for form submissions, which can be copied into the site with `php artisan vendor:publish --tag=statamic-pdf-generator-templates`.
- `{{ pdf_generator }}` tag with the PDF link of the current entry, for collections with *Public link* switched on. Only published entries the public can see are rendered for visitors: never drafts, scheduled, expired, private or password-protected entries. Visitors can open at most 30 PDFs a minute, and the responses are never stored by Statamic's static cache.
- A PDF of each submission attached to every email of the forms you choose. If the PDF cannot be made, the email is sent without it and the error is written to the site's log.
- *Tools → PDF Generator* shows what is set up and opens a preview of the latest entry or submission.
- The PDF engine reads images and fonts from the public folder only and never contacts another host.
- The settings page refuses a collection or form listed twice and a template that does not exist.
