# AI First SaaS Directory

Data and presentation layer for [aifirstsaas.com](https://aifirstsaas.com) — an independent directory cataloging AI features across SaaS tools.

## Status

**Version 0.10.0** — safe-by-default uninstall, data export/backup, activity log. Builds on the 0.9.x directory frontend (ten inline editor blocks, admin moderation, Stack, comparison CPT, blog integration, logo resolver, per-page SEO, dofollow/nofollow control, editorial intros on index pages).

## Data safety (new in 0.10.0)

| Where | What it does |
| --- | --- |
| `Tools → Settings → Danger zone` | Single checkbox "Delete all data on uninstall". **Default OFF.** |
| `Tools → Export / Backup` | One-click SQL or CSV-zip snapshot of every `wp_aifirst_*` table. |
| `Tools → Activity Log` | Forensic trail of CREATE / DROP / migrate / export / uninstall events. |
| Plugins page | Dismissible notice explaining deactivate vs delete; "Backup" row link. |

**Deleting the plugin from the WP admin no longer drops data by default.** To preserve the old destructive-uninstall behavior, tick `Settings → Danger zone → Delete all data on uninstall` before deleting the plugin.

## Inline blocks & shortcodes for blog posts

Every block has a matching shortcode. Blocks register under the **AI First** category in the Gutenberg inserter. All are dynamic (server-rendered on each request) — attributes carry slugs only, so posts always reflect current directory data.

| Block | Shortcode | Attributes |
| --- | --- | --- |
| Tool Card | `[aifirst_tool tool="slug"]` | `tool` |
| Tool Comparison | `[aifirst_compare tools="a,b,c"]` | `tools` (2–4) |
| Category Highlight | `[aifirst_category category="slug"]` | `category` |
| AI Maturity Badge | `[aifirst_maturity tool="slug"]` | `tool` |
| Feature Comparison | `[aifirst_feature_comparison tools="a,b" show_plans="true"]` | `tools`, `show_plans`, `max_features` |
| Price Comparison | `[aifirst_price_comparison tools="a,b" highlight_cheapest="true"]` | `tools`, `highlight_cheapest`, `include_free` |
| Features Group | `[aifirst_feature_group feature="content-generation" limit="10"]` | `feature` or `tools`, `limit`, `sort_by` |
| User Sentiment | `[aifirst_sentiment tool="brevo" quote_count="3"]` | `tool`, `quote_count`, `source_filter` |
| Use Case Comparison | `[aifirst_use_case_comparison tools="a,b"]` | `tools` |
| Industries | `[aifirst_industries tools="a,b,c"]` | `tools`, `industries_filter` |

Slugs that don't resolve to a published tool are silently skipped. A block with no valid data renders a muted placeholder instead of empty space.

## Earlier status

Session 7 (performance + schema + design polish) delivered:

- Activates cleanly and creates 6 custom tables via `dbDelta()`
- Registers the `aifirst_tool` CPT (public slug: `tools`), `aifirst_category`, and `aifirst_feature`
- Ships a canonical record contract (`AIFirst_Record`) and a single write path (`AIFirst_Intake::save_record`)
- Exposes `POST /wp-json/aifirst/v1/tool` (idempotent upsert, requires `manage_options`)
- Adds a **Quick Add** admin page with two tabs:
  - **Paste & Parse** — paste text, parse with AI, review structured draft, save
  - **Bulk CSV import** — upload many tools at once, no AI required
- Adds a **Settings** page for the AI provider (Anthropic / OpenAI), model, and API key, plus a Test Connection button

Session 4 ships the public frontend: every page in the design is served from plugin-owned templates. Themes can override any template by placing a matching file under `<theme>/aifirst/<name>.php`.

Two new tables land in 0.4.0: `aifirst_submissions` (Submit form) and `aifirst_reports` (Report-a-change modal on tool pages). Migration is automatic on the next admin page load — no reactivation.

Not yet built: admin moderation screens for submissions + reports, curated comparison CPT, blog, My Stack, newsletter persistence, child theme, MCP adapter.

## Where to find things

| Thing | Path |
| --- | --- |
| Quick Add | `Tools → Quick Add` |
| Settings | `Tools → Settings` |
| Export / Backup | `Tools → Export / Backup` |
| Activity Log | `Tools → Activity Log` |
| REST endpoint | `POST /wp-json/aifirst/v1/tool` |
| API key override | `define( 'AIFIRST_AI_API_KEY', '…' );` in `wp-config.php` |

See `NOTES.md` for the full record schema, the REST payload example with curl, and the CSV header layout.

## Requirements

- WordPress 6.4+
- PHP 8.1+

## Install

Drop the folder into `wp-content/plugins/` and activate via **Plugins** in the WP admin.

## Uninstall

**Deactivating** the plugin never removes data.

**Deleting** the plugin runs `uninstall.php`, but as of 0.10.0 this is gated behind the `aifirst_delete_data_on_uninstall` option (default `false`). By default, deletion preserves every custom table and option — you can reinstall or replace the plugin via SFTP with zero data loss.

To opt in to destructive uninstall, tick **"Delete all data on uninstall"** under `Settings → Danger zone`. Only then will deletion drop all 16 `wp_aifirst_*` tables and remove plugin options.

Export a snapshot first from `Tools → Export / Backup`.

## Changelog

### 0.12.2 — Bulk importers discoverable in sidebar

- Register the two Bulk Import Content pages (category + feature) under the main Tools CPT menu as well as the taxonomy edit-tags screens. Both entry points use the same page slugs, so both routes render the same form and neither page duplicates. Fixes a WP sidebar discoverability gap — submenus nested under `edit-tags.php?taxonomy=…` were not surfacing in the Tools sidebar.

### 0.12.1 — UI/UX polish

- Feature page "What Vendors Don't Tell You" and "Evaluation Methodology" sections now run plain-text content through `wpautop()` before `wp_kses_post()`, so double-newline paragraphs render with spacing instead of as one dense block.
- AI Radar entries on the changelog page now show the tool's logo (32px avatar; 28px on mobile) between the date and the body, matching every other tool-listing surface.
- Single-tool page tabs (AI Features, Plans, Cannot-do, Usage, Sentiment, Changelog) rebuilt with a resting pill-tab look (background, border, rounded top corners), a hover state, and the existing accent-color active indicator. Horizontal-scroll behaviour on mobile unchanged; no Alpine.js markup changes.

### 0.12.0 — Category & feature editorial content

Infrastructure for editor-authored long-form content on the taxonomy pages: schema extensions on `category_meta` + `feature_meta`, textarea term-edit UI, two CSV importers, template renders, FAQPage schema from term-meta JSON, auto-generated "By the Numbers" paragraph on feature pages, term-meta meta_title/meta_description overrides. See `NOTES.md` for details.

## Conventions

| Thing | Value |
| --- | --- |
| Text domain | `aifirstsaas` |
| Function prefix | `aifirst_` |
| Class prefix | `AIFirst_` |
| Constant prefix | `AIFIRST_` |
| DB table prefix | `{$wpdb->prefix}aifirst_` |
| CPT slug | `aifirst_tool` (rewrite: `tools`) |
| Taxonomy slugs | `aifirst_category`, `aifirst_feature` |
| REST namespace (custom) | `aifirst/v1` |
