=== PN Customers Manager – CRM ===
Contributors: felixmartinez, hamlet237
Donate link: https://padresenlanube.com/
Tags: crm, contact management, lead management, sales pipeline, whatsapp
Requires at least: 5.9
Tested up to: 7.2
Stable tag: 1.2.292
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
WordPress CRM with AI-powered WhatsApp, Instagram and website chatbots, sales pipeline with automations, budgets, invoices with Stripe payments, client portal, conversation connectors and WooCommerce integration in one place.

== Description ==

PN Customers Manager – CRM is a CRM plugin for WordPress by Padres en la Nube. Collect, organize, and manage leads and customers directly from your website - with AI-powered chatbots, sales funnels, budgets, invoices, PDF generation, Go High Level and Zoho CRM integrations, conversation connectors (Gmail, Outlook, Telegram, Slack), and WooCommerce features.

= AI-Powered Conversations =

* **WhatsApp & Instagram AI**: OpenAI-powered chatbots for WhatsApp Business and Instagram DMs. The AI knows your products, prices, shipping zones, and business hours. It handles product recommendations, order processing, and escalation automatically.
* **Audio Transcription**: Transcribe voice notes via OpenAI Whisper, Groq, or Deepgram.
* **AI Personality**: Define global AI personality (tone, emotional style, language register) separately from the system prompt, with per-node override.
* **Human Support Escalation**: Auto-escalate complaints or complex queries to your team by email, with optional AI pause per user.
* **Follow-Up Tracking**: Monitor conversations for customer commitments and auto-create CRM reminder tasks.
* **Message Buffering**: 10-second delay buffers consecutive messages into a single AI request with MySQL cross-process safety.
* **Scheduled Templates**: Schedule WhatsApp template messages for future delivery.
* **Off-Hours Handling**: Custom off-hours messages and schedule configuration for Instagram AI.
* **Conversation Dashboard**: View, search, and manage all WhatsApp and Instagram conversations from admin.
* **Conversation Statistics**: KPI metrics, messages per day/hour charts, conversations by status, and top contacts ranking per funnel node.

= CRM Clients Dashboard =

* Unified client pipeline merging WordPress users and organizations with visual stage dots, grid/list views, country flag detection, and stage filtering.
* Configurable funnel states shared across Clients, Organizations, GHL, and Zoho integrations.
* Available as shortcode `[pn-customers-manager-clients]` or Gutenberg block.

= Automations, Pipeline, Lead Scoring and Duplicates =

* **Automation engine (shared with MailPN)**: Build ordered step flows from a trigger — client created, tag added, MailPN campaign opened/clicked, PN Tasks booking created, PN Learning enrolment created — with send-email (through MailPN when active, wp_mail() fallback otherwise), create-task (PN Tasks when active, private CRM task otherwise), add-tag and wait-days steps. Runs execute from an idempotent cron queue with a visible execution log; other PN plugins can fire triggers with `do_action( 'pn_automation_trigger', $trigger, $client_id, $context )` and veto them with the matching filter.
* **Pipeline kanban**: Drag-and-drop stage columns (with no-JS move forms), per-client deal value and expected close date, configurable stage probabilities, weighted column totals and a monthly weighted forecast.
* **Lead scoring**: 0-100 activity score from MailPN opens/clicks, bookings and recency, recalculated daily by cron or on demand, shown in the clients list, client detail and pipeline cards.
* **Assisted duplicate merge**: Groups detected by normalized email/phone; choose the primary record, combine tags and notes, reassign budgets, invoices, tasks, appointments and attachments, and move duplicates to a reversible CRM trash instead of deleting the user.

= CRM Organizations Dashboard =

* Dedicated organizations pipeline with grid/list views, stage filtering with count badges, sorting by date/name/email/city, and pagination.
* Quick-add organization popup, view/edit/delete actions, CSV import/export.
* Optimized stage counts with transient caching and automatic invalidation.
* Available as shortcode `[pn-customers-manager-organization-list]` or Gutenberg block.

= Activity Log =

* Automatic audit trail recording create, update, delete, and status change actions across all plugin CPTs with user attribution, timestamps, and IP tracking.

= CRM Integrations =

* **Go High Level**: Bidirectional contact sync, conversation mirroring, field mapping, webhooks, and connection testing.
* **Zoho CRM**: OAuth 2.0 authentication with auto-refresh, bidirectional sync, multi-region support, and connection testing.

= Conversation Connectors =

* **Gmail**: OAuth 2.0 integration to fetch and display email conversations inside client and organization detail popups.
* **Outlook / Microsoft 365**: OAuth 2.0 with Microsoft Graph API to import email threads per client.
* **Telegram**: Bot-based connector with webhook message receiving and local storage linked via chat ID.
* **Slack**: Bot token integration to fetch DM conversation history by client email.
* All connector conversations are merged alongside WhatsApp/Instagram threads in the unified client and organization detail views.

= Budgets & Invoices =

* **Budgets**: Professional proposals with items, phases, tax/discount rates, optional items, recurring items, item alternatives, before/after image compare, bulk actions, CSV import/export, customer acceptance workflow, and PDF generation. Assign to organizations or individual clients.
* **Invoices**: Automatic numbering (multiple formats), status tracking (Draft/Sent/Paid/Cancelled), income and expense types, IRPF withholding tax, recurring frequencies, payment details, terms and conditions, footer image, and PDF generation via DOMPDF.
* **Invoice AI Vision**: Upload expense invoices and extract data automatically with OpenAI GPT-4o Mini or Qwen Max vision providers, with fallback strategy.
* **Invoice List Block**: Gutenberg block with guest password-protected access for sharing read-only invoice views with non-logged-in visitors.
* **Public Sharing**: Secure token-based URLs with company branding, Open Graph meta tags, and optional QR code display.
* **Inline Editing**: WYSIWYG descriptions, drag-and-drop reorder, image uploads, and status management from the public template.
* **Payments Tracking**: Record payments with date, amount, category, recipient, and method. Running balance calculations.
* **Financial Summary**: Global chart on budget and invoice list pages showing totals by status.

= Core CRM Features =

* **Sales Funnels**: Visual funnel builder with multimedia content, custom stages, organization linking, undo/redo, multi-select, search, export/import (full funnel or individual nodes), and node statistics dashboard.
* **Organizations**: Company management with contact info, billing, lead scoring, geographic data (200+ countries with localized names), tags, notes, linked contacts, and tabbed detail popup (Info, Clients, Conversations, Tasks, Appointments). Convert between organizations and individual clients.
* **Contact Messages**: Inbox with Spam and Forms tabs, unread counters, and Akismet spam protection.
* **Email Campaigns**: Create and send campaigns with template support, audience segmentation, and performance tracking.

= Form Builders =

* **Advanced Form Builder**: 15+ field types including file uploads, star ratings, image galleries, audio recorder, conditional fields, and drag-and-drop reordering.
* **Funnel Form Builder**: Visual drag-and-drop form editor inside the funnel builder with Basic, Sequential, and Fullscreen (Typeform-style) display modes. Submissions dashboard with badge counters, honeypot anti-spam, and email notifications.

= WooCommerce Features =

* **Checkout Custom Fields**: Per-product custom fields with visual builder, validation, and order integration.
* **QR Tickets**: Generate QR codes for products with admin management panel, camera scanner, and shortcode support.
* **CTA Block**: Gutenberg block for promoting products/categories/tags with Card and Banner layouts and color customization.
* **Back in Stock Notifications**: Email subscription on out-of-stock products with automatic restock emails and CRM integration.
* **Product Calendar**: Interactive calendar block showing products with booking dates sorted by proximity.
* **Fila Cero (Solidarity Purchases)**: Allow solidarity purchases without reducing stock.
* **Chatbot access days**: Set how many days of chatbot access buying a product grants (Chatbot tab in the product editor, with category and per-chatbot fallbacks). Empty means unlimited; renewals add days to any time still remaining.

= Marketing & Social =

* **CTA Injection**: Auto-insert HTML content into post types at configurable positions with Polylang support.
* **Social Media Links**: Linktree-style display with 15+ networks, multiple styles, share popup, and SVG icons.
* **Referral System**: Referral tracking with QR codes, rankings, and configurable reminders.

= More Features =

* **Mockup Flow Viewer**: Figma-style interactive canvas for presenting mockup screens with client comments, undo/redo, multi-select, image uploads, full-screen mode, and zoom controls.
* **Business Projections**: Automated CRM metrics snapshots with social media API tracking and Chart.js dashboards.
* **Statistics Dashboard**: CRM-centric analytics with period selector and activity log section.
* **Database Migrations**: Automatic schema updates with styled admin notice, progress bar, and AJAX-powered background processing.
* **User Management**: Custom roles (CRM Manager, Commercial, Client) with capability-based access.
* **Interactive Tutorial**: 5-step onboarding walkthrough with spotlight highlighting.
* **Settings**: API configuration, connection testing, JSON export/import, and recommended plugins discovery.
* **Security**: Nonce verification, input sanitization, capability checks, and secure AJAX endpoints.
* **Internationalization**: Full translation support with Polylang integration. Spanish translation included.

= AI Chatbot Widget =

* Place an AI-powered chatbot on any page with `[pn-customers-manager-chatbot]` shortcode or Gutenberg block. Three display modes: floating bubble, inline embed, and full page. UsersPN profile collection and WooCommerce access gating.

= Stripe Payment Links =

* Create payment links for budgets and invoices via Stripe API. Signature-verified webhook records income, marks documents as paid and deactivates the link.

= Client Portal =

* The `[pn_customer_portal]` shortcode lets logged-in clients see only their own budgets and invoices with Pay now button.

= Sales Pipeline & Automations =

* Pipeline kanban with drag-and-drop stages, deal values and weighted forecast. Automation engine with triggers and steps. Lead scoring 0-100 recalculated daily.

= Duplicate Merge =

* Assisted duplicate detection by normalized email/phone, choose primary record, combine tags and notes, reassign all related records.

= Invoice AI Vision =

* Upload expense invoices for automatic data extraction with OpenAI GPT-4o Mini or Qwen Max.

= Funnel Forms =

* Visual drag-and-drop form editor with Basic, Sequential and Fullscreen (Typeform-style) display modes.

= Automatic Funnel Backups =

* Last 10 canvas states saved before every overwrite, restorable from the builder.

= Key Developer Files =

* `class-pn-customers-manager-chatbot.php` - AI chatbot widget
* `class-pn-customers-manager-payments.php` - Stripe payment links and webhook
* `class-pn-customers-manager-portal.php` - Client portal shortcode
* `class-pn-customers-manager-phase2.php` - Automation engine, pipeline, lead scoring
* `class-pn-customers-manager-ai.php` - WordPress Abilities API, REST endpoints

= Shortcodes =

* `[pn-customers-manager-funnel]` - Display funnels
* `[pn-customers-manager-funnel-list]` - Funnel lists
* `[pn-customers-manager-organization-list]` - Organization lists
* `[pn-customers-manager-client-form]` - Client registration form
* `[pn-customers-manager-contact-form]` - Contact form
* `[pn-customers-manager-button]` - Customizable buttons
* `[pn-customers-manager-social-media]` - Social media links
* `[pn-customers-manager-whatsapp-ai]` - WhatsApp conversations panel
* `[pn-customers-manager-instagram-ai]` - Instagram conversations panel
* `[pn-customers-manager-funnel-form]` - Funnel forms
* `[pn_qr_manager]` - QR tickets panel
* `[pn-customers-manager-mockup-flow]` - Mockup Flow viewer
* `[pn-customers-manager-clients]` - Clients dashboard
* `[pn-customers-manager-invoice-list]` - Invoice list with optional guest password access
* `[pn-customers-manager-product-calendar]` - Product calendar
* `[pn_customer_portal]` - Client portal: logged-in clients see only their own budgets and invoices, with view and Pay now links

= PN Plugin Ecosystem =

Part of a modular plugin ecosystem by Padres en la Nube. Discover and install companion plugins from Settings:

* **MailPN** - Email marketing engine with campaigns, drip sequences, and SMTP integration.
* **UsersPN** - Frontend user management with registration forms, profiles, and reCAPTCHA.
* **PN Tasks Manager** - Task management with calendar, time tracking, and ICS export.
* **PN Cookies Manager** - GDPR/CCPA cookie consent with Google Consent Mode v2.
* **PN Learning Manager** - Online courses, lessons, quizzes and verifiable certificates.

Together with PN Customers Manager – CRM, these six plugins form the PN suite by Padres en la Nube. You can install or activate any of them from the Recommended plugins button in the settings footer.


= Stripe Payments & Client Portal =

* **Stripe payment links**: Create a Stripe Payment Link for any budget or invoice from its edit screen ("Stripe payment link" box) for the document total, in a configurable currency (EUR by default). The link is shown in admin, on the public document page and in the client portal, and can be emailed to the client from the same box. No Stripe SDK is used; the plugin calls the Stripe API directly.
* **Automatic paid status**: A signature-verified Stripe webhook marks the document as paid, records the income payment in the document's payments list, adds an activity-log note and deactivates the payment link so it cannot be paid twice. Retries and duplicate events are deduplicated.
* **Client portal**: Add the `[pn_customer_portal]` shortcode to any page. Logged-in clients (for example with the Client - PN role, signing in through UsersPN or the normal WordPress login) see only their own budgets and invoices - including documents assigned to an organization they belong to - with status, total, a link to view each document and a Pay now button when a payment link exists. Drafts and cancelled invoices are never shown, and visitors who are not logged in only see a login link.
* **Off until configured**: Nothing is active until an administrator stores a Stripe secret key. Secrets are stored encrypted, shown masked in the UI and never included in the settings export.

= How to configure Stripe =

1. Go to PN Customers Manager > Stripe payments (administrators only).
1. In the Stripe dashboard, go to Developers > API keys, copy the Secret key (use a test-mode key, `sk_test_...`, while testing) and paste it into the settings. A restricted key (`rk_...`) also works if it can write Payment Links and PaymentIntents.
1. In the Stripe dashboard, go to Developers > Webhooks > Add endpoint, paste the webhook URL shown on the settings screen (`https://your-site.example/wp-json/pn-cm/v1/stripe-webhook`) and select the events `checkout.session.completed`, `checkout.session.async_payment_succeeded` and `payment_intent.succeeded`.
1. Copy the endpoint Signing secret (`whsec_...`) shown by Stripe and paste it into the settings. Use the signing secret of the same mode (test/live) as the secret key.
1. Set the currency if it is not EUR, save, then open any budget or invoice and use the "Stripe payment link" box to create and share the link.

= AI & automation =

PN Customers Manager is part of the PN Suite AI layer: AI agents and automations can discover, understand and safely operate the CRM. Manage everything under PN Customers Manager → AI integrations (administrators only).

* **WordPress Abilities API** (WordPress 6.9+, category `pn-suite`): `pn/customers-search` searches/lists CRM customers by name, email, login, stage or source; `pn/customer-create` creates a customer (or links an existing WordPress user with that email) in the CRM pipeline — retries with an email that already belongs to a customer change nothing; `pn/invoice-list` lists income/expense invoices filtered by status, type, client or date range. Each ability ships a full JSON Schema for its input and output and a description written for agents, including side effects.
* **REST API (`pn/v1`)**: the same operations at `GET /wp-json/pn/v1/customers`, `POST /wp-json/pn/v1/customers` and `GET /wp-json/pn/v1/invoices`. Discovery for the whole PN suite at `GET /wp-json/pn/v1/abilities` (index of registered PN abilities with schemas and routes) and `GET /wp-json/pn/v1/openapi.json` (generated OpenAPI 3.0 document). The index and OpenAPI document contain schemas only, never personal data, and can be restricted to logged-in CRM users in the settings.
* **Authentication**: WordPress Application Passwords (HTTP Basic) for a user holding the capability each operation requires — `pn_cm_manage_crm` (CRM manager role) or administrator for customers, `edit_pn_cm_invoice` or administrator for invoices. No customer or invoice data is ever available anonymously, and write abilities always require the capability.
* **Signed webhook**: when a customer enters the CRM (dashboard, AI ability, organization linking or GHL/Zoho sync), a `customer.created` JSON event can be POSTed to an admin-configured URL, signed with HMAC SHA-256 in the `X-PN-Signature: sha256=<hex>` header over the raw body. Payload: `{version: 1, id, event, site, timestamp, data}`. The signing secret is stored encrypted, shown masked and never included in the settings export. Delivery is best-effort with no retries; deduplicate on the payload `id`.
* **llms.txt**: a virtual `/llms.txt` describes the site and its PN abilities for AI search engines and agents (no personal data). It can be disabled in the settings. AI crawlers are not blocked by default; to opt out of AI crawling, disallow the crawlers you do not want in your `robots.txt`.
* **Master switch**: AI integrations can be turned off entirely for this plugin; the other PN plugins are unaffected.

= PN Suite Pro (optional add-on) =

PN Suite Pro is a separate, optional add-on for the PN suite, available from https://padresenlanube.com/ (pricing placeholder). For PN Customers Manager it adds conditional automations (field/operator/value conditions and trigger-wide gates, with an evaluation log) and the CRM pipeline with weighted forecast in branded agency reports (printable HTML, Print to PDF), plus the rest of the suite modules and priority support. This free plugin is complete on its own: no feature is locked, time-limited or quota-limited, and Pro is installed by you, never by this plugin.

== Credits ==
This plugin stands on the shoulders of giants

FancyBox v3.5.7
Licensed GPLv3 for open source use or fancyBox Commercial License for commercial use
Copyright 2019 fancyApps
http://fancyapps.com/fancybox/
https://github.com/fancyapps/fancybox/blob/master/dist/jquery.fancybox.js
https://github.com/fancyapps/fancybox/blob/master/dist/jquery.fancybox.css

Owl Carousel v2.3.4
Licensed under: SEE LICENSE IN https://github.com/OwlCarousel2/OwlCarousel2/blob/master/LICENSE
Copyright 2013-2018 David Deutsch
https://owlcarousel2.github.io/OwlCarousel2/
https://github.com/OwlCarousel2/OwlCarousel2/blob/develop/dist/owl.carousel.js

Trumbowyg v2.27.3 - A lightweight WYSIWYG editor
alex-d.github.io/Trumbowyg/
License MIT - Author : Alexandre Demode (Alex-D)
https://github.com/Alex-D/Trumbowyg/blob/develop/src/ui/sass/trumbowyg.scss
https://github.com/Alex-D/Trumbowyg/blob/develop/src/trumbowyg.js

Chart.js
Licensed under the MIT License
https://www.chartjs.org/


== Installation ==

1. Upload the `pn-customers-manager` folder to the `/wp-content/plugins/` directory
1. Activate the plugin through the 'Plugins' menu in WordPress
1. Go to PN Customers Manager – CRM > Settings, complete your company information first, and follow the short tutorial (you can replay it any time from the settings footer)
1. Go to PN Customers Manager – CRM > Clients and add your first customer

== Frequently Asked Questions ==

= How do I install the PN Customers Manager plugin? =

You can either upload the plugin files to the /wp-content/plugins/pn-customers-manager directory, or install the plugin through the WordPress plugins screen directly. After uploading, activate the plugin through the 'Plugins' screen in WordPress.

= How do I set up the WhatsApp AI chatbot? =

Go to PN Customers Manager > Settings > WhatsApp AI section. Enter your WhatsApp Business Access Token, Phone Number ID, and Verify Token. Use the provided Webhook URL to configure your Meta app. You can test the connection with the built-in test buttons.

= How do I set up the Instagram AI chatbot? =

Go to PN Customers Manager > Settings > Instagram AI section. Enter your Instagram Access Token (with instagram_manage_messages permission), Instagram Page ID, and Verify Token. Configure the Webhook URL in your Meta app settings.

= Does the AI chatbot work with WooCommerce? =

Yes. When you enable the WooCommerce integration in the funnel builder, the AI automatically loads your product catalog (up to 50 best-selling products) with prices, variations, images, and stock status. It can recommend products, share add-to-cart links, send product photos, and even take orders.

= Can I customize the AI's behavior? =

Yes. Each funnel node can have its own system prompt, AI model selection (GPT-4o, GPT-4o-mini, GPT-4 Turbo), and temperature setting. You can also add business context, opening hours, shipping information, and knowledge base content that the AI will use in conversations.

= Can I customize the look and feel of my listings? =

Yes, you can customize the appearance of your listings by modifying the CSS styles provided in the plugin. Additionally, you can enqueue your own custom styles to override the default plugin styles.

= Can I use this plugin with any WordPress theme? =

Yes, the PN Customers Manager plugin is designed to be compatible with any WordPress theme. However, some themes may require additional customization to ensure the plugin's styles integrate seamlessly.

= Is the plugin translation-ready? =

Yes, the PN Customers Manager plugin is fully translation-ready. Spanish translation is included. You can use translation plugins such as Loco Translate to translate the plugin into your desired language.

= How do I export and import my settings? =

Use the Export and Import buttons in the settings footer bar. Export saves all your plugin settings as a JSON file. Import lets you restore settings from a previously exported file.

= How do I track my business projections? =

Go to PN Customers Manager > Projections. Connect your social media APIs in Settings, and the plugin will automatically collect snapshots of your CRM metrics, user stats, email performance, and social media data. You can also create manual projections with target values and dates.

= How do I get support for the PN Customers Manager plugin? =

For support, you can visit the plugin's support forum on the WordPress.org website or contact the plugin author directly at info@padresenlanube.com.

= Is the plugin compatible with the latest version of WordPress? =

The PN Customers Manager plugin is tested with the latest version of WordPress. However, it is always a good practice to check for any compatibility issues before updating WordPress or the plugin.

= How do I uninstall the plugin? =

Go to the 'Plugins' screen in WordPress, find the PN Customers Manager plugin, and click 'Deactivate'. After deactivating, you can click 'Delete' to remove the plugin and its files from your site. Note that this will not delete your data, but you should back up your data before uninstalling any plugin.


= How do I add my first customer? =

Go to PN Customers Manager – CRM > Clients and use the Add client button, or the "Add your first customer" button shown when the list is empty. You can also import customers in bulk with the CSV import tools.

= Can I replay the onboarding tutorial? =

Yes. Use the Replay tutorial button in the settings footer, or enable "Show tutorial on settings page load" in Settings > System.

= What do the red and green dots on the settings page mean? =

They summarize each configuration block: green means configured and ready, red means not configured yet. The legend above the blocks explains them in the interface too.

= Does it work with the other PN plugins? =

Yes. PN Customers Manager – CRM is one of the six PN plugins by Padres en la Nube, together with MailPN, UsersPN, PN Tasks Manager, PN Cookies Manager and PN Learning Manager. The Recommended plugins button in the settings footer lets you install or activate them.

== Screenshots ==

1. See your whole sales pipeline at a glance, with every customer in the right stage.
2. Open a customer record and find their full history, conversations and documents in one place.
3. Chat with customers on WhatsApp and Instagram without leaving WordPress.
4. Send professional quotes and invoices as branded PDFs your customers can accept online.
5. Track your funnel with clear metrics, from first contact to closed sale.

== Changelog ==

= 1.2.292 =
* Improvement: settings screens now breathe like MailPN's. Its Forms builder prints a 10px bottom margin utility on every field wrapper; this plugin's builder does not, so its settings rows sat 10px tighter. The same 10px row margin now applies to the settings fields in wp-admin. No other screen changes.

= 1.2.291 =
* Fix: on mobile, opening the on-screen keyboard no longer leaves the chatbot half-hidden behind it (header scrolled out of view, lower part of the conversation unreachable). While the message field is focused, the widget now watches the visual viewport: when its height drops by more than 120px (a keyboard opening), the widget height is capped to the visible area minus a 16px top margin and the widget is scrolled to the top of that area, so the header, the messages (scrolled to the latest one) and the input bar all stay on screen and the message list absorbs the shrink. The cap follows keyboard resizes and everything is restored when the keyboard closes. Desktop and normal scrolling are untouched: the fit only engages on a real keyboard-sized height drop, in inline, fullpage and bubble modes alike.

= 1.2.290 =
* Fix: the chatbot message field is now a one-row textarea instead of a text input. Password managers and credential autofill (for example the "use saved password" sheet Brave/Android showed when tapping the chat field) do not act on textareas, while the field keeps the exact same look, keeps its neutral name and ignore attributes, and still sends with Enter (Shift+Enter inserts a line break).
* Fix: the guided UsersPN profile collection now detects "I don't know" inside the collection step with a broader stem match (the message only has to contain "no sé", "ni idea", "not sure", etc.) that runs before any AI interpretation, so it always skips the field with the friendly note and is never stored. The anti-loop cap is now hard: the exchange counter grows on every path that neither saves nor skips (failed validation, an AI interpretation without a value, a question answered with help), and when it reaches two the field is skipped before any other reply is generated. The step also sends the closing note itself when the skipped field was the last missing one; in 1.2.289 that case silently handed the message to the node's general AI, whose own prompt explained the field again and kept asking, so a detected "I don't know" and the cap looked as if nothing had happened.

= 1.2.289 =
* Fix: the chatbot's guided UsersPN profile collection no longer loops when a visitor asks a question about a field or says they do not know the answer. A question now gets a short explanation (the field's UsersPN description when it has one, otherwise an explanation generated by the node's own AI model, with a built-in template as fallback) and the field is asked once more; "I don't know" answers (Spanish and English) are treated as a friendly skip and are never stored as the value of a field, in any field type; and after two exchanges without a valid answer the field is skipped automatically instead of repeating the same "please choose one of" error. Valid answers, including the AI interpretation of free-text answers to choice fields, behave exactly as before.

= 1.2.287 =
* Fix: the chatbot <-> UsersPN profile integration now finds profile values that the UsersPN profile popup shows but the chatbot used to ask for again. Field ids built from labels with symbols or non-ASCII characters (e.g. the Human Design planet fields) carry percent-encoded sequences, and each save path stores the value under a different key variant; the integration read only its own variant and saw those fields as empty. get_value() now reads with the same fallback chain as UsersPN's own profile popup reader (field id verbatim, then sanitize_key(field id)), keeping this integration's own write key as a final fallback, so values the chatbot or wp-admin saved stay readable too. Writing is unchanged.

= 1.2.286 =
* Fix: the AI abilities existence check no longer calls wp_get_ability()/wp_get_ability_category() as a fallback (they trigger a WP_Abilities_Registry::get_registered "Ability not found" _doing_it_wrong notice for the three CRM abilities on every load where they are not registered yet, e.g. under WP-CLI). Only the notice-free wp_has_ability()/wp_has_ability_category() checks are used now, like in the rest of the suite.
* Fix: the pn/invoice-list ability permission checked a misspelled capability (edit_pn_cm_invoicesss), so only administrators could ever pass it. It now checks the real edit_pn_cm_invoices capability, as elsewhere in the plugin.
* Enhancement: the CRM abilities now declare MCP metadata (meta.mcp.public, type tool), so the official WordPress MCP Adapter exposes them on its default server when AI integrations are enabled. Execution still requires the same capabilities as before.


= 1.2.282 =
* Fix: on phone-width screens the settings switches rendered squashed (a 4px line with the knob sticking out). The mobile rule that gives switches a 44px tap area added 10px of vertical padding while the switch height stayed 24px with border-box sizing, so the slider track collapsed to 4px. The switch is now 44px tall in that rule, so the track stays 24px and centred, with the knob centred on it.

= 1.2.281 =
* Fix: the "New client created" and "Invoice created" admin emails added in 1.2.279 were never sent. They were addressed to the admin by WordPress user ID through MailPN, and MailPN only delivers to a user ID when that user's UsersPN email notification preference is exactly "on"; otherwise it refuses before creating any send record, and the refusal was treated as final, so no email was sent and nothing was logged. The two notices are now addressed to the admin email address (the delivery path MailPN records and sends, the same one PN Learning Manager uses for its administrator copies), so the admin receives exactly one HTML email per event, through MailPN when it is active and through wp_mail() with the same template when it is not.

= 1.2.280 =
* Fix: clients whose stored stage is empty or no longer configured (for example a stage that was renamed or removed after they were created) are now counted in the default stage and included when the list is filtered by that stage, so the stage counters and the filtered list always agree with the full clients list. The list also reports those clients with the default stage instead of a blank one (their stored data is not changed). Root cause on the creation side: new accounts created by the back-in-stock subscription flow received the Client - PN role but no stage meta at all; they now receive the default stage like every other client creation path. The stage counts cache key now carries the plugin version, so counts computed by an older version are never served after an update.

= 1.2.279 =
* Improvement: the plugin's own emails now share one mailer (PN_CUSTOMERS_MANAGER_Mailer, the same pattern as PN Learning Manager 1.0.75): a clean HTML template, delivery through MailPN when it is active (with its suppression list and send records) and a templated wp_mail() fallback otherwise. The admin notices "New client created" and "Invoice created" are now sent by the plugin itself in HTML; the central notification queue no longer sends its plain-text email copy for these events (the in-app and messaging channels are unchanged). The Stripe payment link email, the recurring invoices admin notice and the monthly accounting summary now also go through the mailer (the accounting summary previously checked for a MailPN function that does not exist, so it never used MailPN), and the wp_mail() fallbacks of the funnel form, contact form, budget accepted, back-in-stock and AI chat order/escalation notice emails now carry the same template instead of plain text or a bare fragment.

= 1.2.278 =
* Fix: the stage filter counters of the clients list no longer keep counting clients whose WordPress user was deleted. The counts were cached for an hour and nothing invalidated that cache on user deletion (only stage additions and updates did), and the counting query read the user meta table on its own, so it could also count orphaned stage meta rows that belong to no existing user. The counts are now rebuilt from existing users only (the same population the list shows), and the cache is invalidated when the stage meta is removed and when a user is deleted.

= 1.2.277 =
* Removed: the old quick duplicate merge in the clients duplicates popup, which permanently deleted the duplicate records (WordPress users and organizations), has been retired. The popup now only detects and shows duplicate groups, and its button leads to the assisted Duplicates screen, where merging fills empty fields, combines tags and notes, reassigns documents and moves the duplicates to the CRM trash instead of deleting them, so a merge stays reversible. The WordPress user of a duplicate is never deleted by merging.

= 1.2.276 =
* Improvement: visitors who cannot use a restricted chatbot now see a call to action notice (the plugin's own call to action block) explaining what they need instead of a blank space: guests are told to log in and get a Log in button that brings them back to the page, and logged-in users without the required purchase get the product or category that includes access, with a button to it (or to the shop). The node's own access denied message, when set, is used as the notice text; the node settings descriptions now say so.
* Fix: the chatbot's UsersPN profile collection no longer reports a storage error when the user gives an answer that is already stored in their profile. update_user_meta() returns false for an unchanged value, and that false negative made the chatbot apologize for a failure that never happened; save_value() now compares against the stored value first and only trusts a failure when the stored value really differs after writing.
* Fix: Restore the WP_DEBUG guard in the developer-links hiding block (phase 2 parity with UsersPN and Tasks).

= 1.2.275 =
* Fix: Plugin Check fixes: added the translators comments the checker requires next to four gettext calls with placeholders (the integration settings notice, the platform import intro and the two CSV import error messages), so every placeholder is documented for translators. No behaviour changes.

= 1.2.274 =
* Fix: the chatbot's UsersPN profile collection no longer rejects valid answers to choice fields. Option matching is now tolerant (case, accents, punctuation and containment, so "Generador" and "soy Generador" both match), and when the deterministic match fails the node's own AI model interprets the free-text answer against the full option list; only a validated canonical option value is ever stored. If the AI is not configured or cannot decide, the question is repeated as before.
* Improvement: the Funnel Builder node settings popup has a cleaner, more spacious design: sections are separated by a hairline with real air around them, section titles are small caps in the main color so they no longer read like field labels, descriptions are quieter, field rows breathe, and the title and save button stay reachable while scrolling (also on mobile).

= 1.2.273 =
* Improvement: the suite button classes (.pn-cm-btn, .pn-cm-btn-mini, .pn-cm-btn-transparent, .pn-customers-manager-btn, .pn-customers-manager-btn-mini, .pn-customers-manager-btn-transparent) now pin their essential properties (background, color, font, padding, border, radius, height) with !important in the plugin stylesheet, so themes can no longer restyle them, and they never render a text shadow (text-shadow: none !important).

= 1.2.272 =
* Fix: the plugin text domain is now actually loaded, so the plugin interface is translated again.


= 1.2.271 =
* Fix: The Funnel Builder interface is now fully translatable. Every visible string in the builder script (buttons, panels, Properties, node type and form field type labels, conversation and statistics popups, backups panel, messages and confirmations) now comes from the localized strings passed by PHP instead of hardcoded English or mixed-language fallback text, the missing localized keys (subscription day adjustments, node import/export, sort order, media picker, conversation detail labels, and more) are now provided, and the element palette labels in the builder view are wrapped for translation (two misspelled labels, "Suwnsell" and "Lead Tugnet", were also corrected to "Downsell" and "Lead magnet").
* Fix: Completed the Spanish (es_ES) translation with the 22 new builder strings, and corrected the "Chatbot" translation, which was lowercase.

= 1.2.270 =
* Tweak: The Funnel Builder "Backups" button is now an icon-only button (history icon with tooltip), matching the rest of the builder toolbar, and sits at the start of the toolbar, right after the "New funnel" (add) button.
* Fix: Completed the Spanish (es_ES) translation: the funnel backup strings and other strings that were missing or untranslated in es_ES are now translated.
* Fix: Market and Conversion are now protected system nodes. Every funnel must always contain them: when a funnel whose canvas lost them is opened in the Funnel Builder, loaded, saved or restored from a backup, the missing nodes are recreated automatically with their default configuration and stored with the funnel. They can no longer be deleted in the builder (the Delete button is disabled while one is selected, and single, multi and keyboard deletion all refuse them), and a save can never persist a canvas without them. Note this recreates the nodes with default settings: a system node configuration that was lost before this version cannot be recovered this way.

= 1.2.269 =
* New: Automatic funnel backups. WordPress revisions never copy post meta, and the funnel canvas (nodes and their settings, including the AI configuration of chatbot/WhatsApp/Instagram nodes) lives only in post meta, so one bad save could destroy a funnel configuration with no way back. Before every save that overwrites the canvas — builder saves, backup restores and the WooCommerce product sync that edits chatbot nodes — the previous configuration is now stored as a backup on the funnel itself. The last 10 backups are kept (date, user and node count), identical consecutive states are not duplicated, and they can be restored from the new "Backups" button in the Funnel Builder; restoring also backs up the current configuration first, so a restore is reversible. Backups are kept in protected post meta, are only reachable by users who can edit the funnel, and their contents are never sent to the browser. Node configuration holds no API keys (provider keys stay in the plugin settings); as a safeguard, any value stored under a credential-looking key name (api_key, secret, password, access_token...) is blanked in backups and would need to be re-entered after a restore.
* Fix: The Funnel Builder can no longer silently replace a configured funnel with an empty canvas. Saving an empty canvas over a funnel that has nodes now asks for explicit confirmation first (deleting every node on purpose still works after confirming), which closes the accidental-wipe path of a builder that failed to load the existing configuration.

= 1.2.268 =
* Fix: Customers Manager > Settings died with "Allowed memory size exhausted" (inside wpdb) on sites with hundreds of users. The "Email Recipients" selector of the WooCommerce monthly accounting summary loaded every user on the site with the default user query fields, which makes WP_User_Query prime the complete user meta cache of all users at once (hundreds of MB on a ~650-user site). The selector now requests only the columns it prints (ID, display name and email), exactly like the WhatsApp escalation recipients selector on the same screen already did, and offers the same users in the same order.
* Fix: The same unbounded pattern is corrected in the other admin screens that always load full collections: the Commercial Agents table (user query now limited to ID, display name and email; agent names are read from user meta as the rest of the row already was), the Funnel Builder funnel selector and chatbot product selector, the chatbot statistics funnel list, the product "chatbot targets" list and the MailPN template selector (post queries now return IDs only; titles are read per item). No visible behaviour changes: every selector and table offers the same entries in the same order.

= 1.2.267 =
* Fix: The chatbot widget was served without its stylesheet and script: assets/css/pn-customers-manager-chatbot.css and assets/js/pn-customers-manager-chatbot.js were enqueued by the widget render but never shipped in the package, so both URLs returned 404 and the chat rendered as unstyled markup that could not open or send messages. Both files are restored, built against the exact markup and the real AJAX protocol of the widget (public router action pn_cm_chatbot_send, history/session handling, rotating thinking states, welcome message, message limits, memory restore and auto-open), including the server-driven UsersPN profile collection flow, which needs no extra client protocol beyond an accurate history and a stable session id.
* Fix: The chatbot Gutenberg block's editor script (assets/js/blocks/pn-customers-manager-chatbot.js) was registered but missing from the package; it is restored with the funnel/chatbot selectors and the shared block preview used by the other blocks.
* Fix: The Forms audio recorder field enqueued assets/css/pn-customers-manager-audio-recorder.css and assets/js/pn-customers-manager-audio-recorder.js, which were also missing; both are restored (microphone recording, visualizer, timer, playback, audio stored in the field's hidden input). Note: the plugin currently exposes no server endpoint to transcribe these form recordings, so the Transcribe button fires a documented jQuery event for integrations instead of calling a non-existent action.
* Fix: The Imports page (Go High Level & Zoho) enqueued assets/css/admin/pn-customers-manager-import.css and assets/js/admin/pn-customers-manager-import.js, which were missing; both are restored (platform tabs, connection test and the 4-step import wizard over the existing pn_cm_ghl_*/pn_cm_zoho_* endpoints). The wizard's summary/history steps are limited by the server: no AJAX endpoint exists for the import summary counts or history, so step 1 shows the connection test result and the history card fills in after an import completes in the same session; the pull endpoints do not accept the stage mapping, so deals counters stay at 0.
* Fix: The funnel and organization post types referenced a menu icon (assets/media/pn-customers-manager-funnel-menu-icon.svg) that did not exist; the icon is added.

= 1.2.266 =
* Fix: Opening the chatbot node settings popup in the Funnel Builder could end in a "critical error" when UsersPN was active. The UsersPN 1.1.114 profile sections API throws an Error on PHP 8 (its static sections method internally calls the non-static userspn_user_register_get_fields() in a static context), and the CRM called that API unguarded while building the "UsersPN profile" section and its field selector. Every UsersPN call in the chatbot integration is now wrapped defensively: a failure inside UsersPN degrades to the flat field list (read through an instance call) or to no fields at all, and can never break the node popup or a chat request again.

= 1.2.265 =
* New: Chatbot nodes can now integrate with UsersPN (new "UsersPN profile" section in the chatbot node settings, shown only when UsersPN is active). When enabled, the chatbot asks logged-in users, at the start of a conversation, for the UsersPN profile fields they have not filled yet — one at a time, grouped by profile section — and stores each answer in the user's profile (the same user meta UsersPN's own profile reads and writes, so the data shows in the UsersPN profile as if the user had typed it there). The known profile data is injected into the chatbot context at the start of every conversation, so it is never asked twice, and values the user volunteers or corrects mid-conversation are saved back to the profile through a new update_user_profile tool. A per-node field selection limits which profile fields take part; empty means all of them. Anonymous visitors are never asked and nothing is stored for them. Password, file and hidden fields are never collected through the chat.

= 1.2.264 =
* Fix: Clients created from funnel form submissions were stored with an empty name (shown by their email prefix), because funnel fields added in the builder carry generated ids ("field_...") instead of the conventional "name" id the client factory looked up. The funnel form now resolves the sender name, first/last name, phone and company by field id, field label and field type (telephone fields count as the phone), and passes them to the client factory under the canonical keys, like the contact form already did. The client factory also resolves the name from the submitted fields when no name argument is given. Contact form behaviour is unchanged.

= 1.2.263 =
* New: Contact form and funnel form gained a per-form "Redirect URL" setting. After a successful submission the visitor is sent to that page (e.g. a thank-you page); funnel forms fall back to the Page URL of a connected Thank you node. With no URL configured, the success message is shown on the same page, as before. Shortcode attributes: redirect_url, fixed_subject and activecampaign_tag on [pn-customers-manager-contact-form].
* New: Form submissions now create or update the CRM client for the sender email (name, phone and company are stored when the form provides them). The "Client created" automations only fire when the submission actually creates the client; repeat submissions update the existing client.
* New: Optional per-form "ActiveCampaign tag". When the official ActiveCampaign plugin is active and connected, the tag is applied to the contact after the submission through the ActiveCampaign API. Every accepted submission also fires the documented pn_customers_manager_form_submitted action for custom integrations.
* Improvement: The notification email now carries a Reply-To with the sender address on both sending paths (MailPN and wp_mail), in the contact form and in funnel forms, and the contact form accepts an optional fixed subject for the notification email.

= 1.2.262 =
* Fix: The database update notice now renders its action button with the official Forms button class (with self-contained styles, since the notice appears on every admin screen) and no inline icons in the button or the text; version numbers are printed as plain text.
* Improvement: Buttons with text no longer include icons across the plugin (checkout fields, calendar booking, invoices, budgets, funnels and CSV import). Icon-only buttons with tooltips are unchanged.
= 1.2.261 =
* Fix: Statistics page database errors ("Unknown column 'phone'" in the WhatsApp conversations table and "Unknown column 'name'" in the contact messages table). The Statistics detail queries used column names that do not exist; they now select the real columns (phone_number, contact_name, contact_email, contact_message) with aliases. Database version bumped to 1.3.8 so existing installs re-run the idempotent dbDelta schema check once (no schema change).

= 1.2.260 =
* Performance: fix the front-end user/organization N+1 found on large sites (40,944 queries on one home page). User select options are now built by a shared bounded, transient-cached helper that primes user meta in bulk; the budget/invoice client selector, the organization owner select and the add-contact popup no longer load every user or query meta per user; the Mockup Flow and Organization front lists are paginated (50 per page) with bulk-primed postmeta.

= 1.2.259 =
* Improvement: all visible "Loading..." texts and hand-rolled CSS spinners (CSV import, mockup flow, offer generator, conversations popup) now use the official Data-class loader (PN_CUSTOMERS_MANAGER_Data::pn_customers_manager_loader()). Busy buttons use the canonical mini loader pattern. Conscious exception: the "Loading..." placeholder inside <option> elements of the projections <select> controls stays as text, because an <option> cannot contain a component.


= 1.2.258 =
* Fix: funnel saves no longer delete a product's chatbot grant rows unless the chatbot node access mode is "buyers of specific products", and product saves that do not include the Chatbot panel fields (quick edit, bulk edit, REST, imports) no longer wipe chatbot grants - both could unlink the configured product so Chatbot Statistics counted 0 subscriptions for a product with real sales.
* Fix: chatbot conversation popups (funnel builder and chatbot dashboard) now render the assistant's Markdown safely (bold, italic, lists, links, code) instead of showing literal ** asterisks; message text is always HTML-escaped first.
* Chatbot subscription statistics now include debug counters (orders scanned, linked products, buyers found per product) to diagnose a zero count.


= 1.2.257 =
* Improvement: all popups in the funnel builder, chatbot dashboard and WhatsApp AI screens are now generated with the plugin popup class (PN_CUSTOMERS_MANAGER_Popups). The legacy hand-rolled popups were removed: the chatbot conversation detail overlay/panel, the funnel statistics popup shell and the WhatsApp log/conversation/statistics popup shells, together with their legacy shell CSS.

= 1.2.255 =
* Fix: the AI abilities existence check no longer calls wp_get_ability()/wp_get_ability_category() (they trigger a WP_Abilities_Registry::get_registered "Ability not found" _doing_it_wrong notice for abilities that are not registered yet, e.g. pn/customer-create). Only the notice-free wp_has_ability()/wp_has_ability_category() checks are used now.


= 1.2.254 =
* Fix: funnel builder icon buttons (props panel and topbar, including the "Go to dashboard" anchor buttons with the --primary modifier and tooltip) no longer show an underline; text-decoration is forced to none on the buttons, their hover/focus/active/visited states and their icon glyphs.


= 1.2.253 =
* Fix: Chatbot - Conversations no longer fails with "Error loading conversations.": the chatbot conversation AJAX actions (list, detail and delete) were not registered in the dispatcher, so every request returned an error. The handlers existed but were unreachable, the same root cause as the statistics fix in 1.2.252.
* Tweak: the "Active chatbot subscriptions by product" block in Chatbot - Statistics now appears at the very end of the popup (after KPI cards and charts) instead of covering the statistics at the top; same move on the chatbot dashboard page.
* Fix: subscription statistics now count strictly per product: only products explicitly linked to the funnel chatbot (required products or a product grant row for that chatbot) are listed, and each buyer's status for a product is computed only from purchases of that product - buyers of other products are no longer shown as unlimited when a linked product has no days set. No days (0) on a linked product still means unlimited, but only for that product's own buyers.
* New: administrators can edit a subscriber's remaining chatbot access directly from Statistics (funnel popup and dashboard): add or remove days, set the exact remaining days, grant unlimited access, revoke access, or clear the adjustment. Adjustments are stored per user and chatbot and are honoured by the chatbot, My Account and statistics.

= 1.2.252 =
* Fix: Chatbot - Statistics no longer fails with "Error loading statistics.": the chatbot statistics AJAX action was not registered in the dispatcher, so every request returned an error. The buyers/subscriptions list (active chatbot subscriptions by product, with days remaining) now renders first and stays visible even if another part of the statistics fails, and shows a clear empty state when there are no active subscriptions yet.

= 1.2.251 =
* Fix: switch slider knobs are now vertically centred on the track in every variant (the funnel builder active toggle knob sat low and only travelled part of its track), switches no longer shrink in flex rows, and the settings footer icons no longer show a link underline.

= 1.2.250 =
* Fix: the welcome tutorial popup now scrolls internally: the step body scrolls inside the box while the header and footer stay fixed (sticky), so the last options and the Finish button are always reachable, also on mobile.

= 1.2.249 =
* Chatbot product access is now bidirectional: a new Enable Chatbot Product Access setting in WooCommerce Integration (auto-enabled when configuring either side, legacy installs migrated on), funnel chatbot + days rows in the product Chatbot tab synced with the chatbot node's required products in both directions, repurchases stack onto remaining time, and customers see remaining chatbot access in My Account, via shortcode and in the chatbot header.


= 1.2.248 =
* Chatbot access can now expire: set chatbot access days per WooCommerce product (new Chatbot tab in the product editor), with a per-category fallback and a default in each funnel chatbot node. Empty or 0 keeps unlimited access, access counts from the completed (or paid) order, and renewals add their days to any time still remaining instead of restarting.


= 1.2.246 =
* Buttons carry text only (no decorative icons); the booking configuration popup is titled Configuration with a plain Save button.


= 1.2.245 =
* Fix: buttons can no longer stretch to giant heights in flex column layouts (landscape phones).

= 1.2.244 =
* Fix: map_meta_cap _doing_it_wrong notice (delete_post/edit_post) on admin screens. The CRM post types shared one primitive capability for edit_post/edit_posts and delete_post/delete_posts, so generic/menu capability checks resolved as meta-cap checks without a specific post. Plural primitives are now distinct (edit_pn_cm_<type>s / delete_pn_cm_<type>s), generic checks and menus use the plural cap, and existing installs are granted the new caps automatically (including custom roles holding the old singular cap).

= 1.2.243 =
* Full i18n review (7 languages): fixed plural/context translation lookups, false friends, untranslated strings and informal address forms; regenerated .po/.mo/.l10n.php.

= 1.2.242 =
* WhatsApp funnel button is now a minimal icon-only button using the bundled WhatsApp asset, with the plugin tooltip (configurable style and tooltip in the node).

= 1.2.232 =
* Fix: database update notice is now self-styled on every admin screen (icons no longer render oversized where the plugin stylesheet is not enqueued).

= 1.2.231 =
* Mobile/tablet usability (360/768/1024px, desktop unchanged): tab bars scroll horizontally instead of squeezing or clipping tabs, dropdown menus stay inside the viewport, buttons/icon buttons/banner and settings-footer controls reach 44px touch targets, form fields use 16px on phones so iOS Safari does not auto-zoom, bare data tables (messages, payments, clients list) scroll inside themselves instead of pushing the page sideways, popups keep a tablet margin and go full-screen with dynamic viewport height and safe-area padding on phones, the fixed 800px popup player and 50px funnel padding no longer overflow small screens, and keyboard focus is now visible on tabs/buttons. No new strings, no JS or markup changes.

= 1.2.230 =
* Suite notifications: this plugin now registers its events in the shared PN notification catalog (pn_notification_catalog filter) and fires pn_notification_event when a client is created (client_created) and when an invoice is created/published (invoice_created), addressed to the site admin. Nothing is sent by this plugin; MailPN applies the recipient's preferences and decides the channel (email/in-app). Without MailPN nothing changes.

= 1.2.229 =
* Security: GHL, Zoho, Telegram and Meta (WhatsApp/Instagram) webhooks now fail closed - without a configured secret/App Secret they are rejected instead of trusted; configure the secret in settings and re-register the Telegram webhook if needed. The public contact form recipient is now signed by the renderer (a visitor-chosen recipient is ignored, closing an open mail relay) and rate-limited to 5 messages/hour/IP. Fila Cero entry deletion requires a nonce (and its admin button now sends the correct AJAX fields). Checkout field-types AJAX requires a shop/admin capability. Mockup Flow comments/downloads require a published flow and image-URL resolution is capped and image-only.

= 1.2.228 =
* Fix: WordPress Abilities API registration now happens only on the dedicated wp_abilities_api_categories_init / wp_abilities_api_init hooks. The previous 'init' fallback ran before wp_abilities_api_init and triggered "registered too early" notices that could dirty REST JSON responses and, in some setups, prevent the abilities from registering at all. The shared pn-suite category is registered only on wp_abilities_api_categories_init (deduplicated across PN plugins), and registration flags are only set after successful registration. The pn/v1 REST discovery, OpenAPI and llms.txt endpoints are unchanged and keep working without the Abilities API.

= 1.2.227 =
* Performance: the pn/customers-search and pn/invoice-list abilities/REST endpoints cache their results for 60 seconds in a transient keyed by user and capabilities, so repeated agent pagination is fast and cached personal data can never be served to another user. Admin CSS/JS (common bundle, admin bundle incl. media/Chart.js, tutorial) now loads only on this plugin's own admin screens and the WooCommerce product/order screens where it renders panels, instead of every wp-admin page.
* UX/accessibility: icon buttons and icon links now carry an aria-label matching their tooltip; empty states for filtered customers, organizations, budgets and invoices include a clear call to action (clear filters / add); generic admin error messages now say to try again in a few minutes.

= 1.2.226 =
* Translations: complete Italian (it_IT), Portuguese (pt_PT), Catalan (ca), Galician (gl_ES), Asturian (ast) and Basque (eu) translations added, in friendly informal address throughout. Machine-assisted from the Spanish translation; human review recommended, especially for Asturian and Basque.

= 1.2.225 =
* Performance: common frontend CSS/JS only loads on CRM pages (client portal, public client/contact/funnel forms and the other CRM shortcodes/blocks, plus CRM post-type singular/archive views); plain pages no longer pay for it. Admin loading is unchanged. The portal shortcodes ([pn_customer_portal] / [pn-customers-manager-portal]), style guide, offer and QR shortcodes are now detected too. Sites rendering CRM markup outside the queried post content (widgets, page builders) can force loading with the pn_customers_manager_force_enqueue_assets filter.

= 1.2.224 =
* Admin menu title harmonised with the PN suite (no PN prefix in the sidebar).
* Spanish (es_ES) translation revised to informal "tú" address throughout.


= 1.2.223 =
- New: "Suite Pro" section at the bottom of the Settings screen (administrators only) describing the optional PN Suite Pro add-on and linking to padresenlanube.com (pricing placeholder); it shows "Pro active" instead when PN Suite Pro is detected. No locked features, no tracking, and this plugin never installs or updates Pro

= 1.2.222 =
- Automations: shared CRM + MailPN automation engine (PN Customers Manager -> Automations) with client-created, tag-added, campaign opened/clicked (MailPN), booking-created (PN Tasks) and enrolment-created (PN Learning) triggers; send-email via MailPN with documented wp_mail() fallback, create-task via PN Tasks with private CRM-task fallback, add-tag and wait steps; simple ordered-step builder, idempotent cron queue (unique key per run/step, no duplicate sends) and visible execution log without personal data. Suite contract: do_action/apply_filters 'pn_automation_trigger'
- Pipeline: kanban by stage with HTML5 drag and drop plus no-JS move forms, deal value and expected close date per client, configurable stage probabilities, weighted totals and total/monthly weighted forecast (PN Customers Manager -> Pipeline)
- Lead scoring: 0-100 activity score (MailPN opens/clicks, bookings, recency) recalculated daily by cron or manually, shown in the clients list/grid, client detail and pipeline cards
- Duplicates: assisted merge screen (PN Customers Manager -> Duplicates) over the existing normalized email/phone detection — choose the primary, fill empty meta, union tags, append notes, reassign budgets/invoices/tasks/appointments/attachments, and move duplicates to a reversible CRM trash (stage removed + merged marker; the WordPress user is kept) with nonce, capability and confirmation checks


= 1.2.221 =
- Plugin Check regressions: translators comments for placeholder strings (Discount/Tax/IRPF percentages, Budget/Invoice reference, page-type generator, checkout field groups) now sit inside the same PHP block as the string they describe, so Plugin Check and translation extraction can associate them
- Plugin Check (LikeWildcards): the reverse phone match in the client conversations lookup no longer puts %% wildcards in the query string (LOCATE() instead, with an empty-phone guard); all other LIKE queries already escaped user input with $wpdb->esc_like()
- Plugin Check (OffloadedContent): the WhatsApp chatbot conversation list no longer loads Gravatar avatars from a third-party server at runtime; locally hosted avatars still show and contacts without one keep the initial-letter fallback
- Packaging: added .distignore (this plugin was missing one) so development folders such as .claude/, devtools/ and *.bak files are excluded from the distribution zip
- Fixed: the settings footer version now reads the plugin header (the same source as the Plugins screen) instead of relying on a constant that could drift from the installed release
- Fixed: budgets and invoices now default to EUR (euro symbol after the amount) on euro-area locales such as es_ES, or when the existing budget/WooCommerce currency setting is EUR, instead of showing dollars until the currency settings were saved; a saved currency symbol/position is never overwritten

= 1.2.220 =
- PN suite menu block: the plugin menu now sits at position 80.1 so all PN plugins stay consecutive in wp-admin (80.1 Customers Manager, 80.2 MailPN, 80.3 UsersPN, 80.4 Tasks Manager, 80.5 Cookies Manager, 80.6 Learning Manager)
- Fixed: clients created through the public client form now appear in the Clients dashboard - the form stores the validated stage (default stage when empty or unknown, same rule as the admin add-client flow) in the pn_cm_client_stage user meta the dashboard lists by, keeping the legacy meta for backwards compatibility; a one-time admin migration (pn_cm_client_stage_migrated option) backfills existing form clients that only had the legacy meta
- No external font or flag requests: the Material Symbols Outlined icon font is bundled locally (assets/fonts/, Apache License 2.0) instead of loaded from Google Fonts, and country flags without a bundled SVG show the country code instead of loading an image from flagcdn.com

= 1.2.219 =
- Plugin Check / no runtime offloading: WooCommerce QR tickets are now generated locally in the browser with the bundled qrcode-generator library instead of the api.qrserver.com image service, and the camera scanner uses the native BarcodeDetector API instead of the html5-qrcode CDN script (with manual ticket-code entry as fallback in browsers without BarcodeDetector, e.g. Firefox/Safari); Material Icons styles are enqueued from the plugin's local stylesheet instead of Google Fonts
- QR codes in order emails and invoice PDFs no longer embed an externally generated image: emails print the ticket code (the scannable QR remains in My Account > Orders) and invoice PDFs print the public invoice URL (the web view still shows a locally generated QR)
- Security/Plugin Check: removed the PHP session started by the public form handler (the stored values were never read; session_start() broke page caching and Site Health), debug error_log() calls only run with WP_DEBUG enabled, LIKE queries escape wildcards with $wpdb->esc_like(), WooCommerce cart custom-field data is sanitized recursively, and translators comments were moved next to the strings they describe
- Add composer.json documenting the bundled vendor/ dependency (dompdf/dompdf ^3.1); funnels and organizations no longer register WordPress comments support, so the unused Comments column/metabox disappears from their list/edit screens

= 1.2.218 =
- Add Stripe payment links for budgets and invoices: create a Payment Link for the document total from the document edit screen (Stripe API via wp_remote_post, no SDK), shown in admin, on the public token document page and in the client portal, with an option to email it to the client
- Add signature-verified Stripe webhook (POST /wp-json/pn-cm/v1/stripe-webhook) that records the income payment, marks the document as paid, writes an activity-log note and deactivates the link; idempotent against Stripe retries and duplicate events, with partial payments recorded without marking the document paid
- Add "Stripe payments" settings screen (administrators only) for the secret key, webhook signing secret and currency (EUR by default); secrets are stored encrypted (enc:v1:), masked in the UI and excluded from the settings export; the feature stays inactive until a secret key is stored
- Add [pn_customer_portal] shortcode (alias [pn-customers-manager-portal]): logged-in clients see only their own budgets and invoices (directly assigned or through an organization they belong to, verified per document on the server), with status, total, document view link and Pay now button; logged-out visitors only see a login link


= 1.2.217 =

- New: AI & automation layer (PN Suite) — WordPress Abilities API abilities pn/customers-search, pn/customer-create and pn/invoice-list (category pn-suite, WordPress 6.9+), pn/v1 REST endpoints reusing the same callbacks, suite discovery index at /wp-json/pn/v1/abilities and generated OpenAPI 3.0 at /wp-json/pn/v1/openapi.json; customer/invoice data always requires an authenticated user with the CRM/accounting capability (Application Passwords), discovery exposes schemas only
- New: signed customer.created outgoing webhook (HMAC SHA-256, X-PN-Signature, versioned payload) with admin-only URL/secret settings; the secret is stored encrypted (enc:v1:), masked in the UI and excluded from the settings export
- New: virtual /llms.txt for AI search engines and agents (disableable, no personal data) and an admin-only "AI integrations" settings screen with a master switch and public-discovery toggle

= 1.2.216 =

- Fix: adding a client from the Clients dashboard now creates (or links) the WordPress user with the Client - PN role and CRM stage, so the client actually appears in the list and stage counters; previously only an organization was created and the client never showed up
- Fix: if the email already belongs to a WordPress user, that user is linked as a client instead of failing silently; any other error is shown in the modal without closing it
- Fix: "Add item" and "Add phase" now work in the invoice editor; the invoice ID was being stripped from the editor markup and was not localized on the invoice edit screen, unlike budgets

= 1.2.215 =

- Rename to PN Customers Manager – CRM and refresh the short description and wordpress.org tags; author remains Padres en la Nube
- Fix: the Settings link now appears in the plugin list (it was registered for the wrong plugin folder)
- Settings: Company Information is now the first section, before Pages; section names are in English in the base language
- Settings footer buttons are labelled (Replay tutorial, Recommended plugins, Import, Export) and the tutorial can be replayed at any time
- Recommended plugins now shows the full six-plugin PN suite, including PN Learning Manager, with install/activate support for it
- Empty clients list now offers an "Add your first customer" call to action; filtered lists say so instead
- Legend added for the red/green configuration dots on the settings page
- Tutorial: the company step highlights Company Information, and the last step links to adding your first customer, the plugin page and the support forum
- Developer tools: the internal OpenSpecs page (only loaded with WP_DEBUG) is now called "PN Customers Manager – API Reference (dev)"
- Fix the Spanish translation "¿Necesitar ayuda?" to "¿Necesitas ayuda?"

= 1.2.214 =

- Security: verify Meta webhook signatures (X-Hub-Signature-256) for WhatsApp and Instagram using a new App Secret setting; while no App Secret is configured webhooks are still accepted with a daily warning, and verification will become mandatory in a future version, so please configure it
- Security: Telegram webhook can now be registered from settings with a secret token; incoming updates without the secret are rejected once registered
- Security: invoice file uploads are validated against a type allowlist (PDF, images, Office documents, CSV, TXT) and a 10 MB size limit, and are stored under a random name with only the validated extension; the same validation applies to the AI invoice upload and a safe-type ceiling now applies to public form uploads
- Security: OAuth connections (Gmail, Outlook, Zoho) now use a single-use `state` parameter, plus PKCE (S256) for Gmail and Outlook
- Security: CRM AJAX actions now check per-object capabilities and post type, so IDs of other post types cannot be deleted or modified through CRM actions; exports, mass import, campaign sending and integration push/pull/disconnect now require an administrator or the new `pn_cm_export_crm` / `pn_cm_manage_integrations` capabilities (not granted to the CRM Manager role by default)
- Security: settings export no longer includes secrets (tokens, API keys, passwords); re-importing an export never deletes stored secrets, secret fields are masked in the settings UI (leave blank to keep the current value), and disconnecting Gmail/Zoho revokes the token at the provider

= 1.2.212 =

- Add conversation connectors system: abstract connector infrastructure with shared caching (15-min list cache, 5-min message cache), unified API for fetching conversations across all configured platforms, and AJAX refresh from client/organization detail popups
- Add Gmail connector: OAuth 2.0 integration with Gmail API (read-only scope), automatic token refresh, and thread-based email fetching by client email address
- Add Outlook / Microsoft 365 connector: OAuth 2.0 with Microsoft Graph API (Mail.Read scope), multi-tenant support, and email thread fetching per client
- Add Telegram connector: bot token integration with webhook-based message receiving, local message storage in `pn_cm_conversations` table linked via `pn_cm_telegram_chat_id` user meta, and REST route for webhook delivery
- Add Slack connector: bot token integration using `users.lookupByEmail` and Conversations API to fetch DM history per client email
- Add connector settings subsections for Gmail, Outlook, Telegram, and Slack under CRM integrations with connect/disconnect buttons and connection testing
- Add connector conversation badges (Gmail, Outlook, Telegram, Slack) with connected/pending status indicators in the client detail popup conversations tab
- Add "Refresh conversations" button in client detail popup that fetches latest data from all configured connectors via AJAX
- Add `pn_cm_conversations` database table for storing connector-sourced and manually-added conversations with platform, external ID, subject, messages JSON, and caching metadata
- Add individual client billing on budgets and invoices: the client selector now shows both organizations and individual CRM clients (WordPress users) grouped in optgroups, using composite values (`org_<id>` / `user_<id>`) with automatic lazy migration of legacy plain numeric IDs
- Add `get_client_selector_data()`, `parse_client_selector_value()`, and `get_billing_data()` shared helper methods in the Budget class for unified client resolution across budgets, invoices, templates, PDF generation, CSV export/import, and email notifications
- Add optgroup support in the forms select renderer: field definitions with an `optgroups` key render `<optgroup>` elements with labeled groups, and the display mode resolves selected values from optgroups
- Add optgroup rendering in the custom `pn_customers_manager_Selector` jQuery plugin with group header labels and search filtering that hides empty groups
- Add organization detail popup with tabbed interface: Info, Clients (linked contacts), Conversations, Tasks, and Appointments tabs aggregating data from the organization and all linked contacts
- Add "Link client" button in the organization detail popup with live search to find and link existing CRM clients as contacts on the organization
- Add manual conversation creation from the organization detail popup with type selector (phone, email, in-person, other) and notes field, stored in the `pn_cm_conversations` table
- Add client-to-organization transformation: create a new organization from a WordPress user's data (name, email, phone, address, CIF) and link the original user as a contact
- Add organization-to-client transformation: create or update a WordPress user from organization data, copy linked contacts, set CRM client stage, and delete the original organization
- Add connector-sourced conversations merged alongside WhatsApp/Instagram threads in both client and organization detail popups, sorted by updated_at DESC
- Add generic conversations support: manually-added conversations stored in `pn_cm_conversations` DB table are displayed in both client and organization detail views
- Add organizations dashboard now enqueues the clients JS with localized data so shared task/appointment/conversation handlers work from within the organization view popup
- Add page manager actions changed from text buttons to icon-only links with tooltips for View, Edit, and Unlink actions
- Fix budget "Paid" status not accepted by the AJAX handler: added `'paid'` to the `$allowed_status_values` whitelist and added `pn-cm-budget-status-paid` to the CSS class cleanup in the admin JS
- Fix client detail popup shared event handlers (tasks, appointments, conversations, contact linking) not working in organization popups: `bindEvents()` is now called unconditionally before the clients-dashboard-specific initialization
- Fix corrupted UTF-8 characters (mojibake) in several translatable strings: broken ellipsis and em-dash characters replaced with correct encoding
- Remove post meta stage cache invalidation hooks (`updated_post_meta`, `added_post_meta`) that were triggering unnecessary cache clears on any post meta change
- Remove `openspecs/` directory from the plugin trunk (API spec files moved to parent level)
- Refactor 32 functions across 12 PHP files from `.=` string concatenation to `ob_start()`/`ob_get_clean()` output buffering for cleaner template rendering
- Refactor 6 embedded `<style>` blocks from PHP files to external CSS files (`pn-customers-manager-admin.css`, `pn-cm-qr.css`), using CSS custom properties for dynamic values
- Refactor 110 inline `style=""` attributes across 12 PHP files to 26 new CSS utility classes for consistent, maintainable styling
- Add proper `esc_attr()` and `esc_html()` escaping to integer outputs in the clients pagination function matching the organizations pagination pattern
- Update Spanish translation files (POT, PO, MO, l10n.php) with all new strings

= 1.2.209 =

- Add CRM Clients Dashboard: a unified client pipeline page merging WordPress users and organizations with visual stage dots, grid/list views, country flag detection from phone prefixes, stage filtering, search, and Gutenberg block + shortcode support
- Add CRM Organizations Dashboard: a companion page to Clients Dashboard for managing organizations with grid/list views, stage filtering, sorting by date/name/email/city, pagination, quick-add organization popup, view/edit/delete actions, CSV import/export, and Gutenberg block + shortcode support
- Add organizations stage counts optimization with transient-based caching (60-second TTL) and automatic cache invalidation on user/post meta changes
- Add Activity Log (Audit Trail) system: automatically records create, update, delete, settings, status change, import, and export actions across all plugin CPTs with user attribution, IP address, timestamps, and a searchable dashboard section on the statistics page
- Add activity log retention policy with configurable duration and daily cron job for automatic pruning of old entries
- Add Go High Level (GHL) CRM integration: bidirectional sync of organizations and users with GHL contacts via REST API, conversation mirroring for WhatsApp AI messages, field mapping, webhook support with secret validation, connection testing, and funnel builder automation node
- Add Zoho CRM integration: OAuth 2.0 authentication with automatic token refresh, bidirectional sync of organizations and users with Zoho contacts, field mapping, multi-region support, webhook support with secret validation, connection testing, and funnel builder automation node
- Add WhatsApp audio transcription: voice notes received via WhatsApp are automatically downloaded, transcribed, and processed as text messages with support for OpenAI Whisper, Groq, and Deepgram providers, configurable language, and per-node enable/disable
- Add Instagram audio transcription: voice notes received via Instagram DMs are downloaded, transcribed, and processed as text messages using the same multi-provider transcription infrastructure
- Add human support escalation system: define situations (complaints, urgent requests, complex queries) where the AI bot automatically sends an email to the support team, with per-situation title, description, bot instructions, and optional AI pause after escalation
- Add follow-up tracking system: configure listeners that monitor conversations for customer commitments and automatically create reminder tasks in the CRM with configurable delay periods
- Add WhatsApp message buffering with 10-second response delay: buffers multiple consecutive messages from the same customer into a single AI request using MySQL GET_LOCK for cross-process safety, with fallback transient recovery
- Add WhatsApp scheduled template messages: schedule template messages for future delivery with automatic processing on incoming webhooks and WP-Cron fallback
- Add early WhatsApp webhook verification: GET verification now runs at init priority 1 before REST API processing to avoid output buffering issues that could cause Meta verification to fail
- Add assistant personality setting: define global AI personality (tone, emotional style, language register) separately from the system prompt, with per-node override in the Funnel Builder
- Add WhatsApp AI pause per user: ability to pause AI responses for specific phone numbers after escalation or manual intervention
- Add off-hours handling for Instagram AI: custom off-hours message, schedule configuration, and business-initiated conversation detection
- Add invoice expense type: invoices now support Income and Expense types with separate fields for supplier invoice number, category, payment method, and editable subtotal
- Add IRPF withholding tax support on invoices: configurable default rate (15% standard, 7% new freelancers) with per-invoice override, for Spanish tax compliance
- Add configurable invoice numbering format: choose from PREFIX-NUMBER, PREFIX-YEAR-NUMBER, YEAR-NUMBER, PREFIX-YEAR/NUMBER, YEAR/NUMBER, PREFIX-YEARMONTH-NUMBER with configurable separator, padding, and prefix; lock numbering format after first invoice for correlative integrity
- Add invoice number duplicate validation with user-friendly error messages when attempting to reuse existing numbers
- Add invoice payment details field for bank account, IBAN, and payment instructions shown on invoices
- Add invoice footer image upload displayed at the bottom of the public invoice page
- Add invoice terms and conditions WYSIWYG editor with fallback to budget terms
- Add invoice recurring frequencies: monthly, quarterly, biannual, and yearly with configurable next billing date
- Add invoice AI upload zone for expense invoices: drag-and-drop area for uploading supplier invoice files
- Add invoice AI vision analysis: multi-provider support (OpenAI GPT-4o Mini and Qwen Max) for automatic data extraction from uploaded expense invoice images and PDFs, with fallback strategy when text-only parsing misses prices
- Add invoice PDF generation with DOMPDF: server-side rendering of complete self-contained HTML with inline styles, DOMPDF-specific CSS overrides for flexbox-to-table conversion, DejaVu Sans fallback font, and multi-page layout support
- Add Invoice List Gutenberg block (`pn-customers-manager/invoice-list`) with guest password-protected access mode for sharing read-only invoice views with non-logged-in visitors
- Add invoice deliverable files block for managing attached files on invoices
- Add invoice counter reset button and numbering format lock checkbox in settings
- Add invoice client notes field upgraded from textarea to WYSIWYG editor
- Add budget and invoice payments tracking: record income and expense payments with date, amount, concept, category (client payment, worker, material, supply, other), recipient, method, notes, and client visibility
- Add budget "Paid" status option alongside Draft, Sent, Accepted, and Rejected
- Add global financial summary chart on budget and invoice list pages showing totals by status
- Add budget and invoice admin navigation tabs for switching between budgets and invoices list views
- Add expense settings subsection with default tax rate and IRPF configuration for supplier invoices
- Add shared accounting defaults (payment details, terms, and client notes) configurable from settings and inherited by both budgets and invoices
- Add QR code display option for public budget and invoice pages
- Add CRM statistics dashboard: replaced MailPn email analytics with CRM-centric data (organizations, budgets, invoices, conversations, contact messages) with period selector and activity log section
- Add database update notice system: styled admin notice with progress bar, step labels, and AJAX-powered background database migration when schema version is outdated
- Add Polylang translation support for CTA content: separate CTA content per language with automatic fallback to default
- Add funnel builder undo/redo system with Ctrl+Z / Ctrl+Shift+Z keyboard shortcuts
- Add funnel builder multi-select mode for selecting and bulk-deleting multiple elements
- Add funnel builder rename funnel button with inline prompt
- Add funnel builder canvas search field in topbar to filter nodes by name
- Add funnel builder export/import funnel as JSON file
- Add funnel builder export/import individual nodes via JSON
- Add funnel builder statistics popup for WhatsApp/Instagram nodes showing KPI metrics grid, messages per day chart, messages by hour chart, conversations by status pie chart, and top contacts ranking with custom date range selector
- Add funnel builder conversation dashboard links directly from props panel
- Add funnel builder Automations section with GHL New Contact and Zoho New Contact nodes
- Add funnel builder Email and Email Sequence nodes moved to Communication section
- Add funnel builder webhook URL display in props panel for GHL/Zoho nodes with copy button
- Add funnel builder settings popup upgraded to full-size layout
- Add funnel builder canvas data repair for corrupted JSON with control character escaping
- Add funnel builder fix for empty node config objects where PHP json_decode converts `{}` to `[]`
- Add funnel builder settings popup title now reflects the node name
- Add editable funnel states configuration shared across Clients, Organizations, GHL, and Zoho integrations with custom names, colors, descriptions, and enabled/disabled status
- Add organization country field upgraded from text input to dropdown with 200+ countries and localized display name support via PHP Intl
- Add organization country-to-name resolver using PHP Intl `locale_get_display_region` with fallback
- Add auto-detect pages by shortcode/block content for managed page settings
- Add Clients page manager in Pages settings section
- Add shared Gutenberg block preview infrastructure: standardized `.pn-cm-block-preview` styles and reusable `window.pnCmBlockPreview()` function with Material Icons injection into editor iframe, used by all plugin blocks for consistent editor previews
- Add mockup flow undo/redo system with Ctrl+Z / Ctrl+Shift+Z keyboard shortcuts
- Add mockup flow multi-select mode for selecting and bulk-deleting multiple elements
- Add mockup flow image upload feature with AJAX handler, MIME type validation, and WordPress media library integration
- Add mockup flow image import from JSON mapping external URLs to local attachments
- Add mockup flow full-screen mode button with keyboard shortcut
- Add mockup flow zoom controls (zoom in/out/reset) with visual feedback
- Add mockup flow toolbar buttons changed to icon-only with plugin tooltips, and "Download all mockups" button added
- Add mockup flow tooltips assets (CSS/JS) enqueued on both admin and public views
- Add budget settings field filtering via `pn_customers_manager_filter_cpt_fields` for CPT metabox customization
- Add budget number and token fields marked as `skip_save` to prevent overwriting with empty values on save
- Add transcription OpenAI key mirror that syncs with the main OpenAI API key
- Add Composer autoloader support: loads `vendor/autoload.php` at plugin startup if present
- Add devtools loader (`devtools/loader.php`) that loads only when `WP_DEBUG` is true
- Add `pn_cm_activity_log` database table for audit trail entries
- Add `pn_cm_whatsapp_message_queue` database table for scheduled template messages
- Change default budget tax rate from 21% to 0%
- Change budget settings subsection label from "Budgets & Invoices" to "Budgets"
- Change invoice settings subsection label from "Invoice settings" to "Invoices"
- Change WhatsApp webhook message processing to support both text and audio message types
- Change Instagram webhook to accept audio attachments alongside text messages
- Change AI system prompt examples to use generic product references instead of flower-shop-specific examples
- Change WhatsApp AI to use `ignore_user_abort` and `set_time_limit(120)` for reliable background processing
- Change WhatsApp AI to flush output for non-FPM environments during offerred processing
- Change WhatsApp webhook REST route to include explicit parameter sanitization args
- Change budget edit popup to skip items_block, totals_block, and quick_link_block fields
- Change budget AI prompt block output to use `wp_kses_post` for proper escaping
- Change invoice quantity and price inputs to accept decimals (step="0.01") and allow negative values for credits/returns
- Bump Requires at least from 3.0 to 5.9
- Bump Tested up to from 7.0 to 7.1
- Remove UTF-8 BOM from class-pn-customers-manager-ajax.php
- Remove the Financial Management module entirely: delete `class-pn-customers-manager-financial.php`, its admin and front-end CSS, its admin and front-end JS, all financial AJAX handlers, settings section, hook registrations, and asset enqueue calls
- Add ABSPATH direct access protection to class-pn-customers-manager-ajax.php
- Replace all `_e()` with `esc_html_e()` across QR, checkout-fields, and calendar-booking files for proper output escaping
- Add proper escaping (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`) to all unescaped output across 20+ files
- Add translators comments above all i18n calls with placeholders across all plugin files
- Fix unordered `sprintf` placeholders (`%s` to `%1$s`) in GHL, Zoho, invoice, CSV, tutorial, WhatsApp AI, checkout-fields, calendar-booking
- Replace all `strip_tags()` with `wp_strip_all_tags()` in AI chat common trait
- Replace all `date()` with `gmdate()` in invoice, accounting, calendar-block, checkout-fields
- Add `phpcs:ignore` comments for legitimate filesystem operations (fopen/fclose/readfile in CSV processing)
- Add `phpcs:ignore` comments for safe DB queries using `$wpdb->prefix` table names
- Add `phpcs:ignore` comments for external QR code library enqueues
- Replace `unlink()` with `wp_delete_file()` in WhatsApp AI and mockup flow
- Fix interpolated variables in i18n strings in GHL and Zoho integrations
- Add SVG kses allowlist helper for social media icons escaping
- Add KSES updates for `data-sort-field` on table headers and `data-invoice-status`, `data-invoice-org`, `data-invoice-date` on table rows
- Fix admin database update notice stacking vertically instead of displaying horizontally with proper flexbox layout and `!important` overrides
- Update translation files (POT, PO, MO) for Spanish with all new strings

= 1.2.52 =

- Add WooCommerce Back in Stock notification system: email subscription form on out-of-stock products with configurable heading, description, button text, and success message
- Add `pn_cm_woo_back_in_stock` database table for tracking product-email subscriptions with status, user association, and notification timestamps
- Add automatic restock notification emails to all pending subscribers when a product returns to in-stock status, with dual hook coverage (`woocommerce_product_set_stock_status` and `woocommerce_product_object_updated_props`) and deduplication
- Add MAILPN integration for both admin notification and subscriber restock emails, falling back to `wp_mail` when MAILPN is not active
- Add CRM contact message insertion when a visitor subscribes to a back-in-stock notification, making the request visible in the Messages inbox
- Add WordPress user creation for new subscriber emails via `pn_customers_manager_user_insert`, with existing user detection to avoid overwriting user data
- Add admin subscribers panel on product pages showing all subscriptions with email, status (pending/notified), date, individual delete buttons, and CSV export
- Add collapsible toggle on the admin subscribers panel using the plugin's standard Material Icons expand/collapse pattern, collapsed by default
- Add Back in Stock settings in the WooCommerce section: enable checkbox with four conditional text fields (heading, description, button text, success message)
- Add the plugin's standard loader animation inside the subscription button during AJAX submission
- Add the global slide-in notification (`get_main_message`) on subscription success/error, with standalone implementation for non-CRM pages
- Add WooCommerce CTA Gutenberg block (`pn-customers-manager/woo-cta`) for creating Call to Action sections linked to WooCommerce products, categories, tags, or the shop page
- Add CTA block with two styles (card and banner), configurable colors (background, text, button, button text), alignment, image toggle, and open-in-new-tab option
- Add CTA block server-side rendering with dynamic product/category/tag data (name, image, permalink) and shop page fallback
- Add CTA block frontend stylesheet registration via `register_block_type` so styles load on pages containing the block, independent of CRM page assets
- Add color picker inputs (native `<input type="color">` combined with hex text input) to the CTA block editor, replacing plain text fields for the four color attributes
- Add CTA block settings in the WooCommerce section with an enable checkbox
- Add loader animation in the Contact Messages tab content area when switching between Inbox, Spam, and Forms tabs during AJAX loading
- Add `style` attribute to KSES whitelist for `table`, `tr`, `th`, and `td` elements
- Add `stopPropagation` to the budget admin "Add phase" button click handler to prevent event bubbling
- Remove the wrapping section around the budget items editor in the admin metabox, rendering items block and totals block as standalone HTML fields
- Add standalone totals display block in the budget admin metabox
- Change budget item description inputs in the admin editor to strip HTML tags via `wp_strip_all_tags` for display in plain text inputs
- Change budget item description sanitization on AJAX add and edit from `wp_kses_post` to `sanitize_text_field`
- Change budget admin "Add phase", "Add item", and "Add image" action elements from `<a>` links to `<button>` elements to prevent default anchor behavior
- Fix input wrapper for HTML fields with hidden inputs collapsing to zero height

= 1.2.45 =

- Add funnel form builder: new form node type in the funnel builder with a visual drag-and-drop field editor supporting text, email, number, tel, URL, date, textarea, select, checkbox, radio, file upload, and informational text block field types
- Add interactive option manager for select and radio fields with individual value/label inputs per row, drag-and-drop reordering, and add/remove buttons, replacing the previous textarea-based editor
- Add three form display modes: Basic (all fields at once), Sequential (one field at a time with progress bar, step counter, and back/next navigation), and Fullscreen (Typeform-style immersive overlay with configurable background color and automatic dark/light text detection based on luminance)
- Add loader overlay during AJAX form submission with a spinner covering the form, replaced on completion by an animated success (green checkmark) or error (red X) icon with message, visible for a few seconds before fade-out
- Add form submissions dashboard as a new "Formularios" tab in Contact Messages with table listing, expandable detail rows showing all submitted field data, read/unread status tracking, mark as read, and delete functionality
- Add unread form submissions badge counter in the Forms tab header and admin menu, updated in real time via AJAX alongside existing inbox and spam counters
- Add `pn_cm_funnel_form_submissions` database table for storing form submissions with funnel/node association, submitted data (JSON), sender email, source URL/title, IP address, user ID, read/spam status, and timestamps
- Add `[pn-customers-manager-funnel-form]` shortcode with `funnel_id` and `node_id` parameters to embed funnel forms on any page, with corresponding Gutenberg block registration
- Add shortcode quick-copy display with copy button in the right sidebar props panel for both button and form nodes, so users can copy shortcodes without opening the settings popup
- Add "View submissions" button in the props panel for form nodes that opens the Forms dashboard tab in a new browser tab
- Add form settings fields: title, description, submit button text, success message, recipient email, and honeypot anti-spam toggle
- Add AJAX nopriv handler for public funnel form submissions and admin AJAX handlers for marking form submissions as read and deleting them
- Add file upload input support across the forms infrastructure: new `upload` option renders a native `<input type="file">` element with `accept` attribute for allowed file types
- Add section label type with configurable background color and colored section support with CSS custom properties across the forms infrastructure (input_wrapper_builder and input_display_wrapper)
- Add `accept` attribute support and file type value skip in the default input case to prevent invalid HTML on file inputs
- Add button type width handling in input_wrapper_builder so button inputs render at full width like submit inputs
- Add `required`, `accept`, `tabindex`, and `autocomplete` to the allowed HTML attributes whitelist (KSES)
- Add method_exists safety check for get_ai_providers in the funnel builder to prevent errors when the WhatsApp AI class is not fully loaded
- Add Call to Action (CTA) injection system: automatically insert custom HTML content into any public post type at configurable positions (before, after, or inside content at a given paragraph percentage)
- Add CTA settings in the Marketing section with enable toggle, post type multi-select, position selector, percentage input, and WYSIWYG content editor
- Add `PN_CUSTOMERS_MANAGER_CTA` class with `the_content` filter that injects CTA HTML on singular front-end views for selected post types
- Add quick-access public URL block at the top of the budget admin metabox with "View public budget" link and "Copy URL" button
- Add WYSIWYG editor (Trumbowyg) for budget item descriptions in both edit and add item popup forms, replacing the plain text input and textarea
- Add edit button to budget item rows and phase rows in the WP Admin items editor, opening the same popup-based editing form used on the public page
- Add delete button with AJAX removal to budget item rows in the WP Admin items editor, with fade-out animation and totals recalculation
- Add Trumbowyg WYSIWYG initialization for AJAX-loaded popup forms via `initPopupEditors()` helper, with `getEditorValue()` to extract HTML content from the editor
- Add budget CSS and admin JS enqueue directly in the metabox render function so the admin items editor works independently of the front-end page context
- Add admin totals display with unique IDs (`pn-cm-budget-admin-subtotal`, `pn-cm-budget-admin-discount`, `pn-cm-budget-admin-tax`, `pn-cm-budget-admin-total`) for reliable JS-driven recalculation, with show/hide logic for discount and tax rows
- Add styled admin totals section with background, border-radius, and visual separation between subtotal, discount, tax, and total rows
- Add styled quick-link block CSS for the admin metabox with "View public budget" and "Copy URL" buttons
- Add styled admin item row action buttons (edit and delete) with hover states and icon sizing
- Add CSS rule to reset `<p>` margins inside `.pn-cm-budget-col-phase` so WYSIWYG-generated HTML in phase titles renders without extra spacing
- Add Trumbowyg button exclusion in popup CSS so `.trumbowyg-button-group button` elements are not overridden by the popup's generic button styles (budget and invoice)
- Move footer image from before the totals section to after the totals section on the public budget page
- Move popup-based edit, save, and delete handlers from public-page-only scope to shared scope so they work on both the public page and the WP Admin items editor
- Render budget item and phase descriptions as HTML (`wp_kses_post`) instead of escaped text (`esc_html`) in the public budget template so WYSIWYG-formatted content displays correctly
- Render phase titles as HTML (`.html()` instead of `.text()`) in the admin JS when building or updating phase rows
- Change budget item description sanitization on save from `sanitize_text_field` to `wp_kses_post` to preserve HTML formatting from the WYSIWYG editor
- Change public budget page to be fully self-contained for assets: explicitly enqueue popups, material icons, Trumbowyg CSS/JS, and budget-admin JS with all dependencies inside the template when admin is viewing
- Change script cleanup on public budget page from a strict handle whitelist to a source-URL-based approach that keeps all WP core scripts (`/wp-includes/` and `/wp-admin/`) for admins, ensuring `wp.media` and its full dependency tree remain intact
- Change `pn_customers_manager_is_crm_page()` to return `false` for budget and invoice token-based public pages, preventing common.php from enqueuing unneeded scripts (aux.js, selector.js, owl.js, public.js) that caused console errors
- Change phase toggle switch to only appear when all items in the phase are optional, instead of when any item is optional
- Change phase toggle to only affect optional items (those with a toggle checkbox) instead of all items in the phase, in both public and admin JS
- Change optional item checkboxes to always be interactive regardless of budget status or user login state, removing the `disabled` attribute restriction
- Rename settings section from "Social Media Links" to "Marketing" and update its description to include CTA
- Rename settings subsection from "OpenAI" references to "AI Providers" where applicable
- Remove the Totals section from the budget WP Admin metabox (static display replaced by the live-updating totals in the items editor)
- Remove the Financial Management module entirely: delete `class-pn-customers-manager-financial.php`, its admin and front-end CSS, its admin and front-end JS, all financial AJAX handlers, settings section, hook registrations, and asset enqueue calls
- Remove `pn-customers-manager-public` script and style from the public budget page to prevent `owlCarousel is not a function` console error
- Remove Trumbowyg from the always-remove list on the public budget page for admin users so the WYSIWYG editor loads correctly
- Fix settings popup save button not persisting data to server - the save button now calls saveCanvas() after closing the popup
- Fix select fields in the funnel builder settings popup not saving: the custom pn_customers_manager_Selector jQuery plugin fires jQuery .trigger('change') events which native addEventListener('change') cannot capture; changed to jQuery(el).on('change') for SELECT elements
- Fix select/radio options appearing concatenated as a single option: changed storage format from newline-separated string to JSON array of {value, label} objects to prevent data loss during JSON serialization, with backward-compatible parsing for the legacy string format
- Fix sequential form navigation layout jumping when buttons are hidden/shown: back button is now disabled instead of hidden on the first step, and next button is disabled on the last step, maintaining consistent layout
- Fix tutorial completion not being saved: store 'completed' or 'skipped' string values instead of boolean to prevent WordPress from storing false as an empty string, which caused the tutorial to re-appear
- Remove URL and API Endpoint common fields from funnel node settings, keeping only Notes as the first common field

= 1.1.113 =

* **WooCommerce Checkout Custom Fields**: New product feature that allows adding custom fields to the checkout page per product. Configure fields with a visual interface in the product edit screen, supporting text, textarea, email, phone, number, date, select, radio, checkbox, and file upload field types. Fields are displayed at checkout, validated, and saved to order item metadata. Customer responses are visible in order details (admin and customer views) and included in order notification emails.
* **Checkout Fields Admin Interface**: Intuitive drag-and-drop field manager in WooCommerce product data tabs (before Calendar tab). Add, remove, and reorder fields with collapsible rows. Configure field type, label, internal name, placeholder, options (for select/radio/checkbox), description, and required status for each field.
* **Dynamic Field Rendering**: Fields automatically appear in checkout when customers add products with custom fields enabled. Supports all standard form validation and integrates seamlessly with WooCommerce checkout flow.
* **Order Integration**: Field data is stored in order item meta and displayed in order details pages, admin order view, customer order view, and order emails with proper formatting and labels.

= 1.1.105 =

* **Budgets**: Full budget/proposal system with item management, phases, optional items, tax and discount rates, public token-based sharing, customer acceptance workflow, inline editing, PDF generation, and CSV import/export.
* **Invoices**: Invoice management system with automatic numbering, due dates, payment tracking, status lifecycle (Draft → Sent → Paid/Cancelled), public token-based sharing, inline editing, and PDF generation.
* **Data Migration**: Safe one-time migration tool for budget items from legacy database table to post meta storage.
* **WhatsApp AI – Duplicate Gallery Fix**: Fixed a bug where gallery photos were sent twice when requesting additional product images.
* **WhatsApp AI – Improved Postal Code Response**: Removed overly effusive greeting from shipping zone postal code confirmations.
* **Dashboard Conversation Popups**: WhatsApp and Instagram conversation popups in the funnel builder now use the plugin's standard popup system with close, reset, and delete actions.
* **Debug Log Settings**: Independent settings to enable/disable debug logging for WhatsApp AI and Instagram AI. Logs are saved to `wp-content/uploads/pn-customers-manager-logs/` only when enabled.
* **CRM Manager Role**: Added CRM Manager user role with access to messages, statistics, projections, conversations, and commercial agents without full admin privileges.
* **WooCommerce QR Tickets**: Complete QR code ticketing system for WooCommerce products with unique code generation, customizable prefixes, and customer instructions. QR codes are automatically generated on order completion and displayed to customers on product pages (when logged in), in order completion emails, and in My Account order details.
* **QR Admin Management Panel**: Comprehensive admin panel for QR ticket management with compact table view, product and status filters, click-to-view detailed popup with QR image and order information, and action buttons to process, mark as pending, or delete tickets. Includes real-time status tracking with visual indicators (processed/pending). Entire table rows are clickable for improved usability.
* **QR Scanner**: Built-in QR code scanner using device camera for quick ticket validation with intelligent camera selection. Automatically prioritizes rear camera on mobile devices and provides camera switching button when multiple cameras are available. Detects already-processed codes and provides confirmation dialogs for all status changes.
* **QR Popup System**: Both scanner and detail view popups use the plugin's native popup system for consistent UI/UX across all plugin features. Includes proper overlay handling, ESC key support, and callback hooks.
* **QR Shortcode**: New `[pn_qr_manager]` shortcode to display the QR management panel on any page (admin only). Supports optional `product_id` parameter to filter by specific product. All required scripts and styles are automatically enqueued.
* **QR Mobile Optimization**: Fully responsive QR interface with stacked filters on mobile, icon-only status badges on tablets and phones, and optimized table layout. Admin panel includes scrollable container with max-height for long ticket lists.

= 1.0.0 =

Hello world!
