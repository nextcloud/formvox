# Changelog

All notable changes to this project will be documented in this file.
This format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).
Versioning follows [Semantic Versioning](https://semver.org/).

---

## [1.6.1] - 2026-12-29

**FormVox 1.6.1 makes every form easy to read.** A form now follows each visitor's light or dark theme, and its text, fields and buttons stay readable on whatever colours you choose. Plus one e-mail field for the confirmation, arrows to reorder questions, menus, pages and sharing from the keyboard, descriptions that show your Markdown as you typed it, tidy ODT exports with photos the right way up, and a move into the database that keeps quiet.

### Upgrade notes
Nothing to do after updating, unless your forms show images from other websites. A few things look or behave differently.
- **Forms without colours of their own follow each visitor's theme.** Light or dark, also when embedded, on the theme's own neutral grey page. This includes every form on an instance whose administrator never saved branding.
- **An instance colour saved in 1.5 or 1.6.0 stays.** An administrator who set only one colour then also saved the other, as `#0082c9` or `#ffffff`, and forms keep it instead of following the theme. Clear that field under Administration settings → FormVox → Branding to follow the theme.
- **Your own colours stay exactly as you chose them.** FormVox picks what goes around them: text on your accent turns black or white, and the required asterisk, field borders and links take a readable shade.
- **The Nextcloud presets take Nextcloud's own blues.** "Nextcloud" is now `#00679e` with white text and "Nextcloud dark" `#0091f2`. Forms that already use `#0082c9` keep it.
- **Only `#rgb` and `#rrggbb` count as a colour.** Any other value, such as `navy`, `rgb(…)` or one without `#`, is ignored and the form follows the theme there.
- **High contrast comes first.** Under a high-contrast theme all branding steps aside, block colours included.
- **Block colours that do not read become a readable shade.** Heading and text colours that read stay as chosen, and a button block that all but matches the page gets an edge.
- **The password page wears the form's colours,** without its blocks, images or texts.
- **Images from other websites wait for an administrator.** FormVox let every Nextcloud page load images from any HTTPS address. Now only FormVox's own pages can, after an administrator turns on *Allow loading external images* under Administration settings → FormVox → Settings. Uploaded images and the logo are not affected.
- **No e-mail field without the confirmation.** With the confirmation email off, the generated e-mail field is no longer asked, also when it is the form's only one. Addresses already given stay in the results and exports.
- **Signed-in respondents of an anonymous form get the confirmation where they type it.** A form that stores answers anonymously, also one that requires login or is restricted to specific accounts or groups, no longer sends it to their account's address. The PDF goes along as to any typed address, only where the administrator allows it, unless they typed their account's own; with the field left empty nothing is sent.
- **The e-mail field on an anonymous form is optional.** Respondents of a form that stores answers anonymously may leave the e-mail field FormVox adds for the confirmation empty; then none is sent, and the note above Submit tells them so. An e-mail question the owner made required stays required. Existing forms follow too. `GET /forms/{fileId}` and `/schema` no longer mark it as required there, and a response through the API needs none.
- **External API: the old e-mail field.** A generated e-mail field the form no longer asks ([#144](https://github.com/nextcloud/formvox/issues/144)) is `deprecated` and not required in `GET /forms/{fileId}` and `/schema`. In API and webhook payloads its stored address sits in `applicable_answers`, not under `not_applicable`.
- **External API: correcting or erasing that address.** An update (`PUT`) may change it, or erase it with an empty value or `null`, and keeps it when left out; one that only erases it also works on a closed form or one that has not opened yet. Erasing does not reach earlier versions of the form file from before the move into the database, emails already sent, webhook receivers or backups.
- **External API: no e-mail field where the form records who answered.** On a form that records who answered, with the confirmation on, the generated e-mail field is `deprecated` and not required in `GET /forms/{fileId}` and `/schema`; the confirmation goes to the account's address.
- **Drafts start over.** Answers a respondent left in their browser before the update do not come back: a draft now belongs to whoever fills it in, and an older one cannot tell whose it was.
- **Anonymous forms without login take every answer again.** Without login FormVox no longer recognises a repeat by network and browser, so someone who answered before the update can answer once more on a form that is still open; from their next answer on, their browser reminds them. On an anonymous form with login or restricted to accounts or groups, a new answer's account key is kept apart from it; answers given before the update keep their key next to them, and it still counts, so those respondents stay recognised.
- **Deleting one response no longer lets that account answer again** on an anonymous form with login or restricted to accounts or groups, as FormVox cannot tell which account gave it. An answer from before the update still takes its key along, as before. Deleting all responses lets everyone answer again.
- **ODT export: rotated phone photos are saved anew.** A photo a phone stored sideways is turned upright and re-encoded without its EXIF data, location included. When the browser cannot redraw it, the original goes in as before.
- **The move into the database tidies up silently,** without an activity, notification, push, mail, file version, audit log entry, webhook or Flow rule, and leaves alone a share or storage someone put in a `.formvox-` folder. The hang reported on Nextcloud 35.0.3 ([#174](https://github.com/nextcloud/formvox/issues/174)) comes from a Notifications bug fixed in Nextcloud 35.0.4, which FormVox no longer sets off.
- **Empty versions folders that 1.6.0 left behind stay.** Users do not see them.

### Readable in every theme
- **Follows your visitors.** A form without colours of its own matches each visitor's Nextcloud, light or dark, on the public page, when embedded, on the thank-you page and on the password page ([#150](https://github.com/nextcloud/formvox/issues/150)).
- **Readable, whatever the colours.\*** Text, the required asterisk, field borders, stars, scale circles, checked options and focus rings reach WCAG AA contrast on any card and accent colour, in the light, dark and high-contrast themes.
- **Your theme, kept.\*** The colours an owner chose stay exactly as chosen; only what is drawn around them adapts.
- **The preview shows what visitors will see.** The Branding preview draws the same page, card and blocks as the public form, also with the app in a dark theme.
- **Matrix questions read in a dark theme.** Their row and column labels no longer show dark text on a dark background ([#165](https://github.com/nextcloud/formvox/issues/165)).

Thanks to Rik Dekker, whose palette is the base of this contrast work.

\* *Measured on Nextcloud 35.0.3 in Chromium, Firefox and WebKit and on 32.0.15 in Chromium, in the light, dark and both high-contrast themes, with each visitor's own theme also set against the system's. 23 colour sets, Nextcloud's own and deliberately hard ones among them, on the public form, a phone-width screen, the thank-you page, multi-page forms, embedded on a white and on a black site, the password page, the Branding preview and the admin's Branding settings: 511,521 text checks, none under 4.5:1 (the lowest 4.51), and 184,198 checks of fields, stars, scales, radio buttons, quote bars and code outlines, none under 3:1 (the lowest 3.36). Owner colours came out unchanged in every case. A computed sweep over 140,608 card colours finds no text under 4.5:1 and no field border under 3:1. Since then, Nextcloud's own text, number, date and time fields are drawn as everywhere in Nextcloud: a line in the border colour along one edge, at least 3.15:1 in a run over four themes and 20 card colours, inside a lighter ring that stays under 3:1.*

### Markdown as you typed it
- **Line breaks, lists and italics show** in the form's, a section's and a question's description, as in the editor ([#167](https://github.com/nextcloud/formvox/issues/167)).
- **HTML blocks show lists and italics too,** and keep Nextcloud's heading sizes, so existing banners keep their look.
- **Text blocks keep their line breaks.**
- **Links take the text colour and an underline,** and code and quotes stand out on every surface.
- **The PDF numbers ordered lists as the form shows them.**

### Neater exports and sections
- **Images in an ODT export sit one below the other,** each at its own aspect ratio, and never larger than their own size ([#149](https://github.com/nextcloud/formvox/issues/149)).
- **Phone photos stand upright** in an ODT export.
- **Sections on a phone read properly.** The first question starts below the section title, and a description of only spaces no longer leaves a gap ([#147](https://github.com/nextcloud/formvox/issues/147)).

### Moving questions
- **Arrows to move a question.** Every question, section and info block has an up and a down arrow next to its drag handle, also on a phone and from the keyboard, and a question's ⋯ menu moves it to the top or the bottom in one go ([#175](https://github.com/nextcloud/formvox/issues/175)). A section takes its questions along, and on a form with pages a question stays on its page.
- **Dragging no longer pastes text.** A question dropped on a description field filled that field with the question's whole text, which was then saved. Nothing lands in a field any more ([#175](https://github.com/nextcloud/formvox/issues/175)).

### From the keyboard
- **Menus from the keyboard, also with reduced motion.** With reduced motion on, in your system or as Nextcloud's motion sickness reduction, Enter opened a menu but left the focus on its button, so Export CSV, Duplicate and the rest needed a mouse. Every FormVox menu now opens on its first entry: the arrow keys move, Enter chooses and Escape takes you back.
- **Forms open from the keyboard.** In the forms overview, Tab skipped the cards and stopped only on their Delete buttons, unseen, so opening a form needed a mouse. Every card is now a link: Tab goes to the card and then to its Delete, a ring shows where you are, and Enter opens the form. A click anywhere on a card still opens it, and with Cmd or Ctrl it opens in a new tab.
- **Pages from the keyboard.** In the editor of a form with pages, Tab skipped the page tabs and stopped only on their ⋯ menus, so opening another page needed a mouse. Every page tab is now a button: Tab goes to the page and then to its ⋯, a ring shows where you are, the row of tabs scrolls along so the tab you reach shows whole, and Enter or Space opens the page. The mouse works as before: a click anywhere on a tab, its ⋯ included, opens that page.
- **Tab leaves the description fields.** In the editor, Tab in a description or an info block typed a tab and never let go, so nothing below the form description could be reached with the keyboard. Tab and Shift+Tab now move on as in any field, a list item indents with Ctrl+] and Ctrl+[ (Cmd on a Mac), and screen readers name each field after its label.
- **Page builder blocks from the keyboard.** Tab skipped the blocks, so Block settings opened only with a mouse, in the administration settings and in a form's Branding. Enter or Space now selects the block the ring is on, screen readers hear which block is selected, and its Delete button has a name and shows while you are on the block.
- **Accounts and groups from the keyboard.** In the share dialog, the accounts and groups found under "Notify on new responses" and "Restrict to specific accounts or groups" needed a mouse. Now, as in Nextcloud's own sharing, you type a name and Enter adds the first match; the arrow keys pick another. Fields and buttons also tell a screen reader what they are and show the focus ring, and the dialog fits a phone without scrolling sideways. Removing one with the mouse, a tap or the keyboard no longer throws the dialog back to the top.

### Fixed
- **One e-mail field for the confirmation.** Turning the confirmation email off and on again added another hidden, required e-mail field each time, which the editor could not remove ([#144](https://github.com/nextcloud/formvox/issues/144)). The share dialog now reuses the field and a form keeps one at most. Fields already doubled are no longer required or shown; one that nobody answered leaves at the next save, one with answers stays in the results and exports. Thanks to Stephan Rickauer for reporting it and for the first fix in [#145](https://github.com/nextcloud/formvox/pull/145).
- **No e-mail field where the form records who answered.** Such a form no longer asks the e-mail field it adds for the confirmation: it goes to the address of the respondent's account, or to another one they give in an e-mail question of your own, which starts with their account's address. A note above Submit says where the confirmation goes.
- **The confirmation goes to the address typed.** On a form that stores answers anonymously, a signed-in respondent typed an address that went unused, as the confirmation went to their account, and one whose account had no address got none. Now everyone, signed in or not, gets it at the address they type in the form.
- **A draft stays with whoever fills it in.** On a shared computer, the next person to open a form link got the answers the one before had left in the browser, also under another account. Now a signed-in respondent's draft comes back only for their account, and one left without signing in only for someone who is not signed in.
- **Colleagues behind one address can all answer.** An anonymous form that took one answer each without login recognised a repeat by network address and browser, so behind one company or school address everyone after the first was refused ([#176](https://github.com/nextcloud/formvox/issues/176)). Now only the browser remembers that it answered: opened again in that browser, the form says so and offers **Send another answer**, and the share dialog explains it. For one answer per person, turn on login: then it is one answer per account, and nothing in a new answer points at the account. Thanks to nursoda's analysis in [#179](https://github.com/nextcloud/formvox/pull/179).
- **Moving forms into the database no longer fills the activity stream, notifications and mail,** and takes the empty versions folders it leaves behind along ([#174](https://github.com/nextcloud/formvox/issues/174)).
- **Tidy menus.** The icons in a question's ⋯ menu and in the editor's ⋯ menu line up in one column, and Move to a section now has its icon. The results menu and a page tab's menu have icons too, each export showing its file type.
- **Buttons show which one is on.** Every FormVox button had the same light-blue look, so you could not see whether Edit or Preview was open, which view or chart type Results showed, or which button in a dialog does the job. Now the chosen one is blue, Delete is red, and quieter buttons are plain.
- **Dialog buttons side by side again.** With the Assistant app enabled, the buttons in the new form dialog, the condition editor and the share dialog stood stacked in the middle, because one of Assistant's styles reached them. They now line up on the right, the main button last.
- **Fields look as in the rest of Nextcloud.** On the public form, FormVox drew its own border, padding and text size over Nextcloud's text, number, date and time fields: a date or time sat at the bottom of its field and Safari cut it off, and the Date and Time labels hid the top border. These fields now look as everywhere in Nextcloud, and on a branded form their border takes the form's readable shade. The time question uses Nextcloud's time field too, as the date question does, and table cells keep Nextcloud's height, their text in the middle.
- **A clearer top bar in the editor.** It runs across the whole page, with Edit and Preview as a switch in the middle and Share, Results and ⋯ on the right; on a narrow screen it shows only icons. The ⋯ menu's entry to turn pages on or off has its text back, missing since 1.6.0.
- **The new form dialog stays put.** Esc while a form was being created hid the dialog although FormVox kept it open, so an AI error went unseen and New form did nothing until a reload. While the AI writes a form you can close it; a notification tells you when it is ready. The import dialog no longer shows its title as a tooltip over everything.
- **Translations that say what they mean.** Move to a page reads as a move in Dutch, German and French, and names the page in Ukrainian. German calls page routing *Seitenverzweigung* instead of a redirect, French Purple is *Violet*, and Ukrainian Duplicate, Blue and Spacer are corrected, so Blue and Cyan no longer share a name. Ukrainian now quotes with «» in the question menu, the format error, the notifications and the confirmation mail.
- **The full colour band on the cards.** An old style shrank the coloured top of each card in the forms overview to a narrow strip. It now runs across the whole card, and a long title stays clear of the Delete button.
- **The embed code you see is the one you copy.** Under Advanced in the share dialog, the Embed code box showed a stretch of FormVox's own JavaScript instead of the iframe code, although Copy copied the right one. The box now shows exactly what Copy copies, also after you change the width or height.
- **Embedded forms with a password can be sent.** ([#178](https://github.com/nextcloud/formvox/issues/178))
- **FormVox no longer opens the rest of Nextcloud to outside images,** tracking pixels included. Thanks to nursoda in [#170](https://github.com/nextcloud/formvox/pull/170).
- **Sensitive actions in the audit log.** With Nextcloud's Auditing / Logging app on, FormVox records API keys, webhooks, changes to the public link, deleting all responses and its admin settings, never a secret. Thanks to Andy Scherzinger in [#181](https://github.com/nextcloud/formvox/pull/181).
- **Updated dependencies**, including a security fix in DOMPurify.

---

## [1.6.0] - 2026-11-15

**FormVox 1.6 is here.** Notably faster at any size, because responses now live in the Nextcloud database instead of the form file. A PDF of every response, and permissions that follow Nextcloud's own throughout. Plus a public link that never hands out more than it should, and a new icon.

### Upgrade notes
Read these before you update: 1.6 keeps responses in the database, and is stricter than 1.5 in a few places.
- **Responses move into the database by themselves.** A background job moves existing forms in after the update, largest first, and any save, submission or settings change moves a form the moment it is touched. Nothing to do, but `occ formvox:migrate` moves everything now instead of waiting, `--status` shows what is left, and `--file-id=<id>` moves one form.
- **Restart PHP before `occ formvox:migrate`.** After an update through `occ`, restart PHP, or wait a minute, before you run `occ formvox:migrate`: until then PHP can still run the code of the version before.
- **Background jobs need system cron.** PDFs, confirmation emails, webhooks and the move into the database run as background jobs. With AJAX cron they wait until someone opens Nextcloud; set background jobs to Cron.
- **Back up the database and app data too.** A form's responses, its secrets (link, password, API keys, webhooks) and its uploads, branding images, ODT template and PDFs are no longer only in the `.fvform` file. Back up all three together with your files, or a files-only backup is missing the responses.
- **No way back without that backup.** Once a form has moved in, its file no longer holds the responses. Putting the 1.5 code back without restoring the backup from before the update first answers `503` for the whole instance, and then shows empty forms.
- **What is kept for 30 days.** A form whose file merely disappeared (removed on disk, a restore without it), and the forms of a deleted team folder, keep their responses for 30 days: `occ formvox:orphans` lists them and removes one at once. The forms in a deleted account's home, its trash included, lose their responses, uploads and PDFs when the account is deleted.
- **Not covered by Nextcloud's server-side encryption.** That encryption protects files; it does not reach the database or app data, so responses, secrets and respondents' uploads are not covered by it even when it is on. `occ encryption:encrypt-all` and `decrypt-all` leave them untouched.
- **A busy form answers `503`.** A form that is being saved answers `503` with `Retry-After` (reason `busy`) and the browser tries again on its own. It used to answer `409`, and on the public side sometimes "Form not found". Check integrations that expected `409`.
- **The external API and the results page can be paged.** Ask for `limit` (up to 1000) and `after`, and the answer carries `next`. Without those parameters both behave as before.
- **Every error has the same shape,** `{"error": "…", "reason": "…"}`, with a fixed `reason` that does not change with language. Several status codes now match their cause: a file that is not a FormVox form answers `422` with reason `broken_form` instead of a server error; the external API documentation lists them all.
- **API keys and webhooks work within their creator's rights.** Reading responses, also as a PDF, needs that the API key's creator may still download the form; a key whose creator lost that right gets `401`. A webhook is sent only while its creator may: check who created your webhooks.
- **Creating a response link follows Nextcloud's link-sharing settings.** Only someone whom Nextcloud allows to create link shares (Administration settings → Sharing: **Allow users to share via link and emails**, **Exclude groups from creating link shares**, **Limit sharing based on groups**) can create a form's response link or replace it with a new one; otherwise FormVox answers *Public links are not allowed*. Earlier versions did not check these settings. Only the person who creates the link counts, not the respondents; the security guide explains what to check.
- **Link passwords follow Nextcloud's sharing settings.** Where **Enforce password protection** is on (Administration settings → Sharing), a new response link gets a generated password, shown once, and its password can no longer be removed; links from before keep working as they are. This holds also when the form asks respondents to log in. A password must pass Nextcloud's password policy for shares. On Nextcloud 32 and later, the configuration presets from School up to Large organization (`config_preset` 4 to 9) switch enforcement on by default; the security guide explains how to switch it off or exclude groups. ([#171](https://github.com/nextcloud/formvox/issues/171))
- **PDFs in the API and webhooks.** `GET /forms/{fileId}/responses/{responseId}/pdf` returns a response's PDF. The `response.created` and `response.updated` webhooks carry a `pdf` block with `url`, `sha256`, `size` and `filename` (never the PDF itself), plus `pdf.status` and `pdf.generated_at`. The `sha256` always matches what the API gives.
- **When there is no PDF.** A webhook waits until its PDF is made and, after three tries, goes with `"pdf": null` when the PDF cannot be kept, so the response itself always arrives. A deletion carries `"pdf": null` too, and so does every event of a form that does not keep PDFs. On such a form the PDF route answers `409` with reason `pdf_disabled`, and before the background job has made a PDF it answers `409` with reason `pdf_not_ready`.
- **PDFs from the moment you turn them on.** **Keep a PDF of every response** is off by default, per form. Every response that comes in after you turn it on gets its PDF; earlier responses, including all responses from before the update, get none, and the PDF route answers `409` with reason `pdf_not_ready` for them.
- **Which answers applied, and which event.** Webhooks and the API now say which answers applied: `applicable_answers` holds the answers to the questions the respondent was shown, and `not_applicable` names the questions that did not apply. A webhook carries its event id as `event_id`, and names its form by `form.fileId`, the id the API knows it by, and by `form.id`.
- **Dates and numbers are checked for what they are.** A date must be a real day, a date-time a real moment, and a number, scale or rating answer a finite number of at most 64 characters (`1e400` is refused). The form always sent these; an API call with anything else now gets `400` with reason `invalid_answer`.

### New: a PDF of every response
- **Keep a PDF of every response.** A new switch in the share dialog, under the confirmation email, off by default. Turn it on and every submission gets its PDF right away, to download from the results. Leave it off and the form has no PDFs anywhere: not in the results, the API, the webhooks or the confirmation email.
- **The form as the respondent saw it.** The pages they went through and only the questions they were shown, with earlier answers filled in where the form refers to them, in their language and time zone, with your instance's theming and the form's description.
- **Who filled it in, on every page.** The PDF names who filled in the form, "Anonymous", or the API key that sent it. Every page carries the response id and "Page 1 of 3", so a loose printed page can be found again.
- **Made once, kept as long as the response exists.** It stays the same document when the form changes later. A changed response gets a new PDF, and a deleted response's PDF goes with it.
- **One name, everywhere.** A response's PDF is named after the form, the day it was sent and the response id: in a download, the API, the ZIP, the email and the webhook.
- **Export every response at once.** **Export PDFs (ZIP)** builds them in the background. For a form with many responses the ZIP holds what is ready and says how many are still on the way, and it ends with a manifest of every response and its PDF.
- **Email it to the respondent.** Turn on **Attach a PDF of the response** under the confirmation email. A signed-in respondent's confirmation, PDF included, goes to their account's e-mail address, and the form says so under the e-mail question. Anonymous respondents get the PDF only where the administrator allows it, with a daily limit per address and an hourly limit per form. A PDF larger than 8 MiB, or one that could not be sent three times, stays behind and the confirmation goes without it.
- **Built for integrations.** The external API and the webhooks carry the PDF alongside the response, with the answers that applied. The details are in the Upgrade notes.
- **Long answers, no problem.** A response full of text or line breaks no longer stops PDFs from being made, and a table keeps equal columns however long one cell is. An answer shortened in the PDF says so. The theming logo is scaled down once for the header.
- **A PDF that cannot be made says so in the app,** instead of leaving the results page for an error.

This feature was funded by the [Landesinstitut für Schulqualität und Lehrerbildung Sachsen-Anhalt (LISA)](https://lisa.sachsen-anhalt.de), which asked for it. Like the rest of FormVox, it is open source and available to every user.

### Faster, at any size
- **Responses live in the database.** Each one is stored in a short step of its own, instead of the whole form file being rewritten for every submission.
- **A busy form takes many submissions at once.\*** Up to 46% more submissions saved per second under heavy load, with no server errors.
- **Noticeably lighter under load.\*** Up to a third less server work per submission, and more than a quarter less when filling in signed in.
- **The editor opens about 3× faster\*\*** on a form with many responses, and needs much less memory per request.
- **Large forms load and export in pages.\*\*** The results page shows the newest responses first and loads more as you scroll. Exports and the PDF ZIP stream through a large form's responses instead of holding them all in memory.
- **A busy form is a moment's wait, not an error.** The form page, submissions, uploads, the external API and the editor all keep working while a form is being saved, and a browser that meets a busy form tries again on its own. Integrations: see the Upgrade notes.
- **Respondents never wait for webhooks, notifications or the confirmation email.** They go out from a background job shortly after the submission, tried again for about an hour if a webhook or mail server fails.
- **A submission is stored once, however often it arrives.** A browser that retries after "busy" is answered with the response already stored, including on forms that take one response per person.
- **Uploads are no longer limited to 50 an hour per address.** The limit now counts per response, with a higher hourly ceiling per address.
- **Existing forms move in without losing a thing.\*\*\*** Responses, links, keys and uploads arrive intact, and a form file shrinks to a fraction of its size.

\* *Load test on a 1 vCPU test server (Nextcloud 35, MySQL), 200 respondents at once, three runs of 1,000 submissions: this version saved 8.9–9.7 a second against 6.4–6.6 for the previous version (+39–46%) and gave no server error, where the previous version repeatedly ran out of database connections ("Too many connections"). Server CPU time per stored response, from the first to the last submission: −28 to −33% at 200 at once, and −27 to −28% filling a form signed in, from 0 to 5,000 responses. A second test on a later build gave 8.8–9.1 a second and the same CPU per submission within the spread. The two versions differ in more than storage, so take the figures as a direction, not an exact number for your own server.*

\*\* *A form with 5,180 responses on the same test server: the editor opened in 102 ms and sent 1.2 kB, against 368 ms and 1.8 MB, and at 20,180 responses it still took 112 ms. Times are as the client saw them, network included. PHP's peak memory per request was 14–25 MB instead of 35–41 MB; a request for everything at once still grows with the form, to 84 MB at 20,180 responses. Fetching those 20,180 responses in pages of 2,000, as the results page does, took 0.4 s for the first page and 2.6 s for all 11 (later build).*

\*\*\* *The 176 forms on the test server, 15,682 responses in all, moved in. Every response arrived with the same content (checked by hash), and the links, passwords, API keys, webhooks and uploads were the same afterwards. The form files shrank from 16.6 MB in total to 183 kB; three forms of 5,180 responses went from 5.2–5.5 MB to under 1 kB each. In a separate test the background job moved 1,200 small forms in three consecutive cron runs.*

### Permissions, the Nextcloud way
- **One rule for everything.** FormVox follows Nextcloud's own permissions, ACL included: in the app, on a public link, through the external API and in WebDAV.
- **An API key works within its creator's rights.** Reading responses, also as a PDF, needs that the key's creator may still download the form, as an export in the app does. A key whose creator lost that right stops working.
- **A webhook too.** It sends every response out, like an export, so it is made, redirected or sent only while its creator may download the form. The share dialog shows one that lost that right as inactive.
- **Preview without download is respected.** A share without download permission shows the responses and the results only where Nextcloud lets that person preview the file.
- **Opening a public link, or dropping its password, takes full rights,** whatever value a request sends.
- **Taken away means taken away.** The editor loses its editing rights the moment they are taken away.

### Your data, safe
- **A public link never hands out a form's responses or its own folders.** Downloading a shared folder that holds a form no longer gives out the form file with its responses, and the folders a form keeps for its uploads, branding and PDFs do not exist for a public link.
- **Old responses and secrets never come back.** Restoring an old version, or putting a form file back over another, brings back only the form's content: questions, pages, settings. Its responses and secrets always stay where they are.
- **Encrypting or decrypting all your files no longer touches a form's responses.**
- **A copy, or a `.fvform` uploaded from outside, always starts empty:** no responses, link or keys, whatever the file carries.
- **Deleting a response deletes its uploaded files too,** instead of leaving them in a trash nobody checks.
- **Deleting a form for good deletes its responses too.** When a form is removed from the trash, or the trash is emptied, its responses, uploads, PDFs and keys are gone right away, in a personal folder and in a team folder alike. A form in the trash keeps everything and comes back complete.
- **The PDFs of responses, and branding images, open only from Nextcloud's own pages,** never from a link elsewhere.
- **The link password is protected against guessing everywhere,** and a new password or link signs every visitor out.
- **Hidden means not stored.** A question hidden by a condition, or on a page that routing skips, is never required and its answer is never stored, also through the external API. This is enforced on the server, not only in the browser.
- **A second tab can no longer overwrite newer changes.** The editor checks the version it last saw before saving, and offers to reload on a conflict.

### A look of its own
- **A form has its own icon in Files.** A purple clipboard, in the list and grid, search, shares and the New menu, on light and dark themes. Its thumbnail no longer reads the form, so it is lighter on every save.

### Clearer wording
- **American spelling throughout,** as Nextcloud's own: "license", "organization".
- **Accounts, as in Nextcloud.** "Accounts" where Nextcloud says accounts, and labels in sentence case.
- **Plurals that read right** in every language: "1 option", "3 options".
- **Every translation carries over** to the new wording: Dutch, German, French, Catalan and Ukrainian.

### Fixed
- **New responses notify the form's creator, also in a Team Folder.** A form in a Team Folder notified an arbitrary member of the folder, and which one could change on its own ([#146](https://github.com/nextcloud/formvox/issues/146)).
- **Formal German shows FormVox in German.** An instance or account set to "Deutsch (Förmlich: Sie)" saw FormVox, and the PDFs made in the background or through the API, in English.
- **Public links work for forms in an S3 home folder or an older Team Folder.**
- **Forms in a team folder work whatever the data directory's path,** also a long one, as in a snap install.
- **A form that is not open yet shows the time in a readable time zone,** not bare UTC.
- **A date question's first and last allowed day are the days the creator picked.** East of UTC they were stored a day early; an existing form keeps its limits until the question is saved again.
- **A number too large to hold no longer breaks the results summary.**
- **A full quota never cuts a form off mid-write.** Nextcloud's silent truncation on a full quota is now caught and undone.
- **Forms open from Files again on every supported Nextcloud** (32 to 35).
- **A form moved to a team folder or external storage keeps its uploads, branding images and templates.**
- **Quick edits no longer stop the editor with "changed elsewhere".**
- **Forms no longer vanish from the list while responses come in,** and a settings save no longer drops its settings silently when the form was busy.
- **Long titles and file names in other scripts no longer break forms, uploads or exports.**
- **Exports download with any title.** Their file names are plain letters now; on Nextcloud 35 a title with "½" or "÷" made every download fail.
- **Answer checks and the confirmation email are translated** in Dutch, German, French, Catalan and Ukrainian.

---

## [1.5.0] - 2026-09-21

> **Upgrading from 1.4.6?** Version 1.4.7 was tagged but never published to the App Store, so its three fixes are listed here: 1.5.0 is the first release to carry them — the captured email addresses ([#143](https://github.com/nextcloud/formvox/issues/143)), Team Folder links on folders with many groups ([#136](https://github.com/nextcloud/formvox/issues/136)) and branding on the public form page ([#142](https://github.com/nextcloud/formvox/issues/142)).

### Fixed
- **Captured email addresses disappeared from the results.** Turning on "Send confirmation email" adds a hidden email question to the form, and respondents' addresses are stored against it. Turning the setting back off deleted that question, so the collected email answers no longer had a column to show in — every other answer stayed, only the emails vanished from the results and exports. Disabling the setting now keeps the question (it is simply no longer used for sending) once responses exist, so the addresses stay visible. If you already hit this, the addresses were never lost — they are still in the form and come through in a JSON export. ([#143](https://github.com/nextcloud/formvox/issues/143))
- **Public links to forms in a Team Folder with many groups returned 404.** A form stored in a Team Folder that was shared through a large number of groups — one had 27 on a single folder — could become unreachable: its public link answered 404 for everyone, while the same form opened fine for logged-in members. Those links open again now, whatever the number of groups on the folder, and opening a public form is a little quicker too. This follows on from the Team Folder fixes shipped in 1.4.5. ([#136](https://github.com/nextcloud/formvox/issues/136))
- **Branding colours were saved but not fully applied on the public form page.** A chosen accent colour and background colour would save, yet much of the public page stayed Nextcloud-default blue. The whole page now follows the branding you set — the header, the buttons (including the Next and Previous buttons), input outlines and accents — not just a few elements, and the page background takes your chosen background colour instead of staying blue behind the form. Whatever background colour you pick stays readable in both light and dark mode. Branding set on a single form keeps working over the global house style, so a form with its own colours is not changed when an admin later adjusts the default. (One part is still outstanding: the date-picker popup does not yet follow branding.) ([#142](https://github.com/nextcloud/formvox/issues/142))

### Changed
- **Nextcloud 35 is now supported, and Nextcloud 30 and 31 are not.** The supported range is now Nextcloud 32 to 35, matching the rest of the Vox app family. Verified on a 35.0.0 instance: enabling the app, the migration, creating and editing a form, minting a public link, and an anonymous submission through the proof-of-work challenge all work, with no errors or deprecation warnings in the server log. If you run Nextcloud 30 or 31, stay on 1.4.6 until you have upgraded the server. Nextcloud 35 itself requires PHP 8.3; FormVox keeps a PHP 8.2 floor so it still installs on Nextcloud 32–34 instances that run 8.2.

---

## [1.4.6] - 2026-09-11

> **Upgrading from 1.4.4?** This release also contains everything listed under 1.4.5 below. Version 1.4.5 was tagged but never published to the App Store, so 1.4.6 is the first release to carry those two fixes — the stable public share link ([#135](https://github.com/nextcloud/formvox/issues/135)) and Team Folder links on LDAP/AD ([#136](https://github.com/nextcloud/formvox/issues/136)).

### Fixed
- **AI form generation settings could not be saved.** Saving the admin AI settings — enabling generation, the question or document-size limits, the source-upload and conditional-logic switches — failed silently: the panel errored the moment it tried to persist, so no change ever stuck and the toggles snapped back. The settings now save as expected. The subscription notice on the same admin page was affected by the same underlying flaw and showed blank or malformed text; it now renders correctly, including the user count in the support message.
- **Two demo-form placeholders lost their translations.** The internal service split dropped a non-breaking space before the ellipsis in the "Write a short bio …" and "Share your thoughts …" placeholders of the example form. Every translation is keyed on the original text, so both fell back to English in Dutch, German, French, Catalan and Ukrainian. The original spelling is restored and the translations apply again.

---

## [1.4.5] - 2026-09-04

### Fixed
- **Public links to forms in a Team Folder returned 404 on LDAP or AD instances.** Opening a form stored in a Team Folder (Groupfolder) needs an account that can see that folder, and FormVox looked those members up with a direct database query against local group membership. On an instance where groups come from LDAP or Active Directory that membership lives in the directory, so the query found nobody, no account was available to open the file, and every public link answered 404 — while the same form opened fine for logged-in members, and fine from a personal folder. Members are now resolved through Nextcloud's group API, which asks every configured backend. Team Folders shared with a Team (Circle) also work now; those were not consulted at all. ([#136](https://github.com/nextcloud/formvox/issues/136))
- **A form's public link could change on its own, breaking every link already shared.** The link's token was accepted from whatever the browser sent along with a save, so any save carrying an outdated copy of the form settings silently replaced the link — and the previous URL stopped working for everyone who had it. This happened when several people could edit a form: a colleague with an older browser tab, or one who had opened the form before the link existed, rotated the token on their next edit. The token is now owned by the server and never changes as a side effect of saving: it is created once, kept through every settings change (access restrictions, notification recipients, password, expiry), and only replaced when you explicitly ask for a new link. Replacing a link is now its own action in the share dialog, with a confirmation naming the consequence. New tokens use the same human-readable character set as Nextcloud's own share links. ([#135](https://github.com/nextcloud/formvox/issues/135))

---

## [1.4.4] - 2026-09-02

### Fixed
- **The [Max] field vanished from an option and could not be brought back.** Clearing a maximum you had typed stored `null` rather than removing the limit, and a null value breaks the Nextcloud text field, which renders its value with `.toString()`. The field then failed to render at all: the option kept whatever limit was already saved, but nobody could see or change it. Clearing a maximum now removes the limit properly, and options already holding a null are repaired when the form is opened. The score field in quiz mode had the same flaw, where clearing a score also switched quiz mode off. ([#134](https://github.com/nextcloud/formvox/issues/134))
- **Other number settings could disappear the same way.** The scale minimum and maximum, the star count, the file size and count limits, the selection minimum and maximum, and the character limit were all bound the same way as the option maximum, so a null stored in any of them made that whole settings block fail to render. All numeric inputs in the question editor now go through one shared field component that never feeds the Nextcloud text field a null, so no current or future number setting can crash the editor this way; forms already holding a null are still repaired when the question loads. ([#134](https://github.com/nextcloud/formvox/issues/134))
- **Text fields could crash the editor and the public form the same way.** The same null flaw applied to every text field — an option's label, the question title and description, scale end labels, matrix and table headers, custom-validation messages, the form title, and branding blocks — as well as the text and number inputs a respondent fills in. A null in any of these (which a form built through the API or an import could carry) made the surrounding block, or the whole public form, fail to render. Every affected field now coerces a null to empty on load, and forms already holding one are repaired when opened. ([#134](https://github.com/nextcloud/formvox/issues/134))
- **The options editor went blank on some forms.** A form whose choice options were stored as plain text rather than as objects crashed the whole question editor, so no option rows were drawn at all. Such options are now converted to proper options as the question loads, keeping their text as the label. This shape is not something the editor itself produces, but it is accepted by the REST API and is how table columns store their options, so a form built through the API or assembled by hand could carry it.
- **Option rows were hard to use on a narrow screen.** The row holding an option's label, its maximum and the delete button was allowed to shrink and never wrapped, so with a long label in a narrow pane the Max field dropped from 80 to about 46 pixels and on a phone the fields were squeezed together. The number fields now keep their width, the label keeps a sensible minimum, and below 768px the row wraps onto a second line with the delete button staying at the end.

### Changed
- **Dependency updates.** Bumped `@nextcloud/vue` 9.9.0 → 9.11.0, `@nextcloud/dialogs` 7.4.1 → 7.5.0, `vue` 3.5.41 → 3.5.42, `axios` 1.19.0 → 1.20.0, `markdown-it` 14.3.0 → 14.3.1, `fast-xml-parser` 5.11.0 → 5.11.1, `webpack` 5.109 → 5.110 and related build tooling to their latest compatible releases.

---

## [1.4.3] - 2026-08-25

### Fixed
- **The "This question is required" message appeared twice.** Text, number and long-text questions printed the message next to their own field and again below it, and the two copies shared one HTML id, which broke the link screen readers follow from the input to its error.
- **A number or time question could report "required" while visibly filled.** Typing letters into a number field leaves the browser holding text it refuses to parse, so the form saw no answer at all and asked for one that appeared to be there. Such a field now says "Enter a number" (or "Enter a valid time") instead.
- **The subscription notice said "invalid or expired" whatever was actually wrong.** The licence server distinguishes four refusals — the key expired, it is unknown, it is already registered to another Nextcloud instance, or it was deactivated — but FormVox collapsed all of them into one message. Each needs a different response: a renewal, a typo check, or a call to us about a server move. Every reason now gets its own message, and an expired subscription names the date it lapsed instead of only saying that it did.
- **"View subscription options" did nothing when already on the Support tab.** The licence notice sits above the tab bar and stays visible everywhere, so on Support its button pointed at the tab you were already looking at. It is now shown only where it has somewhere to go.
- **Telemetry mis-detected Nextcloud Enterprise.** The subscription check read the *Extended Support* add-on rather than the subscription itself, so instances with a plain Enterprise subscription were reported as Community. It now uses `IRegistry::delegateHasValidSubscription()` (public API since NC 17). This only affects the usage figures reported back to VoxCloud; nothing in the app behaves differently.

### Changed
- **Interface wording now follows the Nextcloud guidelines.** Labels that used Title Case are sentence case ("Total forms" rather than "Total Forms"), and "…" in progress text is a real ellipsis. Product names keep their capitals. Existing translations were carried over, so nothing became untranslated.
- **Removed an unused dependency.** `vue-easymde` was declared but never imported — the markdown editor uses `easymde` directly. Dropping it clears two high-severity advisories that reached the app only through that unused package.

### Internal
- **Groundwork for community translations.** The translation files are no longer maintained by hand: FormVox now generates a POT template and per-language PO files, the layout the Nextcloud translation bot expects. A request to add FormVox to the community Transifex project is pending; until it is accepted nothing changes for users, and Dutch, German, French, Catalan and Ukrainian ship as before.

---

## [1.4.2] - 2026-08-25

### Fixed
- **Responses submitted to forms in Team/Group folders could silently disappear.** When a form lived in a shared folder, the public submission was opened through an account that could see the form but not necessarily write to it — so on read-only members or advanced-permission rules the response write was refused without any error, while the respondent still saw "Thank you!". FormVox now resolves the form through an account that can actually write, and surfaces a clear error instead of losing the response if none can. ([#90](https://github.com/nextcloud/formvox/issues/90), [#101](https://github.com/nextcloud/formvox/issues/101))

### Changed
- **Licence reporting now counts users the same way everywhere.** FormVox already counted all users correctly; it now also reports how many accounts are disabled, and identifies the instance the same way IntraVox and IntroVox do. Previously each app derived that identifier differently, so the same server looked like several — which made usage impossible to line up across apps. Instances update automatically; nothing needs to be reconfigured.
- **Dependency updates.** Bumped `odf-kit` 0.13.10 → 0.14.1, `@nextcloud/vue` 9.8.2 → 9.9.0, `vue` 3.5.38 → 3.5.41, `dompurify` 3.4.12 → 3.4.14, `axios` 1.18.1 → 1.19.0, `markdown-it` 14.2.0 → 14.3.0, `fast-xml-parser` 5.10.1 → 5.11.0, `sass` 1.97 → 1.103, `webpack` 5.104 → 5.109 and related build tooling to their latest compatible releases, picking up upstream security and bug fixes.

---

## [1.4.1] - 2026-08-11

### Fixed
- **Code-integrity error on the FormVox file icon.** Earlier versions copied a file-type icon into Nextcloud's signed `core/` directory, which raised an `EXTRA_FILE` integrity warning and could stop Nextcloud AIO from starting. FormVox no longer writes into core, and the upgrade now removes the leftover file automatically so existing installs self-heal. The `.fvform` icon is unchanged — it's served from the app itself. ([#128](https://github.com/nextcloud/formvox/issues/128))

---

## [1.4.0] - 2026-07-14

### Added
- **Excel (.xlsx) export.** Results can now be downloaded as a real Excel spreadsheet alongside CSV. Because .xlsx has no encoding or separator guesswork, umlauts and columns are always correct in every Excel language — the definitive fix for spreadsheet display issues. Built without any new dependencies. ([#114](https://github.com/nextcloud/formvox/issues/114))
- **Selection and character limits.** Multiple-choice questions can be given a minimum and maximum number of selections, and long-text questions a maximum character count, with a live counter shown to respondents. Both are enforced on the server. ([#113](https://github.com/nextcloud/formvox/issues/113))
- **Ukrainian translation.** FormVox is now available in Ukrainian. ([#115](https://github.com/nextcloud/formvox/issues/115))

### Fixed
- **German umlauts were corrupted in the CSV export when opened in Excel.** The export combined a UTF-8 marker with a separator directive that Excel treats as mutually exclusive, so accented characters like "ö" showed as garbled text. The CSV now keeps characters intact across locales; for guaranteed-correct columns everywhere, use the new Excel export. ([#114](https://github.com/nextcloud/formvox/issues/114))
- **Quiz score could exceed 100%.** For multiple-choice questions with partial points, the maximum possible score was miscalculated, so results like "15 out of 12.75" appeared. The maximum is now the sum of all correct options. ([#118](https://github.com/nextcloud/formvox/issues/118), thanks to @taigi100 for the report and fix)
- **Table and matrix answers now fill custom ODT template tables.** Using the `{#…}` loop syntax in a template table now repeats a row per answer entry, so custom templates get real tables instead of flat text. ([#112](https://github.com/nextcloud/formvox/issues/112))
- **Download and delete buttons on the results page moved to the left**, next to respondent names, and stay in view when scrolling wide forms with many questions. ([#121](https://github.com/nextcloud/formvox/issues/121))
- **Multi-page forms could become unsubmittable.** A question that ended up assigned to no page (e.g. after deleting its page, or from an auto-generated confirmation-email field) was invisible to respondents but still required by the server. Such questions are now always shown, and forms stay submittable.
- **Missing translations filled in.** Around 70 interface strings added in recent releases were not translatable; they are now translated across all supported languages.
- **Hardened performance and security across the app.** A full review of the codebase led to fixes for response-handling under concurrency, form-data write safety, public-page data exposure, and spreadsheet-formula safety in exports.

### Changed
- **Document toolkit updated** (`odf-kit` 0.9.4 → 0.13.10), which brings the table-row repetition needed for ODT template loops ([#112](https://github.com/nextcloud/formvox/issues/112)).
- **Dependency updates.** Bumped axios, dompurify, markdown-it, postcss, fast-xml-parser, fast-uri, linkify-it, immutable and form-data to their latest patch/minor releases, including security fixes.

---

## [1.3.1] - 2026-07-07

### Fixed
- **Forms list could take minutes to load on instances with slow external storage.** The forms overview scanned the file index of the entire instance and touched every user's storage — including slow SMB/network mounts of other users. It now only looks at storages you actually have access to, using an indexed lookup. On large instances this brings the overview from minutes back to milliseconds. The admin statistics panel got the same treatment. ([#110](https://github.com/nextcloud/formvox/issues/110))
- **Table and matrix answers now export as real tables in ODT.** The per-response ODT export rendered table/matrix questions as flat "Row 1: …" text lines; they are now proper formatted tables with a header row. Note: custom ODT templates use plain-text placeholders, so answers stay flat text there. ([#111](https://github.com/nextcloud/formvox/issues/111))

Note: forms that were copied onto external storage outside of Nextcloud may need a rescan (`occ maintenance:mimetype:update-db` or the automatic one during app upgrade) before they show up in the list.

---

## [1.3.0] - 2026-06-22

### Added
- **Nextcloud 34 support.** `info.xml` now declares `max-version="34"` and the app has been tested end-to-end on a clean NC 34.0.0 install.
- **Markdown alignment toolbar.** Description fields now have left / center / right alignment buttons that persist with the form and apply on the public page. ([#98](https://github.com/nextcloud/formvox/issues/98))
- **Info block question type.** New non-input question type that renders markdown content (heading, lists, links, etc.) anywhere in a form. Skipped in validation, results summary, table, and CSV export — mirrors how section headers already behave. ([#64](https://github.com/nextcloud/formvox/issues/64))
- **Consent question type.** Single-checkbox question type that requires an explicit tick when marked required — useful for GDPR consent, terms acceptance and similar. Stored as boolean, rendered as "Yes" / "No" in results and CSV. ([#94](https://github.com/nextcloud/formvox/issues/94))
- **Per-option capacity limits.** Choice / multiple-choice / dropdown options can now have an optional maximum number of selections. Reached options show a "Full" badge on the public form and the server rejects further selections. The "{n} left" badge updates after each submit. Only counts for questions with a capacity are exposed in the public payload — counts of other questions stay private. ([#104](https://github.com/nextcloud/formvox/issues/104))
- **Email confirmation to respondent.** A toggle in the share dialog automatically adds a hidden email question to the form and sends the respondent a plain-text confirmation after each submit. Subject and body can be customised; failures are logged and never block the submit. ([#103](https://github.com/nextcloud/formvox/issues/103))
- **Admin-managed form templates.** New "Templates" tab in admin settings lets administrators snapshot any existing form into an instance-wide template. Templates appear in the "New form" gallery for every user alongside the built-in ones, with shared / responses / lock state stripped from the snapshot. ([#100](https://github.com/nextcloud/formvox/issues/100))

### Changed
- **Minimum Nextcloud version raised from 28 to 30.** NC 28 and 29 have reached end-of-life. This unlocks `@nextcloud/vue` v9, `@nextcloud/files` v4 and the modern attribute-based controller API.
- **Frontend dependency bumps.** `@nextcloud/vue` 9.8, `@nextcloud/dialogs` 7.4, `@nextcloud/axios` 2.6, `@nextcloud/router` 3.1, `@nextcloud/files` v4 (migrated to the v4 plain-object `IFileAction`).

### Fixed
- **NC 34: removed `OC::$server->getX()` getter calls.** Replaced with constructor DI on every call site (`AiFormGeneratorService`, `BrandingService`, `RegisterMimeType`) — without these, the AI extraction, branding image route and `RegisterMimeType` repair step would have fataled on NC 34.
- **NC 34: `Notifier::prepare()` now throws `UnknownNotificationException`** instead of `\InvalidArgumentException`, removing the deprecation warning that NC 33/34 emit on every notifications poll.
- **NC 34: `ImportController` annotations migrated to PHP attributes** (`@NoAdminRequired` → `#[NoAdminRequired]`).

---

## [1.2.5] - 2026-06-22

### Fixed
- **Nextcloud Enterprise instances were never recognised in telemetry.** The telemetry instance hash was computed differently from the license `instance_url_hash` (different fallback source and/or no URL normalisation), so the license server's enterprise-claim validation could never match the two. `TelemetryService::getInstanceHash()` now delegates to `LicenseService::getInstanceUrlHash()`, guaranteeing both are byte-for-byte identical. Existing instances will report under a new (correct) instance hash on their next telemetry run.

---

## [1.2.4] - 2026-06-08

### Changed
- **Telemetry no longer sends organization name or contact email** — These two fields were the only PII in the FormVox telemetry payload and were inconsistent with MetaVox/IntraVox, which never sent them. The "Your organization (optional)" form on the Support tab and the underlying `/api/settings` GET/POST endpoints have been removed; previously stored values stay in `appconfig` but are no longer read or transmitted.

### Fixed
- **Telemetry reports missing host/country fields** — FormVox's telemetry payload didn't include `defaultTimezone`, `defaultLanguage`, `databaseType`, `osFamily`, `webServer`, `isDocker` or `countryCode`, so the license server's All Instances dashboard showed "—" for country and OS on almost every FormVox install. The payload now matches MetaVox/RoomVox and includes the same fields, letting the server populate country via `default_phone_region` or the timezone fallback.

---

## [1.2.3] - 2026-05-30

### Added
- **Catalan translation** — Full Catalan (ca) translation added, contributed by @NefixEstrada. ([#96](https://github.com/nextcloud/formvox/pull/96))

### Fixed
- **Public form submit stuck on "Submitting…" on default Nextcloud installs** — The browser blocked the anti-bot Web Worker because the default Nextcloud CSP did not allow it. Public form pages now explicitly allow it. ([#95](https://github.com/nextcloud/formvox/issues/95))
- **Form submitted "successfully" but the response disappeared** — Some storage backends silently rejected the response write while the UI still showed "Thank you!". The write result is now verified and a real error surfaces instead of a false success. ([#97](https://github.com/nextcloud/formvox/issues/97))
- **Multi-page forms skipped pages on "Next"** — Clicking Next jumped from page 1 to page 3 because the button accidentally also triggered the form submit. The button type is now correct so each click moves exactly one page. ([#99](https://github.com/nextcloud/formvox/issues/99))
- **Page-routing rules on choice questions didn't match** — A rule like "if answer = Ja → go to page 3" never fired because the routing editor saved labels while the form stored option ids. Both forms of rule now match correctly. ([#99](https://github.com/nextcloud/formvox/issues/99))

---

## [1.2.2] - 2026-05-18

### Fixed
- **Required questions inside a hidden section blocked submission** — When a section had a `showIf` condition that evaluated false, the section (and the questions inside it) were not shown to the respondent — but the server still enforced `required: true` on those hidden questions, rejecting the submit with "Question 'X' is required". Server-side validation now treats any question whose parent section is hidden as hidden too, matching the frontend behaviour. ([#92](https://github.com/nextcloud/formvox/issues/92))
- **CSV export opened as a single column in non-English Excel locales** — Dutch, German, French (etc.) Excel installations default to `;` as list separator and parsed our comma-separated CSV as one giant column per row. The export now prepends a `sep=,` directive so Excel honours the comma regardless of locale; RFC 4180 parsers (Pandas, R, LibreOffice) treat it as a non-data line. ([#91](https://github.com/nextcloud/formvox/issues/91))
- **Sections appeared as empty columns/rows in results** — Sections are UI grouping containers, not questions, but the summary view, the responses table and the CSV export all looped over `form.questions` indiscriminately and emitted an empty column for each section. All three code paths now skip section items.
- **AI form generation modal stayed open after completion** — Three combined regressions: the polling loop checked for status `4` while NC TaskProcessing returns `3` for "successful", `showSuccess` was never imported, and the success branch tried to navigate to a non-existent fileId. The modal now closes correctly, shows the success toast, and emits a new `ai-completed` event that the parent uses to refresh the form list so the newly generated form appears on the homepage without a manual reload.

### Changed
- **Upgraded `sass-loader` to v16** (modern Dart Sass compiler API).

---

## [1.2.1] - 2026-05-12

### Changed
- **Pricing removed from admin Support tab** — The Support tab no longer hardcodes subscription tiers and prices. A single "View pricing & plans" button now links to voxcloud.nl/pricing/#formvox where pricing is maintained. Reason: keeping prices in the app required a new App Store release for every price change (review time: days to weeks); the website can be updated instantly. The Support tab now focuses on installation state, organization details, and subscription-key management.
- **Telemetry transparency expanded** — The "What we collect" list in the Anonymous Usage Statistics section now accurately reflects every field actually sent in the telemetry payload, including the organization name and contact email (only sent if filled in by the admin) and the new Extended Support flag (see below). The previous list omitted these fields.

### Added
- **Extended Support / Enterprise flag in telemetry** — The telemetry payload now includes `hasExtendedSupport`, sourced from Nextcloud's public `OCP\Util::hasExtendedSupport()` API (NC 17+). Returns false on any failure so a Community instance is never reported as Enterprise. The license key is sent alongside so the license server can cross-check the claim against an active subscription — the boolean alone is unauthenticated and could otherwise be spoofed. Required for the Nextcloud ISV partnership where bundled-license customers need automatic recognition.
- **Description links open in a new tab** — Links in form, section and question descriptions now open in a new browser tab with `rel="noopener noreferrer"`, so respondents don't lose their in-progress form when they click a reference link. ([#87](https://github.com/nextcloud/formvox/issues/87))

### Removed
- "What a subscription includes" checklist with green checkmarks — content moved to voxcloud.nl/pricing/#formvox.
- Hardcoded pricing tiers (Free + €19/€59/€139/year + Contact us) — content moved to voxcloud.nl/pricing/#formvox.
- Standalone "Learn more about FormVox" contact block at the bottom of the Support tab — replaced by an inline "Questions? info@voxcloud.nl" link next to the new pricing CTA.

### Fixed
- **Submit failed on password-protected public forms** — After entering the share password the user could open the form but every submit was rejected with "Password required" because the frontend never replays the password on subsequent requests. The authenticate flow now sets a signed, HMAC-protected `formvox_pw_<fileId>` cookie (1 h validity, `SameSite=Lax`) which the share-gate accepts as proof of password possession on submit and upload. ([#82](https://github.com/nextcloud/formvox/issues/82))
- **Date picker selected the day before in non-UTC time zones** — Picking 17 May in CEST was serialised as `2026-05-16` because the previous implementation called `toISOString()` (UTC) on a `Date` constructed at local midnight. Date questions now serialise using local Y-M-D and parse `YYYY-MM-DD` strings into a local-midnight `Date` so the displayed date always matches the picked date. ([#80](https://github.com/nextcloud/formvox/issues/80), [#89](https://github.com/nextcloud/formvox/issues/89))
- **CSV export still fragmented in Excel** — `fputcsv()` used PHP's default `\n` record separator while in-cell newlines were normalised to `\r\n`, producing mixed line endings that some Excel versions interpreted as a new row inside a quoted cell. Both writes now use the explicit `eol: "\r\n"` argument so record terminators and in-cell newlines are consistent CRLF. ([#83](https://github.com/nextcloud/formvox/issues/83))
- **Question labels shoved sideways in Microsoft Edge** — The flex container holding a question label and the TTS button could grow horizontally beyond its parent in Edge when the label was long. The label is now a shrinkable flex item (`flex: 1 1 auto; min-width: 0`) with `overflow-wrap: break-word` and the row allows wrapping, matching the layout other browsers already produced. ([#84](https://github.com/nextcloud/formvox/issues/84))
- **"Move to section" did nothing when Pages were enabled** — The pages-mode draggable did not listen for the `move-to-section` event from the question overflow menu, and questions dragged under a section header did not become visually nested because the wrapper that applies the indent style was only rendered in single-page mode. Both code paths now match: dropdown moves work, drag-into-section auto-assigns the `sectionId`, and dragging a section header carries its children with it on the same page. ([#88](https://github.com/nextcloud/formvox/issues/88))

---

## [1.2.0] - 2026-05-05

### Added
- **Bot protection that works behind NAT** — Public form submissions are now protected by an ALTCHA-style proof-of-work challenge solved in the user's browser, replacing per-IP rate limiting as the primary anti-bot defense. Cost is paid per browser, so an organisation with hundreds of users behind a single NAT IP all submit without throttling. The challenge is invisible to legitimate users (~50–150 ms of work in a Web Worker), self-hosted (no third-party service, no external JS, no API keys, GDPR-clean), and adapts difficulty to the per-form submit rate so attackers pay more under load. The signature is bound to the form's file ID so a challenge issued for one form cannot be reused on another. Single-use replay protection via Nextcloud's distributed cache (Redis) with APCu fallback for single-server installs. ([#76](https://github.com/nextcloud/formvox/issues/76))

### Changed
- **Anonymous submit rate limit raised from 100/hour to 25 000/hour** — With ALTCHA now the primary defense, the per-IP limit becomes a wide safety net rather than the front line. The new ceiling comfortably accommodates large-organisation peaks (think 10 000 employees filling in a training evaluation in one hour) while still bounding pathological abuse if the cache backend goes down.

### Fixed
- **Form description rendered as plain text on the public form** — The form description on the public response page now renders as markdown instead of literal text with the raw `#`/`*` characters and collapsed newlines. Headings, lists, links, code, and blockquotes in the form description, section descriptions, and the in-editor markdown preview all render with proper visual styling. ([#63](https://github.com/nextcloud/formvox/issues/63))
- **"Form not found" / "Access forbidden" for logged-in respondents on restricted folders** — When a public form had `require login` enabled and was stored in a Group Folder or Team Folder the respondent was not a member of, the submission failed because the authenticated submit path used a user-context file load. Authenticated respondents now use the same admin-bypass loader as anonymous submissions, so the share link plus token (and any `allowed_users`/`allowed_groups` rules) are the only gate — no folder ACL needed. ([#77](https://github.com/nextcloud/formvox/issues/77))

---

## [1.1.5] - 2026-05-04

### Added
- **Markdown editor for descriptions** — Form description and per-question/section descriptions now use a native Nextcloud-style markdown editor (EasyMDE) with a toolbar for bold, italic, headings, lists, links, images, and preview. Includes a custom drag handle to resize the editor vertically.

### Changed
- **Form editor layout redesign** — Top-level form actions (Edit/Preview tabs, Share, Results, and the Pages/Branding/Settings overflow menu) now live in a sticky page header at the top of the editor, instead of a horizontal bar that visually appeared to belong to the form description. Question and section creation moved to a dedicated "+ Add question" rail below the question list — the spot where the cursor naturally lands after editing the previous question.

### Fixed
- **Conditional logic broke for multiple-choice answers** — `showIf` evaluation now correctly handles array answers from multiple-choice/checkbox questions in both the frontend evaluator and PHP backend, instead of comparing the whole array against a single value. ([#71](https://github.com/nextcloud/formvox/issues/71))
- **CSV export of table answers showed internal column ids** — Table-type answers in CSV exports now use the column labels from the form definition instead of internal column ids. ([#70](https://github.com/nextcloud/formvox/issues/70))
- **Orphaned fields persisted after question type change** — Switching a question's type (e.g. from `scale` to `text`) now strips type-specific fields (options, scale bounds, rating, matrix, table, file, validation, date bounds) so the saved question matches its new type. ([#69](https://github.com/nextcloud/formvox/issues/69))
- **Newlines in answers broke CSV row alignment** — Long-text answers containing newlines are now normalised to `\r\n` per RFC 4180 before being written to CSV, so spreadsheets parse rows correctly. ([#65](https://github.com/nextcloud/formvox/issues/65))

---

## [1.1.4] - 2026-04-24

### Fixed
- **Description textareas overlap question actions when resized** — The question description and section description textareas in the form editor no longer have a resize handle, preventing them from growing over the per-question action buttons (edit/delete/drag) when dragged. Matches the existing behaviour of the top-level form description. ([#62](https://github.com/nextcloud/formvox/issues/62))

---

## [1.1.3] - 2026-04-24

### Fixed
- **Webhook "Enabled" toggle unresponsive** — The enable/disable switch in Share → Advanced Settings → Integrations now correctly reflects its state and persists changes. Previously the switch used a deprecated Vue prop API (`:checked` / `@update:checked`) which silently sent `undefined` to the backend, disabling webhooks without feedback. ([#61](https://github.com/nextcloud/formvox/issues/61))
- **Admin statistics no longer crash on user-backend errors** — `getUserCount()` now wraps `callForAllUsers()` in a try/catch and falls back to `1` if the user backend throws (e.g., LDAP timeout), keeping the admin stats page, license usage reporter, and telemetry job running.

### Changed
- **License usage reports now include `activeUsers30d`** — The daily license sync (`/api/licenses/usage`) now carries the same active-user metric that telemetry already reports, giving the license server full visibility of active instance usage.

---

## [1.1.2] - 2026-04-23

### Fixed
- **CSV export garbled German/special characters** — CSV export now includes a UTF-8 BOM so Excel on Windows correctly recognises the encoding ([#57](https://github.com/nextcloud/formvox/issues/57))
- **Results chart legend shows internal option IDs** — The chart legend now uses the same label mapping as the charts themselves ([#58](https://github.com/nextcloud/formvox/issues/58))
- **Unanswered questions blank in Results** — Unanswered questions now show "Not answered" (translated) instead of a blank dash ([#58](https://github.com/nextcloud/formvox/issues/58))

---

## [1.1.1] - 2026-04-23

### Added
- **External storage support** — Forms stored on external storage mounts (SMB, SFTP, S3, local mounts) can now be loaded via public share links ([#55](https://github.com/nextcloud/formvox/pull/55))

### Security
- Updated `fast-xml-parser` from 5.5.7 to 5.7.1 (fixes malicious CDATA/comment sanitization and stack overflow on long tag expressions)

---

## [1.1.0] - 2026-04-20

### Added
- **AI form generation** — Generate forms from a description, an uploaded document (PDF/DOCX/ODT/text), or both, using Nextcloud's built-in TaskProcessing API. Async pattern identical to nextcloud/assistant: the request returns immediately with a task id, the frontend polls, and a background `TaskSuccessfulEvent` listener materialises the form and sends a Nextcloud notification even if the user closes the browser tab. Includes heuristic truncated-JSON repair for less capable LLMs.
- **AI conditional logic** — The AI may add `showIf` conditions on generated questions when a follow-up is genuinely only relevant given a prior answer. Values are snapped to existing option values; forward references and circular dependencies are rejected by construction.
- **AI admin panel** — New "AI" tab in FormVox admin settings with provider-availability status (live-detected task type), per-instance enable/disable toggle, max-questions-per-form slider (3-20), max source-document size slider (1-25 MB), and toggles for source-document upload and conditional logic features.
- **Scheduled opening (`share_starts_at`)** — Share links can be scheduled to open in the future. Before the start time, visitors see a "This form is not yet open — opens at {date}" page; submissions/uploads are blocked server-side on all public endpoints.
- **Per-form branding logo uploads** — Logo and image blocks in per-form branding now upload to `.formvox-branding-{fileId}/` next to the `.fvform` file (mirrors the `.formvox-uploads-` pattern), travel along on form move, and are cleaned up on form delete ([#53](https://github.com/nextcloud/formvox/issues/53))
- **Result summary shows labels** — Radio/choice questions in the Results summary chart and legend now show the option label instead of the internal id ([#52](https://github.com/nextcloud/formvox/issues/52))
- **Full translations (EN, NL, DE, FR)** — 43 new user-facing strings for the AI flow, AI admin panel, scheduled opening and "not yet open" page are fully translated in all four supported languages

### Fixed
- **Share link date pickers don't persist changes** — Changing the expiration or opening date in the Share dialog now debounces and saves automatically instead of discarding the new value on reload
- **Notification icons missing on mobile/desktop clients** — All FormVox notifications now emit an absolute icon URL ([#54](https://github.com/nextcloud/formvox/issues/54))

### Changed
- **AI form generation is off by default** until the admin enables it (unless a provider was already installed when the admin first visits the AI tab, in which case it's enabled automatically for convenience)

---

## [1.0.2] - 2026-04-17

### Fixed
- **Telemetry error feedback**: The "Send report now" button now shows the actual server error message (e.g., rate limit, connectivity issue) instead of silently failing

### Security
- Updated `dompurify` and `follow-redirects` dependencies to fix moderate security vulnerabilities

---

## [1.0.1] - 2026-04-17

### Added
- **Team folder support** — Forms stored in Nextcloud Team Folders with object storage backends can now be loaded via public share links ([#49](https://github.com/nextcloud/formvox/issues/49))
- **Native date/time pickers** — Share link expiration and `datetime` question answers now use two separate native fields (date + time) side-by-side for a consistent, accessible experience ([#48](https://github.com/nextcloud/formvox/issues/48))

### Fixed
- **Share link expiration date picker not working** — The expiration picker now correctly captures selected dates and times ([#48](https://github.com/nextcloud/formvox/issues/48))
- **Forms saved in team folders cannot be displayed** — `FormService::getFileByIdPublic` now recognizes the `object::groupfolder:` storage pattern ([#49](https://github.com/nextcloud/formvox/issues/49))

### Security
- Security improvements to the public submission flow (token handling and share-link gating)

---

## [1.0.0] - 2026-04-07

### Added
- **Support tab in admin settings** — New "Support" tab in the FormVox admin panel with subscription pricing, installation statistics, organization contact fields, and license key management
- **License key management** — Admins can enter and activate a `FVOX-` subscription key, which is validated against the VoxCloud license server. The key is displayed masked and can be removed at any time
- **Installation statistics in Support tab** — Shows total forms, total responses, and total users directly in the admin panel
- **License banner** — An info banner appears at the top of the admin panel when the installation exceeds the free tier limits (25 forms or 50 users) and no valid subscription key is configured. A warning banner is shown when a subscription key is invalid or expired
- **Organization contact fields** — Admins can optionally save an organization name and contact email to be associated with their subscription
- **Background license sync** — A daily background job validates the license and reports usage to the VoxCloud license server, with per-instance jitter to spread server load
- **Telemetry section moved to Support tab** — The anonymous usage statistics section has been moved from the Statistics tab to the Support tab for better discoverability
- **Full translations (EN, NL, DE, FR)** — All Support tab strings are fully translated in all four supported languages

### Changed
- **Statistics tab simplified** — The "About FormVox" blurb and anonymous usage statistics section have been moved to the Support tab, keeping the Statistics tab focused on form and response counts

---

## [0.4.0] - 2026-04-07

### Added
- **Sections / fieldsets** — Group questions into collapsible sections with an optional title, description, and conditional display (`showIf`). Entire sections can be shown or hidden based on answers ([#38](https://github.com/nextcloud/formvox/issues/38))
- **Markdown in section descriptions** — Section descriptions support Markdown including images (`![](url)`)
- **Drag & drop into sections** — Drag questions into a section; `sectionId` is auto-assigned based on position
- **"Move to section" menu item** — Assign a question to a section via the `...` menu
- **Specify notification recipients** — Form owners can now select which users or groups receive a Nextcloud notification when a response is submitted ([#46](https://github.com/nextcloud/formvox/issues/46))

### Fixed
- **Form not submitted for logged-in users** — Forms with login requirement now correctly save responses without requiring edit-level share permissions ([#43](https://github.com/nextcloud/formvox/issues/43))
- **Scroll broken on public form** — Added `overscroll-behavior: auto` to override Nextcloud's layout scroll capture, restoring mouse wheel scroll on Windows/Chrome/Edge ([#44](https://github.com/nextcloud/formvox/issues/44))
- **CSV export shows option IDs instead of labels** — CSV export now outputs human-readable option names instead of internal IDs ([#41](https://github.com/nextcloud/formvox/issues/41))
- **Images embedded in ODT exports** — Uploaded image files are now embedded directly in the ODT document ([#45](https://github.com/nextcloud/formvox/issues/45))

### Changed
- **Toolbar layout** — Editor toolbar splits into left (content actions) and right (view/share actions); labels hide when space is tight
- **"Add page" moved to `...` menu** — Keeps the toolbar compact when pages are enabled
- **odf-kit updated to v0.9.4** — Picks up latest fixes from upstream

---

## [0.3.9] - 2026-03-26

### Added
- **ODT template export** — Upload a custom ODT template with placeholders like `{Q1}`, `{Q2}`, `{form_title}`, etc. Responses are automatically filled into your template when exporting as ODT ([#23](https://github.com/nextcloud/formvox/issues/23))
- **Template auto-detection** — "Export ODT" now automatically uses the uploaded template if one exists, removing the need for a separate export option
- **Template portability** — ODT templates follow the form when moved between folders and are cleaned up when the form is deleted
- **Table question type** — New "Table" question with configurable columns (text, number, date, dropdown) and dynamic rows. Ideal for expense declarations, item lists, and structured data collection ([#35](https://github.com/nextcloud/formvox/issues/35))
- **Notification on new responses** — Form owners receive a Nextcloud notification when someone submits a response. Toggle on/off per form in Share settings
- **Wider form layout** — Public form container increased from 700px to 960px for better readability

### Fixed
- **TelemetryJob crash** — Background job crashed with `fetchAssociative()` not found on Nextcloud's `ResultAdapter`. Changed to `fetch()` ([#31](https://github.com/nextcloud/formvox/issues/31))
- **External API missing pages/pageOrder** — API response now includes `pages` and `pageOrder` fields ([#27](https://github.com/nextcloud/formvox/issues/27))
- **Required matrix not validated on page navigation** — Users could skip to the next page without filling required matrix questions ([#34](https://github.com/nextcloud/formvox/issues/34))
- **Required matrix accepting one row** — Matrix questions marked as required now require all rows to be answered ([#25](https://github.com/nextcloud/formvox/issues/25))
- **Horizontal scrolling blocked for wide matrix tables** — Matrix tables now scroll horizontally within the form container ([#28](https://github.com/nextcloud/formvox/issues/28))
- **Multiple file uploads broken** — File metadata was lost for multi-file uploads, showing only filenames instead of clickable links in results ([#36](https://github.com/nextcloud/formvox/issues/36))
- **Multi-file upload count incorrect** — File count now shows total number of files, not number of responses
- **`[object Object]` in ODT export** — Multi-file answers now display filenames correctly in ODT exports
- **Webhook creation failing** — Fixed parameter binding for webhook creation endpoint
- **Form hard to read in dark mode** — Public form templates had hardcoded light background colors that overrode dark mode CSS variables, making text unreadable ([#39](https://github.com/nextcloud/formvox/issues/39))

### Changed
- **Presence endpoints moved to PresenceController** — Collaborative editing presence heartbeat and editor list moved from `ApiController` to dedicated `PresenceController` for cleaner separation
- **FormDeletedListener extended** — Now also cleans up ODT template folders when a form is deleted

---

## [0.3.8] - 2026-03-13

### Fixed
- **Form submits on Enter key in multi-page forms** - Pressing Enter in a text input triggered the browser's native form submit event, bypassing page navigation and submitting the form even on page 1 of a multi-page form. The submit handler now checks for remaining pages and navigates forward instead of submitting ([#21](https://github.com/nextcloud/formvox/issues/21))

---

## [0.3.7] - 2026-03-13

### Fixed
- **Single choice / multiple choice / dropdown options have no value** - Option values were never populated when creating questions in the editor (always empty string `""`), making all options indistinguishable. Radio buttons, checkboxes, dropdowns, and conditional rules all failed because every option had the same empty value. Now generates a unique value (based on option ID) for each option. Existing forms with empty values are automatically migrated on load ([#16](https://github.com/nextcloud/formvox/issues/16), [#18](https://github.com/nextcloud/formvox/issues/18))

---

## [0.3.6] - 2026-03-13

### Fixed
- **Translation .js runtime files not updated** - The v0.3.5 release fixed placeholder names in `.json` files but not in the corresponding `.js` files that Nextcloud actually loads at runtime via `OC.L10N.register()`. All broken placeholder names are now also fixed in `de.js`, `nl.js`, and `fr.js` ([#22](https://github.com/nextcloud/formvox/issues/22))
- **Single choice / checkbox questions not selectable** - Confirmed fix was present in source since v0.3.2 but may not have been correctly included in the v0.3.4 App Store tarball. This release ensures the correct compiled JavaScript is shipped ([#18](https://github.com/nextcloud/formvox/issues/18))

---

## [0.3.5] - 2026-03-12

### Fixed
- **Form submits instead of going to next page on multi-page forms** - Previous and Next buttons were missing `native-type="button"`, causing the browser to treat them as submit buttons inside the form element. Clicking Next triggered both page navigation and form submission simultaneously ([#21](https://github.com/nextcloud/formvox/issues/21))
- **Translation placeholders not interpolated** - Placeholder names in German, Dutch and French translations used translated names (e.g. `{aktuell}`, `{huidig}`, `{courant}`) instead of the original variable names. Vue's `t()` function only substitutes exact matches, so the raw placeholder text was shown instead of the actual value ([#22](https://github.com/nextcloud/formvox/issues/22))
- **Screenshot filenames with spaces** - Renamed all screenshot files to use hyphens instead of spaces and updated `info.xml` URLs accordingly to improve compatibility

---

## [0.3.4] - 2026-03-12

### Added
- **Date/time range restrictions** - Set minimum and maximum allowed values for Date, DateTime, and Time questions ([#15](https://github.com/nextcloud/formvox/issues/15))
  - Date/DateTime: NcDateTimePicker-based min/max selectors in question settings
  - Time: native time input for earliest/latest allowed time
  - Client-side and server-side validation with clear error messages
  - Date picker automatically restricts selectable dates to the allowed range
- **Markdown support in descriptions** - Question descriptions now render Markdown formatting ([#5](https://github.com/nextcloud/formvox/issues/5), [#6](https://github.com/nextcloud/formvox/issues/6))
  - Bold, italic, links, images, lists, headings, and more
  - Images in descriptions are rendered inline with responsive sizing
  - External HTTPS images allowed via Content Security Policy
  - Links are auto-linked and clickable
  - Answer piping (`{{Q1}}`) still works alongside Markdown
  - TTS (text-to-speech) strips Markdown syntax for natural speech output
- **Condition editor date/time picker** - Condition value inputs now auto-detect the question type and show the appropriate picker (date picker, datetime picker, or time input) instead of a plain text field

### Fixed
- **Date comparison in conditions not working** - "Greater than" and "Less than" operators on date questions always evaluated to false because date strings (e.g. `2026-03-12`) were converted with `Number()` resulting in `NaN`. Now correctly compares date strings lexicographically ([#19](https://github.com/nextcloud/formvox/issues/19))
- **Question reordering not visible to respondents** - Dragging questions to a new position in the editor was saved correctly, but the public form still displayed questions in their original creation order. Fixed by using the page's question ID order instead of the form's question array order ([#20](https://github.com/nextcloud/formvox/issues/20))

---

## [0.3.3] - 2026-03-11

### Fixed
- **Public form scrolling broken on some Nextcloud setups** - Contradictory CSS `overflow: visible` combined with `overflow-x: hidden` / `overflow-y: auto` caused scroll to break per CSS spec. Removed `overflow: visible` from all public templates ([#17](https://github.com/nextcloud/formvox/issues/17))

---

## [0.3.2] - 2026-03-10

### Fixed
- **Single choice questions broken** - All radio buttons were pre-selected and user selection didn't work. Fixed incorrect NcCheckboxRadioSwitch API usage: `model-value` now receives the selected value string instead of a boolean ([#16](https://github.com/nextcloud/formvox/issues/16))
- **Multiple choice questions broken** - Clicking one checkbox selected all options. Fixed by passing an array as `model-value` with proper `:name` and `:value` props for NcCheckboxRadioSwitch's array management ([#16](https://github.com/nextcloud/formvox/issues/16))
- **Dropdown selection not registering** - Dropdown questions showed validation errors even when answered. Root cause was the same NcCheckboxRadioSwitch misuse in the underlying component ([#16](https://github.com/nextcloud/formvox/issues/16))
- **Matrix radio buttons broken** - Matrix question type had the same boolean vs string model-value issue ([#16](https://github.com/nextcloud/formvox/issues/16))

---

## [0.3.1] - 2026-03-06

### Fixed
- Added missing translations for all 0.3.0 features (page routing, collaborative presence, draft autosave, QR code, accessibility) in NL, DE, FR

---

## [0.3.0] - 2026-03-06

### Added
- **Accessibility (a11y) improvements** for public form response pages
  - **Text-to-Speech (TTS)** - Speaker icon per question to read question text, description, and answer options aloud using the Web Speech API
  - Toggle behavior: click to start reading, click again to stop
  - Language automatically detected from Nextcloud user locale
  - Visual feedback on speaker button while reading (color change)
- **ARIA attributes** on all question types for screen reader support
  - `role="group"` with `aria-labelledby` on every question
  - `aria-required`, `aria-invalid`, `aria-describedby` on all input fields
  - `role="radiogroup"` for single choice, scale, and rating questions
  - `role="alert"` on validation error messages
  - `aria-live="polite"` on page indicator and submission status
  - `aria-live="assertive"` on form error messages
  - `aria-label` on file upload zone, remove buttons, and matrix radio buttons
  - `scope="col"` / `scope="row"` on matrix table headers
- **Keyboard navigation** for custom controls
  - Arrow keys (left/right/up/down) to navigate scale and star rating buttons
  - Home/End keys for first/last option
  - Enter/Space to activate file upload zone
  - Roving tabindex (WAI-ARIA radiogroup pattern) on scale and rating
- **Focus management**
  - On validation error: scroll to and focus first question with error
  - On page navigation: focus first question on new page
  - After submission: focus thank-you page for screen reader announcement
  - TTS automatically stops on page navigation and form submission
- **Skip link** - "Skip to form questions" link (visible on Tab focus) to bypass headers
- **Per-question inline validation errors** alongside global error banner
- Screen reader-only status announcements for submission progress
- **Conditional page routing** - Skip to specific pages based on answers in multi-page forms
  - Configure routing rules per page in the editor (If question → operator → value → go to page)
  - Operators: equals, not equals, contains, is empty, is not empty, greater than, less than
  - Falls back to linear navigation when no rule matches
  - Back button navigates through the routed path (not just previous page number)
- **QR code generation** - QR code in the Share dialog for form links
  - Auto-generated when a share link is created
  - Download as PNG with form title in filename
- **Draft autosave** - Automatically saves form responses in the browser (localStorage)
  - Respondents can resume where they left off after closing the browser
  - "Welcome back" banner with Continue / Start over options
  - Drafts expire after 7 days and are cleared on successful submission
- **Collaborative editing presence** - See who else is editing a form
  - Avatar indicators in the editor toolbar showing active editors
  - Heartbeat-based presence detection (30-second polling)

### Changed
- TTS language now uses browser language instead of Nextcloud instance language
- **Nextcloud 33 support** - App now supports Nextcloud 28 through 33
- Replaced deprecated `IResult::fetch()` with `fetchAssociative()` in StatisticsService

### Fixed
- **Mimetype registration breaking all file types** - FormVox's MIME type registration in `Application::boot()` populated `MimeTypeDetector::$mimeTypes` before core defaults were loaded, causing Nextcloud to lose mimetype detection for images, PDFs, and all other file types ([#12](https://github.com/nextcloud/formvox/issues/12))
  - After updating, run `occ maintenance:mimetype:update-db` and `occ maintenance:mimetype:update-js` to restore mimetypes

---

## [0.2.9] - 2026-02-05

### Added
- **Question color coding** - Assign colors to individual questions for visual organization
  - 7 color options (blue, green, orange, red, purple, cyan, brown)
  - Color indicator in question header with dropdown picker
  - Colored left border on questions in editor and public forms
- **Custom regex validation** per question with custom error messages
  - Define validation patterns (e.g., postal codes, license plates, phone numbers)
  - Custom error messages when validation fails
  - Real-time validation feedback on form submission
- **Response limits** - Set maximum number of responses per form
  - Custom "form closed" message when limit is reached
  - Live counter showing current vs max responses

### Changed
- **Share dialog reorganization**
  - Response settings and Link settings are now always visible (not collapsed)
  - Embed code, API & Webhooks, and Responses moved to collapsible "Advanced" section
  - Cleaner, more intuitive settings layout

### Fixed
- **Scroll issues on public forms** caused by password manager browser extensions
  - Fixed for LastPass, Bitwarden, 1Password, and similar extensions
  - Added CSS workarounds for extension-injected elements
- Improved scroll compatibility for Nextcloud 28+ public page layout
- **Nextcloud 33 compatibility** - Fixed deprecated `OC_App::getAppPath()` call

---

## [0.2.8] - 2026-02-02

### Added
- **Microsoft Forms Import** - Import forms directly from Microsoft Forms
  - OAuth integration with Microsoft Entra ID (Azure AD)
  - Import form structure including all question types
  - Import existing responses
  - Support for multi-page forms (sections)
  - Support for Likert/Matrix questions
  - Admin settings for Azure app registration configuration
  - Per-user Microsoft account connection
  - Question type mapping: Choice, Text, Rating, Date, Likert, Ranking, NPS, File upload
- New "Import" card in template gallery (visible when MS Forms is configured)
- Import wizard with form selection, preview, and progress tracking

### Changed
- Admin settings now include "Integrations" tab for Microsoft Forms configuration
- Improved documentation for Azure app registration setup with required API permissions

### Fixed
- PreviewProvider regex pattern fix (preg_match delimiter error)

---

## [0.2.7] - 2026-01-30

### Added
- **External API** for programmatic access from third-party systems
  - API key authentication with bcrypt-hashed storage
  - Configurable permissions per key (read_form, read_responses, write_responses, delete_responses)
  - CRUD operations on form responses
  - API keys automatically stripped when downloading .fvform via WebDAV
- **Webhooks** for real-time notifications
  - Events: response.created, response.updated, response.deleted
  - HMAC-SHA256 signed payloads for security
  - Configurable per-form with enable/disable toggle
- New "API & Integrations" section in Share dialog for managing API keys and webhooks
- Comprehensive External API & Webhooks documentation in `docs/architecture/external-api.md`

### Fixed
- Admin settings page no longer blocks on statistics loading (statistics are now fetched async)
- Consistent app icon (`app-dark.svg` now matches `app.svg` structure)

---

## [0.2.6] - 2026-01-28

### Added
- File upload question type with configurable allowed file types and size limits
- Download all uploads as ZIP from Results view
- DAV plugin to strip sensitive data from .fvform files on download (responses, settings, tokens)
- Form embedding: embed forms in external websites (SharePoint, intranets, etc.) via iframe
- Embed code generator in Share dialog with responsive width and height options
- Admin setting to restrict embedding to specific domains (Settings tab)

### Changed
- Editor toolbar redesign: Preview, Share, Results buttons now prominent; less-used options in dropdown
- Editor header redesign: cleaner look with underline focus states
- Question cards redesign: hover effects, focus states, modernere look
- Description fields now use multi-line textarea instead of single-line input
- Improved spacing and visual hierarchy throughout editor
- Required questions now clearly marked with red asterisk and "(required)" label on public forms

### Fixed
- Hide .fvform files now properly hidden from sync clients while remaining visible in web interface
- Uploaded files are now deleted when their response is deleted
- Icon vertical alignment in dropdown menus
- Suppress @nextcloud/vue appName/appVersion warnings in console

---

## [0.2.5] - 2026-01-27

### Added
- Comprehensive documentation structure in `docs/` folder
  - User guides (creating forms, question types, advanced features, sharing, results, exporting)
  - Admin guides (installation, configuration, security)
  - Architecture docs (overview, file format, API reference, comparison with Nextcloud Forms)
- Pre-commit hook to prevent accidental commit of private keys
- Security: Added `*.key` and `*.pem` to `.gitignore`

### Changed
- Updated README with correct build commands and documentation links
- Updated authors in README (Sam Ditmeijer & Rik Dekker)

### Removed
- Deprecated monolithic `docs/user-guide.md` (replaced by structured docs)
- Deprecated `docs/comparison-with-nextcloud-forms.md` (moved to `docs/architecture/`)

---

## [0.2.4] - 2026-01-26

### Changed
- Added website and documentation links to App Store listing

---

## [0.2.3] - 2026-01-26

### Changed
- Updated authors in App Store metadata (Sam Ditmeijer & Rik Dekker)
- Added screenshots to App Store listing

---

## [0.2.2] - 2026-01-25

### Added
- Total users count in telemetry data (consistent with other VoxCloud apps)
- Complete translations for Dutch (NL), German (DE), and French (FR)
- 380 translation strings per language
- Template gallery on homepage with colored template cards (Survey, Poll, Registration, Demo, Blank)
- Collapsible template section with state persistence in localStorage
- Form cards with colored headers based on template type
- Tabs navigation (Recent, My forms) with counts
- Delete confirmation dialog using Nextcloud Vue NcDialog
- File-based permission system using Nextcloud's native file permissions
- New FilePermissionController for permission checks via `/api/permissions/{fileId}`
- User/group access restrictions for public forms (restrict response access to specific Nextcloud users and/or groups)

### Changed
- Telemetry now includes `totalUsers` field alongside `activeUsers30d`
- Demo form templates (survey, poll, registration, demo) are now fully translatable via IL10N
- Removed sidebar navigation, moved "New form" button to header
- Template gallery title changed from "Explore templates" to "New form"
- Clicking template card now opens modal with pre-selected template and location picker
- Modal no longer shows template selection (template already chosen by card click)
- Permission system now respects Nextcloud share permissions (read-only shares can't edit forms)
- Form filename now automatically updates when form title is changed

### Fixed
- Public form mobile responsiveness (horizontal scroll issues)
- Dark mode support on public forms (inputs now readable)
- Date picker and DateTime picker popup visibility on public forms
- Time input alignment on public forms

### Removed
- Favorites functionality (temporarily removed due to API issues)

---

## [0.2.1] - 2026-01-24

### Added
- Admin settings with tabs (Branding, Statistics)
- Form statistics overview (total forms, responses, active users)
- Anonymous telemetry with opt-out option
- Background job for telemetry reporting

### Fixed
- App icons now follow Nextcloud standards (navigation bar, app store, dark theme)

### Changed
- Simplified "About FormVox" section in admin settings

---

## [0.2.0] - 2026-01-24

### Added
- File-based forms storage (.fvform files)
- Multiple question types: text, textarea, single choice, multiple choice, dropdown, date, time, number, scale, rating, file upload, matrix
- Conditional logic (branching)
- Quiz mode with scoring
- Export to CSV, JSON, Excel
- Native Nextcloud sharing integration
- Public form links with password protection and expiration dates
- Per-form branding with visual page builder
- Answer piping (use previous answers in later questions)
- Charts and visualizations in Results view
- Pagination in Individual responses view
- Files app integration with filetype icons
- Folder picker for creating new forms
- Comprehensive user guide documentation
- End-to-end encryption compatible
