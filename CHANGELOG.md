# Changelog

## 1.0.1 (2026-12-20)

### Security

- An SVG image is drawn only when it refers to nothing but itself. An SVG that named another file, such as a picture by its path, could make the PDF engine read that file from outside the public folder. Such SVGs, and SVGs that cannot be read in full, are now left out of the PDF like an image on another disk. Logos and icons that are complete in themselves work as before.
- Network paths, such as `//server/share/file` and `\\server\share\file`, are never opened. They are taken out of the page before the PDF engine reads it, and a stylesheet that names one is not used. Before, the engine could try to open such a path, which on a Windows server connects to the other computer.
- The PDF link no longer opens entries that redirect, also when the redirect is the 404 page, and `{{ pdf_generator }}` gives no link for them.
- On a multisite install, the PDF link only opens entries of the site the visitor is on, or of another site at the same domain, such as `/fr/` next to `/`. Before, an entry of a site on another domain could be opened through the address of any site. `{{ pdf_generator }}` follows the same rule.

### Changed

- The *Public link* setting and the README now say that the built-in template shows every field that is not hidden, so entries with fields visitors should not see need a template of your own for public PDFs.
- A stylesheet file that names a network path, such as `url(//fonts.example.com/…)`, is no longer used in PDFs. In a `<style>` element of the template, only that address is skipped.
- A link to `//example.com/page` in a PDF now leads to `https://example.com/page`.
- Making a PDF no longer leaves Statamic's current site set afterwards, which kept it for later requests in long-running processes such as queue workers.

### Licence and privacy

- The licence agreement (EULA) and the privacy policy are now version 1.1, to describe the changes above. EULA 1.1 applies to this version and later. Read them at https://ziroxonline111.github.io/karelia-labs/products/karelia-pdf-generator/eula/ and https://ziroxonline111.github.io/karelia-labs/products/karelia-pdf-generator/privacy/.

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
