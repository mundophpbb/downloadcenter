# Changelog

## 1.3.22

* Fixed: the phpBB attachment link of a Download Center file (download/file.php, used in the support topics) delivered the file to guests without the confirmation. Bots used it to go through the whole catalog. Guests now get the same confirmation page there; other attachments on the board are not affected, and the new option "Confirm on attachment links too" turns it off.
* New: check when guests download too much. The downloads of all guests are added up, whatever their IP address. At 10 in 10 minutes (both can be changed) the confirmation page also asks for the CAPTCHA configured on the board. Nobody is blocked and members are never asked.
* New: "Suspect" next to person and bot, in the dashboard, the logs, the log filter and the CSV. A guest download is suspect when the browser is about two years out of date, when it reports a version number Chrome no longer sends, or when guests download many different files in a short time. The log entry gives the reason found in the browser name. Suspects stay in the public figures because it is not a certainty.
* The signed link is now tied to the visitor's session instead of the IP address and lasts 10 minutes instead of 30.
* Fixed: "Downloads per rate window" treated all guests as one user, so a few guests could block all others. Guests are now counted by IP address.
* New migration v_1_3_22 adds the three settings and records the version.

## 1.3.21

* New: origin of downloads. The site a visitor was on when they arrived at the board is remembered until the browser is closed and stored with each download. Only the domain and page path are kept, without the address parameters, so search terms are never stored. Visitors who type the address, use a bookmark or come from a site that does not report the origin show as "Direct access or origin not informed".
* The dashboard shows the sites that brought the most downloads by people in the last 30 days. The logs show the origin of each download, can be filtered by domain and summarise the origins of the matching downloads.
* New: CSV export in the logs. It downloads the entries that match the current filters, up to 20,000, newest first, with date, user, IP, action, item, version, person/bot, origin, browser and message. The column separator follows the ACP language (";" in Portuguese, "," in English) and values a spreadsheet would run as formulas are neutralised.
* The ACP now follows the Mundo phpBB visual standard used by Advanced Login: header with version and state, sidebar menu in groups (General, Catalog, Maintenance, Support), cards, Yes/No switches and a fixed save bar. The nine sections are the same module modes as before.
* New Help tab with a quick guide; the Help button of each section opens the matching part.
* The version in the ACP header is read from composer.json, so it is right even before the migration runs. Until then a notice asks to disable and enable the extension.
* New migration v_1_3_21 adds the download_origin and log_origin columns and records the version.

## 1.3.20

* The support topic now links to the announcement topic of the item. The link at the end of the first post used to point back to the item page in the Download Center.
* The announcement topic is found automatically: the Download Center reads composer.json inside the ZIP of the current version, downloads the version check file it names (extra > version-check) and uses its "announcement" link. The link is refreshed every time the support topic is created or updated, and the ACP log records each change.
* Items whose ZIP has no composer.json, no version check or no announcement link keep the link to the item page, as before. So does a topic that is itself the announcement topic.
* When the version check file cannot be downloaded, the link found earlier is kept. Only public hosts are contacted, without following redirects, and the file must be under 256 KB.
* New migration v_1_3_20 adds the item_announcement_url column and records the version.

## 1.3.19

* New: when downloads require an account, guests no longer see a locked "Download locked" button. The download button stays active and opens a prompt inviting the visitor to log in or register. After logging in the member returns to the item page, ready to download.
* The prompt appears on the item list, on the item page and on older versions. The "Register" button is only shown when the board accepts registrations, and the prompt mentions the minimum post count when one is set.
* Without JavaScript the same button leads straight to the phpBB login page. A guest who opens a download address directly now gets the login page instead of an error message.
* The button stays locked, as before, when logging in would not help: downloads restricted to administrators, or a logged-in member without permission or without the minimum posts.
* The notice shown to guests now reads "Log in or register to download" instead of "You are not authorised".
* New migration v_1_3_19 records the version.

## 1.3.18

* Public pages show downloads without the ones known to come from bots: the item list, the item page and its versions, the category and overall totals, the "most downloaded" order and the author's own pages. The figure is the total minus bot downloads, so guest downloads from before 1.3.13 (not classified) are still included.
* The ACP is unchanged: it keeps showing every download and the people/bots split.
* New columns `item_bot_downloads` and `version_bot_downloads` hold the bot downloads of each item and version. They are filled from the download history on upgrade, updated on every download and recalculated by the integrity fix "rebuild download counters".
* New migration v_1_3_18 adds and fills the columns and records the version.

## 1.3.17

* New: guest download confirmation. A guest only receives a file after a real click on a download button: the click sends a form token and the file is delivered through a signed link that is valid for 30 minutes and tied to the version and the visitor's IP address. Crawlers and scripts that just follow the download link get a small confirmation page instead; no file is sent and nothing is counted.
* For a person it is still one click. A second click (on the confirmation page) is only needed when the download address is opened directly, in another tab, from an old link, or without JavaScript. Registered members are never asked.
* Before this version a bot that presented itself as a normal browser followed the link, received the file and was counted as a person.
* The download route now accepts POST. Download buttons carry rel="nofollow" and the confirmation page is marked noindex.
* Settings: new "Guest download confirmation" option, on by default. Dashboard: shows how many requests were shown the confirmation page instead of a file.
* Files attached to support topics are still delivered by phpBB itself and follow the forum's download permission.
* New migration v_1_3_17 adds the option, the signing secret and the counter, and records the version.

## 1.3.16

* Fixed: a changelog read from the CHANGELOG file inside a ZIP was stored without HTML escaping. When it contained "<!--", "</td>", "</textarea>" or other HTML (common in notes about templates), the item page in the ACP was cut right after the "Changelog" column of the version history: the rest of the table, the screenshots and the Save button disappeared, so the item could not be edited or get a new file.
* Changelogs from ZIP files are now stored escaped, exactly like those typed in the form. Changelogs already stored are shown safely in the ACP (version history, version forms, Pending queue) and in the public edit form, so affected items open again without any database change; they are stored escaped the next time they are saved.
* New migration v_1_3_16 records the version.

## 1.3.15

* Every file now uses UNIX (LF) line endings, as required by the phpBB Extension Pre Validator (EPV).
* New migration v_1_3_15 records the version.

## 1.3.14

* The changelog of a version can come from the file itself. When the changelog field is left empty and the version gets a ZIP file, the Download Center looks inside the ZIP for CHANGELOG.md (also CHANGELOG, CHANGELOG.txt, CHANGES.md, HISTORY.md or RELEASES.md), takes only the section of that version and stores it as BBCode. A changelog typed in the form always wins.
* Works in the ACP (new version, or an existing version whose file changes) and on the public pages (new submissions, new versions and file replacements by authors). The ACP log records which file the notes came from.
* Understands the usual formats: "## 1.3.14", "## [1.3.14] - 2026-11-26" (Keep a Changelog), "### Version 1.3.14", underlined headings and plain-text lines such as "Version 1.3.14 (2026-11-26)". Sub-headings, bullet and numbered lists (nested too), code blocks, bold, italic, inline code and links are converted to BBCode. A version such as 1.3.1 never takes the notes of 1.3.10.
* The changelog closest to the root of the ZIP is used; vendor, node_modules and test folders are skipped. Changelog files over 1 MB are ignored.

## 1.3.13

* Downloads by people and by bots are told apart. Totals do not change: every download still counts. Each download and its log entry now record whether it came from a person or a bot, and the browser user agent.
* A guest download is marked as bot when phpBB recognises a bot (ACP > General > Spiders/Robots), when its user agent contains a known search engine, AI crawler, link preview, monitor or script (curl, wget, Python, Go and others), or when it is not a browser. Registered members always count as people. Phones such as CUBOT and browsers such as DuckDuckGo or Yandex Browser are not mistaken for bots.
* Dashboard: new "Downloads by people and by bots" tiles with percentages, the people/bots split for the most downloaded items and versions, and a person/bot badge (with the user agent on hover) in recent downloads.
* Logs: new "Downloaded by" filter, a people/bots/not classified summary for the current filters, and a badge plus the user agent on every download entry.
* Settings: new "Extra bot identifiers" box to treat more user agents as bots, one per line.
* Upgrade: existing downloads by phpBB bot accounts are marked as bots and those by registered members as people. Older guest downloads are shown as "Not classified", because their browser was not recorded before this version.
* Packaging: every file now uses Unix (LF) line endings. The phpBB Extension Pre Validator (EPV) rejected the Windows (CRLF) endings of 46 files as fatal errors; the extension now passes EPV with no errors or warnings. No code changed.
* The attachment lookup casts the attachment ID inside the SQL query, as EPV expects.

## 1.3.12

* Public pages now take their colours from the active board style. The page reads the colours the style gives to standard phpBB elements (category bar and its text, forum rows, panels, text, headings and links) and uses them for the Download Center icons, pills, buttons, tinted cards, tables and stat tiles. Child styles and appearance extensions such as prosilver SE Appearance are followed automatically, including their custom themes.
* Every colour taken from the style is checked for contrast (4.5:1 for text); a colour that would be unreadable keeps the Download Center default. With plain prosilver the pages look the same as before.
* New `--dc-on-link` token for text on primary buttons, the active category and the current page, so it stays readable when the style's link and category colours differ.
* Fixed: style rules that colour every forum link (such as prosilver SE Appearance's link colour) no longer hide the text of the active category pill and other filled links.
* A style can keep the built-in palette by setting `data-dc-palette="off"` on the `<html>` element.

## 1.3.11

* Fixed: the support topic no longer piles up the files of every version. Publishing a new file links only the current version's attachment to the first post; older files leave the topic but stay downloadable from the Download Center page. Existing topics are cleaned up the next time the item is saved.
* Fixed: approving an item from the Pending queue now updates its support topic, as approving from the item list already did. New versions sent by authors from the public pages reach the topic as soon as they are approved, and approved new submissions get their topic created when a support forum is set.
* Download counters on public pages use a compact format from 1,000 on (1.2K, 15K, 3.4M; pt_br: 1,2 mil, 15 mil, 3,4 mi). The "Downloaded N times" line of Download Center files in topics follows the same format. ACP figures stay exact.

## 1.3.10

* Fixed: deleting an old version after uploading a new one no longer lowers the item's download total. Download records are kept as part of the item history.
* The item page shows both the downloads of the current version and the item total, so a new version no longer looks like it starts from zero.
* Data integrity compares the item counter with all recorded downloads, including those of deleted versions, and no longer flags them as orphans.
* ACP redesigned in the same visual style as the mundophpBB Changelog ACP: header with icon, tab bar for all sections, card fieldsets, stat tiles, pills, flat buttons and blue-header tables. The inline stylesheet moved to adm/style/acp_downloadcenter.css.
* The quick guide and release card now appear only on the dashboard.
* Public pages redesigned in the same visual style as the mundophpBB Changelog public pages: page headers with icon, stat tiles, tinted category cards, status pills, flat buttons, tab bar on the item page and card-style form sections. The stylesheet was rewritten from about 3,700 to about 1,000 lines; class names, JavaScript hooks and the dark-style support are kept.
* Fixed: ACP and public forms whose first field follows a hidden input (such as Categories) no longer squeeze that field out of view.
* BBCode toolbar button tooltips (bold, italic, underline, strikethrough) moved to the language files, so they follow the board language.
* ACP output escaping uses phpBB's utf8_htmlspecialchars() instead of native htmlspecialchars() (files, items and logs sections).

## 1.3.9

* Redesigned pagination for the public catalog and My Submissions, with larger controls, a highlighted current page and a responsive layout.
* Pagination links preserve the active filters and sort order.

## 1.3.8

* Added ACP filters for the exact IPv4 or IPv6 address and user ID. Both values can be selected directly from a log entry.
* Registered downloads include the item name, version number and source: catalog file, phpBB attachment or external redirect.
* Moderation and version maintenance entries include the item name or version number alongside the ID. Existing log entries remain available.
* The migration updates the extension version without changing the audit log table.

## 1.3.7

* Reuploading an attachment with the same original name, size and SHA-256 content within one item now reuses the existing attachment instead of keeping another physical copy.
* Applies to ACP uploads and authorised author version updates. phpBB upload validation still runs before reuse.
* Reuse is scoped to the authorised item to preserve attachment ownership and support-topic links. Existing duplicates and legacy files are left untouched; different names or contents remain separate.

## 1.3.6

* The ACP existing-file picker and file inventory now include Download Center phpBB attachments, using their preserved original names. Legacy local files remain available.
* Choosing an existing file automatically selects the local download type; fixed the ACP script syntax so file filtering works.
* Missing, unsafe and unrelated forum files cannot be selected for reuse.
* Removing a version file preserves files referenced by other versions.
* Original download names and phpBB internal storage identifiers remain unchanged.

## 1.3.5

* Downloads of phpBB topic attachments that are linked to Download Center versions now update the corresponding Download Center counters and logs.
* The existing duplicate-download window applies to both download entry points. Thumbnail and inline image requests are excluded.
* No schema changes are required.

## 1.3.4

* The permissions are now registered with the `core.permissions` event, so the ACP shows them in their own "Download Center" category with proper labels (they were created by the migration but not categorised).

## 1.3.3

* Database portability: the ACP item list no longer uses a hand-written `LIMIT` inside a sub-query (not portable across database engines). The value it selected was not used, so it was removed.

## 1.3.2

* Coding style: PHP, JavaScript, CSS and composer.json now use tabs for indentation, as required by the phpBB coding guidelines (they used spaces). Whitespace only: the code itself is unchanged.

## 1.3.1

* ACP item page: fixed data being silently dropped. The page had four separate save buttons (item, icon, version, screenshot) and each one saved only its own part, so for example choosing an icon and a download file together lost the file. There is now one **Save** button that stores everything on the page: item data, icon, a new or edited version with its file or link, the current changelog and a screenshot.
* A new item can now be created together with its first version and screenshot in a single step (previously the item had to be saved first).
* If a file is chosen but required data is missing (for example the version number), an explicit error is shown instead of ignoring the file.

## 1.3.0

* Catalog: lighter header, one compact statistics strip, search and sorting first with the extra filters (category, phpBB, PHP) in a collapsible block, category shortcuts shown only inside a category (the home page shows the category cards).
* Catalog cards: three key facts (version, downloads, updated), a quiet compatibility line and a single clear download button.
* Item page: product-style header with the facts next to the title instead of repeated three times, a preview strip with the first screenshots above the tabs.
* Template and CSS only; no database changes.

## 1.2.0

* Visual update: all colours now come from CSS design tokens, so the extension follows the board style. It detects dark styles automatically (from the real background colour of the style) and switches to a matching dark palette; light styles look the same as before.
* Accessibility: visible keyboard focus (`:focus-visible`), respects "reduce motion", 44 px touch targets on small screens, the screenshot viewer close button is now translated.
* Performance: images are lazy-loaded and decoded asynchronously, and never overflow their container.
* New language key `DOWNLOADCENTER_CLOSE` (EN and PT-BR).

## 1.1.0

* Release cleanup for the phpBB.com validation: passes the official EPV with no errors, warnings or notices.
* The 17 incremental migrations were merged into one installer (boards upgraded from 1.0.x are detected and keep their data).
* Added `license.txt`; removed internal release notes from the package; README rewritten.
* Report export in the ACP now uses a Symfony response; RSS and BBCode escaping use `utf8_htmlspecialchars`.
* SQL statements with identifiers or ids built by hand were rewritten with `sprintf` and integer casts.
* Random file name suffixes now use `random_bytes()` instead of `md5()`.
* Minimum PHP lowered to 7.4.
* Code organisation: `acp/main_module.php` (4,600 lines) and `controller/main_controller.php` (2,500 lines) were split by responsibility into small traits (`acp/section/`, `controller/section/`) and code that was duplicated between the ACP and the public controllers is now shared (`concern/`). Behaviour is unchanged: every method keeps exactly the same code.
* Security hardening:
  * The extension's allowed extensions and maximum size are now enforced before a file reaches phpBB's attachment manager (front end and ACP).
  * Removed the unreachable legacy upload code that wrote directly to `files/mundophpbb/downloadcenter/` (existing files are still served).
  * External links are decoded (`&amp;` in query strings broke redirects) and only plain http(s) URLs with a host and no credentials are followed.
  * Routes now declare their HTTP methods.
  * BBCode text is no longer escaped twice (apostrophes and ampersands were shown as entities).
  * Fixed a missing language key for invalid external URLs.

## 1.0.x

Development releases (see the project history).
