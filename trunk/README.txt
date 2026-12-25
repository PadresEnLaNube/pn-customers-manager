=== PN Customers Manager – CRM ===
Contributors: felixmartinez, hamlet237
Donate link: https://padresenlanube.com/
Tags: crm, contact management, lead management, sales pipeline, whatsapp
Requires at least: 5.9
Tested up to: 7.2
Stable tag: 1.2.321
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
WordPress CRM with WhatsApp and Instagram chatbots, sales pipeline, quotes, invoices and WooCommerce customer history.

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

PN Customers Manager is part of the PN suite by Padres en la Nube, together with MailPN (email marketing), UsersPN (frontend user management), PN Tasks Manager (tasks and bookings), PN Cookies Manager (GDPR/CCPA cookie consent) and PN Learning Manager (online courses). Companion plugins can be installed or activated from the Recommended plugins button in the settings footer.


= Stripe Payments & Client Portal =

* **Stripe payment links**: Create a Stripe Payment Link for any budget or invoice from its edit screen ("Stripe payment link" box) for the document total, in a configurable currency (EUR by default). The link is shown in admin, on the public document page and in the client portal, and can be emailed to the client from the same box. No Stripe SDK is used; the plugin calls the Stripe API directly.
* **Automatic paid status**: A signature-verified Stripe webhook marks the document as paid, records the income payment in the document's payments list, adds an activity-log note and deactivates the payment link so it cannot be paid twice. Retries and duplicate events are deduplicated.
* **Client portal**: Add the `[pn_customer_portal]` shortcode to any page. Logged-in clients (for example with the Client - PN role, signing in through UsersPN or the normal WordPress login) see only their own budgets and invoices - including documents assigned to an organization they belong to - with status, total, a link to view each document and a Pay now button when a payment link exists. Drafts and cancelled invoices are never shown, and visitors who are not logged in only see a login link.
* **Off until configured**: Nothing is active until an administrator stores a Stripe secret key. Secrets are stored encrypted, shown masked in the UI and never included in the settings export.

= How to configure Stripe =

Create a secret key in the Stripe dashboard (Developers > API keys) and paste it under PN Customers Manager > Stripe payments, then add the webhook endpoint shown there (Developers > Webhooks) with the events `checkout.session.completed`, `checkout.session.async_payment_succeeded` and `payment_intent.succeeded`, and save the endpoint signing secret in the same settings screen. Use test-mode keys while testing, set the currency if it is not EUR, and then create payment links from any budget or invoice.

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

= 1.2.321 =
* Seasonal decorations: the Santa stocking on the Christmas popups is now half the size and hangs fully visible inside the top-left corner of the popup, and the stocking artwork has been cleaned so its red body is smooth and even.

= 1.2.320 =
* Seasonal decorations: at Christmas the plugin's popups now hang a Santa stocking on their left edge, half outside the frame so it never covers content, and smaller on small screens; the Halloween ornament is unchanged.

= 1.2.319 =
* Seasonal decorations: the top edge of the plugin's popups now wears the same thin, irregular strip of snow as the buttons and section headers (one of six silhouettes of plain white snow, dealt at random by the shared script, the bare third included) instead of the old scalloped band, and buttons hosted inside popups are dealt their snow like any other button.

= 1.2.318 =
* Plugin Check fixes: added the missing translators comment for the file field remove label and a justified phpcs:ignore annotation for the upload item markup echoed by the Forms class (built internally from escaped values).


= 1.2.317 =
* Accessibility fix: the uploaded-file icon in Forms file fields now renders in a darkened variant of the main colour (55% main colour mixed with black), so it meets the WCAG 1.4.11 non-text contrast minimum of 3:1 against its light chip background in every colour scheme (the default cyan of PN Learning Manager goes from 1.27:1 to 4.02:1, and site-customised main colours are darkened the same way).


= 1.2.316 =
* Minimalist close buttons: the close control in popups and side panels is now just the close icon on a transparent background (no coloured disc behind it), with a subtle neutral hover/focus shade, hardened so theme and page-builder button styles cannot paint it.
* Seasonal decorations: the Christmas snow on buttons, floating tabs and section headers is now a thin strip of snow running the whole width of the top edge - six different irregular silhouettes of plain white snow with only a whisper of neutral grey shading at the bottom and a soft neutral shadow underneath, the blue tint gone - dealt at random by the seasonal script with a random mirror, while about a third of the elements stay bare, so neighbouring buttons no longer wear the same snow.

= 1.2.315 =
* Seasonal decorations: the Christmas snow piles on buttons, floating tabs and section headers are now natural drifts of accumulated snow - an irregular, stroke-free silhouette, white with a very soft cool shading at the base and a soft shadow underneath - resting on the top edge from behind, with the bulk above the edge and only a thin tongue over the face. Each pile also lands at a random spot now: the seasonal script gives every decorated element its own side, mirror and offset along the edge, so no two buttons wear their snow in the same place.

= 1.2.314 =
* Seasonal decorations: the snow piles on buttons, floating tabs and section headers are now bigger comic-style mounds with a darker outline and a soft shadow, clearly visible on light backgrounds too, and the Christmas gifts picture now has a transparent background instead of the white box.


= 1.2.313 =
* Forms: the file, image, video and audio upload fields now use an intuitive drop zone (click to choose or drag and drop) with a per-file row showing a type icon, name and size, and minimalist Material icon actions to replace or remove each file. Dropped files upload right away with the shared Data loader while they are sent. Field names, stored values and field configuration are unchanged.
* Add AI chatbot widget with shortcode [pn-customers-manager-chatbot] and Gutenberg block, AJAX message exchange with configurable AI provider, three display modes (floating bubble, inline embed, full page)
* Add chatbot node type to Funnel Builder with 20+ configuration fields
* Add chatbot conversations dashboard with statistics, hourly trends, top sources, conversations by status, detail view and delete
* Add chatbot UsersPN profile integration: asks logged-in users for unfilled profile fields, stores answers in user meta
* Add chatbot access days per WooCommerce product with per-category and per-chatbot-node fallbacks, renewal stacking and remaining access display
* Add conversation connectors system: abstract connector infrastructure with unified API for fetching conversations
* Add Gmail connector: OAuth 2.0 integration with Gmail API (read-only scope), automatic token refresh, thread-based email fetching
* Add Outlook/Microsoft 365 connector: OAuth 2.0 with Microsoft Graph API (Mail.Read scope)
* Add Telegram connector: bot token integration with webhook-based message receiving
* Add Slack connector: bot token integration using users.lookupByEmail and Conversations API
* Add manual conversation creation from organization detail popup with type selector and notes field
* Add Stripe payment links for budgets and invoices: create a Payment Link via Stripe API, shown in admin, public page and client portal
* Add signature-verified Stripe webhook for recording payments, marking documents as paid and deactivating links
* Add Stripe payments settings screen with encrypted secret storage
* Add [pn_customer_portal] shortcode: logged-in clients see only their own budgets and invoices with Pay now button
* Add AI layer class: WordPress Abilities API abilities pn/customers-search, pn/customer-create and pn/invoice-list with JSON Schema
* Add REST API (pn/v1) endpoints, suite discovery index and generated OpenAPI 3.0
* Add signed customer.created outgoing webhook (HMAC SHA-256)
* Add virtual /llms.txt for AI search engines
* Add Phase2 class: automation engine, pipeline kanban with weighted forecast, lead scoring, and duplicate merge assistance
* Add automation engine with ordered step flows from triggers and steps with idempotent cron queue
* Add pipeline kanban: drag-and-drop stage columns with per-client deal value and expected close date
* Add lead scoring: 0-100 activity score recalculated daily by cron
* Add assisted duplicate merge: groups detected by normalized email/phone, choose primary, combine tags and notes, reassign related records
* Add CRM Clients Dashboard: unified client pipeline with visual stage dots, grid/list views, country flag detection
* Add CRM Organizations Dashboard: grid/list views, stage filtering, sorting, pagination, quick-add popup, CSV import/export
* Add organization detail popup with tabbed interface: Info, Clients, Conversations, Tasks, and Appointments
* Add individual client billing on budgets and invoices with client selector showing both organizations and individual CRM clients
* Add Activity Log (Audit Trail) system: automatic recording of create, update, delete, status change actions across all CPTs
* Add Go High Level (GHL) CRM integration: bidirectional contact sync, conversation mirroring, field mapping, webhooks
* Add Zoho CRM integration: OAuth 2.0 with auto-refresh, bidirectional sync, multi-region support
* Add WhatsApp audio transcription with OpenAI Whisper, Groq, and Deepgram providers
* Add Instagram audio transcription using the same multi-provider infrastructure
* Add human support escalation system with per-situation config, bot instructions, and optional AI pause
* Add follow-up tracking system: monitor conversations for customer commitments and auto-create CRM reminder tasks
* Add WhatsApp message buffering: 10-second delay buffers consecutive messages into a single AI request
* Add WhatsApp scheduled template messages for future delivery
* Add assistant AI personality setting separate from system prompt, with per-node override
* Add multi-provider AI support: DeepSeek, Qwen (Alibaba), and Moonshot (Kimi) alongside OpenAI
* Add invoice expense type with supplier invoice number, category, payment method, and editable subtotal
* Add IRPF withholding tax on invoices (15% standard, 7% new freelancers) for Spanish tax compliance
* Add configurable invoice numbering format with separator, padding, prefix, and lock after first invoice
* Add invoice payment details field for bank account, IBAN, and payment instructions
* Add invoice footer image, terms and conditions WYSIWYG, recurring frequencies, deliverable files block
* Add invoice AI upload zone for expense invoices with drag-and-drop
* Add invoice AI vision analysis: multi-provider support for automatic data extraction from uploaded expense images and PDFs
* Add invoice PDF generation with DOMPDF
* Add Invoice List Gutenberg block with guest password-protected read-only access mode
* Add overdue invoice payment reminders cron
* Add budget and invoice payments tracking: record income and expense payments with date, amount, concept, category
* Add budget Paid status alongside Draft, Sent, Accepted, and Rejected
* Add global financial summary chart on budget and invoice list pages
* Add budget item alternatives system with toggle between original and alternative
* Add budget recurring items with period and separate totals
* Add budget image compare slider (before/after) item type
* Add budget bulk select and delete with Shift+click range selection
* Add budget CSV import with drag-and-drop preview wizard and CSV export with UTF-8 BOM
* Add WYSIWYG editor for budget item and phase descriptions
* Add budget acceptance signature canvas with drawing, touch/mouse support, clear button, and full name field
* Add funnel form builder: new form node type with visual drag-and-drop field editor supporting 12+ field types
* Add three form display modes: Basic, Sequential, and Fullscreen (Typeform-style)
* Add form submissions dashboard as Forms tab with read/unread tracking and delete
* Add unread form submissions badge counter in Forms tab header and admin menu
* Add funnel builder undo/redo with Ctrl+Z / Ctrl+Shift+Z keyboard shortcuts
* Add funnel builder multi-select mode for bulk-deleting elements
* Add funnel builder rename, canvas search, export/import funnel and individual nodes as JSON
* Add funnel builder statistics popup with KPI metrics, charts, and top contacts per node
* Add funnel builder Automations section with GHL and Zoho New Contact nodes
* Add funnel builder Communication section with Email and Email Sequence nodes
* Add automatic funnel backups: last 10 backups stored before every canvas overwrite, restorable from the builder
* Add Market and Conversion as protected system nodes that cannot be deleted
* Add editable funnel states shared across Clients, Organizations, GHL, and Zoho with custom names, colors, descriptions
* Add WooCommerce Back in Stock notification system with email subscription and admin subscribers panel
* Add WooCommerce CTA Gutenberg block with two styles (card and banner)
* Add CTA injection system: auto-insert HTML content into post types at configurable positions
* Add WooCommerce checkout custom fields per-product with visual builder and validation
* Add WooCommerce QR tickets: unique code generation, customizable prefixes, QR codes generated locally, admin panel with camera scanner
* Add WooCommerce Product Calendar Gutenberg block and shortcode
* Add calendar booking activity groups with individual capacity, drag-and-drop reordering, per-block pricing
* Add Mockup Flow Viewer: Figma-style interactive canvas for mockup screens with connections, comments, mobile/desktop versions
* Add Business Projections with social media API tracking and Chart.js dashboards
* Add CRM statistics dashboard with period selector and activity log section
* Add database update notice system with animated progress bar and AJAX-powered background migration
* Add social media links Linktree-style display with 15+ networks
* Add referral system with QR codes, rankings, business cards
* Add email campaigns with template support and audience segmentation
* Add contact messages inbox with Spam and Forms tabs
* Add suite notifications: fires pn_notification_event for client_created and invoice_created events
* Add shared mailer: HTML template, delivery through MailPN when active, wp_mail fallback
* Add recommended plugins modal showing the full six-plugin PN suite
* Add Suite Pro section at the bottom of Settings screen
* Add custom roles: CRM Manager, Commercial, Client with capability-based access
* Add organization country dropdown with 200+ countries and PHP Intl localized names
* Add Composer autoloader support (DOMPDF and other dependencies)
* Add pn_cm_conversations, pn_cm_activity_log, pn_cm_whatsapp_message_queue, pn_cm_funnel_form_submissions, pn_cm_woo_back_in_stock, pn_cm_mockup_comments, and pn_cm_woo_fila_cero database tables
* Add Material Icons Outlined icon font bundled locally replacing Google Fonts CDN
* Add conditional admin and front-end asset loading
* Add config summary blocks above settings form with collapsible toggle and active/inactive indicators
* Add Show tutorial on settings page load checkbox with legacy migration
* Add Replay tutorial button in settings footer
* Add loading spinner next to Save button during AJAX save with button disabled state
* Fix open redirect vulnerability: GHL, Zoho, Telegram, and Meta webhooks now fail closed without a configured secret
* Fix public contact form recipient signed by the renderer (closes open mail relay) and rate-limited
* Fix OAuth connections now use single-use state parameter plus PKCE
* Fix CRM AJAX actions now check per-object capabilities and post type
* Fix settings export no longer includes secrets
* Fix invoice file uploads validated against type allowlist and 10 MB size limit
* Fix all PHP variable variables removed across AJAX handlers
* Fix capability checks added to chatbot-specific, statistics, and conversation AJAX handlers
* Fix chatbot on-screen keyboard handling on mobile
* Fix AI abilities existence check uses only notice-free calls
* Fix map_meta_cap _doing_it_wrong notice
* Fix settings form submit changed from native dispatchEvent to jQuery .trigger('submit')
* Fix Statistics page database errors with correct column names
* Fix settings Allowed memory size exhausted on sites with hundreds of users
* Fix front-end user/organization N+1 queries with bounded transient-cached helper
* Fix default budget currency EUR on euro-area locales
* Fix all _e() replaced with esc_html_e() across QR, checkout-fields, and calendar-booking files
* Fix proper escaping added to all unescaped output across 20+ files
* Fix all date() replaced with gmdate()
* Fix all unlink() replaced with wp_delete_file()
* Fix all current_user_can('administrator') changed to current_user_can('manage_options')
* Fix translators comments added to all i18n calls with placeholders
* Refactor 32 functions across 12 PHP files from string concatenation to ob_start()/ob_get_clean() output buffering
* Refactor 6 embedded style blocks to external CSS files with CSS custom properties
* Refactor 110 inline style attributes to 26 new CSS utility classes
* Remove the Financial Management module entirely
* Remove .gitignore and nul files from distribution
* Mobile/tablet usability (360/768/1024px): horizontal scrolling tabs, 44px touch targets, scrollable tables, full-screen popups
* Add visible keyboard focus and aria-labels on icon-only buttons
* Add complete Italian, Portuguese, Catalan, Galician, Asturian and Basque translations
* PN suite menu position 80.1 for consistent sidebar ordering
