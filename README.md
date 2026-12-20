# Karelia PDF Generator

PDFs of Statamic entries and form submissions. **[Product page](https://ziroxonline111.github.io/karelia-labs/products/karelia-pdf-generator/)** · [Documentation](https://ziroxonline111.github.io/karelia-labs/products/karelia-pdf-generator/docs/) · [Support](https://ziroxonline111.github.io/karelia-labs/products/karelia-pdf-generator/support/) · [Security](https://ziroxonline111.github.io/karelia-labs/products/karelia-pdf-generator/security/) · [Privacy](https://ziroxonline111.github.io/karelia-labs/products/karelia-pdf-generator/privacy/) · [EULA](https://ziroxonline111.github.io/karelia-labs/products/karelia-pdf-generator/eula/)

Download any entry as a PDF from the Control Panel, give visitors a PDF link on the page of a published entry, and attach a PDF of each form submission to the form's emails. The PDFs are made on your own server from Antlers templates that your site owns, with a good built-in template for when you have none.

![Tools → PDF Generator shows which collections and forms have PDFs, with which template, and opens a preview](https://raw.githubusercontent.com/ziroxonline111/statamic-pdf-generator/main/docs/overview.png)

## Why

A PDF of a trip, a product sheet, a recipe or an event programme is a common request, and so is a PDF copy of a booking or an application. In Statamic that has meant code: a PDF library, a route and a controller for each kind of PDF, and a listener for form emails. This addon does it from the Control Panel.

## Features

- **Download PDF in the Control Panel.** An action in the entry listing and in the menu on each entry's own page, for the collections you choose. It works for drafts too, for anyone who may view the entry.
- **Your own templates.** A PDF template is an Antlers view in `resources/views/pdf`, with every field of the entry, the site and your globals, just like a page of your site. Choose the template, the paper size (A4, A5, Letter or Legal) and the orientation per collection and per form.
- **A good built-in template.** The site name, the title and date, the first image field, a table of the short fields, then the rich text with its headings, lists, tables and images, and page numbers. Bard, Markdown, Grid, Replicator, Group, Table, Assets, select, checkbox and relationship fields are shown as people expect, and empty fields are left out.
- **A PDF link for visitors.** `{{ pdf_generator }}` gives the PDF link of the current entry, for the collections where you switch on *Public link*. It only works for entries the public can already see, on the site they belong to. Drafts and unpublished, scheduled, expired, private and password-protected entries are never rendered for visitors, and neither are entries that redirect elsewhere or to the 404 page.
- **PDFs of form submissions, attached to the form's emails.** Switch it on per form, and every email the form sends gets a PDF of the submission. If the PDF cannot be made, the email still goes out, without it, and the error is written to your site's log.
- **Preview.** *Tools → PDF Generator* shows what is set up and opens the PDF of the latest entry or submission, so you can check a template before anyone downloads it.
- **No remote fetching.** The PDF engine never contacts another host, and never opens a network path such as `//server/share`, unless your site itself is stored on that share. Images and fonts are read from your site's public folder, and nothing else on the server is opened.
- **Works on Statamic Core.** No feature needs Pro.
- **Nothing to install on the server.** The PDFs are made with [dompdf](https://github.com/dompdf/dompdf), which is written in PHP.

## Requirements

- Statamic 6.45 or later, Core or Pro
- PHP 8.3 or later, with the `dom` and `mbstring` extensions
- The `gd` extension for PNG, GIF and WebP images. JPEG images work without it.

## Installation

```bash
composer require karelialabs/statamic-pdf-generator
```

**PDF Generator** appears under **Tools** in the Control Panel. Nothing changes until you add a collection or a form in its settings.

## Setting up

1. Open **Tools → PDF Generator** and click **Settings**.
2. Under **Entries**, add a collection. Leave **Template** empty for the built-in template, choose the paper and orientation, and switch on **Public link** if visitors may open the PDFs of its published entries. The built-in template shows every field that is not hidden. If entries have fields visitors should not see, give public PDFs your own template.
3. Under **Form submissions**, add each form whose emails should get a PDF of the submission. The form needs at least one email, set up under **Forms** as usual.
4. Save. **Download PDF** now shows in the actions of the collection's entries, in the listing and in the **…** menu on each entry's page.
5. For the public link, add the tag to the template of the entry's page:

```antlers
{{ pdf_generator }}
    <a href="{{ url }}">Open the PDF</a>
    <a href="{{ download_url }}">Download {{ filename }}</a>
{{ /pdf_generator }}
```

The pair shows nothing for an entry whose PDF visitors may not open. On its own, `{{ pdf_generator }}` gives just the address, and `{{ pdf_generator download="true" }}` the address that saves the file instead of opening it. Add `entry="..."` with an entry's ID for another entry than the current one.

## Templates

- **Your own templates** go in `resources/views/pdf`, for example `resources/views/pdf/brochure.antlers.html`, which you then choose as `pdf/brochure` in the settings. A template is a whole HTML document of its own: your site's layout is not used.
- **An entry template** gets everything the entry's page gets: `{{ title }}`, every field, `{{ permalink }}`, `{{ site }}` and your globals.
- **A submission template** gets each field by its handle, `{{ form:title }}`, `{{ form:handle }}`, `{{ id }}` and `{{ date }}`. These values were typed by visitors, so write them as `{{ name | sanitize }}`, never as HTML.
- **Both also get the rows of the built-in templates**: `pdf_fields` (every field), `pdf_hero` (the first image field), `pdf_details` (the short fields) and `pdf_blocks` (the rest). Each row has `display`, `handle`, `type` and `html`. In submissions, `html` is already escaped.
- **To change the built-in templates**, copy them into your site with `php artisan vendor:publish --tag=statamic-pdf-generator-templates`. Your copies in `resources/views/vendor/statamic-pdf-generator` are then used in their place.
- **Images** work with `<img src="{{ image:url }}">` for assets in a container whose files are in your public folder, which is how a new Statamic site stores them. Addresses on your own domain and addresses starting with `/` are read from the public folder.
- **Fonts:** DejaVu Sans, Serif and Mono are built in and cover most European languages, Greek and Cyrillic. Your own TTF fonts work with `@font-face` when the font file is in your public folder.
- **CSS:** the engine supports CSS 2.1 and parts of CSS 3: tables, floats, positioning, `@page` margins, page breaks and page numbers with `counter(page)`. It has no flexbox or grid, and your site's own stylesheet is not used unless you link it in the template.

## Who can use it

- **Download PDF** is offered to everyone who may view the entry.
- **Settings** and **Tools → PDF Generator** are for super admins, people with *Configure addons*, and people with the addon's own permission *Karelia PDF Generator settings* (under **Users → Roles**, in the Addons group). A preview also needs permission to view that entry or form's submissions.

## Good to know

- **A PDF is made each time it is asked for.** That takes about half a second for a page or two with images. Visitors can open at most 30 PDFs a minute each, and the PDF links are never stored by Statamic's static cache.
- **Images on other disks are not embedded**, such as assets on Amazon S3, because the engine only reads files in your public folder. The same goes for Glide addresses. Use `{{ glide:data_url :src="image" width="1200" }}` as the image address to embed a Glide image.
- **SVG images that refer to other files are not embedded either**, such as an SVG that shows a picture by its path, and neither is an SVG that cannot be read in full. Logos and icons that are complete in themselves work as usual.
- **Stylesheets that name a network path**, such as `url(//fonts.example.com/…)`, are not used in PDFs. Write a full `https://` address instead; it is skipped like any other remote file, and the rest of the stylesheet applies.
- **An image is never split across two pages.** A tall image moves to the next page, and the built-in template limits its height.
- **Files visitors upload with a form are listed by name** in the PDF of the submission. They are not embedded.
- **Each PDF is made in the site and language of its entry or submission.** On a multisite install, the PDF link only opens entries of the site the visitor is on, or of another site at the same domain, such as `/fr/` next to `/`. The PDFs themselves have been tested on a single-site install.
- **Statamic's Control Panel writes two harmless errors to the browser console after a download action**, including its own: it reads the downloaded file as if it were a reply in JSON. The file downloads all the same.
- **The settings are saved with Statamic's addon settings**, by default in `resources/addons/statamic-pdf-generator.yaml`, so they can go into git with the rest of your site.
- **Nothing leaves your server.** The addon has no telemetry and never contacts us. The PDF of a submission travels only in the emails the form already sends, through your site's own mail setup. The addon writes to your site's log only when the PDF of a submission cannot be made.

## Uninstalling

Remove the `pdf_generator` tags from your templates, then run `composer remove karelialabs/statamic-pdf-generator`. The settings stay in `resources/addons/statamic-pdf-generator.yaml` and your templates in `resources/views/pdf` until you delete them. You can also delete `resources/views/vendor/statamic-pdf-generator` if you copied the built-in templates, and the font cache in `storage/framework/cache/pdf-generator`.

## Support

Email **support@karelialabs.com** with your Statamic version and the addon version. Questions and bug reports are welcome.

## Licence

Commercial. A licence from the Statamic Marketplace covers one production site; development and staging copies are free. See [LICENSE.md](LICENSE.md) and the [end user licence agreement](https://ziroxonline111.github.io/karelia-labs/products/karelia-pdf-generator/eula/). dompdf and the libraries it uses are installed by Composer under their own open-source licences.
