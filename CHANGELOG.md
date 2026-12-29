# Changelog

## 1.1.2

- Side panels, such as a message in the log, scroll again when their content is taller than the window.

## 1.1.1

- Converting a Gravity form leaves out password fields, because Elementor would store and email the password as plain text, and emails with a condition, because Elementor would send them every time. Both are listed after the conversion.

## 1.1.0

- New: Convert a Gravity form (Forms screen, with Gravity Forms and Elementor Pro active). It makes an Elementor template with the same fields and lists what could not be carried over. The Gravity form and its entries are not changed.
- Channel screens show one section at a time, chosen in the side menu.
- Kavenegar: patterns with a value of more than one word failed with error 431. The words are now joined with a hyphen.

## 1.0.2

- The page address and title of a submission come from the form record of Elementor; the plugin reads no request data for them. A post that is not public (draft, private, password) is ignored: its title could reach an auto-reply before.
- Names of files from atomic forms are read only after the nonce of the form was checked.
- The SMS gateway ParsGreen is removed: it publishes no terms of service. Sites that use it can switch to the custom HTTP gateway.
- The readme links to the terms of every SMS gateway.

## 1.0.1

- New name, folder and text domain: BlackSwan Forms Notifier for Elementor. Deactivate 1.0.0 before activating it; settings and submissions are kept.
- Copies of uploaded files are encrypted on the disk (libsodium). The storage folder is always `uploads/fnfe-files`: the constant `FNFE_FILES_DIR` and the filter `fnfe_files_dir` are removed. Copies made by 1.0.0 in that folder can still be opened.
- Archives with code in them, and archives that cannot be checked, are not copied.
- New capability `fnfe_edit_submissions` for changing the status, resending, retrying and cancelling; the view capabilities only read.
- Notices of WordPress and other plugins stay visible, and activation no longer redirects.
- `wp fnfe export` prints to the standard output instead of writing a file.
- WordPress loads the translations itself. On 6.5 to 6.7 that means the language packs only.

## 1.0.0

First release.

- Capture of Elementor Pro forms (classic and atomic) and Hello Plus forms, automatic form discovery, an editor action, saved submissions, import of Elementor submissions.
- 19 channels: Telegram, Bale, SMS, WhatsApp, email, webhooks, Slack, Discord, Google Chat, Microsoft Teams, Mattermost, Rocket.Chat, ntfy, Pushover, Gotify, Eitaa, Rubika, Soroush Plus, Gap.
- Telegram and Bale bots with chat discovery, topics, commands, signed action buttons, admin linking, webhook or polling, and a guide for a Cloudflare Worker forwarder.
- Mini App for Telegram and Bale without remote scripts.
- 28 SMS gateways plus pass-through and a custom HTTP gateway, with country routing, backup gateways and pattern text; 10 WhatsApp gateways.
- Template engine with tags, filters and conditions; per-language texts; WPML and Polylang.
- Webhooks with presets for n8n, Make, Zapier, Pabbly Connect and IFTTT, HMAC signatures and stable delivery ids.
- Routing rules, quiet hours, attachments policy with signed links.
- Queue with retries and backoff, message log, backup channel, failure alerts, digest.
- REST API, WP-CLI, hooks, Site Health, privacy tools, import and export, full Persian translation.
