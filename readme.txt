=== ModelGain Email Failure Monitor – Failed Email Log & Site Health Check ===
Contributors: upaccn
Tags: email log, wp mail, smtp, email failure, site health
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See when WordPress fails to send email. Failed wp_mail() log, 24h/7d counts, test email and a Site Health check. Works with SMTP plugins.

== Description ==

When the SMTP password changes, an API key expires or the host blocks PHP mail, WordPress stops sending password resets, order emails and form notifications. Nothing on screen tells you. Customers tell you, days later.

**Email Failure Monitor** watches every `wp_mail()` attempt through the WordPress core `wp_mail_succeeded` and `wp_mail_failed` hooks and shows you, on one screen:

* **The likely cause and what to fix**: each failure is sorted into a plain cause, such as "Mail login rejected" (an expired SMTP password or API key), "Mail server unreachable", "From address refused" or "Sending limit reached", with the first thing to check.
* **Which plugin sent it**: every failure names the plugin, theme or WordPress core feature that called `wp_mail()`, so you know whether order emails, form notifications or password resets are affected.
* **Observed failures and successes** for the last 24 hours and the last 7 days, with a day-by-day view.
* **The last 50 failures** with time, recipient domain, the error type and any SMTP status codes (for example "smtp 535 5.7.8").
* **Last successful send** and **last failure** times.
* **Send a test email** to any address and, if it fails, see the error type, any SMTP status codes and what it usually means.
* **Site Health check**: "WordPress email is failing to send" appears in Tools → Site Health when the most recent attempt failed.
* **Coverage check**: tells you if another plugin replaces `wp_mail()` or short-circuits it, so you know what the monitor can and cannot see.
* **Safe incident handoff**: preview, copy or download a closed-schema plain-text diagnostic summary for your web host, email provider or developer—containing only aggregate observed status, counts, grouped causes with controlled SMTP codes, generic source categories (WordPress core, Plugin, Theme, Must-use plugin, Unknown), generic coverage status and next step. No site URL, version or host metadata, email addresses, recipient domains, plugin names, component slugs, subjects, bodies or raw mailer text are included by default. Optional technical details (WordPress/PHP major.minor versions and sanitized component/coverage slugs) and an optional plugin directory link are both strictly opt-in and off by default.

It is a monitor, not a mail logger. It does not replace your SMTP plugin and does not send mail itself. Keep using WP Mail SMTP, Easy WP SMTP, Post SMTP, FluentSMTP or plain PHP mail.

= Privacy first =

* No subjects, message bodies, headers, attachments or full email addresses are stored. Only the recipient **domain** (for example `gmail.com`), the type of error with any SMTP status codes (for example `smtp 550 5.7.1`) and the folder name of the plugin or theme that sent the email. The mailer's own error text is never stored, because it can quote the subject or the address. The result of a test email, which holds only the error type and status codes, is shown to you once on the page and then discarded.
* Data is kept in one non-autoloaded option, capped at 50 failures and 7 days of hourly counters.
* No external requests, no tracking, no account.

= What a "successful send" means =

Success means your mail server or API accepted the message. Bounces and spam-folder placement happen later and are not visible to WordPress. The plugin says "observed sends", never "delivered".

= Optional Pro add-on =

When email is broken, an email alert is useless. The separate Email Failure Monitor Pro ([product page](https://modelgain.com/products/email-failure-monitor/)) add-on sends an alert to Slack, Discord or any webhook as soon as `wp_mail()` fails, with the likely cause and the plugin that sent the email, at most once per incident window, and a recovery notice when mail sends again. This free plugin keeps every feature listed above, with or without Pro.

== Installation ==

1. Install and activate the plugin.
2. Open **Tools → Email Failure Monitor**.
3. Click **Send test email** to confirm the site can send right now.

== Frequently Asked Questions ==

= Does it work with my SMTP plugin? =

Yes for any plugin that uses the core `wp_mail()` function, such as WP Mail SMTP and Easy WP SMTP. If a plugin replaces `wp_mail()` entirely, the Coverage section names it; failures are recorded only if that plugin fires the standard `wp_mail_failed` hook. Use the test email to confirm.

= Does it store my emails? =

No. It stores counts, time, recipient domain, the error type and SMTP status codes. The mailer's error text is not stored. Use a mail logging plugin if you need full copies of sent emails.

= How does it know the cause? =

It reads the error message your mailer returned and matches known patterns, such as SMTP code 535 for a refused login. It is a best first guess, so the recognised error type and SMTP status codes are shown next to it; your SMTP plugin's own log usually has the full text. Errors it does not recognise are listed as "Other error".

= How does it know which plugin sent the email? =

When a send fails, it looks at which file called `wp_mail()` and keeps only the folder name of that plugin or theme. It does this only for failed sends.

= Will it slow my site down? =

No. It does nothing on normal page views. It writes one small option only when an email is sent.

= What is included in the incident handoff summary? =

The handoff summary is built locally on the Tools screen so you can review the exact text before copying or downloading a `.txt` file for your host, mail provider or developer. By default it uses a closed schema containing only aggregate observed status, 24h/7d counts, grouped likely causes with controlled SMTP status codes, generic source categories (`WordPress core`, `Plugin`, `Theme`, `Must-use plugin`, `Unknown`), generic `wp_mail()` coverage status and the suggested next step. It never includes your site URL, version or host metadata, email addresses, recipient domains, installed plugin Name headers, component or replacement slugs, subjects, message bodies, credentials or raw mailer text by default. Two opt-in checkboxes (both unchecked by default) let you explicitly add major.minor WordPress/PHP versions and sanitized component/coverage slugs (never plugin Name headers) or a link back to the WordPress.org plugin page.

= What happens on uninstall? =

Deleting the plugin removes its option and the per-user "hide Pro card" flag.

== Screenshots ==

1. The likely cause of failed emails, what to check first and which plugin sent them.
2. Send a test email and see the error type, SMTP status codes and likely cause.
3. Site Health shows "WordPress email is failing to send" when the most recent attempt failed.

== Upgrade Notice ==

= 2.1.0 =
Adds a local, previewable Safe Incident Handoff (copy or download .txt) for sharing sanitized SMTP diagnostics with your web host, email service or developer. Existing counters, failure logs and settings are preserved.

= 2.0.0 =
Failed emails now show a likely cause, what to fix first and which plugin sent them. Existing counters and failures are kept; their stored error text is reduced to the error type and SMTP codes.

== Changelog ==

= 2.1.0 =
* New: Safe incident handoff on Tools → Email Failure Monitor — preview, copy to clipboard or download a closed-schema plain-text `.txt` summary for your host, mail service or developer.
* Privacy by default: default handoff includes only aggregate counts, closed-schema source categories (WordPress core, Plugin, Theme, Must-use plugin, Unknown), controlled SMTP codes and generic coverage status—omitting site URL, version/host metadata, email addresses, recipient domains, plugin Name headers, component/coverage slugs, subjects, bodies, credentials and raw mailer text.
* Explicit opt-in controls (both unchecked by default): optionally include WordPress/PHP major.minor versions and sanitized component/coverage slugs (never plugin Name headers), or append the canonical WordPress.org plugin link.
* Added a quick jump link from failing/warning status banners to the incident handoff section.

= 2.0.0 =
* **Privacy**: failures and the test email result now keep only the error type and SMTP status codes, never the mailer's free text. Records saved by 1.x are rewritten once on update.
* New: likely cause for every failure (mail login rejected, server unreachable, secure connection failed, server mail function unavailable, From address refused, sending limit reached, recipient refused, invalid address) with the first thing to check. Works on failures recorded by earlier versions.
* New: "Sent by" names the plugin, theme or WordPress core feature that called wp_mail(), for new failures.
* New: "Likely causes, last 7 days" groups failures by cause, with the plugins affected and the last time seen.
* New: day-by-day sent and failed counts for the last 7 days.
* Site Health and the test email result now include the likely cause and what to check.
* Tested with WordPress 7.2.

= 1.0.2 =
* Security/privacy hardening: `Log_Store::record_failure()` and `Log_Store::normalize()` now enforce the strict 5-key allowlist, semantic domain validation, error-code sanitization, email/token message redaction (300-character cap), and valid positive timestamps on direct and legacy records, with PHPUnit regression tests.

= 1.0.1 =
* Clearer plugin name in the directory and a link to the product page. No functional changes.

= 1.0.0 =
* First release: observed wp_mail() success and failure counts (24h / 7 days), last 50 sanitised failures, test email, coverage check and Site Health test.
