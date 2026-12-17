=== DigixData Service Hours ===
Contributors: castondigital
Tags: volunteer, hours, nonprofit, reports, csv
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Reviewed volunteer service records, explained corrections and saved program-period reports with CSV exports and printable review sheets.

== Description ==

DigixData Service Hours helps small nonprofits, churches and community groups turn completed-service records into reviewed program-period reports inside their own WordPress site.

Administrators can:

* Record completed service manually or upload a UTF-8 CSV and review every row before importing.
* Keep a stable source ID so identical retries/imports do not create another entry. Changed details under an existing ID reject the whole batch.
* Correct an entry atomically, preserving the original, replacement link and reason, or void an entry with a reason.
* Capture a saved report for an inclusive date interval and optional exact program/award reference.
* Download detail and program/award summary CSV from the same saved snapshot, including quarterly or yearly intervals.
* Print a review/signature worksheet or save it as PDF through the browser.
* Use WordPress email-based personal-data export/erasure and an explicit per-entry erasure control.

No external account or service is required. CSV imports use operational batches of at most 500 records and 1 MiB per request; split larger files into batches. Lists and exports read bounded database batches. Larger workloads and other hosts need their own performance verification.

= Recordkeeping scope =

This is an administrator-reviewed manual recordkeeping workflow. It does not independently verify attendance, provide a tamper-proof audit, assign monetary value, determine grant eligibility or certify a funder submission. Signature lines are blank. Follow the actual funder requirements and retain signed originals through your own process.

The release requires administrator access (manage_options) and single-site WordPress with InnoDB transactional tables. On multisite, both site and network activation stay paused without creating Service Hours storage or workflow routes. There is no public intake, volunteer login, check-in clock, email automation, scheduled job, payroll, OCR, background check or e-signature service.

= CSV format and duplicate rules =

Use UTF-8 comma-separated RFC 4180 CSV with this exact header and order:

source_id,volunteer,email,service_date,minutes,program,award,activity

Example:

session-001,Jordan Example,jordan@example.test,2026-10-01,90,Food pantry,COMMUNITY-01,Sorted donated supplies

source_id is a stable, case-sensitive identifier of at most 64 letters/digits or . _ : - characters. Use a different ID for each real service record and preserve it on retry. Identical source IDs/details are skipped, including IDs for voided records; imports never resurrect them. Different IDs may still describe duplicate real service, so the administrator must review the source records. Use the correction workflow to explain changes.

Dates use YYYY-MM-DD and cannot be in the future. Minutes must be a whole number from 1 to 1440 for the dated service. Required fields are source_id, volunteer, service_date, minutes, program and activity; email and award may be empty. Maximum UTF-8 byte lengths are name 160, email 254, program/award 120 and activity 2000. Put embedded commas/newlines inside quoted fields and double any embedded quotation marks. No spreadsheet formulas are executed, and exported text is protected against spreadsheet formula interpretation.

The upload preview is signed, bound to its administrator and expires after 15 minutes. The plugin retains no uploaded file or server-side preview. Confirming revalidates every row and source ID. A conflict or write failure rolls back the whole batch. Keep the original CSV for recovery.

= Saved reports and corrections =

A report captures the active entries matching its filters. Program/award filters match exact text, including case. Later corrections and voids affect new reports but do not rewrite an existing snapshot. Reports check their row count and minute totals before exporting. Detail and summary downloads use the same captured records. Whole minutes are authoritative; decimal hours are rounded to four places.

Privacy erasure is the exception to snapshot retention: erasing a matching entry removes every saved report containing it, including copies of other entries in that report. Recreate reports after completing the erasure. Downloaded/printed copies and site backups can remain outside the plugin.

= Privacy and retention =

The plugin stores volunteer names/identifiers, optional emails, service dates/minutes, program/award references, activity descriptions, coordinator WordPress user IDs, correction reasons and report copies in three plugin-owned database tables. Administrators can access these records. No email, telemetry or external request is sent by the plugin. Your hosting environment, backups and exported files remain under the site operator's control.

CSV uploads are read only from PHP's request-scoped temporary upload location and are not retained by the plugin. Preview data is sent back only to the same administrator for confirmation. Exports are fully staged in a temporary stream before download headers are sent, then the stream is closed. Concurrent export and erasure can involve a report captured before erasure; handle all exported copies securely.

WordPress native privacy tools match the supplied volunteer email, include saved report copies and remove matching records/affected reports. Matching coordinator user IDs are anonymized. For records without an email, use the protected per-entry erasure control. Review free-text fields for other people mentioned there; an email match cannot automatically identify every such mention.

Deactivation retains records. Default uninstall also retains the tables and settings. To delete them, enable the explicit removal preference in Tools > Service Hours before deleting the plugin. No WordPress posts, users or unrelated jobs are deleted. Back up/export what you need first. Site backups, downloads, printed/signed copies and files retained by other tools are not erased by this plugin.

= Support =

Use the WordPress.org support forum once the Directory listing is available, or contact https://digixdata.com/contact. Include WordPress/PHP versions and synthetic reproduction steps. Never post real volunteer records, private CSV files, credentials or signed documents in public support.

== Installation ==

1. Upload the runtime ZIP in Plugins > Add New > Upload Plugin, then activate it.
2. Open Tools > Service Hours as an administrator.
3. Record completed service or preview and confirm a CSV import.
4. Capture a report for your organization and reporting interval; download its detail/summary CSV or open its printable review sheet.

== Frequently Asked Questions ==

= Does a volunteer need a WordPress account? =

No. An administrator records/reviews the service. Public self-service and delegated coordinator roles are outside this release.

= Can I use quarterly or yearly reporting periods? =

Yes. Choose the inclusive date interval and optional exact program/award reference. There is no 31-day reporting restriction.

= Why did my saved report disappear after privacy erasure? =

The report contained a copy of an erased service entry. The whole affected report is removed so it cannot retain that personal data. Finish erasure, then capture a new report.

= What happens when a request fails or times out? =

Keep your input and check the entry/report list before retrying. Imports use the same stable source IDs; identical retries are skipped. Manual forms and report captures also carry stable request/source keys. Conflicts and database failures are reported rather than presented as successful empty results. An incomplete report is not published.

= Does deleting the plugin remove my records? =

Only if you explicitly enable the removal preference before deleting it. By default, deactivation and uninstall retain records for recovery.

== Screenshots ==

1. Administrator service entry and CSV import controls with synthetic records.
2. A saved program-period report with detail/summary CSV and a printable review sheet.

== Changelog ==

= 0.1.0 =
* Initial Free release: reviewed service records, signed CSV preview/import, preserved corrections and saved report snapshots, protected CSV/print and privacy/lifecycle controls.
