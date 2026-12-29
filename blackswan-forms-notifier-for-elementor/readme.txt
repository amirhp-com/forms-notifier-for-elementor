=== BlackSwan Forms Notifier for Elementor ===
Contributors: amirhpcom
Tags: elementor, forms, telegram, sms, notifications
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send Elementor form submissions to Telegram, Bale, SMS, WhatsApp, email and webhooks, with templates, logs and retries.

== Description ==

BlackSwan Forms Notifier for Elementor sends every submission of your Elementor forms to the places where your team works: Telegram and Bale groups, topics and channels, SMS, WhatsApp, email, Slack, Discord, Microsoft Teams, n8n, Make, Zapier and more. Messages are sent in the background, retried when a service is down, logged with the answer of the service, and you are told when something keeps failing.

The plugin is free. It is not affiliated with or endorsed by Elementor or by any service it connects to. Product names are used only to describe compatibility.

= Features =

* Elementor Pro forms (classic and atomic) and Hello Plus forms, found on their own, also in popups and templates. No form action needed.
* 19 channels: Telegram, Bale, SMS, WhatsApp, email, webhooks, Slack, Discord, Google Chat, Microsoft Teams, Mattermost, Rocket.Chat, ntfy, Pushover, Gotify, Eitaa, Rubika, Soroush Plus, Gap.
* Bots that find groups and topics, answer commands and carry buttons; a Mini App inside Telegram and Bale.
* 27 SMS gateways plus WP SMS, Persian WooCommerce SMS and a custom HTTP gateway; 10 WhatsApp gateways.
* Templates per channel and form, rules, uploaded files as files or signed links.
* Saved submissions, message log, retries, failure alerts, digest, quiet hours.
* WPML, Polylang, full Persian translation, privacy tools, WP-CLI, REST API and hooks.

All features: https://github.com/amirhp-com/forms-notifier-for-elementor/blob/main/docs/features.md
Documentation: https://github.com/amirhp-com/forms-notifier-for-elementor/tree/main/docs

= Requirements =

* WordPress 6.5 or newer, PHP 7.4 or newer. The mbstring extension is recommended (without it only Latin letters change case).
* Elementor. The form widget of Elementor Pro, its atomic form or the form of Hello Plus.
* HTTPS for bot webhooks and the Mini App. Without it the bots check for news every minute.

== Installation ==

1. Install and activate the plugin.
2. Open Forms Notifier, Forms, and press Scan now.
3. Open Channels, choose a channel, enter its connection and add receivers.
4. Press Send test, then send one of your forms.

== Frequently Asked Questions ==

= Do I need to add an action to every form? =

No. Every form notifies by default. Under Settings, General you can limit this to selected forms.

= My hosting cannot reach Telegram. What can I do? =

Put a small forwarder between the site and the messenger, for example a free Cloudflare Worker. The channel screen has a step-by-step guide and the code.

= Are uploaded files public? =

No. Copies are kept in uploads/fnfe-files, encrypted and under random names, so their direct address shows nothing readable on any web server. Links in messages are signed, can expire and always go through the plugin. Archives that contain code are not copied.

= What happens when I delete the plugin? =

Your data is kept unless "Delete all data when the plugin is deleted" is switched on under Settings, Privacy.

More answers: https://github.com/amirhp-com/forms-notifier-for-elementor/blob/main/docs/faq.md

== Screenshots ==

1. Dashboard: submissions, deliveries and failures per form and channel.
2. Channels: messengers, SMS, email and automation, each switched on separately.
3. Telegram chats, groups and topics the bot found, ready to use as receivers.
4. Settings of one form: who hears about it and the tags of its fields.
5. Message template with tags, a condition and a live preview.
6. SMS gateways with a default gateway, backup gateways and routes by country.
7. Saved submissions with search, statuses and CSV export.
8. One submission with the delivery to every receiver.
9. Message log with the answer of each service and retries.

== External services ==

The plugin contacts no service until the site owner switches a channel on and enters its connection. It never contacts a server of the plugin author, sends no statistics and loads no remote code. When a channel is used, the plugin sends to that service, for each message: the message text (it contains the submitted form fields the template uses, the form name and page address), the receiver (chat id, phone number, email address or webhook address), uploaded files when file sending is on, and the credentials of the account. Tests and failure alerts send the same kind of data. Messages are sent when a form is submitted, when a test or a retry is started, and for alerts and digests.

Messengers:

* Telegram Bot API (api.telegram.org, or your own API base). Bots also receive updates from Telegram. Terms: https://telegram.org/tos/bot-developers Privacy: https://telegram.org/privacy
* Bale Bot API (tapi.bale.ai). Terms, with the privacy rules: https://bale.ai/terms
* Soroush Plus Bot API (api.splus.ir). Terms: https://soroushplus.com/p/rules Privacy: https://soroushplus.com/p/privacy
* Eitaa through Eitaayar (eitaayar.ir). Terms: https://eitaa.com/page/terms/ Privacy: https://eitaa.com/page/privacy/
* Rubika Bot API (botapi.rubika.ir). Terms: https://rubika.ir/rules Privacy: https://rubika.ir/policy
* Gap Bot API (api.gap.im). Terms: https://gap.im/rules Privacy: https://gap.im/PrivacyPolicy
* Custom API base: a forwarder such as a Cloudflare Worker you deploy yourself receives the bot requests and passes them on. Cloudflare terms: https://www.cloudflare.com/terms/ Privacy: https://www.cloudflare.com/privacypolicy/

SMS gateways. The site owner chooses one, opens an account there and enters its API key; nothing is sent to any other gateway. Sent to the chosen gateway for each text message: the phone number of the receiver, the text or the pattern values (they can hold form fields), the sender line and the credentials. Balance and status checks send the credentials only:

* Kavenegar (api.kavenegar.com). Used to send text messages when the site owner chose it: it receives the phone number, the text or template values, the sender line and the API key, each time a message is sent. Terms: https://console.kavenegar.com/membership/signup (public page, no account needed: press the words next to the checkbox above the sign-up button; the site answers networks in Iran). It publishes no separate privacy policy. Questions about data: https://kavenegar.com/support/contact
* IPPanel (edge.ippanel.com; legacy API ippanel.com). Used to send text messages when the site owner chose it: it receives the phone number, the text or template values, the sender line and the API key, each time a message is sent. Terms: https://ippanel.com/login (public page, no account needed: press the button with the Persian words for "terms" under the form). It publishes no separate privacy policy.
* FarazSMS / IranPayamak (api.iranpayamak.com). Terms: https://farazsms.com/terms-conditions/ It publishes no separate privacy policy.
* MeliPayamak (rest.payamak-panel.com). Terms: https://www.melipayamak.com/rules/ It publishes no separate privacy policy.
* SMS.ir (api.sms.ir). Terms: https://sms.ir/terms-and-conditions/ It publishes no separate privacy policy.
* Ghasedak (gateway.ghasedak.me). Used to send text messages when the site owner chose it: it receives the phone number, the text or template values, the sender line and the API key, each time a message is sent. Terms: https://my.ghasedaksms.com/panel/auth/sign-up/ (public page, no account needed: press the checkbox text about the terms). It publishes no separate privacy policy.
* Mediana (api.mediana.ir). Used to send text messages when the site owner chose it: it receives the phone number, the text or template values, the sender line and the API key, each time a message is sent. Terms: https://app.mediana.ir/register (public page, no account needed: press the blue Persian words for "terms" under the form). It publishes no separate privacy policy. Questions about data: https://mediana.ir/contact-us/
* Amoot SMS (portal.amootsms.com). Terms: https://hub.amootsoft.com/payamak/terms Privacy: https://hub.amootsoft.com/payamak/privacy-policy
* LimoSMS (api.limosms.com). Terms: https://limosms.com/rules/ It publishes no separate privacy policy.
* Asanak (sms.asanak.ir). Terms: https://www.asanak.com/%D9%82%D9%88%D8%A7%D9%86%DB%8C%D9%86-%D9%88-%D9%85%D9%82%D8%B1%D8%B1%D8%A7%D8%AA/ It publishes no separate privacy policy.
* Payam-resan (api.sms-webservice.com). Used to send text messages when the site owner chose it: it receives the phone number, the text or template values, the sender line and the API key, each time a message is sent. Terms, with the handling of account and identity data: https://www.payam-resan.com/auth/ (public page, no account needed: press the link under the form). It publishes no separate privacy policy.
* RayganSMS (raygansms.com). Used to send text messages when the site owner chose it: it receives the phone number, the text or template values, the sender line and the API key, each time a message is sent. Terms: https://raygansms.com/login/commitment.aspx It publishes no separate privacy policy.
* Twilio (api.twilio.com). Terms: https://www.twilio.com/en-us/legal/tos Privacy: https://www.twilio.com/en-us/legal/privacy
* Vonage (rest.nexmo.com). Terms: https://www.vonage.com/legal/communications-apis/terms-of-use/ Privacy: https://www.vonage.com/legal/privacy-policy/
* Plivo (api.plivo.com). Terms: https://www.plivo.com/legal/tos/ Privacy: https://www.plivo.com/legal/privacy/
* Bird (platform.bird.com) and MessageBird (rest.messagebird.com). Terms: https://bird.com/legal/terms Privacy: https://bird.com/legal/privacy
* ClickSend (rest.clicksend.com). Terms: https://www.clicksend.com/us/legal/terms-of-service/ Privacy: https://www.clicksend.com/us/legal/privacy-policy/
* Infobip (your account's API address, xxxxx.api.infobip.com). Terms: https://www.infobip.com/policies/service-terms-conditions Privacy: https://www.infobip.com/policies/privacy-notice
* Telnyx (api.telnyx.com). Terms: https://telnyx.com/terms-and-conditions-of-service Privacy: https://telnyx.com/privacy-policy
* Brevo (api.brevo.com). Terms: https://www.brevo.com/legal/termsofuse/ Privacy: https://www.brevo.com/legal/privacypolicy/
* SMS.to (api.sms.to, auth.sms.to for the balance). Terms: https://sms.to/terms-of-service/ Privacy: https://sms.to/privacy-policy/
* 46elks (api.46elks.com). Terms: https://46elks.com/terms Privacy: https://46elks.com/privacy-policy
* SMSAPI (api.smsapi.com, api.smsapi.pl). Terms: https://www.smsapi.com/en/terms Privacy: https://www.smsapi.com/en/privacy
* MSG91 (control.msg91.com). Terms: https://msg91.com/terms-of-use Privacy: https://msg91.com/privacy-policy
* NetGSM (api.netgsm.com.tr). Terms: https://www.netgsm.com.tr/sozlesme-ve-formlar Privacy: https://www.netgsm.com.tr/gizlilik-ve-guvenlik/
* WP SMS and Persian WooCommerce SMS: no request of this plugin; the text is handed to that plugin, which sends it through its own gateway.
* Custom HTTP gateway: the address you enter.

WhatsApp gateways (phone number, text or template values, files, credentials):

* WhatsApp Cloud API of Meta (graph.facebook.com). Terms: https://www.whatsapp.com/legal/business-terms Privacy: https://www.whatsapp.com/legal/privacy-policy
* 360dialog (waba-v2.360dialog.io). Privacy: https://360dialog.com/legal/privacy-policy
* Twilio WhatsApp (api.twilio.com). Terms and privacy as Twilio above.
* UltraMsg (api.ultramsg.com). Terms: https://ultramsg.com/terms-conditions.php Privacy: https://ultramsg.com/privacy-policy.php
* Green API (api.green-api.com or your instance address). Terms: https://green-api.com/en/user-agreement Privacy: https://green-api.com/en/privacy-policy
* Wassenger (api.wassenger.com). Terms: https://wassenger.com/terms Privacy: https://wassenger.com/privacy
* whapi.cloud (gate.whapi.cloud). Terms: https://whapi.cloud/terms Privacy: https://whapi.cloud/privacy
* WAHA and Evolution API: software you host yourself; data goes only to your server.
* Custom HTTP gateway: the address you enter.

Chat, push and automation (message text and the webhook address or topic you enter):

* Slack incoming webhooks. Terms: https://slack.com/main-services-agreement Privacy: https://slack.com/trust/privacy/privacy-policy
* Discord webhooks, also files. Terms: https://discord.com/terms Privacy: https://discord.com/privacy
* Google Chat webhooks. Terms: https://policies.google.com/terms Privacy: https://policies.google.com/privacy
* Microsoft Teams workflow webhooks. Terms: https://www.microsoft.com/servicesagreement Privacy: https://privacy.microsoft.com/privacystatement
* Mattermost and Rocket.Chat: your own server. Mattermost terms: https://mattermost.com/terms-of-use/ Rocket.Chat terms: https://docs.rocket.chat/docs/customer-terms-of-service
* ntfy (ntfy.sh or your own server). Terms: https://docs.ntfy.sh/terms/ Privacy: https://docs.ntfy.sh/privacy/
* Pushover (api.pushover.net). Terms: https://pushover.net/terms Privacy: https://pushover.net/privacy
* Gotify: your own server.
* Webhooks: the full submission as JSON (fields, form, page, file links) to the addresses you enter, for example n8n (https://n8n.io/legal/), Make (https://www.make.com/en/terms-and-conditions, https://www.make.com/en/privacy-notice), Zapier (https://zapier.com/legal/terms-of-service, https://zapier.com/privacy), Pabbly Connect (https://www.pabbly.com/terms-conditions/, https://www.pabbly.com/privacy-policy/) and IFTTT (https://ifttt.com/terms, https://ifttt.com/privacy).
* Email goes through the mail system of your own site (wp_mail).

== Privacy ==

Submissions, files and the message log are stored in your own database and uploads folder, for as long as the retention settings say. Passwords and fields marked as sensitive are never stored or sent. The plugin adds suggested text to the privacy policy guide and supports the export and erase tools of WordPress. Data leaves the site only through the channels you set up, as described above.

== Credits ==

* Dastkhat font 1.220 by Dastyar, based on Vazirmatn by Saber Rastikerdar. SIL Open Font License 1.1. Source: https://github.com/dastyar-io/dastkhat-font
* Made by Amirhossein Hosseinpour, https://amirhp.com/

== Changelog ==

= 1.1.2 =
* Side panels, such as a message in the log, scroll again when their content is taller than the window.

= 1.1.1 =
* Converting a Gravity form leaves out password fields and emails that had a condition, and says so.

= 1.1.0 =
* New: convert a form of Gravity Forms into an Elementor form, from the Forms screen.
* Channel screens show one section at a time.
* Kavenegar: patterns with a value of more than one word no longer fail with error 431.

= 1.0.2 =
* The page of a submission comes from the form record of Elementor. The title of a post that is not public is never used.
* The SMS gateway ParsGreen is removed, because it publishes no terms. The custom HTTP gateway can be used instead.
* Links to the terms of every SMS gateway.

= 1.0.1 =
* New name and folder. Deactivate version 1.0.0 before you activate this one; settings and submissions are kept.
* Copies of uploaded files are encrypted. The storage folder is always inside uploads; FNFE_FILES_DIR and the filter fnfe_files_dir are gone.
* Archives with code, and archives that cannot be checked, are no longer copied.
* A separate capability, fnfe_edit_submissions, for changing submissions and sending messages again.
* Notices of WordPress and other plugins are shown on the screens of the plugin.
* wp fnfe export prints to the standard output.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.2 =
Long side panels in the log and submissions can be scrolled again.

= 1.1.1 =
The Gravity Forms converter no longer copies password fields and conditional emails.

= 1.1.0 =
Fixes Kavenegar patterns with names of two words and adds a converter for Gravity Forms.

= 1.0.2 =
The SMS gateway ParsGreen is gone: choose another one, or the custom HTTP gateway, before you update.

= 1.0.1 =
New folder: deactivate version 1.0.0 first. Your data is kept.

= 1.0.0 =
First release.
