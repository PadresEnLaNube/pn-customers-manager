=== PN Customers Manager ===
Contributors: felixmartinez, hamlet237
Donate link: https://padresenlanube.com/
Tags: crm, crm plugin, contact management, lead management, sales pipeline
Requires at least: 5.9
Tested up to: 7.1
Stable tag: 1.2.213
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
A powerful WordPress CRM with AI WhatsApp/Instagram chat, sales funnels, budgets, invoices, PDF generation, GHL/Zoho integrations, conversation connectors (Gmail, Outlook, Telegram, Slack), and WooCommerce features.

== Description ==

PN Customers Manager is a powerful CRM plugin for WordPress. Collect, organize, and manage leads and customers directly from your website - with AI-powered chatbots, sales funnels, budgets, invoices, PDF generation, Go High Level and Zoho CRM integrations, conversation connectors (Gmail, Outlook, Telegram, Slack), and WooCommerce features.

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

= PN Plugin Ecosystem =

Part of a modular plugin ecosystem by Padres en la Nube. Discover and install companion plugins from Settings:

* **MailPN** - Email marketing engine with campaigns, drip sequences, and SMTP integration.
* **UsersPN** - Frontend user management with registration forms, profiles, and reCAPTCHA.
* **PN Tasks Manager** - Task management with calendar, time tracking, and ICS export.
* **PN Cookies Manager** - GDPR/CCPA cookie consent with Google Consent Mode v2.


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
1. Go to the PN Customers Manager settings page to configure your API keys and preferences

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


== Changelog ==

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
- Change WhatsApp AI to flush output for non-FPM environments during deferred processing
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
