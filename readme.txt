=== StudioMeta – Voice AI Receptionist & WooCommerce Chatbot ===
Contributors: studiometa, stdmeta
Donate link: https://studiometa.io/
Tags: voice ai, ai receptionist, woocommerce chatbot, voice assistant, appointment booking
Requires at least: 6.0
Tested up to: 7.1
Stable tag: 1.17.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Voice AI agent and chat receptionist for WordPress. Answers 24/7, books appointments, and handles WooCommerce order and product questions.

== Description ==

**StudioMeta** turns your WordPress site into a 24/7 AI receptionist — a real-time AI voice agent and AI chat widget that answers visitors by voice or text, books real appointments on your calendar, and, on a WooCommerce store, answers "where is my order?" and product questions from your own live data.

**Every install includes a free trial — no signup, no credit card required.** Click "Start Free Trial" to get 30 voice minutes and 100 chat messages, for 30 days.

= Why an AI voice agent, not just another chat widget? =

* **Answers by real-time voice, not just text** — visitors talk to it like a phone call, right in the browser
* **Books real appointments** — checks your working hours, books open calendar slots on the spot, and lets visitors move or cancel later
* **Trained on your own content** — point it at your site, docs or PDFs and it builds a knowledge base in one click
* **No API key to manage** — the AI runs on our hosted infrastructure
* **No coding required** — install, click Start Free Trial, and the widget is live

= Key features =

* **AI voice agent** — visitors talk to your AI agent, the agent talks back, like a phone call to your front desk
* **AI live chat** — the same agent in a classic chat widget, for visitors who prefer typing
* **Appointment booking** — books real calendar slots during the conversation, with your own services, staff and add-ons
* **Google Calendar sync** — connect in one click, no API key; busy times are never offered
* **Move or cancel by voice, chat or phone** — visitors change their own appointment, confirmed by an emailed code, and you get an email for every change
* **Confirmation and reminder emails** — each booking gets a confirmation with add-to-calendar and cancel links, and a reminder the day before
* **Text reminders and confirmation calls** — optional, from your own Twilio number, only to visitors who say yes
* **Multi-language** — English, Persian (فارسی), Arabic, French, Spanish, and more, auto-detected per visitor
* **Knowledge base import** — auto-crawl your site to train the agent
* **Customizable widget** — color, position, style (FAB or pill), six ready themes
* **Gutenberg block** — place the widget inline in any page or post, no shortcode needed
* **Agent customization** — name, voice, response style, instructions, timezone and suggested-question chips
* **WooCommerce store assistant** — answers order and product questions from your own store: order status, live prices, stock, specifications and a one-click checkout link
* **Answers your phone too** — connect your own Twilio number, or forward your existing number to it, and the same agent answers real calls and, if you turn it on, remembers returning callers
* **Urgent alerts** — optional Telegram post, phone call and text when a request is urgent, at any hour
* **Smart Navigation** — opens the page a visitor asks for, such as pricing or contact, mid-conversation
* **Live chat with your team** — visitors who ask for a person reach your team via Telegram, on your site
* **CRM integration** — connect your own HubSpot account and every call and chat logs as a contact with notes
* **Custom tools & automation** — connect your agent to any automation platform (n8n, Make, Zapier) via a webhook you provide
* **Results dashboard** — bookings, cancellations saved by a move, no-shows, conversations, leads, and remaining quota

= Built for =

* Healthcare & dental clinics — books appointments, screens intake questions
* Real estate agencies — qualifies leads, schedules showings
* Law firms — takes after-hours intake through the site
* Ecommerce stores — answers "where is my order" and product questions straight from WooCommerce

= How the trial works =

1. Activate the plugin, then click **Start Free Trial** in the admin panel
2. Use 30 voice minutes and 100 chat messages on real visitor conversations, within 30 days
3. If one quota runs out the other keeps working; when both do, the widget shows an upgrade button

= Upgrading to a paid plan =

If you want unlimited or higher quotas, visit [studiometa.io/pricing](https://studiometa.io/pricing/). After purchase, your widget reactivates automatically within 5 minutes.

== External services ==

**This plugin connects to external services provided by StudioMeta to function.** This is required because the plugin is an interface to a hosted AI assistant.

= 1. StudioMeta Voice AI API (api2.studiometa.io) =

**What it does:** Hosts the AI agent. Handles license validation, quota tracking, knowledge base storage, agent configuration, voice/chat session orchestration, and dashboard analytics.

**When it is contacted:**

* On plugin activation: to issue a free trial license (sends site URL, admin email, business name, site fingerprint, WordPress version, plugin version, language preference)
* When you save settings or agent configuration: to sync your changes to the hosted agent
* When you click "Import KB from Website": to crawl your public pages and build a knowledge base
* When you click "Optimize with AI": to improve your system prompt
* When the admin Dashboard loads: to fetch usage statistics
* Every 5 minutes (cached): to check current quota status (decides whether the widget shows voice, chat, both, or an upgrade button)
* When a visitor uses the voice or chat widget: a WebSocket connection is opened to `wss://api2.studiometa.io/voice` to stream audio and messages

**Data sent:** site URL, admin email, business name, business phone number (only if you enter one), your custom agent configuration (name, voice, system prompt, knowledge base text, suggested questions, custom tools), and during sessions: visitor audio and chat messages.

**What is kept, and for how long:** a written transcript of each voice conversation (both what the visitor said and what the agent replied) is stored on our servers and deleted automatically 90 days after the call. Call audio is kept only if you turn on Save call audio under Voice AI &rarr; Widget &rarr; Privacy. It is off by default; when it is on, recordings are stored so that you can play them back under Voice AI &rarr; Voice Summary, and are deleted automatically 30 days after the call. The short AI summary of a call is kept after that, so the Voice Summary screen still shows what older sessions were about once the word-for-word text is gone; summaries are removed when your account is deleted, or sooner on request. Because conversations are transcribed &mdash; and recorded, if you turn that on &mdash; you should say so on your site; some jurisdictions require everyone in a conversation to be told before recording begins.

**If you enable the WooCommerce Store Assistant:** when a visitor asks about a product or an order during a conversation, the agent requests that record from your own site and the answer passes through api2.studiometa.io so it can be spoken or written back. That means the product details, or the status, items and total of the order the visitor asked about, are sent for the duration of that reply. Nothing is copied to us in advance: your catalog and orders are read live from your site at the moment of the question, and only the record asked about is involved. The feature is off until you turn it on under Voice AI &rarr; Integrations.

**Data NOT sent:** WordPress user accounts or passwords, post content (unless you explicitly import it via "Import KB"), visitor IP addresses.

* Service homepage: [https://studiometa.io](https://studiometa.io)
* Terms of Service: [https://studiometa.io/terms/](https://studiometa.io/terms/)
* Privacy Policy: [https://studiometa.io/privacy-policy-2/](https://studiometa.io/privacy-policy-2/)

= 2. StudioMeta Workflow Webhooks (n8n.studiometa.io) =

**What it does:** Sends transactional emails (welcome email on activation, license key email after purchase, usage alerts at 80% and 100%).

**When it is contacted:**

* Once on plugin activation: to trigger the welcome email
* When usage thresholds are crossed (server-side): to trigger usage alert emails

**Data sent:** admin email, site URL, business name, current plan, usage percentages.

* Service homepage: [https://studiometa.io](https://studiometa.io)
* Terms of Service: [https://studiometa.io/terms/](https://studiometa.io/terms/)
* Privacy Policy: [https://studiometa.io/privacy-policy-2/](https://studiometa.io/privacy-policy-2/)

= 3. HubSpot (api.hubapi.com) — optional, only if you connect it =

**What it does:** Syncs leads captured by the voice/chat widget (name, email, phone, notes) into your own HubSpot CRM as contacts.

**When it is contacted:** Only if you explicitly connect HubSpot under **Voice AI → Integrations** by entering your own HubSpot Private App Token. If you never connect it, the plugin never contacts HubSpot.

* When you click "Connect": one test request to `api.hubapi.com` to verify your token
* When the widget captures a lead: the lead's name, email, phone, and notes are sent to `api.hubapi.com` to create/update a contact in **your** HubSpot account

**Data sent:** your HubSpot Private App Token (stored in your WordPress database, sent only to HubSpot), and captured lead fields (name, email, phone, notes).

* Service homepage: [https://www.hubspot.com](https://www.hubspot.com)
* Terms of Service: [https://legal.hubspot.com/terms-of-service](https://legal.hubspot.com/terms-of-service)
* Privacy Policy: [https://legal.hubspot.com/privacy-policy](https://legal.hubspot.com/privacy-policy)

= 4. Google Gemini Live (indirectly, via api2.studiometa.io) =

The AI capabilities are powered by Google's Gemini Live API. The plugin does **not** contact Google directly — all requests go through `api2.studiometa.io`, which forwards them to Google. You do not need a Google account or API key.

* Google Gemini Terms: [https://ai.google.dev/terms](https://ai.google.dev/terms)
* Google Privacy Policy: [https://policies.google.com/privacy](https://policies.google.com/privacy)

= 5. OpenAI Realtime (indirectly, via api2.studiometa.io) =

On the Premium and Enterprise plans, voice conversations are powered by OpenAI's Realtime API instead. The plugin does **not** contact OpenAI directly — all requests go through `api2.studiometa.io`, which forwards them to OpenAI. You do not need an OpenAI account or API key. Plans other than Premium and Enterprise do not use this service.

**Data sent:** the visitor's microphone audio and typed messages during a voice conversation, plus your configured agent name, greeting, system prompt and knowledge base.

* OpenAI Terms of Use: [https://openai.com/policies/terms-of-use](https://openai.com/policies/terms-of-use)
* OpenAI Privacy Policy: [https://openai.com/policies/privacy-policy](https://openai.com/policies/privacy-policy)

= 6. Google Calendar (calendar.googleapis.com) — optional, only if you connect it =

**What it does:** Lets the AI agent book real appointments during a conversation. Reads busy times from your connected Google Calendar so the agent never offers a slot you're already booked, and creates a calendar event when a visitor books.

**When it is contacted:** Only if you explicitly connect Google Calendar under **Voice AI → Appointments** by clicking "Connect Google Calendar" and signing in through Google's own consent screen. If you never connect it, the plugin never contacts Google Calendar, and appointment booking still works from the working hours you set — it simply won't check your calendar for conflicts.

* When you connect: a one-time OAuth sign-in with Google, requesting only free/busy visibility and the ability to create/edit events it creates — never your full calendar or any other Google data
* When a visitor asks about availability: your calendar's busy times are checked (cached briefly) to avoid offering a taken slot
* When a visitor books: an event is created on your calendar with the appointment details

**Data sent:** an encrypted access credential (stored on StudioMeta's servers, never in your WordPress database), and appointment details (visitor name, email, and time) when creating a calendar event.

**Data NOT sent:** the content of your other calendar events, contacts, or any other Google account data.

You can disconnect at any time from **Voice AI → Appointments**, or by revoking access directly from your Google Account permissions page.

* Google Calendar Terms: [https://developers.google.com/terms](https://developers.google.com/terms)
* Google Privacy Policy: [https://policies.google.com/privacy](https://policies.google.com/privacy)

= 7. Twilio (api.twilio.com) — optional, only if you connect it =

**What it does:** Lets your AI agent answer calls to a number you own, and optionally send appointment text reminders and confirmation calls, using **your own Twilio account**. You pay Twilio directly for minutes, texts and the number; StudioMeta does not bill you for Twilio usage. Call time counts against your monthly voice minutes.

**When it is contacted:** Only if you explicitly connect a Twilio account under **Voice AI → Integrations** by entering your Twilio Account SID, Auth Token, and phone number. If you never connect it, the plugin never contacts Twilio.

* When you connect, list your numbers or verify your business number: your Account SID and Auth Token are checked with Twilio, the number's voice webhook is set to StudioMeta, and a business number is called once to confirm it
* When someone calls your connected number: Twilio sends the call to StudioMeta's servers, and the caller's audio and the agent's replies are streamed for the duration of the call
* If you turn on text reminders or confirmation calls under **Appointments**: the day before, StudioMeta's servers text or call, from your number, visitors who said yes when booking

**Data sent:** your Twilio Account SID and Auth Token (stored encrypted on StudioMeta's servers, never in your WordPress database), the phone numbers you connected, during calls the caller's audio, for reminders the visitor's phone number, the appointment time and your business name, and for urgent alerts your on-call number and the person's details and request. Phone calls are transcribed on our servers exactly as widget calls are, and recorded only if you turn on Save call audio, with the same 30-day retention for the audio.

**Data NOT sent:** your Twilio billing details, call recordings held in your Twilio account, or any other data from your Twilio account.

You can disconnect at any time from **Voice AI → Integrations**, or by removing the webhook from your number in the Twilio Console.

* Twilio Terms of Service: [https://www.twilio.com/legal/tos](https://www.twilio.com/legal/tos)
* Twilio Privacy Policy: [https://www.twilio.com/legal/privacy](https://www.twilio.com/legal/privacy)

= 8. Telegram (indirectly, via api2.studiometa.io) — optional, only if you connect a group =

Lets your team take over a chat from your own Telegram group, connected under **Voice AI → Staff Requests**. The plugin never contacts Telegram itself; StudioMeta's servers relay messages. When a chat visitor asks for a person, the group receives their request, the contact details they gave and the conversation so far, then the messages exchanged while a team member chats with them. With urgent alerts on, the group also gets the contact details of anyone marked urgent and, except on dental, clinic and law firm sites, their request. Those messages stay in your group, under Telegram's terms, until you delete them. Without a connected group nothing is sent to Telegram.

* Telegram Terms of Service: [https://telegram.org/tos](https://telegram.org/tos)
* Telegram Privacy Policy: [https://telegram.org/privacy](https://telegram.org/privacy)

= How to opt out =

If you do not want the plugin to contact these services, simply deactivate and uninstall the plugin. The plugin cannot function without the hosted services because the AI assistant runs on our infrastructure (similar to how an Akismet plugin needs the Akismet service, or a Mailchimp plugin needs Mailchimp).

== Installation ==

1. Upload the `studiometa-voice-ai` folder to `/wp-content/plugins/`, OR install through the WordPress plugin browser
2. Activate the plugin through the **Plugins** menu in WordPress
3. Click **Start Free Trial** in the admin notice to activate your free trial — you'll see the **Voice AI** menu item in your WordPress admin sidebar
4. Click **Voice AI → My Agent** to customize your assistant's name, voice, and knowledge base
5. The widget appears as a floating button on every page of your site — or place it inline with the **Voice AI Widget** block in the block editor, or the shortcode `[smva_widget]`

== Frequently Asked Questions ==

= Do I need to create an account? =

No. Click **Start Free Trial** in the admin panel after activation. No account or credit card needed.

= Is StudioMeta Voice AI free? =

Every install starts with a free trial (30 voice minutes + 100 chat messages for 30 days, no credit card). During the trial, if one quota runs out the other keeps working. When both run out or the 30 days end, upgrade to keep going.

= Do I need coding skills to set this up? =

No. Install the plugin, click Start Free Trial, and the widget appears automatically. Customizing your agent's name, voice, and knowledge base is done through simple admin screens — no code, no API keys.

= Will this slow down my site? =

The widget script loads in the footer after your page content, so it doesn't block your site from rendering.

= Which AI powers the assistant, and do I need my own API key? =

The assistant runs entirely on StudioMeta's hosted AI Engine. You don't need your own API key or a separate AI subscription — everything is included in the plugin.

= What happens when my trial runs out? =

The widget shows an upgrade button linking to our pricing page. If you've used all your voice minutes but still have chat messages, the widget shows only the chat tab (and vice versa).

= Will the widget reactivate automatically after I purchase? =

Yes. Within 5 minutes of your purchase, the plugin detects the upgrade and the widget switches back to full mode. You don't need to copy and paste a license key.

= Can I customize the voice and personality of the agent? =

Yes. Go to **Voice AI → My Agent** to set the agent's name, voice (multiple voices available), response style (concise / balanced / detailed), system prompt, and knowledge base.

= What languages does the assistant speak? =

English, Persian (فارسی), Arabic, French, Spanish, and more. Set the language under **Voice AI → General**.

= Can I add the widget to specific pages only? =

Yes. By default the widget appears site-wide. You can disable that and use the shortcode `[smva_widget]`, or the **Voice AI Widget** Gutenberg block, to place it manually on selected pages.

= Is there a Gutenberg block? =

Yes. Search for "Voice AI Widget" in the block inserter and drag it into any page or post to place the widget at that exact spot — no shortcode needed. It works the same as the `[smva_widget]` shortcode.

= Does this work on mobile? =

Yes. The widget is fully responsive and supports voice on mobile browsers that allow microphone access (most modern browsers do).

= Can a visitor talk to a real person? =

Yes, in text chat, if you connect your team's Telegram group under **Voice AI → Staff Requests**. When a visitor asks for a person, the group gets their request and the conversation so far; whoever taps "I'll take it" chats with them from Telegram while they stay on your site. If nobody takes it within the wait you set, the request is saved for later and the visitor is told so, with a reference.

= Do my team members need to install anything? =

Only Telegram, on their phone or computer. Create a group with the people who should answer visitors, then click "Connect a Telegram group" in the plugin and pick that group. Sending /help in the group shows how to take, answer and end a chat.

= What happens when the assistant cannot decide something? =

With Staff Requests turned on, a request that needs a person — an exception, a price you have not given the assistant — is recorded for your team instead of being answered, and the visitor is told exactly what you wrote they should expect. Visitors can later ask where it stands, giving its reference and the email or phone they used.

= Does the plugin send data anywhere? =

Yes. Because the AI runs on our hosted infrastructure (api2.studiometa.io), the plugin sends configuration data and conversation contents to our servers. See the **External Services** section above for full details.

= Is uninstalling the plugin clean? =

Yes. When you uninstall, the plugin removes all its options, transients, and licensing data from your WordPress database.

= Where can I get support? =

Visit [studiometa.io/contact](https://studiometa.io/contact/) or use the support forum on this plugin's WordPress.org page.

== Screenshots ==

1. The voice and chat widget on a live site
2. Live chat with your team — a visitor talks to a person from your team without leaving the site
3. Dashboard — setup progress, status, and what your agent did in the last 30 days
4. Guided setup — choose your business type, then seven short steps
5. Agent customization — train from your website, knowledge base, and system prompt
6. Widget appearance — six visual themes to match your brand
7. Services, staff and add-ons — the agent books the right length with the right person
8. Availability Preview — the week ahead on one time grid, per staff member
9. Appointments list — upcoming and recent bookings, with no-shows marked in one click
10. Staff Requests — connect your team's Telegram group, set the wait, and see how it works

== Third-Party Assets ==

Vazirmatn v33.003 by Saber Rastikerdar, used for Persian and Arabic text.
Licensed under the SIL Open Font License 1.1 (see assets/fonts/OFL.txt) and
distributed unmodified. Only the Non-Latin subset is bundled, and it is served
from this plugin folder -- no font CDN is contacted, so no visitor or
administrator IP address is sent to a third party.
Source: https://github.com/rastikerdar/vazirmatn

qrcode-generator 1.4.4 (MIT, Kazuhiko Arase) draws the QR codes. Source and license: assets/vendor/README.txt.

== Changelog ==

= 1.17.0 =
* New: use your business number. A new card under Voice AI → Integrations walks you through forwarding the number your customers already call to your agent. Choose when the agent answers (when you don't pick up, or every call), get the exact codes for your phone company, tap Dial or scan a code's QR code with your phone, and test it with a real call.
* New: after typing your Twilio Account SID and Auth Token, Find my Twilio numbers lists your numbers so you pick one instead of typing it. Connecting now sets the number's webhook for you, and asks first if the number already answers somewhere else.
* New: optionally verify your business number so confirmation calls show it instead of your Twilio number.
* A number that forwards to your agent can no longer be a transfer department or the urgent on-call number, which would send the call straight back to the agent.

= 1.16.2 =
* Fixed: after you chose a new voice under General → Agent Identity or in the guided setup and saved, the page showed the previous voice again, for up to six hours. Your choice was saved and the agent used it, but it looked as if nothing had changed. The page now shows the voice you picked straight away.
* Fixed: the "Choose a voice" step on the dashboard always said Aoede, whatever voice you had chosen.

= 1.16.1 =
* Fixed: on a phone, the assistant's greeting could be cut off after its first word, and the call then stayed silent until the visitor spoke. The widget mistook the greeting's own echo for the visitor talking. The greeting now plays in full, and talking over the assistant works as before afterwards.

= 1.16.0 =
* New: choose how your widget looks under Voice AI → Widget → Launcher: floating buttons, a pill, a capsule with Talk and Chat, or an orb. On a call the orb glows and moves with your agent's voice.
* New: two widget themes, Aurora and Minimal.
* Fixed: the pill button started a call the moment it was clicked, and there was no way to end it. It now only opens the panel, and an End Call bar appears whenever a call is running behind a closed panel.
* New: set the pill and orb text, choose which side they open on, and choose whether the widget shows on every page or only where you add the shortcode.
* The soft chime that played with the call offer is now off by default, with a switch under Widget.
* Widget style, color and position moved from General to the Widget tab.
* Settings pages use icons instead of emoji, and each section card is colored by the kind of setting it holds.

= 1.15.0 =
* Fixed: leads are no longer lost on sites that use page caching. A lead captured from a page the cache had kept for more than a day was silently refused; it is now saved, and you get the email.
* Fixed: when StudioMeta could not be reached, a settings tab could open as an empty form, and saving it erased your agent's prompt and knowledge base. Settings pages now open at once, and saving stays off until your settings have loaded.
* A StudioMeta outage no longer slows down your WordPress admin.
* "Load the widget after the page" under Voice AI → Widget now does what it says: the widget is fetched once your page has finished loading, so it never slows the page. It is on by default; turn it off to load the widget with the page.
* The widget's script is half the size it was.
* The chat panel closes with the Escape key and can be used from the keyboard.
* The Persian translation now covers the whole admin.

= 1.14.2 =
* Security: deleting the plugin now also switches off this site's connection to StudioMeta. Only your licence key is kept, so the secret token no longer stays in your database or in later backups.
* After reinstalling, the License tab welcomes you back with a "Reactivate on this site" button instead of saying your subscription ended. Reactivating brings back your agent and its settings.

= 1.14.1 =
* Security: links in chat messages are now built safely. A specially crafted link in an agent or team reply could run code on your site in the visitor's browser.
* Security: the lead forms that visitors' browsers send to your site are now limited per visitor, contacts sent to HubSpot from them are capped at 200 a day, and a flood of fake leads can no longer push out the real ones stored on your site.
* Order status answers now only ever read customer notes, never private notes your team left on the order.
* Settings restored from StudioMeta are checked before they are saved, the widget colour must be a real colour, and call recordings in the dashboard only ever play as audio.
* Visitors are counted by their own address behind Cloudflare automatically. Behind another proxy, name the header that carries it with the SMVA_TRUSTED_IP_HEADER constant.


== Upgrade Notice ==

= 1.17.0 =
Adds a card for forwarding your business number to your agent, and a list of your Twilio numbers when you connect.

= 1.16.2 =
A voice you choose and save now shows straight away, instead of the previous one coming back.

= 1.16.1 =
Fixes the greeting being cut off after a word on phones, which left callers in silence. Recommended for every site.

= 1.16.0 =
Adds new widget looks (Pill, Capsule, Orb, Aurora, Minimal) and fixes the pill button starting a call that could not be ended. The soft chime with the call offer is now off by default; switch it on under Widget if you want it.

= 1.15.0 =
Fixes leads lost on sites with page caching, and a way a settings page could erase your agent's prompt while StudioMeta was unreachable. Recommended for every site.

= 1.14.2 =
Security update: deleting the plugin now switches off its connection to StudioMeta and keeps only your licence key, with one-click reactivation if you reinstall.

= 1.14.1 =
Security update: fixes a way a crafted link in a chat reply could run code in the visitor's browser, and limits abuse of the lead forms. Recommended for every site.

= 1.14.0 =
Adds urgent alerts: a Telegram post, a phone call and a text when the agent marks a request urgent. Off until you turn it on under Voice AI → Integrations.

= 1.13.0 =
Adds an appointments list where you can mark no-shows, and a no-show count on the Results card.

= 1.12.0 =
Adds services, staff, add-ons, text reminders and confirmation calls under Appointments, and a Results card on the dashboard. Nothing changes until you set them up.

= 1.11.0 =
Adds a guided setup on the dashboard. A site that has not chosen a business type sees it once; close it with Not now. Nothing in an existing setup changes unless you go through it.

= 1.10.1 =
Call audio is no longer saved unless you turn on "Save call audio" under Voice AI → Widget. Pick your business type from the setup steps on the dashboard.

= 1.10.0 =
Adds live chat with your team through your own Telegram group, and Staff Requests for what only a person can decide. Both are off until you set them up.

= 1.9.7 =
Security fix: the WooCommerce order lookup now always requires the email the order was placed with, and limits repeated failed attempts. Update now if the Store Assistant is enabled.

= 1.9.6 =
Tells visitors that their voice call is recorded before it starts, and adds support for WordPress's personal-data export and erase tools. Recommended for all users.

= 1.9.5 =
Adds Smart Navigation — the assistant can take a visitor to the page that answers them — and keeps a conversation going as they move around your site. Nothing opens any page until you list them yourself.

= 1.8.0 =
Adds the WooCommerce Store Assistant: the agent answers order and product questions from your store, including order status for guest checkouts, and can hand a visitor a link that fills their cart. Off until you enable it; nothing changes without WooCommerce.

= 1.7.23 =
Fixes admin notices that could not be permanently dismissed outside the plugin's own pages — closing one only hid it until the next page load. Recommended for all users.

= 1.7.22 =
Fixes a connected HubSpot account collecting duplicate, half-empty contacts for a single visitor. Recommended if you use the HubSpot integration.

= 1.7.21 =
Privacy and performance release. Uninstalling now removes all stored data including captured leads, the widget script no longer blocks page rendering, and the assistant is more usable with a screen reader. Recommended for all users.

= 1.7.20 =
Security release. The widget no longer places long-lived credentials in your page HTML — it now requests a short-lived, single-site token when a conversation starts. Recommended for all users.

= 1.7.19 =
Fixes a phone number sometimes displaying with the "+" in the wrong place in a right-to-left conversation (Persian, Arabic). Cosmetic only — recommended for anyone using a right-to-left language.

= 1.7.18 =
Fixes the assistant occasionally inventing a phone number when asked how to reach you. Recommended for all users. After upgrading, set your number in Settings → Business Phone, or leave it empty if you have none.

= 1.2.0 =
Per-site agent isolation. If you have used the same license on multiple sites, please review your active site after upgrade.

= 1.1.1 =
Critical fix: text fields no longer accumulate backslashes on save. Recommended for all users.

= 1.1.0 =
Adds free trial, smart quota fallback, and auto-upgrade. Recommended for all users.
