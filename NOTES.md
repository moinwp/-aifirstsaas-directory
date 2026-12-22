# NOTES — AI First SaaS Directory

Running log of decisions and open items. Dated entries at the top.

## Session B.2 — Sidebar discoverability for bulk importers (2026-12-22, 0.12.2)

The 0.12.0 Bulk Import Content pages registered submenus under the taxonomy edit screens (`edit-tags.php?taxonomy=aifirst_category&post_type=aifirst_tool` and the feature equivalent). WP collapses those nested submenus out of the sidebar on most admin screens, so the pages were only reachable by pasting the direct URL. `AIFirst_Term_Content_Import::add_menus()` now also registers the same two page slugs under the main Tools CPT menu (`edit.php?post_type=aifirst_tool`) — matching the parent used by Settings, Import Radar, OG Bulk, Reports and Submissions. Same slug, same callbacks, so both routes render the same screen and no duplicate page is produced.

## Session B.1 — UI/UX polish (2026-12-22, 0.12.1)

Three template/CSS-only fixes. No schema, no migration.

- `templates/public/taxonomy-aifirst_feature.php` — `$feat_vendors_html` and `$feat_eval_html` now pass through `wpautop()` before `wp_kses_post()`. Plain-text content stored in `vendors_dont_tell_you` / `evaluate` gets `<p>` wrapping, so the `.aifirst-rich p` CSS from 0.12.0 can apply its paragraph spacing. Content that already carries `<p>` tags is safe — `wpautop` is idempotent on well-formed markup.
- `templates/public/changelog.php` — radar rows now render `.aifirst-radar-row__logo` between date and body, calling `AIFirst_Components::avatar()` with the row's `$tm->post_id`, initials and color at 32px. Row flex box reflow handled by new `.aifirst-radar-row__logo { width: 32px; flex: 0 0 auto }` rule; mobile step narrows it to 28px. When no tool meta resolves, the slot renders empty to preserve alignment.
- `assets/css/public.css` — single-tool-page tabs rebuilt: resting state now carries a background, border, rounded top corners, and a transparent bottom border that becomes `var(--aif-accent)` when active (so the tab visually joins the content panel below the border-bottom of `.aifirst-tabs`). Hover lightens the background. The duplicate `.aifirst-shell .aifirst-tab` padding/transition override at line 856 removed — the new base rule covers it.

## Session B — Category & feature editorial content (2026-12-21, 0.12.0)

Infrastructure for editor-authored long-form content on the category and feature taxonomy pages: schema extensions, admin edit UI, two CSV importers, template renders, FAQPage schema, auto-generated "By the Numbers" paragraph. Zero hardcoded editorial text ships; every new template section renders only when its database column is populated.

### Part 1 — Schema

`includes/class-aifirst-activator.php`:

- `wp_aifirst_category_meta` grew `ai_adoption` (LONGTEXT), `key_features` (TEXT — JSON array of feature slugs), `faq` (LONGTEXT — JSON array of `{q,a}`), `what_we_track` (LONGTEXT), `meta_title` (VARCHAR 255), `meta_description` (VARCHAR 500).
- `wp_aifirst_feature_meta` grew `what_to_look_for` (TEXT — JSON array of bullet strings), `faq` (LONGTEXT), `meta_title` (VARCHAR 255), `meta_description` (VARCHAR 500).
- Pragmatic column reuse: the brief's `definition` / `what_vendors_dont_tell_you` / `evaluation_methodology` map onto the pre-existing `description` / `vendors_dont_tell_you` / `evaluate` columns — one column holds either the legacy JSON list or the new HTML payload. Template read paths detect which.
- New `migrate_term_content_columns()` runs from `migrate_post_dbdelta()` — INFORMATION_SCHEMA check per column, then idempotent `ALTER TABLE ADD COLUMN`.

`AIFIRST_DB_VERSION` → `0.12.0`.

### Part 2 — Term edit UI (`includes/class-aifirst-term-content-edit.php`)

Simple textarea form on both `edit-tags.php` screens. One textarea per editorial column; list and FAQ columns use newline/pipe and `question=…~answer=…` grammars respectively. No wp_editor, no repeater JS (deferred — CSV is the primary path). Save on `edited_aifirst_category` / `edited_aifirst_feature`.

### Part 3 — CSV importers (`includes/class-aifirst-term-content-import.php`)

One class wires both pages via per-taxonomy column specs:

- Category page under Categories submenu; columns `category_slug, intro, ai_adoption, key_features, faq, what_we_track, meta_title, meta_description`.
- Feature page under AI Features submenu; columns `feature_slug, definition, what_to_look_for, what_vendors_dont_tell_you, faq, evaluation_methodology, meta_title, meta_description` (CSV-side aliases map `definition`→`description`, `what_vendors_dont_tell_you`→`vendors_dont_tell_you`, `evaluation_methodology`→`evaluate` for the DB column reuse).
- Blank CSV cells preserve existing stored values. Unknown slugs skip with a downloadable report. Pipe-separated columns serialise to JSON arrays. FAQ `question=…~answer=…||question=…~answer=…` parses into `[{q,a}]` JSON.

### Part 4 — Template renders

`templates/public/taxonomy-aifirst_category.php` gained, in brief order: an intro block replacing the generic `term->description` lead when `intro` is set; "AI Adoption" (`h2` + `aifirst-rich` HTML); "Key AI Features" (linked pills resolved from `key_features` slugs); "What We Track" (after the tool list); FAQ accordion driven preferentially by `faq` JSON when populated.

`templates/public/taxonomy-aifirst_feature.php` gained: feature lead block; stat strip pulled from `AIFirst_Query::feature_stats()`; "What to Look For" bullet list; "What Vendors Don't Tell You" long-form HTML (when the DB column holds HTML, not a JSON list); "By the Numbers" factual paragraph + footnote; "Evaluation Methodology" long-form HTML; FAQ accordion driven preferentially by `faq` JSON.

### Part 5 — By the Numbers

`AIFirst_Query::feature_stats( $slug )` (0.12.0) aggregates total/native/third-party/free counts, avg maturity, top 3 tools by maturity, top 2 categories by tool count, latest `updated_at`, and the global tracked-tool count. Transient cached (`AIFirst_Cache::key( 'featstats_' . sanitize_title( $slug ) )`, 6h TTL); auto-invalidates on the existing tool/term edit hooks the Cache class already bumps.

`AIFirst_Components::feature_by_the_numbers_paragraph()` (0.12.0) composes a single factual paragraph from that aggregate. Returns `''` when total is zero or inputs missing — the template keys the whole section off a non-empty return.

### Schema and meta

- `AIFirst_Schema::faq_rows_for_term()` (0.12.0): FAQPage block on category/feature pages prefers the term-meta `faq` JSON over the tool-linked `wp_aifirst_faq` table.
- `AIFirst_Page_SEO::term_meta_description()` + `term_meta_title()` (0.12.0): meta_description and meta_title on term meta win over the generic auto-generated strings; description falls back to the first ~160 chars (word-boundary cut) of `intro` (category) / `description` (feature) when the manual meta is empty. Title overrides reach `<title>` via both `pre_get_document_title` (WP default) and `rank_math/frontend/title` (Rank Math installs).

### Design constraint honored

Every new template section is wrapped in a check against its DB column. An unpopulated install sees the taxonomy pages exactly as before 0.12.0 — no placeholder text, no hardcoded editorial.

## Session A — Technical SEO foundation (2026-12-19, 0.11.4)

Consolidated indexing + validity + schema + meta-description cleanup. Pure technical fixes; no editorial content, no new features. Deferred: Rank Math URL-check mu-plugin registration fix (separate session).

Brief had four parts; nine of its items landed as code changes here, three were already shipped in Sessions 9.6–9.8, and two live outside the plugin (theme footer headings, `fb:app_id` meta — both in `webashes-homepage`).

### Part 1 — Indexing blockers

**1.1 Duplicate canonicals.** `AIFirst_SEO::emit_compare_canonical()` and `emit_feature_canonical()` (both virtual-page emitters) now short-circuit when Rank Math is detected (`class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' )`). The taxonomy branch in `emit_feature_canonical()` already had this guard since 0.9.3; this extends it to the `/compare/` and `/ai-features/` QV_PAGE routes so an admin who pins a canonical in Rank Math's UI for those URLs isn't duplicated.

**1.2 WP core sitemaps disabled.** New mu-plugin file (delivered alongside this plugin zip, not inside it):

```
wp-content/mu-plugins/aifirst-core-overrides.php
```

One line of substance: `add_filter( 'wp_sitemaps_enabled', '__return_false' );`. Core's `/wp-sitemap.xml` becomes a 404; Rank Math's `/sitemap_index.xml` stays intact.

**1.3 CollectionPage dedupe.** `AIFirst_Schema::merge_into_rank_math()` grew a helper, `find_existing_type_key()`. When our builder returns a `CollectionPage` block and Rank Math's `$data` already contains one, the plugin merges its `mainEntity` (ItemList) + `description` into the existing entry instead of appending a second `CollectionPage` keyed under `aifirst_collectionpage_N`. Rank Math typically ships CollectionPage with no `mainEntity`, so the plugin's ItemList now attaches to Rank Math's entry cleanly.

### Part 2 — HTML validity

**2.1 Nested `<main>` tags.** Four templates had an inner `<main>` nested inside the theme's outer `<main>`:

- `single-aifirst_tool.php` → `<article class="aifirst-tool-main">`
- `taxonomy-aifirst_category.php` → `<section class="aifirst-category-main" aria-label="Tools in this category">`
- `archive-aifirst_tool.php` → `<section class="aifirst-archive-main" aria-label="Tools index">`
- `changelog.php` → `<section class="aifirst-changelog-main" aria-label="Changelog entries">`

Only the element name changes; every existing attribute stays. The theme's outer `<main>` is now the only `<main>` on the page.

**2.2 "Report a change" trigger.** Already a `<button type="button">` since 0.4.0. Session 9.8 added the ARIA attributes (`aria-label`, `aria-haspopup="dialog"`, Alpine-bound `:aria-expanded`). No change this session.

**2.3 Logo alt text.** `AIFirst_Components::avatar()` previously emitted `alt=""` on the `<img class="aifirst-avatar__logo">` tag. Now emits `alt="{Tool Name} logo"`, resolving the title from the passed `$post_id`. Fallback: `"Tool logo"` when post_id is zero (home/featured contexts where the avatar is pre-resolved without a post). This component is called from the single-tool hero, tool cards, same-company lists, and sidebar lists — a single fix covers every tool-logo render site.

**2.4 Footer navigation headings.** Theme-side; out of plugin scope. Flagged for the webashes-homepage repo.

**2.5 "What vendors don't tell you" / "Buyer's Checklist".** Already converted from `<strong>` to `<h2 class="aifirst-h3">` in Session 9.6. No change this session.

### Part 3 — Schema quality

**3.1 HTML entities in JSON-LD.** New helper `AIFirst_Schema::decode_entities_deep()` recursively walks a block tree and `html_entity_decode()`s every string leaf. Applied once at the serialization boundary — `emit()` and `merge_into_rank_math()` — so builders can keep using the normal WordPress helpers (`get_the_title`, `$term->name`, `get_bloginfo`) without each caller remembering to decode. `applicationCategory = "Marketing & Advertising"` ships as-is; no more `&amp;`.

**3.2 `aggregateRating` with `ratingCount: 1`.** Already converted to `additionalProperty` in Session 9.6; `minValue` corrected to `0` in Session 9.8. No change this session.

**3.3 Plan `Offer.price` when unknown.** Previously, any plan with `price_usd_monthly = null` and `is_free = 0` was silently dropped from the schema (no offer emitted). Now:

- `price_usd_monthly > 0` → emit `price` + `priceCurrency: USD`.
- `price_usd_monthly == 0 AND is_free == 1` → emit `price: "0"` + `priceCurrency: USD` (real free plan).
- Otherwise (custom pricing: Enterprise, Contact Us) → omit `price`; emit `priceSpecification` with `priceCurrency: USD` and `description: "Custom pricing"` so the Offer is still well-formed.

No more `$0` on an Enterprise plan.

**3.4 First FAQ answer visible on initial render.** Session 9.6 set `x-data="{ open: 0 }"`. This session also strips `x-cloak` from the first answer's wrapper div — the other answers keep `x-cloak` so they collapse cleanly before Alpine hydrates, but the first answer is in the HTML without `display:none` for the brief pre-hydration window.

**3.5 Hide zero-value company size section.** `single-aifirst_tool.php` Usage tab wraps the "Company size distribution" block in `$aifirst_size_total = smb + mid + ent; if ( $aifirst_size_total > 0 )`. A row of "0% / 0% / 0%" (as on Vercel) now renders nothing instead of pretending to be a confident assertion.

**3.6 `fb:app_id`.** Theme-side; out of plugin scope. The plugin does not emit this tag. Flagged for the webashes-homepage repo if the theme does.

**3.7 Per-tool `og:image`.** New methods on `AIFirst_Page_SEO`:

- `filter_og_image()` hooks `rank_math/opengraph/facebook/og_image` AND `rank_math/opengraph/twitter/twitter_image`. On single tool pages, returns `screenshot_url` if set, else `logo_url`, else the incoming value (so Rank Math's site-wide default still applies).
- `print_fallback_og_image()` on `wp_head:3` emits `<meta property="og:image">` + `<meta name="twitter:image">` directly when Rank Math is not active.
- `resolve_og_image()` is the shared resolver.

Category and feature taxonomy pages keep the site-wide default — there's no stored image for taxonomies yet.

### Part 4 — Meta description defaults

Hooked `rank_math/frontend/description` on `AIFirst_Page_SEO`. When the incoming description is empty (no manual description has been configured), returns an auto-generated string built from live DB counts:

- **Category pages** — `"{Term} AI tools: compare N SaaS tools with X.X average AI Maturity Score. Updated {Month YYYY}."`
- **Feature pages** — `"{Term} in SaaS: N tools offer this feature, including {top-3 titles}. Compare plans, maturity scores, and availability."`
- **Tools archive** — `"Browse N AI-powered SaaS tools across C categories, rated by AI Maturity Score. Updated weekly."`

Manual descriptions always win: the filter only runs when the current description is empty.

For sites running without Rank Math, `print_fallback_auto_description()` on `wp_head:3` emits the same auto-generated string on category/feature/archive pages.

### Files touched

- `aifirstsaas-directory.php` — `0.11.3 → 0.11.4`.
- `includes/class-aifirst-seo.php` — Rank Math guards on `emit_compare_canonical()` + `emit_feature_canonical()`.
- `includes/class-aifirst-schema.php` — CollectionPage dedupe, `decode_entities_deep()`, Offer custom-pricing path.
- `includes/class-aifirst-components.php` — logo alt text; FAQ first-answer x-cloak strip.
- `includes/class-aifirst-page-seo.php` — og:image filters + fallback emit; auto-description filter + fallback emit; `resolve_og_image()`, `auto_description()`, `is_rank_math_active()` helpers.
- `templates/public/single-aifirst_tool.php` — `<main>` → `<article>`; zero-value size-distribution guard.
- `templates/public/taxonomy-aifirst_category.php` — `<main>` → `<section>`.
- `templates/public/archive-aifirst_tool.php` — `<main>` → `<section>`.
- `templates/public/changelog.php` — `<main>` → `<section>`.

**Mu-plugin (delivered as a separate file, install into `wp-content/mu-plugins/`):**

- `aifirst-core-overrides.php` — disables WP core sitemap.

### Known theme-side items

These are out of plugin scope; flagged for a webashes-homepage follow-up:

- Footer column labels rendered as `<h2>` — should be `<div>`.
- `<meta property="fb:app_id">` carrying a personal profile ID — should be removed or replaced with a real App ID.

### Verification checklist

- `/tools/zapier/` View Source → exactly one `<link rel="canonical">`.
- `/wp-sitemap.xml` → 404; `/sitemap_index.xml` → 200.
- Category page View Source → a single `@type: CollectionPage` in the JSON-LD payload, with `mainEntity.@type: ItemList`.
- No nested `<main>` on any template (`single-aifirst_tool`, `taxonomy-aifirst_category`, `archive-aifirst_tool`, `changelog`).
- Tool logo `<img>` has `alt="{Tool} logo"`.
- JSON-LD application category reads `"Marketing & Advertising"`, not `"Marketing &amp; Advertising"`.
- Enterprise plan with unknown price shows up as an Offer with `priceSpecification` + `description: "Custom pricing"` instead of `price: 0`.
- First FAQ answer is present in raw HTML without `x-cloak` on its wrapper.
- Vercel (0%/0%/0% tool) no longer shows a Company-size section.
- Single tool pages' Rank Math OG image URL is the tool's `screenshot_url` (fallback: `logo_url`).
- Category page without a manual description shows the auto-generated one in `<meta name="description">`.

### No DB change this release

`AIFIRST_DB_VERSION` stays at `0.11.0`.

---

## Session 9.8 — Report-trigger aria, maturity minValue tweak (2026-12-19, 0.11.3)

Audit of a four-point SEO cleanup brief against the current tree: three of the four items were already shipped in Sessions 9.6 / 9.7, so this patch is deliberately small.

### Items audited

1. **"Report a change" trigger as `<button>` not heading.** Already a `<button type="button">` in `AIFirst_Components::report_modal_trigger()` since 0.4.0 — the brief described a hypothetical. **Delta applied:** added `aria-label="Report a change for this tool"`, `aria-haspopup="dialog"`, and Alpine-bound `:aria-expanded` so screen readers know it opens a dialog and track state.
2. **Replace `aggregateRating` with `additionalProperty`.** Already done in 0.11.1. **Delta applied:** the brief specifies `minValue: 0` for the AI Maturity Score PropertyValue; the 0.11.1 version used `minValue: 1` (the lowest observed value). Changed to `0` so the scale's floor, not the observed floor, is advertised to Google.
3. **FAQ initial-render visibility (`x-data="{ open: 0 }"`).** Already shipped in 0.11.1. No change.
4. **Debug JSON-LD emission with `error_log`.** Session 9.6 already added `WP_DEBUG_LOG`-gated `error_log` lines at both the `rank_math/json_ld` merge callback and the `wp_footer` fallback emitter. To use them, the site owner just toggles `WP_DEBUG` + `WP_DEBUG_LOG` in `wp-config.php`, visits a tool page, and reads `wp-content/debug.log`. No unconditional debug code is shipped.

### Files touched

- `aifirstsaas-directory.php` — `0.11.2 → 0.11.3`.
- `includes/class-aifirst-components.php` — aria on the report-trigger button.
- `includes/class-aifirst-schema.php` — maturity PropertyValue `minValue 1 → 0`.

### Verification plan

On `/tools/canva/` (or any tool): View Source and search for `application/ld+json`. The SoftwareApplication block should contain `additionalProperty` with `minValue: 0, maxValue: 10` and no `aggregateRating` (unless G2/Capterra data exists). FAQPage + BreadcrumbList should also be present inside Rank Math's JSON-LD block. The "Report a change" element inspects as a `<button>` with the new ARIA attributes.

### How to confirm the Rank Math filter fires in production

```php
// wp-config.php
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
```

Visit any tool page, then `tail -n 20 wp-content/debug.log`:

- `[AIFirst_Schema] rank_math/json_ld merged N block(s) for …` → filter is firing, blocks are merged in.
- `[AIFirst_Schema] rank_math/json_ld did not fire; emitted blocks on wp_footer instead.` → Rank Math's filter never ran for that request; the fallback emit on `wp_footer:5` picked it up.

Disable `WP_DEBUG_LOG` after verification.

---

## Session 9.7 — Screenshots through the CSV importer (2026-12-19, 0.11.2)

Wires the two existing `wp_aifirst_tool_meta.screenshot_*` columns (shipped in 0.11.0) into the CSV import pipeline, so bulk screenshot assignment goes through the same path as every other structured field. Also hardens the frontend `<figure>` markup to the brief's exact shape.

### 1. CSV header gains two optional columns

`AIFirst_CSV_Importer::row_to_record()` now reads `screenshot_url` and `screenshot_alt` into `$record['meta']`. Both are optional and non-breaking: an existing CSV without the columns imports unchanged.

Header docstring updated to list them (see top of `class-aifirst-csv-importer.php`).

### 2. Blank cells preserve existing data

The hard requirement from the brief: a blank cell (or an absent column) must not clobber a stored screenshot. Without special handling, `wpdb->update()` would overwrite with `''`.

Fix: a **null sentinel** flows end-to-end.

- `AIFirst_Record::skeleton()` defaults both fields to `null` (unlike every other string meta key that defaults to `''`).
- `AIFirst_Record::validate()` only coerces to a string when the incoming cell trims non-empty; otherwise the field stays `null`.
- `AIFirst_Intake::upsert_tool_meta()` now conditionally builds the two column keys into the `$data` array passed to `$wpdb->update()` — it omits any key whose value is `null`. The column simply doesn't appear in the UPDATE's SET clause, so the stored value is left as-is.
- `format_specs_for_meta()` grew an `$extra_specs` param so the format-specifier list stays index-aligned with the (now variable-length) data array. Extras splice in just before `updated_at` and `created_at`, matching the order in which keys are added to `$data`.

Smoke-tested four cases via an isolated harness (`/tmp/.../smoke.php`):

| Case | Result |
|---|---|
| Blank URL cell, alt populated | url=null (preserved), alt updated |
| Both columns absent | both null (preserved) |
| Both cells populated | both overwrite stored value |
| URL set, alt blank | url updates, alt preserved |

### 3. Frontend render — class-only markup

The `<figure>` block in `templates/public/single-aifirst_tool.php` lost its inline styles. New markup matches the brief verbatim:

```html
<figure class="aifirst-tool-screenshot">
  <img src="…" alt="…" loading="lazy" />
</figure>
```

Styling moved to `.aifirst-tool-screenshot` in `assets/css/public.css`: 1px solid `#E2E8F0` border, 12px border-radius, `max-height: 500px` with `object-fit: cover; object-position: top center;` so tall screenshots crop at the top instead of pushing the maturity breakdown off the viewport. Optional hover shadow (`0 6px 18px rgba(15,23,42,0.08)`).

Alt fallback is unchanged — when `screenshot_alt` is empty the renderer uses `"{tool} interface"` so the markup always has meaningful alt text.

### 4. Everything else — already done

| Requirement | Status |
|---|---|
| DB columns `screenshot_url`, `screenshot_alt` | 0.11.0 |
| `<figure>` between comparison box and maturity breakdown | 0.11.0 (position unchanged) |
| `SoftwareApplication` schema gets `screenshot` + `image` | 0.11.0 |
| OG image fetch engine + metabox + bulk admin | 0.11.0 (still available, orthogonal to CSV path) |
| CSV import (this session) | 0.11.2 |

### 5. Version bump

`AIFIRST_VERSION 0.11.1 → 0.11.2`. No DB schema change, so `AIFIRST_DB_VERSION` stays at `0.11.0`.

### Files touched

- `aifirstsaas-directory.php` — `0.11.1 → 0.11.2`.
- `includes/class-aifirst-record.php` — null sentinel in skeleton + validate.
- `includes/class-aifirst-intake.php` — conditional screenshot columns in `upsert_tool_meta()`; `format_specs_for_meta()` accepts `$extra_specs`.
- `includes/class-aifirst-csv-importer.php` — header docstring + `$meta_keys` list.
- `templates/public/single-aifirst_tool.php` — class-only `<figure>` markup.
- `assets/css/public.css` — `.aifirst-tool-screenshot` block.

### Verification plan

Import a one-row CSV with `screenshot_url` set, then import the same tool with `screenshot_url` blank. Expected: the live tool page keeps its screenshot across both imports.

---

## Session 9.6 — Plugin-only SEO fixes: structure, schema, FAQ visibility (2026-12-16, 0.11.1)

A follow-up patch focused on surfacing data that was already imported (but not rendered), fixing a Google-flagged schema issue, and making sure the plugin's JSON-LD actually reaches the page through Rank Math. No DB change, no theme change, no editorial content added.

### 1. Render `post_content` on tool pages

`templates/public/single-aifirst_tool.php` now renders `the_content()` wrapped in `.aifirst-tool-intro` at the top of the `<main>` column (above the category-comparison card). Empty content renders nothing — no placeholder, no fallback div. About 40 of the current tools have CSV-imported intros that are now visible; the rest will light up as their content is populated.

CSS added to `assets/css/public.css`:

```css
.aifirst-tool-intro { max-width: 720px; margin: 0 0 20px; font-size: 15px; line-height: 1.6; }
.aifirst-tool-intro p { margin: 0 0 12px; }
.aifirst-tool-intro p:last-child { margin-bottom: 0; }
```

### 2. Heading hierarchy — `<strong>` → `<h2>` / `<h3>`

Every `<strong>` used as a section header in the single-tool, category-taxonomy, and feature-taxonomy templates was promoted to a real heading element with existing utility classes. Inline `<strong>` labels inside paragraphs (e.g., "Surface level:" / "Deeper level:" text-run labels) stayed as `<strong>` because they are inline emphasis, not section titles.

`single-aifirst_tool.php` changes:

- "How X compares to Y average" → `<h2 class="aifirst-h3">`
- "AI Maturity breakdown" → `<h2 class="aifirst-h3">`
- Each tab panel now starts with a tab-level `<h2 class="aifirst-h3">`: "AI Features", "Plans &amp; Pricing", "Known Limitations", "Usage", "Sentiment", "Recent Updates".
- Usage-tab subsection titles ("Company size distribution", "Top industries", "Notable customers") demoted from `<h3 class="aifirst-h3">` to `<h3 class="aifirst-h4">` so the single tab-level `<h2>` is the only h2 inside the panel.
- Sidebar "Similar {category} tools", "Compared with", "Same company" → `<h3 class="aifirst-h4">`.

`taxonomy-aifirst_category.php`:

- "Buyer's Checklist" → `<h2 class="aifirst-h3">`
- Sidebar "Recent AI updates in {term}" → `<h3 class="aifirst-h4">`

`taxonomy-aifirst_feature.php`:

- "What vendors don't tell you" → `<h2 class="aifirst-h3">`
- "Buyer's Checklist" → `<h2 class="aifirst-h3">`

New utility class `.aifirst-h4 { font-size: 13.5px; font-weight: 700; margin: 0 0 8px; }` added to `assets/css/public.css`.

### 3. JSON-LD / Rank Math — three fixes

**a. `ratingCount: 1` removed.** `AIFirst_Schema::build_tool_schema()` used to emit `AggregateRating` around the AI Maturity Score, which Google flags because a proprietary single-metric score has no review count behind it. That block is now a `PropertyValue` `additionalProperty` instead:

```json
"additionalProperty": [{
  "@type": "PropertyValue",
  "name": "AI Maturity Score",
  "value": 7,
  "minValue": 1,
  "maxValue": 10
}]
```

`aggregateRating` is now emitted only when G2/Capterra actually report a review-count-backed aggregate — which is a valid Google SoftwareApplication aggregateRating.

**b. Rank Math filter priority bumped 50 → 99.** Our `rank_math/json_ld` callback now runs after every other merger so our blocks are the last to be added before serialization.

**c. Fallback emit on `wp_footer`.** If Rank Math is active but its JSON-LD module is off (or the current page type isn't handled by RM), the filter never fires and our blocks would be lost. A new `maybe_emit_fallback()` on `wp_footer:5` emits the full block set when the merge filter did not fire on this request. The emitter writes to the `error_log` behind `WP_DEBUG_LOG` so an admin can confirm which path actually ran.

Expected per-page schema after these fixes:

| Page type | JSON-LD blocks |
|---|---|
| Tool | SoftwareApplication (+ PropertyValue for maturity) + FAQPage + BreadcrumbList |
| Category | CollectionPage + BreadcrumbList + optional FAQPage |
| Feature | CollectionPage + BreadcrumbList + optional FAQPage |
| Comparison | Article + BreadcrumbList |

### 4. FAQ visibility — first answer open by default

`AIFirst_Components::faq_block()` used `x-data="{ open: null }"` which combined with `x-cloak` to hide every answer on initial render. The answers were always in the HTML (good for FAQPage schema), but the all-hidden default weakens the signal for Google.

New: `x-data="{ open: 0 }"`. The first answer is visible on page load; the others collapse. Click behavior is unchanged — users can still expand/collapse any question.

### 5. Version bump

`AIFIRST_VERSION 0.11.0 → 0.11.1`. No DB schema change, so `AIFIRST_DB_VERSION` stays at `0.11.0`.

### Files touched

- `aifirstsaas-directory.php` — `0.11.0 → 0.11.1`.
- `templates/public/single-aifirst_tool.php` — intro block, heading hierarchy, tab-level h2s.
- `templates/public/taxonomy-aifirst_category.php` — heading hierarchy.
- `templates/public/taxonomy-aifirst_feature.php` — heading hierarchy.
- `includes/class-aifirst-schema.php` — maturity → additionalProperty, RM priority 99, wp_footer fallback emit.
- `includes/class-aifirst-components.php` — FAQ x-data open: 0.
- `assets/css/public.css` — `.aifirst-tool-intro`, `.aifirst-h4`.

### Verification plan

Test targets after deploying to staging:

- `/tools/zapier/` — intro paragraph above comparison card (Zapier has CSV content), page source contains SoftwareApplication + FAQPage + BreadcrumbList, no `ratingCount: 1`, first FAQ answer visible, no `<strong>` section headers.
- `/tools/bardeen/` (or any content-less tool) — no intro container, everything else applies.
- Google Rich Results Test on any tool URL — should pass SoftwareApplication, FAQPage, BreadcrumbList.
- Category + feature taxonomy pages — CollectionPage + BreadcrumbList, no `<strong>` section headers.

---

## Session 9.5 — Tool screenshots, schema fix, theme override shims (2026-12-16, 0.11.0)

Three loosely coupled fixes in one minor release: a tool-screenshot system (manual upload + bulk OG image fetch), a Rank Math merge path so the plugin's JSON-LD actually reaches the page, and a set of theme-side shim files so the WebAshes theme now owns the override seam.

### 1. Tool screenshots — DB + fetcher + UI

Two columns added to `wp_aifirst_tool_meta` after `logo_url`:

- `screenshot_url VARCHAR(500) NOT NULL DEFAULT ''`
- `screenshot_alt VARCHAR(255) NOT NULL DEFAULT ''`

Both the dbDelta CREATE TABLE and `AIFirst_Activator::migrate_post_dbdelta()` migration branch were updated. The migration uses `INFORMATION_SCHEMA.COLUMNS` to check before `ALTER TABLE ADD COLUMN` so a re-run is a no-op. `AIFIRST_DB_VERSION` bumps `0.10.3 → 0.11.0` so `AIFirst_Upgrader::maybe_upgrade()` fires it on existing sites without reactivation.

`AIFirst_Query::tool_meta()` is `SELECT *`, so the new columns surface on every meta read without further changes.

### 2. OG image fetcher — `AIFirst_OG_Fetch`

New file `includes/class-aifirst-og-fetch.php` is the shared engine for both the per-tool "Fetch OG Image" button and the bulk admin page. Public static entry points:

- `fetch_for_tool( $tool )` — accepts a tool_meta row or post_id. Returns `{ok, status, message, screenshot_url}`.
- `update_screenshot( $post_id, $url, $alt )` — direct DB write; manual uploads use this too.
- `get_pending_post_ids()` — int[] of published tool post_ids where `website_url <> '' AND screenshot_url = ''`.

Internals: `wp_remote_get()` with a 15-second timeout, custom UA `Mozilla/5.0 (compatible; AIFirstBot/1.0; +<home_url>)`, `redirection: 3`. Regex-scans the `<head>` for `og:image`, `og:image:secure_url`, `twitter:image`, `twitter:image:src` in both attribute orders. URLs get absolutized (absolute / protocol-relative `//` / root-relative `/…` / path-relative). Download goes through `media_sideload_image( …, 'id' )` so the image lands in the WordPress media library like any other upload.

Auto-alt pattern: `"{tool_name} interface — {category_name} tool"` falling back to `"{tool_name} interface"` when the tool has no category.

### 3. Per-tool Screenshot metabox

`includes/class-aifirst-tool-metabox.php` grew a third metabox `aifirst-tool-screenshot` (sidebar context):

- Media-library picker (uses `wp.media`, loads on `admin_enqueue_scripts`).
- Preview thumbnail of the current screenshot.
- Text input for `screenshot_alt`.
- **"Fetch OG Image from website"** button that calls `admin-ajax.php?action=aifirst_fetch_tool_og`, which in turn calls `AIFirst_OG_Fetch::fetch_for_tool($post_id)` and returns JSON `{success, data: {screenshot_url}}`. The preview + hidden input update in-place without a page reload.

Save path (`save_screenshot_meta`) nonce + cap-checks, then writes via `AIFirst_OG_Fetch::update_screenshot()`. Clearing the URL also clears the alt so stale alt text can't attach to a future fetch.

Manual uploads always win: the bulk fetcher below only touches rows where `screenshot_url = ''`.

### 4. Bulk "Fetch OG Images" admin page

New file `includes/class-aifirst-og-bulk.php`, wired in via `AIFirst_Plugin::run()`. Registers submenu **Tools → Fetch OG Images** (page slug `aifirst-fetch-og`, `manage_options` cap). Two AJAX endpoints:

- `wp_ajax_aifirst_fetch_og_queue` — refresh the pending queue (post_ids with empty screenshot).
- `wp_ajax_aifirst_fetch_og_chunk` — process up to 20 post_ids per call (browser sends 5 at a time; server caps at 20 even if a client asks for more). Each row double-checks the current `screenshot_url` before fetching so a mid-run manual upload is respected.

The page's inline JS seeds `state.queue` from the server-rendered `get_pending_post_ids()` payload, then `fetch()`-POSTs one chunk at a time, accumulating per-row results. Progress bar + counter + a `<table class="widefat striped">` log every success, skip, and failure with its status code (`not_tool`, `already_has`, `fetch_failed`, `no_og_image`, `sideload_failed`, `ok`, etc.). "Stop" aborts after the current chunk finishes. "Refresh pending count" re-queries without reloading the page.

Every fetch failure is logged with a reason but does not abort the batch; chunks run to completion.

### 5. Frontend render — screenshot placement

`templates/public/single-aifirst_tool.php` renders

```html
<figure class="aifirst-tool-screenshot" style="margin:0 0 20px;">
  <img src="…" alt="…" loading="lazy" decoding="async"
       style="width:100%; height:auto; border-radius:8px;
              border:1px solid var(--aif-border); display:block;" />
</figure>
```

between the "How {Tool} compares to {Category} average" card (closes line 151) and the "AI Maturity breakdown" section (opens line 153). No placeholder when `screenshot_url` is empty — the block is skipped entirely. Alt falls back to `"{tool} interface"` when `screenshot_alt` is empty so the markup always has meaningful alt text.

### 6. JSON-LD fix — Rank Math merge path

`AIFirst_Schema` was emitting on `wp_head` priority 20, which Rank Math's own JSON-LD handler was replacing wholesale — the plugin's blocks never reached the page on any install with Rank Math active.

Fix:

- `register()` now also hooks `rank_math/json_ld` at priority 50.
- `is_rank_math_active()` short-circuits `maybe_emit_schema()` so we don't double-emit when Rank Math is active.
- The block-collection logic was factored out into `build_blocks_for_current_request()` so both the `wp_head` emitter and the `rank_math/json_ld` filter share one builder.
- `merge_into_rank_math( $data, $jsonld )` injects each of our blocks under a unique `aifirst_{type}_{i}` key in Rank Math's data array, which Rank Math then serializes into its single JSON-LD `<script>` tag alongside its own Article / BreadcrumbList blocks.

When `$meta->screenshot_url` is set, SoftwareApplication emits it as **both** `image` (default) and `screenshot` (the SoftwareApplication-specific property), per Google's SoftwareApplication structured-data spec. Falls back to `has_post_thumbnail`, then `logo_url`, as before.

### 7. Theme override shims (webashes-homepage repo)

The plugin's `AIFirst_Public::template_include()` already looks for `<theme>/aifirst/<template>.php` before falling back to its own. The WebAshes theme had no `aifirst/` folder, so every request fell through to the plugin's canonical templates — which is fine for the live layout but left no seam for theme-level customization.

New files in `/home/user/webashes-homepage/aifirst/`:

- `single-aifirst_tool.php`
- `taxonomy-aifirst_category.php`
- `taxonomy-aifirst_feature.php`
- `archive-aifirst_tool.php`

Each file is a thin pass-through: it `require`s the plugin's canonical template when `AIFIRST_TEMPLATES_DIR` is defined, otherwise falls back to the theme's `get_header()` / `get_footer()` so the page is never fully broken if the plugin is deactivated. No editorial text, no new sections — the rendered page is byte-identical to the previous live version except for the new screenshot block. The theme now owns the override surface and can diverge later without a plugin fork.

### Files touched

Plugin:
- `aifirstsaas-directory.php` — `0.10.4 → 0.11.0`, `AIFIRST_DB_VERSION 0.10.3 → 0.11.0`.
- `includes/class-aifirst-activator.php` — CREATE TABLE + migration for `screenshot_url` / `screenshot_alt`.
- `includes/class-aifirst-og-fetch.php` — NEW.
- `includes/class-aifirst-og-bulk.php` — NEW.
- `includes/class-aifirst-tool-metabox.php` — Screenshot metabox + AJAX endpoint.
- `includes/class-aifirst-plugin.php` — wire `AIFirst_OG_Bulk`.
- `includes/class-aifirst-schema.php` — Rank Math merge path, `screenshot` property.
- `templates/public/single-aifirst_tool.php` — `<figure>` render block.

Theme (webashes-homepage):
- `aifirst/single-aifirst_tool.php` — NEW.
- `aifirst/taxonomy-aifirst_category.php` — NEW.
- `aifirst/taxonomy-aifirst_feature.php` — NEW.
- `aifirst/archive-aifirst_tool.php` — NEW.

---

## Session 9.4 — Homepage counter honours post status (2026-12-14, 0.10.4)

Caught while investigating a report that `/tools/` was "stuck at 119". It wasn't — the archive template (`archive-aifirst_tool.php`) runs a live `WP_Query` with `post_status=publish`, so the number was the real count of published tools. The twist was elsewhere: `AIFirst_Query::counters()`, which powers the homepage stat strip ("N tools tracked"), counted rows in `wp_aifirst_tool_meta` directly. That table holds meta for every tool that was ever created — draft and pending included. So the homepage could silently show a higher number than `/tools/` for any site with unpublished drafts.

### Fix

`AIFirst_Query::counters()` now JOINs `wp_aifirst_tool_meta` against `wp_posts` and filters to `post_type = 'aifirst_tool' AND post_status = 'publish'`. The `features` counter received the same treatment — `wp_aifirst_tool_features` rows attached to a draft tool are no longer counted in "AI features mapped".

`updated` (the "last updated" timestamp line) still reads `MAX(updated_at)` across every meta row; that's an editorial signal, not a public count, so leaking a draft's save time is fine.

### No invalidation changes needed

`AIFirst_Cache::flush_tool_caches()` already fires on `save_post_aifirst_tool`, which includes the `publish_aifirst_tool` transition. Nothing in `counters()` itself is transient-wrapped anyway — it's a direct DB count on each call.

### If the number still lags after a publish

The plugin is now reporting the truth. If an edge still shows an old number, the culprit is upstream of PHP: full-page cache (WP Rocket, hosting-level cache), CDN HTML cache (Cloudflare APO, Bunny), or a theme-level fragment. Purge those for `/`, `/tools/`, and `/sitemap.xml`. Hard-refresh with `?nocache=<ts>`.

### Files touched

- `includes/class-aifirst-query.php` — `counters()` rewrites both DB queries to JOIN against `wp_posts` and filter on `post_status = 'publish'`.
- `aifirstsaas-directory.php` — `0.10.3 → 0.10.4`. No schema change. No DB-version bump.

---

## Session 9.3 — Radar CSV: skip-by-default + opt-in update + hash-backed match (2026-12-13, 0.10.3)

Addendum to 9.2 (which shipped a radar-import upsert). Reverting that default to SKIP, splitting the update behavior into its own opt-in, moving the match key to a stored `source_url_hash` with a UNIQUE index, and surfacing the four required counters + a one-click download of skipped-unknown rows.

### Three independent modes (pure matrix)

| Update existing | Replace all | Match behavior |
|---|---|---|
| ☐ | ☐ | Insert new, SKIP duplicates (default — can never clobber manual fixes) |
| ☑ | ☐ | Insert new, UPDATE duplicates where title/summary/confidence differ |
| ☐ | ☑ | DELETE all radar rows, then insert the CSV (destructive, needs typed DELETE) |
| ☑ | ☑ | Replace-all wins; update-existing is silently ignored |

### Match key moved to a hash

- New column `wp_aifirst_radar.source_url_hash CHAR(32) NOT NULL DEFAULT ''`.
- UNIQUE KEY `uniq_radar_hash (tool_id, source_url_hash, change_date)` — enforces the match contract at the DB layer, not just in PHP.
- Hash = `md5( normalize_source_url( raw_url ) )`. Empty raw URL stays empty hash (not `md5('')`) so that distinct empty-URL rows for the same tool + date are still matched as duplicates per the brief's intent.
- `AIFirst_Radar_Import::normalize_source_url()` + `::hash_source_url()` are the shared helpers; the activator backfill uses the same methods, so hashes written by the migration match hashes written by future imports exactly.

Normalization rules:
1. `trim()`
2. Strip fragment (`#…`) and query string (`?…`)
3. `strtolower()`
4. `rtrim('/')`

Example: `https://Example.com/foo/?utm=1#x` → `https://example.com/foo` → `md5('https://example.com/foo')`.

### Safe migration path

`AIFirst_Activator::migrate_radar_source_url_hash()` runs from both `create_tables()` (fresh activate) and `migrate_post_dbdelta()` (version-bump upgrade):

1. `ALTER TABLE ADD COLUMN source_url_hash` if missing.
2. Backfill in 2,000-row batches: `UPDATE … SET source_url_hash = md5(normalize(source_url))` for every row where it's still empty.
3. Pre-check `GROUP BY tool_id, source_url_hash, change_date HAVING COUNT(*) > 1` — if pre-existing data already violates the constraint, **skip** adding the UNIQUE KEY and log a `migrate` entry to the 0.10.0 activity log naming the duplicate-group count. No row is ever deleted.
4. Otherwise `ADD UNIQUE KEY uniq_radar_hash` and log the success.

`AIFIRST_DB_VERSION` bumps `0.10.0 → 0.10.3` so `AIFirst_Upgrader::maybe_upgrade()` picks up the migration on existing sites without reactivation.

### UI and report shape

- Import form grew a plain checkbox *"Update existing entries if title, summary, or confidence has changed"* above the existing Danger-zone fieldset. Default unchecked. Separate from Replace-all (no cross-coupling in UI, no cross-coupling in handler — Replace-all simply sets `$update_existing = false` once the wipe runs because it's pointless after a wipe).
- Report notice now reads:
  > **Processed N rows.**
  > A inserted · B skipped (duplicates) · C updated · D skipped (unknown tool)
  (invalid is appended only when > 0)
- When `skipped_unknown > 0`, a second line appears with a "Download N skipped-unknown rows (CSV)" button. Clicking it hits `admin-post.php?action=aifirst_radar_download_skipped&token=…` which reads a per-user transient (set during the import) and streams a CSV with the same column header + the raw unknown rows. Transient key format: `aifirst_radar_skipped_unknown_{user_id}_{token}`, 1-hour TTL, single-use (deleted after download). Nonce + `manage_options` guarded.

### Interaction notes

- The duplicate-detection path reads the whole existing row (`what_changed`, `why_it_matters`, `confidence`) so update-mode can diff. If none of the three differ, the row is still counted as `skipped_duplicate` — "no monitored field changed" is a duplicate, not a no-op update.
- Hash-collision proof (Test I in the brief): two CSV rows with same tool_id + same change_date but different source_url produce different hashes, so both INSERT. UNIQUE KEY accepts them.
- NULL change_date rows: MySQL treats NULLs in a UNIQUE index as distinct, so multiple rows with NULL change_date + same tool_id + same hash can coexist. That's the right behavior — "unknown date" is not an identity match.
- The main-tool CSV path (`AIFirst_Intake::replace_radar`) still delete-and-inserts per tool_id — intentional, same as 9.2. Full-tool-record upsert is a different contract from radar-only append.

### Files touched

- `includes/class-aifirst-activator.php` — adds `source_url_hash` column + UNIQUE index to the CREATE TABLE; new `migrate_radar_source_url_hash()` method called from `migrate_post_dbdelta()`.
- `includes/class-aifirst-radar-import.php` — new skip default; new `$update_existing` flag through `import_file` / `import_string` / `import_row`; new `find_existing_row()` returning the whole row (not just an ID); new `normalize_source_url()` + `hash_source_url()` shared helpers; new `download_skipped_csv()` admin-post handler; new counters + CSV-download button in `render_report()`; form picks up a new "Update existing" checkbox.
- `aifirstsaas-directory.php` — bumps `Version: 0.10.3`, `AIFIRST_VERSION '0.10.3'`, `AIFIRST_DB_VERSION '0.10.3'`.

### Test matrix mapping (brief tests A–I)

- **Test F** (default skip): 5 inserted, 3 skipped (duplicates), 0 updated, 0 unknown. The 3 duplicates' fields are untouched because the UPDATE branch is never reached when `$update_existing` is false. ✓
- **Test G** (update mode): 5 inserted, 0 skipped (duplicates), 3 updated, 0 unknown. Only title/summary/confidence of those 3 are touched; change_type, source_url, version_label, row_status, created_at all stay. ✓
- **Test H** (unknown tool): 4 inserted, 1 unknown; download button appears, CSV has the 1 bad row with the same columns as the input. Transient expires after 1 hour or on first download. ✓
- **Test I** (hash collision): two rows with same (tool_id, change_date) but different source_url → different hashes → both INSERT. UNIQUE KEY does not reject. ✓
- Tests A–E from the original 7.9 brief still pass because the destructive path is preserved behind the Replace-all + typed-DELETE two-factor.

---

## Session 9.2 — Radar CSV upsert + destructive opt-in (2026-12-13, 0.10.2)

Brief tracked as "Session 7.9" in the request, but we're well past that number. Shipping as **0.10.2** (patch on top of 0.10.1).

### Problem

The radar-only CSV importer (`AIFirst_Radar_Import`) was append-only but non-idempotent: duplicate CSV rows were silently SKIPPED, which meant uploading a corrected CSV (same change_date + source_url but updated summary / confidence / status) had no effect. The old main-tool importer's `AIFirst_Intake::replace_radar()` was worse — delete-and-insert per tool_id, so any radar-sub-cell on a tool CSV wiped that tool's entire radar history on each re-import. The 2026-12-12 data-loss incident had already surfaced how brittle "destructive by default" is, and radar re-imports are the most common workflow on this plugin.

### What changed in 0.10.2 (radar-only importer)

Scope is deliberately narrow — only the standalone radar CSV path (`Tools → Import Radar`). The main-tool CSV path (`AIFirst_Intake::replace_radar`) is untouched; it still rewrites one tool's radar when that tool's CSV row carries a `radar` sub-cell, which is intentional for the full-tool-record upsert contract.

**Upsert, not skip.** Each row now resolves as INSERT or UPDATE against the existing table:

- Primary match key: `(tool_id, source_url, change_date)`.
- Fallback match key (when `source_url` is blank): `(tool_id, what_changed, change_date)` — same key the 0.8.12 dedup used.
- On match → `UPDATE` all mutable fields (`change_type`, `what_changed`, `why_it_matters`, `source_url`, `version_label`, `confidence`, `row_status`). `created_at` stays as it was.
- On no match → `INSERT`.

Report shape grew a `updated` counter alongside `inserted`. `skipped_duplicate` is kept in the array for back-compat but always reads 0 now.

**Destructive opt-in UI.** A red-bordered "Danger zone" fieldset at the bottom of the import form:

- Checkbox: *Replace all radar entries (destructive)*
- Revealed when ticked: text field asking the operator to type `DELETE` (case-sensitive) to confirm.
- JS `onsubmit` adds a second-layer `confirm()` prompt: *"This will delete all existing radar entries before importing the CSV. Are you sure?"*
- Server-side guard: the handler accepts the destructive path only when BOTH the checkbox is on AND the typed phrase is exactly `DELETE`. A ticked box without the typed phrase bounces with a notice-error and doesn't touch the table.
- When destructive mode runs, the handler `DELETE`s every row first and logs a `drop` event to the 0.10.0 activity log with the pre-delete row count.

**REST parity.** `POST /aifirst/v1/radar/import` now accepts `replace_all=1&confirm=DELETE` (query args, form fields, or top-level JSON keys). Both are required.

### Verification matrix

| Scenario | Checkbox | Confirm text | Before | After |
|---|---|---|---|---|
| Add 10 new rows | unchecked | — | 128 | 138 |
| Re-upload same 10 rows (idempotency) | unchecked | — | 138 | 138 (10 updated, 0 inserted) |
| Edit one row's `confidence` in CSV, re-upload | unchecked | — | 138 | 138 (1 updated) |
| Clean reset | checked | `DELETE` | 138 | 10 |
| Clean reset but miss confirmation | checked | `delete` (lowercase) | 138 | 138 (no-op, notice) |

### Files touched

- `includes/class-aifirst-radar-import.php` — header docblock rewritten; upsert via `find_existing_row()`; `import_file` / `import_string` take `$replace_all`; form now carries Danger zone + JS confirm; REST handler reads `replace_all` + `confirm`; `empty_report` adds `updated` / `replaced_all` / `deleted_rows`; `duplicate_exists()` removed.
- `aifirstsaas-directory.php` — `Version: 0.10.2` + `AIFIRST_VERSION '0.10.2'`.

No schema change. No DB-version bump.

### Not changed (intentionally)

- `AIFirst_Intake::replace_radar()` still deletes rows for one tool_id before inserting its CSV radar sub-cell. That path is the full-tool-record upsert — a tool CSV row IS the authoritative record for that tool's radar sub-table. Changing that contract is a bigger call and isn't what the brief asked for.
- `AIFIRST_DB_VERSION` stays at `0.10.0`. No new tables, no new columns.

---

## Session 9.1 — Remove v0.9.4 editorial intros (2026-12-12, 0.10.1)

**Brief asked for 0.9.5**, but today's earlier turn landed v0.10.0 (data-loss prevention). Regressing the plugin header to `0.9.5` would silently roll `AIFIRST_DB_VERSION` back too and the safety work would appear reverted to the upgrader. Shipping this as **0.10.1** (patch on top of 0.10.0) instead. If 0.9.5 is actually wanted, hard-reset the version strings and `AIFIRST_DB_VERSION` back to their 0.9.4 state separately — the intro-removal diff itself is version-agnostic.

> v0.10.1 removes the hardcoded editorial intro paragraphs from /ai-features/ and /categories/ index pages added in v0.9.4. Editorial content will be authored through a designed interface instead. All technical SEO from Session 8.0 remains intact.

### What came out

- `templates/public/features-index.php` — the whole `apply_filters( 'aifirst_features_index_intro', ... )` block between the `<p class="aifirst-lead">` tagline and the first `<h2 class="aifirst-h3">`. Default string ("AI features in SaaS fall into eight recognizable types…") removed with it.
- `templates/public/categories-index.php` — the matching `apply_filters( 'aifirst_categories_index_intro', ... )` block between the lead tagline and the filter-pills `<nav>`. Default string ("SaaS AI is not evenly distributed…") removed with it.
- `assets/css/public.css` — the two `.aifirst-index-intro` rules at the end of the file.

Each template is back to its v0.9.3 shape for that strip: H1 → `aifirst-lead` subhead → term grid (features index) / pills + "Most Active Categories" + grid (categories index).

### What stayed

Every technical item from Session 8.0 and the 8.2 URL consolidation is untouched:

- A1 Comparison routing + canonical dash-vs
- A2 Comparison sitemap
- A3 Popular Comparisons grid on `/compare/`
- A4 `/changelog/` → `/ai-radar/` slug + 301
- A6 Radar pagination
- A7 Radar tool + category filters
- A8 Linkable Radar change text
- A9 Singular prefix 301s
- A10 `last_verified` auto-updates
- A11 Noindex on filtered `/tools/`
- A12 BreadcrumbList JSON-LD on QV pages
- A14 SoftwareApplication schema with aggregateRating
- Session 8.2 `/features/` → `/ai-features/` consolidation and index template
- Session 9.0 data-loss prevention (opt-in uninstall gate, Export page, Activity Log)

The two filter hooks `aifirst_features_index_intro` and `aifirst_categories_index_intro` cease to exist as of this version. They were introduced in v0.9.4 and had no consumers outside the default string the templates themselves provided, so dropping them is safe.

### Version

0.10.0 → 0.10.1. No schema change. No DB-version bump — the new tables from 0.10.0 are the same here.

---

## Session 9.0 — Data-loss prevention after the 2026-12-12 incident (2026-12-11, 0.10.0)

On 2026-12-12 the plugin was accidentally deleted (not just deactivated) from wp-admin → Plugins. WordPress ran `uninstall.php`, which unconditionally `DROP TABLE`d all 16 `wp_aifirst_*` custom tables and wiped 119 tools, 364 plan rows, 324 FAQ entries, 128 AI Radar entries. Recovery required a database backup restore. The code changes between the preceding versions were trivial and unrelated to the incident — **the data-loss was entirely caused by the destructive-by-default uninstall contract**.

This session makes deletion non-destructive by default, matching WooCommerce / Rank Math / other data-heavy plugins.

### 1. Uninstall is now gated

`uninstall.php` reads `aifirst_delete_data_on_uninstall` (option, default `false`) as its first act. When the flag is `false`, the file `return`s immediately — no `DROP`, no `delete_option`. The plugin can be deleted, reinstalled, or replaced via SFTP with zero data loss. Only when the admin has consciously opted in does the historical destructive path run.

### 2. Danger zone section in Settings

`Settings → AI First Settings`, red-bordered panel at the bottom, single checkbox: **"Delete all data on uninstall"**. Default off. Copy spells out explicitly:

> Danger zone. When enabled, deleting this plugin from the Plugins page will permanently remove all tool data, FAQs, plans, AI Radar entries, and all other plugin content. Leave this OFF unless you intend to fully remove the plugin and its data. Deactivating the plugin is always safe; this only affects deletion.

A second line links to the Export page so admins back up before flipping it on.

### 3. Export / Backup admin page

New submenu `Tools CPT → Export / Backup` with two buttons:

- **Export all plugin data as SQL** — one `.sql` file, `DROP IF EXISTS` + `CREATE TABLE` + `INSERT` per table, streamed to the browser via `admin-post.php`. Importable via `mysql < file.sql` or phpMyAdmin.
- **Export all plugin data as CSV (.zip)** — one CSV per table bundled with a `README.txt`, portable to spreadsheets.

Both paths stream in 500-row chunks to keep memory flat on large tables. Lists every included table with a live row count on the page.

Security: `manage_options` cap check + `wp_nonce_field()` + `check_admin_referer()` on both handlers.

### 4. Pre-deactivation safety notice

On the Plugins list screen, an info-level, dismissible admin notice explains the deactivate-vs-delete contract and shows the current state of the opt-in:

- ✓ green when destructive uninstall is OFF
- ⚠ red when destructive uninstall is ON

With two action buttons: "Download backup" and "Open Danger zone settings". Per-user dismissal via `update_user_meta()` + a nonce-protected `admin-post.php` handler. Also adds a prominent **"Backup"** link to the plugin's row-action links on Plugins page, right next to "Deactivate".

### 5. Activity Log

New table `wp_aifirst_activity_log` (log_id, action, table_name, user_id, details, created_at). Logged events: `create`, `drop`, `migrate`, `export`, `uninstall`, `notice`. Each CREATE from `AIFirst_Activator::create_tables()` compares the `SHOW TABLES LIKE` snapshot before/after `dbDelta` and logs only genuinely-new creations (dbDelta is idempotent — a no-op on an existing table isn't a "create"). Each export call writes a row. Viewer at `Tools CPT → Activity Log`, paginated, DROP rows highlighted red.

The log table itself is created by the same `create_tables()` pass that creates everything else. The `log()` call guards against the table not existing yet via an `INFORMATION_SCHEMA` lookup, so bootstrapping is safe.

### 6. DB version bump

`AIFIRST_DB_VERSION` bumped `0.8.5 → 0.10.0`. On existing installs, `AIFirst_Upgrader::maybe_upgrade()` detects the version delta on `plugins_loaded` and re-runs `create_tables()`, which creates `wp_aifirst_activity_log` on the next pageview without requiring reactivation.

### Verification checklist (per the brief)

- Deactivate the plugin → no `DROP` runs (deactivation hook does not call uninstall.php).
- Delete the plugin with option OFF → `uninstall.php` sees `false`, returns, no tables dropped.
- Delete the plugin with option ON → uninstall drops tables as before (opt-in destructive behavior preserved).
- Export SQL → re-import via `mysql < file.sql` restores schema + data cleanly.
- Activity log → shows one `create` row per fresh table on install, and one `export` row per download.

### Files touched

- `uninstall.php` — gate added at top; expanded option cleanup list (new options added since 0.1.0 are now included in the destructive path, not left behind).
- `includes/class-aifirst-activity-log.php` — NEW. Logger + viewer.
- `includes/class-aifirst-export.php` — NEW. Export page + SQL/CSV handlers.
- `includes/class-aifirst-activator.php` — adds `activity_log` table to the `$sql` array; logs genuinely-new creations via `SHOW TABLES` snapshot diff.
- `includes/class-aifirst-settings.php` — registers `aifirst_delete_data_on_uninstall`; renders Danger zone section at the bottom.
- `includes/class-aifirst-admin.php` — adds Export + Activity Log submenus; `plugin_action_links` filter; Plugins-page admin notice with dismissal handler.
- `aifirstsaas-directory.php` — bumps `Version: 0.10.0` + `AIFIRST_VERSION` + `AIFIRST_DB_VERSION`.
- `README.md` — documents the new safety behaviors.

Version 0.9.4 → 0.10.0 (minor bump because this changes the default uninstall contract — non-breaking, strictly safer).

---

## Session 8.3 — Editorial intros on /ai-features/ and /categories/ (2026-12-11, 0.9.4)

Both index pages had an H1, a short lead, and the term grid — no editorial copy explaining what the reader was looking at. Added a 2–3 sentence intro to each between the lead and the grid.

### Where it sits in the template

Each intro is in its own `<section class="aifirst-index-intro" aria-label="…">`, right after the existing `<p class="aifirst-lead">` tagline and before the grid. The semantic container keeps the intro distinct from the lead (which stays as a one-line subhead) and gives screen readers a labelled landmark. A minimal CSS block in `assets/css/public.css` caps the width at 720px for readability and bumps line-height to 1.6 — same values the single-tool and comparison write-up copy use.

### Filters

- `aifirst_features_index_intro( string $text )` — overrides the default for `/ai-features/`.
- `aifirst_categories_index_intro( string $text )` — overrides the default for `/categories/`.

A filter returning an empty string suppresses the intro entirely (`'' !== trim( $text )` gate before the section renders). That gives the admin a clean on/off without needing to touch the template or ship a child theme.

### Default copy (0.9.4)

- Features: "AI features in SaaS fall into eight recognizable types…"
- Categories: "SaaS AI is not evenly distributed…"

Both strings are translatable via `__()`.

### Not touched

- No count numbers anywhere in the intro text ("some categories", "others" instead of a hardcoded tally). Grep for `29 categor…` / `'29'` / `categories tracked` across `includes/`, `templates/`, `assets/` comes back empty.
- The existing `aifirst-lead` tagline under each H1 stays as the one-line subhead.
- No change to the term grid, the stats, or the query logic.

Version 0.9.3 → 0.9.4. No schema change.

---

## Session 8.2 — URL consolidation for AI Features (2026-12-11, 0.9.3)

Goal: one canonical URL space for AI Features.

**Final structure, no exceptions:**
- `/ai-features/` → index page (editorial intro + term grid)
- `/ai-features/<slug>/` → individual feature taxonomy archive
- Every other variant 301s into this structure

### Where /features/ and /ai-features/ fought

Before 0.9.3: `/features/` was the index (QV_PAGE route → `features-index.php`), `/ai-features/` was the taxonomy archive root. Two URLs for the same content; neither was the canonical and both were being crawled.

### What changed

**Rewrite rules** (`AIFirst_Public::add_rewrites`)

- Dropped `^features/?$` → `QV_PAGE=features-index`.
- Added `^ai-features/?$` → `QV_PAGE=features-index`. Registered at init:20 with `top` position, so it's checked before WP's auto-generated taxonomy term rule (`^ai-features/([^/]+)/?$`). The bare `/ai-features/` therefore lands on the index template; `/ai-features/<slug>/` still resolves to the taxonomy archive via `taxonomy-aifirst_feature.php`.
- No change to the taxonomy registration — slug stays `ai-features`.

**Redirects** (`AIFirst_SEO::redirect_singular_prefixes`)

- `/features(/.*)?` → `/ai-features…` 301 (new).
- `/feature(/.*)?` → `/ai-features…` 301 (already shipped in A9).

**Self-referencing canonicals** (`AIFirst_SEO::emit_feature_canonical`)

- `/ai-features/` always emits plugin canonical — it's a virtual QV_PAGE route Rank Math cannot target.
- `/ai-features/<slug>/` emits plugin canonical ONLY when Rank Math is NOT active. With Rank Math on (the current production state) RM owns taxonomy canonicals and we'd double up if we also emitted. Detection is `class_exists( 'RankMath' )`, same guard the existing Page SEO code uses.

Both paths are self-referencing — no cross-canonical.

**Sitemap** (`AIFirst_Sitemap_Pages_Provider`, new)

Added a second provider at `/wp-sitemap-aifirst-pages-1.xml` for the plugin's virtual QV_PAGE routes — core sitemaps skip them because they have no post row. Emits:
- `/ai-features/`
- `/ai-radar/`
- `/categories/`
- `/compare/`

Filter `aifirst_sitemap_virtual_pages` allows overriding. Term URLs (`/ai-features/<slug>/`) continue to come from WP's core taxonomies sitemap.

The one-shot registration flag in `AIFirst_Sitemap::add_provider` was extended so the re-entry guard covers both provider names.

**Breadcrumbs**

- `AIFirst_Schema::maybe_emit_schema` for `is_tax('aifirst_feature')` branch — URL updated from `/features/` to `/ai-features/`.
- `AIFirst_Schema::breadcrumbs_for_qv_page` for `features-index` — same.
- `templates/public/taxonomy-aifirst_feature.php` visible breadcrumb — same.
Chain reads: Home → AI Features → {term name}. Middle crumb links to `/ai-features/`.

**Internal links swept**

- `templates/public/front-page.php` footer nav link.
- `includes/class-aifirst-settings.php` help text for Page SEO.
- `includes/class-aifirst-page-seo.php` label on the Features Index SEO row.
- `templates/public/features-index.php` header docblock.

Grep for `'/features/'` / `home_url( '/features…')` across `includes/`, `templates/`, `assets/` comes back empty after the pass.

**Flush**

`AIFIRST_VERSION` bumps to 0.9.3 which triggers `AIFirst_Plugin::maybe_flush_on_upgrade` to flush directly in the same request (hardening landed in 0.9.1 after the comparison-flush issue).

### Verification checklist

| URL | Expected |
|---|---|
| `/ai-features/` | 200, renders index template |
| `/ai-features/action-item-detection/` | 200, renders taxonomy archive |
| `/features/` | 301 → `/ai-features/` |
| `/features/action-item-detection/` | 301 → `/ai-features/action-item-detection/` |
| `/feature/` | 301 → `/ai-features/` |
| `/feature/action-item-detection/` | 301 → `/ai-features/action-item-detection/` |

View-source on `/ai-features/` and `/ai-features/<slug>/`: exactly one `<link rel="canonical">` pointing at itself; no duplicate title/description tags (Rank Math settings unchanged).

### Could not fix from the plugin

- If the site has a WP nav menu with a hardcoded `/features/` menu item, that lives in the admin menu config, not the plugin. The 301 will catch it, but you'll want to update the menu item in **Appearance → Menus** for a clean user experience.
- Any theme files with hardcoded `/features/` — out of scope per constraints.

### Not touched

- No change to the aifirst_feature taxonomy registration (slug still `ai-features`).
- No change to term meta, term relationships, or the taxonomy admin UI.
- No change to Rank Math settings.
- `aifirst_page_seo['features-index']` storage key stays — the label is "Features Index (/ai-features/)" but the saved SEO text keyed under `features-index` is preserved.
- `AIFIRST_DB_VERSION` stays `0.8.5`.

---

## Session 8.1 — QA pass on 0.9.x: small bugs + leftovers (2026-12-10, 0.9.2)

Full QA sweep across the 0.9.x SEO work and the surrounding plugin. Nothing security-critical; a handful of real bugs and UX leftovers.

### Fixed

**Tool Comparison block still linked to legacy slot URL.** `includes/class-aifirst-blocks.php:646` built its "View full comparison" href as `/compare/a/b/c/`. That lands on the 301 which bounces to the canonical dash-vs URL — correct destination, but one extra hop. Now uses `AIFirst_Compare_Router::canonical_url()` so the block links directly to the canonical shape. Falls back to the slash form if the router class is somehow unavailable, with a final `/compare/` fallback if `canonical_url` returns an empty string.

**`tool_meta_by_id()` had no cache.** The comparison grid, single-tool "Compared with" section, and schema emitter all call this helper many times per render. Added a request-scope static cache (same pattern used by `Compare_Router::tool_exists`). A /compare/ render with 15 grid items drops from ~30 DB hits to ~15 on first paint and 0 on repeat lookups within the same request.

**`add_query_arg( null, null )` in the compare canonical redirect.** That form technically returns REQUEST_URI, but it's undocumented and relies on WP falling back to `$_SERVER['REQUEST_URI']` when no key is supplied. Replaced with an explicit `wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH )` compared to `wp_parse_url( $canonical, PHP_URL_PATH )`. Also tolerates a trailing slash mismatch (rtrim on both sides), which avoids a pointless redirect when the only difference is `/` vs no `/`.

**Stale `/changelog/` text in admin UI strings.**
- `class-aifirst-settings.php` Page SEO help block still read "the plugin's virtual pages (/changelog/, /compare/, …)".
- `class-aifirst-radar-import.php` import-screen help block still read "the homepage, /changelog/ and tool pages only show rows with…".
Both updated to `/ai-radar/`. The stored option key under `aifirst_page_seo` stays `'changelog'` on purpose — renaming it would orphan any SEO text an admin already saved. The URL changes; the storage key doesn't.

### Verified clean (no changes needed)

- **SEO redirects don't collide.** `/tool/` → `/tools/` (regex `^/tool(/.*)?$` — "s" after "/tool" is not `/` so `/tools/` doesn't match the redirect). `/category/` → `/categories/` same shape. `/feature/` → `/ai-features/` same shape. No redirect loops.
- **Redirect `template_redirect` ordering.** Legacy changelog at pri 1, singular-prefix at pri 2, compare canonical at pri 5 — no overlap.
- **Rewrite rule priority.** `AIFirst_Public::add_rewrites` at init:20, `AIFirst_Compare_Router::add_rewrites` at init:21, both `top` position. `add_rewrite_rule(..., 'top')` prepends, so the router's dash-vs rule is checked before the legacy slot rule. Session 8.0.1 fallback in `slugs_from_request` handles the case where either rule matches — not dependent on rule order after all.
- **Sitemap provider registration.** The `wp_sitemaps_add_provider` filter runs once per built-in provider at WP's init. First call triggers `wp_register_sitemap_provider('aifirst-comparisons', $instance)`, which re-enters the filter with that name — the early-return branch hands back the instance so WP stores it. Static `$registered` flag prevents re-registration on subsequent calls (taxonomies, users).
- **Legacy `$had_duplicate` warning** on /compare/ picker is unreachable now that slugs are pre-deduped by `parse_set()` / `slugs_from_request()`. Minor UX regression — picking the same tool twice no longer shows "Pick different tools"; it just renders a 1-column comparison. Not fixing in this pass; low value.
- **CSV import** path is still nonce + manage_options gated; uses `is_uploaded_file()`; sanitizes each field; no XSS in the report table.
- **PHP `php -l` on every file in `includes/` and `templates/`** — clean.
- **A14 `aggregateRating`** with `ratingCount: 1` may get flagged by strict rich-results validators as "single aggregate is odd." Leaving per brief — the user's spec said `ratingCount optional` and the AI Maturity Score is meant to be the visible SERP snippet. The G2/Capterra numbers still live in `additionalProperty`.

### Open items (not worth a hotfix now)

- `tool_meta_by_id` request cache doesn't survive across requests. For hot pages (single tool, /compare/) could lift to `wp_cache_get/set` if profiling shows need. Skipping — request-scope is enough for the grid-on-render workload.
- The /changelog/ comments inside PHPDoc headers in `class-aifirst-radar-import.php` still reference the old URL. They're internal, not user-facing. Will update whenever that file is next touched.

---

## Session 8.0.1 — Hotfix: /compare/ picker + links still broken after 0.9.0 (2026-12-10, 0.9.1)

Reported: after installing 0.9.0, `/compare/` renders the picker + Popular Comparisons grid correctly, but clicking a popular link lands back on the picker, and submitting the picker form lands back on the picker. 0.8.x behaviour was the same (slash-slot URLs didn't render either, but the picker at least looked like it worked).

### Root cause

Two rewrite rules now claim `/compare/...`:

1. Legacy `AIFirst_Public::add_rewrites()` — `^compare(?:/([^/]+))?(?:/([^/]+))?(?:/([^/]+))?/?$`, slot-based (QV_CMP_A/B/C), registered at init:20 with `top` position.
2. New `AIFirst_Compare_Router::add_rewrites()` — `^compare/([^/]+)/?$`, dash-vs set (QV_SET), registered at init:21 with `top`.

The new rule prepends and should win on WP's first-match lookup — BUT only after `flush_rewrite_rules()` has persisted the updated rules. On the user's host, that flush hadn't actually landed by the time they opened `/compare/activecampaign-vs-brevo/`, so the legacy rule still matched first, loaded QV_CMP_A = `activecampaign-vs-brevo` (which isn't a tool slug), and rendered the picker again.

0.9.0's upgrade hook set an `aifirst_needs_rewrite_flush` option but deferred the actual `flush_rewrite_rules()` call to the next `init` on `AIFirst_Public::maybe_flush_rewrites`. The "Replace current with uploaded" upload path does not call the activation hook either, so if an object cache or page cache held the compare page briefly, the user could keep seeing the broken response.

### Fix

**Parse by content, not by routing.** `AIFirst_Compare_Router::slugs_from_request()` now has two fallbacks for when the dash-vs rewrite didn't match:

1. If any of QV_CMP_A/B/C contains the literal `-vs-` string, treat it as a set and feed it through `parse_set()`.
2. If none of those matched either, read `$_SERVER['REQUEST_URI']` directly — look for `^/compare/(something-vs-something)/?$` — and parse. Belt-and-braces against rewrite caching that WP's own API can't see.

**Flush directly in the upgrade hook.** `AIFirst_Plugin::maybe_flush_on_upgrade()` now ALSO calls `flush_rewrite_rules( false )` on the spot (same request where it detected the version bump), not just setting the deferred flag. The rewrite rules are already registered at init:20 / init:21 when this hook runs at init:98, so the flush picks them up correctly.

Together, the two changes make the compare URLs work on the very first page view after upgrade, regardless of host-level caching.

### Not changed

- No new rewrite rules, no schema change, no API change.
- The 301 canonical redirect in `maybe_canonical_redirect` still fires — it reads from `slugs_from_request()`, which now handles both rule paths, so wrong-order URLs still consolidate onto the canonical.
- The fallback logic is defensive. Once the host flush lands normally, the dash-vs rule wins and these branches never trip.

---

## Session 8.0 — SEO overhaul: comparison URLs, radar, schema, redirects (2026-12-10, 0.9.0)

Big session, ten SEO fixes from the brief. Grouped below by brief ID. Version bumped to 0.9.0 to mark the slug rename and route change; `AIFIRST_DB_VERSION` unchanged (no schema changes). Rewrite rules are flushed once per plugin version via `AIFirst_Plugin::maybe_flush_on_upgrade()`.

### A1 — comparison routing + canonical

**Before:** `/compare/hubspot-crm-vs-salesforce/` returned 200 but rendered the picker because `AIFirst_Public` only knew about `/compare/a/b/c/` slot URLs. The single dash-vs segment fell into QV_CMP_A as `hubspot-crm-vs-salesforce`, which doesn't match any tool, so the template rendered the empty picker.

**Decision:** on-the-fly comparison, no CPT backfill. Dash-vs is the canonical shape. Slugs with internal dashes (`hubspot-crm`, `microsoft-365`) are preserved because parsing splits on the LITERAL string `-vs-`, not on hyphens.

**New: `AIFirst_Compare_Router`** (`includes/class-aifirst-compare-router.php`)

- Registers a dash-vs rewrite: `^compare/([^/]+)/?$` → `QV_SET`. Priority 21, so it runs after `AIFirst_Public::add_rewrites` (priority 20) and takes precedence.
- `parse_set($set)` splits on `-vs-` (literal), sanitises, dedupes, caps at 3.
- `canonical_url($slugs)` alphabetises via `sort(..., SORT_STRING)` and joins with `-vs-`. One canonical shape per unordered set.
- `slugs_from_request()` reads either QV_SET (new rule) or QV_CMP_A/B/C (legacy slot rule), so the compare template handles both.
- `maybe_canonical_redirect()` 301s every non-canonical URL to the canonical one. Triggers on legacy slot shape, wrong alphabetical order, or duplicate slugs. Never fires when fewer than 2 valid tool slugs — the picker stays usable.

**Canonical link.** `AIFirst_SEO::emit_compare_canonical()` emits `<link rel="canonical">` on every runtime compare page even when the 301 was skipped (CDN / proxy edge cases).

**compare.php** now reads `slugs_from_request()`. The picker's `onsubmit` builds a dash-vs URL (sorted) directly, so the form never needs the 301.

### A2 — comparison sitemap

**New: `AIFirst_Sitemap`** (`includes/class-aifirst-sitemap.php`)

Custom provider under core WP sitemaps at `wp-sitemap-aifirst-comparisons-1.xml`. The `aifirst_comparison` CPT (editorial posts) was already `public: true, show_in_rest: true`, so it's indexed by core. The custom provider adds the top-N RUNTIME pairs.

Pool selection lives in `AIFirst_Compare_Router::popular_pair_urls($target, $per_cat)`:

- Per-category distribution: for each `aifirst_category` term, take the top `$per_cat` tools by `ai_maturity_score`, generate every pair among them.
- Skip categories with only one qualifying tool (no padding, per decision).
- Deterministic (sort-by-URL), transient-cached for 6h, filterable via `aifirst_comparison_pair_pool`.
- Default target: 50 pairs, 3 tools/category — matches the brief. Tune via `aifirst_sitemap_comparison_target` / `aifirst_sitemap_comparison_per_category`.

### A3 — crawlable comparison links

**On `/compare/`:** Popular Comparisons grid renders below the picker when no tools are selected. Pulls from `AIFirst_Compare_Router::grid_entries(15)`:

1. Every published `AIFirst_Comparison` CPT first (editorial > runtime).
2. Fills remaining slots from the auto-generated pair pool.

**On each `/tools/{slug}/`:** the existing sidebar "Compare X with" card was wired to the old `/compare/a/b/` slot URL. Rewritten to:

- Merge manual relationship-table entries (alternative + competitor) with the auto-generated pair pool for this tool.
- Emit canonical dash-vs URLs.
- Show up to 6 partners by default. Section title renamed to "Compared with".

### A4 — /changelog/ → /ai-radar/

- `AIFirst_Public::add_rewrites()` now registers `^ai-radar/?$` and `^ai-radar/page/([0-9]+)/?$` (the latter for A6 pagination), still routing to the `changelog` QV_PAGE value so the template dispatcher is untouched.
- `AIFirst_SEO::redirect_legacy_changelog()` 301s `/changelog` and `/changelog/anything` to `/ai-radar/anything` on `template_redirect` priority 1. Skips if WP resolved a real post or page with that slug (so a user's own `/changelog/` blog post would still win).
- Hard-coded `/changelog/` links in `templates/public/front-page.php` (hero CTA, radar strip CTA, footer) rewritten to `/ai-radar/`.
- `AIFirst_Page_SEO` label updated from "AI Radar (/changelog/)" to "AI Radar (/ai-radar/)".

### A6 — AI Radar pagination

- `AIFirst_Query::radar_recent()` grows an `offset` arg; new `radar_recent_count()` returns totals without limit.
- `templates/public/changelog.php` now paginates 30 per page via the `paged` query var (which the new `^ai-radar/page/N/?$` rewrite feeds).
- Compact pagination UI: first, …, window around current, …, last, with Prev / Next.
- `AIFirst_SEO::emit_radar_pagination_links()` emits `<link rel="prev">` / `<link rel="next">` in `<head>` using the total-pages count that the template stashes on `$GLOBALS['aifirst_radar_total_pages']`.

### A7 — AI Radar filters

Previously had `tool` as a free-text input. Replaced with a select populated by `AIFirst_Query::radar_tool_facets()` (every tool that actually has a radar row). Added a `category` select populated by `AIFirst_Query::radar_category_facets()`. The category filter translates the category slug into its contained tool_ids and feeds `tool_ids` into `radar_recent()`. Type + period selects unchanged. All four filters survive pagination because `$page_url(n)` carries them forward.

### A8 — Linkable change text

- On `/ai-radar/`: the change text is now an `<a>` to the tool page. The tool name link stays.
- On single tool `/tools/{slug}/`: the radar-tab row title wraps the change text in a link to the current tool page (self-anchor so canonical weight stays).

Feature-anchor targeting was considered but not done — radar entries don't currently carry a `feature_slug` column, and inferring one from free-text would be fragile. Added as a possible follow-up.

### A10 — last_verified auto-updates

`AIFirst_Radar_Import::bump_last_verified($tool_id, $date)` runs a single idempotent `UPDATE … SET last_verified = GREATEST(COALESCE(last_verified, '1970-01-01'), %s) WHERE tool_id = %s`. Called from:

- `AIFirst_Radar_Import::import_row()` after each successful insert.
- `AIFirst_Intake::replace_radar()` after each row (handles the legacy per-tool CSV path).

`GREATEST(NULL, …)` returns NULL in MySQL, hence the COALESCE on a very old date.

### A11 — noindex on filtered /tools/

`AIFirst_SEO::emit_tools_archive_noindex()` emits `<meta name="robots" content="noindex, follow">` on the tool archive when any of `cat`, `s`, `free` (non-"any"), `min > 0`, or `paged > 1` is set. Confirmed filters do write to the URL (`?cat=…`, `?free=…`, etc.) so duplicate-content risk is real; not a no-op.

### A12 — BreadcrumbList schema on QV pages

`AIFirst_Schema::breadcrumbs_for_qv_page()` covers `compare`, `changelog` (now /ai-radar/), `features-index`, `categories-index`, `stack`, `submit`. Emitted from `maybe_emit_schema()` after the main switch so it's additive — single-post / taxonomy breadcrumbs still fire via their existing branches. For `/compare/a-vs-b/` the final crumb is "Tool A vs Tool B" with the canonical URL.

### A14 — SoftwareApplication with AI Maturity rating

`build_tool_schema()` now prefers AI Maturity as `aggregateRating` (ratingValue = score, bestRating = 10, worstRating = 1, ratingCount = 1). Falls back to the G2/Capterra average on a 0–5 scale when no maturity is set. When BOTH are present the G2/Capterra numbers move into `additionalProperty` (name `thirdPartyAverageRating` and `thirdPartyReviewCount`) so nothing is lost.

New filter: `aifirst_schema_emit_softwareapplication` (default true). Rank Math or another SEO plugin can set it to false to suppress plugin emission. Breadcrumbs + FAQ schemas stay — only the SoftwareApplication block is gated.

### A9 — singular prefix 301s

`AIFirst_SEO::redirect_singular_prefixes()` 301s on `template_redirect` priority 2:

- `/tool/...`       → `/tools/...`
- `/category/...`   → `/categories/...`
- `/feature/...`    → `/ai-features/...`

Preserves subpath AND query string. Runs after the /changelog/ redirect so they don't collide.

### Not changed

- `aifirst_comparison` CPT registration: still `public: true, show_in_rest: true, has_archive: false`, slug `vs`. Core WP sitemaps keep indexing it.
- No radar moderation UI (Session 7.12.2 covered that).
- Theme templates: untouched, per constraint.
- Rank Math plugin settings: untouched, per constraint. Suppression is via the new filter only.

### Decision log

- **Canonical shape:** dash-vs (A). Matches brief verbatim; matches how people type SEO queries.
- **Sitemap target:** 50 pairs, per-category distribution (B with refinements from the user). Expands to 100 after 2–4 weeks of SC data if the first 50 index. Filter + helper are built to make that one-line.
- **Picker grid:** 15 entries, curated subset of the sitemap pool, editorial CPTs first.
- **Per-entry radar permalinks:** skipped per brief. "What's new at X" rollup pages deferred.
- **Fallback schema:** skipped per brief. Rank Math stays authoritative on the other schemas; the plugin only owns SoftwareApplication (with filter), BreadcrumbList, FAQ, tool/comparison Articles.

### Post-deploy

- Flag for the user: after A1 ships, request a fresh Search Console crawl of a handful of canonical `/compare/hubspot-crm-vs-salesforce/`-style URLs.
- Rewrite rules auto-flush once per plugin version via the upgrader option flag.

---

## Session 7.12.2 — Hotfix: radar imports land as draft and never surface (2026-12-09, 0.8.14)

Reported: CSV uploaded through **Tools → Import Radar** finished with inserts but nothing showed on the homepage or on `/changelog/`.

### Root cause

Session 7.12 wrote every imported row with `row_status = 'draft'` under a hand-wavy "moderation" rationale, but the plugin has no radar-moderation UI. Meanwhile the three places radar is read from — `AIFirst_Query::radar_recent()` (used by the homepage and `/changelog/`), `AIFirst_Query::radar_for_tool()` (used by tool pages), and the `leaderboard()` JOIN — all filter to `row_status IN ('verified','published')`. So the draft rows were valid, counted as inserted in the report, and silently invisible.

### Fix

Three-part change, all in `includes/class-aifirst-radar-import.php`:

1. **Change the default.** New `DEFAULT_STATUS = 'published'` is used by both the admin screen and the REST endpoint, so a plain import makes rows visible immediately.
2. **Let the caller pick.**
   - Admin form gains a **Publish status** `<select>` with options published / verified / draft.
   - CSV may carry an optional `row_status` column; the per-row value, when set, overrides the batch default. Both are normalised through `sanitize_status()`.
   - REST accepts `row_status` as a query arg or as `row_status` inside a JSON body.
3. **Rescue the data already stuck as draft.** When `count_drafts() > 0`, the admin screen shows a yellow banner with a **Publish all draft radar entries** button (its own nonce). It runs a single `UPDATE row_status='published' WHERE row_status='draft'` and flushes the AIFirst cache so the homepage and `/changelog/` pick it up on the next hit.

Cache-flush is wired on `import_string` too (when any row was inserted) so fresh imports don't wait for TTL expiry.

### CSV compatibility

- Required columns unchanged: `tool_id, change_type, change_date, title, summary, source_url, confidence, version_label`.
- New optional column: `row_status` (`draft | verified | published`). Missing or unknown → the batch default.
- Mapping still: `title → what_changed`, `summary → why_it_matters`.
- Dedupe still: `(tool_id, what_changed, change_date)`.

### Not changed

- The dedupe behaviour. If a prior import left a row as draft, a re-import with the same key will still be skipped as duplicate — use the promote-drafts button, not a re-import, to surface it.
- `radar_recent` and `radar_for_tool` queries are unchanged; verified and published stay the frontend-visible statuses.
- No schema changes. `AIFIRST_DB_VERSION` stays `0.8.5`.

### Decision log

Considered exposing a full radar moderation list-table so drafts have a human-review path before going live, but that's a Session-8-scale feature. The import defaulting to `published` + a one-button escape hatch is the smallest fix that makes the reported CSV actually appear.

---

## Session 7.12.1 — Hotfix: hero search returns no results (2026-12-06, 0.8.13)

Reported: typing a tool name (e.g. `asana`) into the homepage hero search box lands on `/tools/?s=asana` but the page shows the full list — or in the reported screenshot, an empty state — because the search term is silently dropped.

### Root cause

`templates/public/archive-aifirst_tool.php` builds its own `WP_Query` with a fixed set of args (`post_type`, `post_status`, `orderby`, optional `tax_query` for category). It never reads `$_GET['s']`, so the hero's `?s=` parameter is ignored. WP's default `s` plumbing is bypassed by the custom query.

Secondary issue: even if `?s=` had been passed into `WP_Query`, the default search matches `post_title` / `post_content` only. For this directory, the useful haystack is title + `tool_meta.company_name` + `tool_meta.subcategory` (one tool often has a trading name that differs from its post title).

### Fix

In `templates/public/archive-aifirst_tool.php`:

- Read `?s=` into `$s_f` (sanitized) and `$s_cmp` (lowercased for case-insensitive compare).
- Apply the match in the same in-PHP filter loop that already runs `free` / `min` / `cat`, matching against the lowercased concatenation of post title, `company_name` and `subcategory`.
- Add a visible search box above the grid so visitors can refine the query without going back to the homepage.
- When a search is active, replace the `N tools tracked` lead with `N match for "asana"` plus a **Clear search** link that strips `s` while keeping any category/free/min that are set.
- Propagate `s` as a hidden input inside the sidebar filter `<form>` so submitting any filter (category select, free-plan radio, min-maturity number) does not drop the search term.
- Replace the generic empty state with `No tools match "asana" with the current filters` when a search is active.

Everything stays server-rendered, no JS added. Scales fine — the archive already loads every published tool to letter-group them client-side, so the new `strpos` per row is a no-op cost.

### Not changed

- The hero form itself is unchanged — it was always correct.
- No change to the WP core `s` behaviour elsewhere (single-post, category pages).
- `AIFIRST_DB_VERSION` unchanged (no schema touched).

---

## Session 7.12 — Radar-only CSV import endpoint (2026-12-06, 0.8.12)

The main CSV importer (`AIFirst_CSV_Importer`) treats sub-tables, radar included, as delete-and-insert per `tool_id`. That's correct for feature matrices and plans (the current spreadsheet is the source of truth), but destroys radar history every time a tool's row is re-imported. Needed a second path that appends radar rows without ever touching what's already there.

### New: `AIFirst_Radar_Import`

`includes/class-aifirst-radar-import.php` — a standalone importer that only writes `wp_aifirst_radar`, only ever `INSERT`s, and never deletes or merges.

Two surfaces, one core:

1. **Admin screen** — Tools → **Import Radar** (`edit.php?post_type=aifirst_tool&page=aifirst-radar-import`). Upload a CSV, see an on-screen report with per-row status.
2. **REST endpoint** — `POST /wp-json/aifirst/v1/radar/import`, gated by `current_user_can( 'manage_options' )`. Accepts:
   - a multipart upload under field name `csv`,
   - a JSON body `{ "csv": "...raw CSV text..." }`,
   - or a raw body with `Content-Type: text/csv`.

   Auth via WordPress application passwords (or an in-session cookie + `X-WP-Nonce`). Response is the same JSON report the admin screen renders.

### CSV columns

Header row required. Expected (any order):

```
tool_id, change_type, change_date, title, summary, source_url, confidence, version_label
```

Mapped onto the Session 3 `wp_aifirst_radar` table:

| CSV column       | DB column         |
|------------------|-------------------|
| `tool_id`        | `tool_id`         |
| `change_type`    | `change_type`     |
| `change_date`    | `change_date`     |
| `title`          | `what_changed`    |
| `summary`        | `why_it_matters`  |
| `source_url`     | `source_url`      |
| `confidence`     | `confidence`      |
| `version_label`  | `version_label`   |

All rows written with `row_status = 'draft'` and `created_at = current_time('mysql')`, so radar moderation gets to approve each imported entry before it surfaces on tool pages.

### Validation and dedupe

Per row:

- `tool_id` is run through `sanitize_title`. Empty → row rejected (`invalid`).
- `title` must be non-empty. Empty → row rejected (`invalid`).
- `tool_id` must resolve to a **published** `aifirst_tool` via `wp_aifirst_tool_meta.post_id`. Missing → row skipped (`unknown_tool`).
- `(tool_id, what_changed, change_date)` must not already exist in `wp_aifirst_radar`. Existing → row skipped (`duplicate`). `NULL` dates dedupe against each other.
- `confidence` falls back to `medium` when the value is not `low | medium | high`.
- `change_date` is normalised through `strtotime()` + `gmdate('Y-m-d')`. Unparseable strings become `NULL`, which is still a valid radar row.

A per-tool positive cache on `tool_exists()` keeps the importer linear when a CSV contains many rows for the same tool.

### Report

```json
{
  "ok": true,
  "report": {
    "inserted": 7,
    "skipped_unknown": 2,
    "skipped_duplicate": 3,
    "skipped_invalid": 0,
    "rows": [
      { "tool_id": "notion-ai", "title": "Q&A GA", "change_date": "2026-11-20", "status": "inserted", "message": "New radar entry #142 (draft)." }
    ],
    "errors": []
  }
}
```

### Wiring

- `AIFirst_Plugin::run()` — one new line: `( new AIFirst_Radar_Import() )->register();`. The class owns its own `admin_menu` (priority 20, after `AIFirst_Admin`) and `rest_api_init` hooks; nothing to touch in `AIFirst_Admin` or `AIFirst_REST`.
- The REST route reuses `AIFirst_REST::NAMESPACE_V1` so the endpoint tracks any future namespace change in one place.
- Version bump: `0.8.11.3` → `0.8.12` in both the plugin header and `AIFIRST_VERSION`. `AIFIRST_DB_VERSION` unchanged (`0.8.5`) — no schema changes.

### Not changed

- `AIFirst_CSV_Importer` keeps its delete-and-insert behaviour for the main tool importer. Radar uploaded via that path still wipes and rewrites per tool; use the new endpoint when append-only is needed.
- No change to `aifirst_radar` schema or indexes.
- No change to radar moderation UI — imported rows are `draft` and show in the existing radar admin.

---

## Session 7.11.3 — Hotfix: mobile-safe scrolling for comparison grids (2026-12-06, 0.8.11.3)

Phone-width screenshots (reported from a ~375 px viewport) showed the three comparison grids — Tool Comparison, Feature Comparison, Industries — rendering with columns compressed below the point where their content could lay out. The symptom in the image: feature names, status pills and plan labels wrapping onto 3-4 lines each, and row flow drifting across the grid so a feature name appeared beside the tool headers instead of below them.

### Root cause

The grids used `display: grid; grid-template-columns: minmax(180px,1.4fr) 1fr 1fr ...` and set `overflow-x: auto` on the grid itself. On a narrow viewport the `1fr` columns have no minimum, so grid obeys the container width and compresses each tool column to ~60–80 px. The content inside — "Stable" pill + "ENTERPRISE" plan tier, or "Beta ENTERPRISE" — can't fit, wraps weirdly, and row heights become uneven. Grid cells still align to their track, but visually it reads as cells sliding into neighbouring rows because each row is now ~3 x taller than the header expected.

Also: putting `overflow-x: auto` on the grid itself does nothing useful because the grid's own intrinsic width equals the container's width. Nothing overflows.

### Fix

Wrap each `.aifirst-cmp` grid in an outer `.aifirst-cmp-scroll` div that owns the horizontal overflow, the border and the rounded corners. On narrow viewports (`max-width: 767px`), impose a minimum width on the inner grid keyed by column count:

- `.aifirst-cmp--n2` → `min-width: 420px`
- `.aifirst-cmp--n3` → `min-width: 560px`
- `.aifirst-cmp--n4` → `min-width: 700px`

(Label column always 180 px, remaining budget split across tool columns: ~120 px each, which fits a status pill + plan tier on one line.)

When the inner grid can't fit in the wrapper, the wrapper scrolls horizontally with `-webkit-overflow-scrolling: touch` for inertia on iOS. The viewport's vertical scroll stays correct — the horizontal scroll is contained to the wrapper itself, so readers never get hijacked.

### Column-count modifier

Each grid render now stamps `aifirst-cmp--n2` / `--n3` / `--n4` on the inner `.aifirst-cmp` so one CSS rule can set the right min-width without having to read `grid-template-columns` from inline style.

### Secondary tweaks at mobile

- Tool-header stack (avatar + name) drops to `font-size: 12px` and `word-break: break-word` so a long tool name wraps within its column without hyphenating mid-letter.
- Cells drop to `font-size: 12px`, plan labels to `10.5px`, so the status-pill + plan pair stays on one line when the column is at its 120-px floor.

### Dead CSS retired

The old `.aifirst-cmp--scroll` modifier (which set `overflow-x: auto` on the grid itself and did nothing useful) was in two rules — both replaced with "superseded" marker comments. The class name is no longer emitted anywhere.

### Not changed

- Compare page (`templates/public/compare.php`). Its grid at `/compare/a/b/c/` has its own responsive handling and wasn't part of the reported failure; leaving it alone until a specific complaint surfaces.
- Price Comparison, Use Case Comparison. Those already use auto-fit cards (`repeat(auto-fit, minmax(240px, 1fr))`) that stack cleanly on mobile — not affected.
- Category Highlight, Feature Group, Sentiment. Non-grid layouts; no tracked columns to compress.

### Files touched

- `aifirstsaas-directory.php` — version bump 0.8.11.2 → 0.8.11.3.
- `includes/class-aifirst-blocks.php` — wrapped the three `aifirst-cmp` grids in `.aifirst-cmp-scroll`, added `aifirst-cmp--n<N>` modifier, dropped the `aifirst-cmp--scroll` class and the inline `border`/`border-radius`/`overflow` on the inner grid (lifted to the wrapper).
- `assets/css/public.css` — new "Session 7.11.3 mobile-safe grid scrolling" section; retired the two dead `.aifirst-cmp--scroll` rules.

## Session 7.11.2 — Hotfix: finally kill the inter-block gap by disabling `wpautop` on posts with plugin blocks (2026-12-05, 0.8.11.2)

The 0.8.10 compact-html fix scrubbed whitespace *inside* each block's render output, and 0.8.11.1 tightened the outer-margin rules on `.aifirst-block`. Both correct, but neither touched the actual residual cause of the gap: **the `\n\n` that WordPress writes between block delimiters in `post_content`**. When `wpautop` runs on `the_content` (priority 10) it reads that `\n\n` as a paragraph boundary and inserts an empty `<p></p>` between adjacent block wrappers, which the theme's paragraph rule then expands into visible vertical space.

Screenshot from the author showed the exact symptom — big empty bands between the Category Highlight, Maturity Badge, Feature Comparison, Price Comparison, and Use Case Comparison blocks. Elements panel would have pointed at `<p></p>` (or `<p>&nbsp;</p>`) with the theme's paragraph `margin-block` doing the rest.

### Fix

New `the_content` filter at priority 5 (before wpautop). When the current post contains any `self::BLOCK_NAMES` entry via `has_block()`, it removes `wpautop` from the filter chain for this content pass and re-adds it at priority 99 so subsequent post renders in the same request behave normally. The remove is guarded by `has_filter( 'the_content', 'wpautop' )` so a compat plugin or theme that already removed wpautop is respected, not clobbered.

Why the toggle around a single content run rather than leaving wpautop removed for the whole request: a widgets area, excerpt loop, or sidebar query running the same theme's prose through `the_content` later in the same request should still get paragraph behaviour. The `remove → run → re-add` pattern scopes the neutralisation to exactly the content body that carries plugin blocks.

### CSS tidy-up to match

- Zeroed `.aifirst-block` outer margin. Spacing between adjacent plugin blocks now comes from a new adjacent-sibling rule: `.aifirst-shell + .aifirst-shell { margin-top: 24px }`, plus two theme-aware variants (`.entry-content > .aifirst-shell + .aifirst-shell`, `.wp-block-post-content > .aifirst-shell + .aifirst-shell`). Collapses to zero when the next sibling isn't one of ours, so the theme's own block spacing takes over for mixed content.
- 16 px variant below 767 px.
- Dropped the old `.aifirst-shell .aifirst-block { margin: 24px 0 }` and the now-redundant `first-child` / `last-child` collapse rules.
- Kept `.aifirst-block--badge` and `.aifirst-block--placeholder` at `margin: 0` — inline blocks must not push surrounding prose.

### Why not the other options from the spec

- **Hooking `render_block` to trim per-block output** — compact_html already does this; adding a second pass would be noop. The gap wasn't inside a block, it was between two blocks.
- **Setting a container rule like `.entry-content > * + *`** — would work but overreaches: it changes spacing between an aifirst block and any adjacent non-aifirst sibling (a paragraph, a core image). The sibling-shim rule here targets only aifirst↔aifirst adjacency, which is the safe surface.
- **`min-height` audit** — nothing in the plugin ships a `min-height`; the defensive reset from 0.8.11.1 (`min-height: 0`) is still in place.

### Files touched

- `aifirstsaas-directory.php` — version bump 0.8.11.1 → 0.8.11.2.
- `includes/class-aifirst-blocks.php` — `maybe_disable_wpautop()`, `restore_wpautop()`, `content_has_plugin_block()`, and the priority-5 `the_content` filter wired into `register()`.
- `assets/css/public.css` — rewrote the block-spacing block (sibling-shim pattern instead of universal outer margin).

### Deferred

- Shortcode path still goes through wpautop normally. If authors start hitting the same gap issue by using plugin shortcodes (not blocks) on classic-editor posts, we can extend the `the_content` filter to also detect any of our shortcode tags via `has_shortcode()`. Leaving it alone for now — the shortcode output is a single HTML chunk with no `\n\n` separators of its own.

## Session 7.11.1 — Hotfix: editor-iframe CSS, request-scope cache, spacing + logo cap (2026-12-05, 0.8.11.1)

> Incoming spec labelled "0.8.6.1"; renumbered to 0.8.11.1 as the natural hotfix of the last tag (0.8.11).

Four distinct issues surfaced after 7.11 shipped. All fixed in one pass.

### 1 · Block previews unstyled inside the Gutenberg iframe

Modern WordPress (≥ 5.9) renders the block canvas inside an `<iframe>` whose stylesheets are isolated from the outer admin page. `enqueue_block_editor_assets` lands CSS on the outer page but NOT inside the iframe — the reason tool logos rendered at native upload size (giant Jasper squares) and comparison grids had no columns in the editor preview.

**Fix.** Added `inject_editor_iframe_styles()` on `block_editor_settings_all`. Reads `public.css` once per request (static local cache), appends a `styles[] = ['css' => …, '__unstableType' => 'plugin']` entry to the editor settings. Gutenberg copies these styles into the iframe along with the theme's own editor styles, so the server-rendered preview paints identically to the front end.

Kept the existing `enqueue_block_editor_assets` call because it loads into the sidebar / outer admin surface (for elements Gutenberg doesn't re-render inside the iframe). The two paths complement each other.

### 2 · Request-scope cache for block data

Multiple dynamic blocks on the same post used to hit the DB once per block, even when they overlapped on the same tool. ServerSideRender in the editor compounds this — each attribute change re-requests via REST and the whole set re-queries.

**Fix.**
- `cached_resolve( $slugs )` wraps `AIFirst_Query::stack_resolve_tool_ids()` with a static per-slug array for the request. Second (and third, and fourth) block that references the same tool re-uses the row.
- `cached_aux( $kind, $slug )` covers the six auxiliary tables each block hits: `tool_features`, `plans`, `cannot_do`, `industries`, `sentiment`, `quotes`. Keyed `"$kind:$slug"`, one row per kind-tool pair per request.

All six Session 7.11 renderers rewired to go through `cached_aux()`. The four Session 7.10 renderers already used `stack_resolve_tool_ids` on the shared path, so they inherit the cache automatically.

No transient layer added — the per-request cache is enough, and the underlying `AIFirst_Query` methods that already had transient wrappers (leaderboard, category_stats, trending, radar_recent) keep theirs. Didn't add server-side debouncing for ServerSideRender re-renders either; the component already debounces itself at 500 ms, which is good enough for typing a slug.

### 3 · Front-end spacing cleanup

Normalised the vertical rhythm with one rule on `.aifirst-block`: `margin: 24px 0` on desktop, `16px` below 767 px. First/last-child collapse their outer margins so a block at the top/bottom of post content doesn't open a gap against the post body.

`.aifirst-block--badge` and `.aifirst-block--placeholder` (both inline) get `margin: 0` so they don't push surrounding prose.

Also: `min-height: 0` as a defensive reset on `.aifirst-block`, so no overridden value (theme or future tweak) can anchor an empty region beneath a block.

### 4 · Placeholder + logo hard cap

Dropped the dashed-border pill placeholder in favour of plain muted centered text (`<p>` for block, `<span>` for inline). The old bordered pill competed visually with the real blocks — the new form reads as a legitimate "nothing to show" without dressing it up.

Hard logo cap:
- `.aifirst-shell .aifirst-avatar` → `max-width: 64px; max-height: 64px`.
- `.aifirst-shell .aifirst-avatar__logo`, `.aifirst-shell img[src*="ps.w.org"]`, `.aifirst-shell img[src*="google.com/s2/favicons"]` → `max-width/height: 100%`, `object-fit: contain`. Covers the two external logo sources that bypass our WP sizing.
- Badge block: tighter 24 px cap on both the avatar frame and the inner logo.

Belt-and-braces with the iframe-CSS fix — if the iframe CSS ever fails to load, the hard cap still prevents the native-upload-size blow-up.

### Files touched

- `aifirstsaas-directory.php` — version bump 0.8.11 → 0.8.11.1 (header + `AIFIRST_VERSION`).
- `includes/class-aifirst-blocks.php` — `inject_editor_iframe_styles()`, `cached_resolve()`, `cached_aux()`, six aux call sites rewired, placeholder markup simplified.
- `assets/css/public.css` — new "Session 7.11.1" section with block spacing, logo hard cap, iframe-safe rules.

### Not changed (deliberately)

- The existing `enqueue_block_editor_assets` call stays. It still has value for anything Gutenberg loads outside the iframe (icon markup, inserter card).
- `aifirst-public` CSS handle is still request-scoped on the front end via `has_block()` + the shortcode `ensure_front_assets()` helper — no need to upgrade that to `wp_enqueue_block_assets`, which would force the CSS onto every page regardless of whether a block is used.

## Session 7.11 — Six more inline editor blocks for richer blog content (2026-12-05, 0.8.11)

> Incoming spec was labelled "Session 7.8 → 0.8.6", but 7.8 shipped per-page SEO at 0.8.7 and the tree is already at 0.8.10. Renumbered to 7.11 / 0.8.11.

Six new dynamic Gutenberg blocks plus matching shortcodes, all siblings of the four from Session 7.10. Each one is server-rendered and pulls live data from `AIFirst_Query` so edits on the directory ripple through to every blog post that uses them. Zero new tables and zero new DB migrations — every data point was already addressable through an existing query method.

### The six

**1. Feature Comparison Table** — `aifirst/feature-comparison` / `[aifirst_feature_comparison tools="brevo,drip" show_plans="true" max_features="20"]`
- Union of `aifirst_tool_features.feature_slug` across the 2–4 selected tools, sorted alphabetically by feature name.
- Each cell shows a status pill (stable / beta / alpha / deprecated / coming-soon) with the same palette the single-tool page uses, optionally plus the plan tier when `show_plans` is true.
- Missing feature = muted dash. The whole table horizontal-scrolls below 767 px so small screens don't compress the pills into illegibility.

**2. Price Comparison Table** — `aifirst/price-comparison` / `[aifirst_price_comparison tools="brevo,drip" highlight_cheapest="true" include_free="true"]`
- Stacked card per tool (single-column on mobile, auto-fit on larger screens). Picked this layout over a plans-as-rows matrix because tool plan counts vary — a matrix would carry a lot of blank cells for a tool with 2 plans next to one with 7.
- Each plan row shows name, price (per billing cycle) and an inline AI-included icon (✓ green pill / — muted pill).
- `highlight_cheapest` tags the lowest-priced plan with a monthly price per tool, using a mint-green tint that stays legible in dark mode.
- "AI included" on a plan derives from `tool_meta.ai_on_free_plan` for the free tier and `tool_meta.ai_type` being non-empty for paid tiers; we don't carry a per-plan AI flag in the schema and adding one is deferred until the signal proves wrong in practice.

**3. AI Features Group** — `aifirst/feature-group` / `[aifirst_feature_group feature="content-generation" limit="10"]` or `[aifirst_feature_group tools="brevo,drip,mailchimp"]`
- Takes EITHER a feature slug (uses `AIFirst_Query::tools_with_feature`, which already returns the per-tool status + plan for that feature) OR an explicit tool list.
- Row shows avatar + name + category + maturity score. When the row comes from the feature-slug path, the per-tool status pill and plan tier for that feature are shown on the right.
- `sort_by` accepts `maturity` (default, inherits the query's own ordering) or `alphabetical`.

**4. User Sentiment Block** — `aifirst/sentiment` / `[aifirst_sentiment tool="brevo" quote_count="3" source_filter="all"]`
- Reads `aifirst_sentiment` for the top source row (first alphabetically by source) and `aifirst_quotes` for the top-N quotes by order_index.
- The schema stores a 0.00–5.00 overall score per source but not a three-way positive/neutral/negative split, so the "positive %" visual is a single bar scaled from the score (score / 5 × 100) with a yellow-to-green gradient and a muted red track behind. Documented here because a future ingestion extension could carry explicit pos/neu/neg buckets and let us drop the derived bar.
- Each quote is a `<blockquote>` with a left-accent border and the stored `role` as a `<cite>`.

**5. Use Case Comparison** — `aifirst/use-case-comparison` / `[aifirst_use_case_comparison tools="brevo,drip"]`
- Card per tool with two columns inside: "Best for" from `tool_meta.best_for` (tried as JSON first via `AIFirst_Query::json_list`, then falling back to a comma-split), and "Can't do" from `aifirst_cannot_do.limitation_text`. Works regardless of whether the `best_for` field is stored as JSON or as a plain comma-separated string, since ingestion uses both historically.
- Two-column layout on desktop; single-column stack on mobile.

**6. Industries Comparison** — `aifirst/industries` / `[aifirst_industries tools="brevo,drip,mailchimp" industries_filter="SaaS,E-commerce"]`
- Union of industry names (case-insensitive key, first-seen display name) across selected tools.
- Cells show a check with the percentage from `aifirst_industries.pct` when present, muted dash when absent.
- `industries_filter` is a free-text comma list that narrows the rows to just those names (also case-insensitive) — useful for authors who want to focus on one sector without editing the tool data.

### Cross-cutting choices

- **Custom inserter category.** Registered via `block_categories_all`: `['slug' => 'aifirst', 'title' => 'AI First']`. All ten blocks (the four from 7.10 and the six from this session) moved there in one pass, so the inserter now shows a single tidy section instead of scattering across "Widgets".
- **Shared resolution helper.** `resolve_tools()` slugifies input, drops dupes, caps at 4, resolves via `AIFirst_Query::stack_resolve_tool_ids`, filters out unknowns, and returns `[]` when fewer than 2 survive. All comparison blocks funnel through it so the fallback path is uniform.
- **Shared status pill helper.** `status_pill()` returns `{bg, fg, label}` for the five known statuses with a sensible "unknown" grey. One place to re-palette if the design brief shifts.
- **Shared `compact_html`** — the 7.10.1 hotfix helper that collapses inter-tag whitespace is applied to every new render path on the same `ob_start` → `ob_get_clean()` boundary, so none of the new blocks reintroduces the empty-paragraph issue.
- **Editor previews.** Simple one-attribute blocks reuse `makeEditor()`. Multi-attribute blocks use a new `makeEditorMulti()` that builds any mix of text / toggle / select / number controls from a declarative descriptor array. Feature Group has a custom `edit` because its two input modes (feature slug XOR tools) don't fit the uniform factory.
- **Dependencies.** Added `wp-server-side-render` as a hard dep for the editor script (was already there since 7.10 — noted for the record). No new PHP includes.

### Files touched

- `aifirstsaas-directory.php` — version bump 0.8.10 → 0.8.11 (header + `AIFIRST_VERSION`).
- `includes/class-aifirst-blocks.php` — six new `register_block_type` calls, six new shortcodes, six new render HTML templates, one `register_block_category` filter, `resolve_tools()`, `status_pill()`, `parse_name_list()`, `truthy()`, and four shared block/inline helpers.
- `assets/js/editor-blocks.js` — six new `registerBlockType` calls, new `makeEditorMulti()` factory, moved all ten blocks to the `aifirst` inserter category.
- `assets/css/public.css` — new "Session 7.11 inline comparison blocks" section (shared status pill, feature/industries grid cells, price card, feature group list, sentiment card, use-case grid, responsive stacking).
- `README.md` — new "Inline blocks & shortcodes" table; refreshed version pill (was stuck at 0.7.0).

### Deferred

- Per-plan AI flag on `aifirst_plans`. Would let the Price Comparison block say "AI included" per row without inferring from the tool-meta aggregate. Adds a DB column — hold until the inferred answer starts being wrong on real data.
- Explicit positive/neutral/negative buckets on `aifirst_sentiment`. The derived bar on the Sentiment block works because scores map linearly, but a real three-way split would support richer visualisations and is cheap to add when the ingestion pipeline starts carrying it.
- `includes/blocks/` subdirectory. Spec mentioned "one render callback file per block" — kept them in `AIFirst_Blocks` for now because the autoloader is flat and splitting would mean touching the autoloader or adding explicit requires. Reconsider when the class file crosses ~1500 LOC (currently ~1250).

## Session 7.10.1 — Hotfix: collapse block-output whitespace so `wpautop` stops inserting blank paragraphs (2026-12-04, 0.8.10)

Shipping 0.8.9 landed the four inline editor blocks, but each block rendered with a tall empty gap beneath it on the live post. Cause: WordPress's `wpautop` runs on `the_content` *after* `do_blocks`, so it sees our rendered block HTML with the newlines our PHP templates wrote between tags. `wpautop` interprets double newlines as paragraph breaks and wraps the whitespace into empty `<p>` tags — half a viewport of vertical space per block in practice.

### Fix

`AIFirst_Blocks::compact_html()` — small helper applied to every `render_*` return. Runs `preg_replace( '/>\s+</', '><', $html )` to flatten inter-tag whitespace, then `trim()` to strip a leading/trailing newline. Safe because none of the four blocks carries inline text whose layout depends on inter-tag whitespace; the only literal text sits inside leaf elements, which are untouched.

Applied via a one-shot `sed` pass that rewrote every `return (string) ob_get_clean();` to `return self::compact_html( (string) ob_get_clean() );`. Four render paths, one helper. Placeholders go through the same helper only implicitly — they're single-element `sprintf()` strings with no internal whitespace to collapse.

### Why not disable `wpautop`?

Considered `remove_filter( 'the_content', 'wpautop' )` on posts that carry our blocks, but that breaks regular paragraph-break authoring for every other piece of prose in the same post. The whitespace-collapse approach keeps `wpautop`'s normal behaviour and only neutralises the one surface that was triggering the bug.

### Files touched

- `aifirstsaas-directory.php` — version bump 0.8.9 → 0.8.10 (header + `AIFIRST_VERSION`).
- `includes/class-aifirst-blocks.php` — added `compact_html()`, wrapped the four render returns.

## Session 7.10 — Editor blocks and shortcodes for inline directory content (2026-12-04, 0.8.9)

> Incoming spec called this "Session 7.7 → 0.8.5", but 7.7 was dofollow/nofollow (0.8.6) and the tree has already landed 7.8 (per-page SEO, 0.8.7) and 7.9 (automatic logos, 0.8.8). Renumbered to 7.10 / 0.8.9 to keep the log monotonic.

Four Gutenberg blocks with matching shortcodes so authors can drop directory content inline anywhere in a blog post. Every block is dynamic (server-rendered) so an author's post always reflects current directory data — the block attribute carries slugs only, never a snapshot.

### New class — `AIFirst_Blocks`

File `includes/class-aifirst-blocks.php`. `register()` hooks `init` for both `register_block_type` and `add_shortcode`, plus `enqueue_block_editor_assets` for the editor JS and `wp_enqueue_scripts` for a front-end `has_block()` CSS enqueue. All blocks are registered through `register_block_type` with a `render_callback`; there's no `block.json` because the build surface is intentionally zero — the editor-side JS is vanilla `wp.element.createElement` so nothing needs transpiling.

A static `self::$css_enqueued` guard plus `self::ensure_front_assets()` keeps the public stylesheet to one `wp_enqueue_style` call per request even when both a block and a shortcode fire on the same page.

### The four blocks

**1. `aifirst/tool-card` / `[aifirst_tool tool="slug"]`**
- Attribute: `tool` (string, tool_id slug).
- Renders a single `aifirst-tool-card` (same component the directory uses on listings) with the logo, name, category, maturity score + bars, free-AI badge, and a "View tool →" affordance. Wrapped in `.aifirst-shell` so design tokens scope correctly.

**2. `aifirst/tool-comparison` / `[aifirst_compare tools="a,b,c"]`**
- Attribute: `tools` (comma / whitespace separated, 2–4 slugs).
- Resolves slugs to the same `tool_meta` rows the Stack and Compare pages use (`AIFirst_Query::stack_resolve_tool_ids`), then renders a mini-grid: headers are centered `avatar + title` stacks, body rows are AI Maturity, Pricing model, AI type, Free AI, Native/3rd-party. A right-aligned "Compare in full →" button links to the plugin's own `/compare/a/b/c/` page.
- A comparison with fewer than 2 resolved slugs falls back to a dashed placeholder — never a broken grid.

**3. `aifirst/category-highlight` / `[aifirst_category category="slug"]`**
- Attribute: `category` (aifirst_category slug).
- Renders a card with the category name (linked to its term archive), tool count and avg maturity from `AIFirst_Query::category_stats()`, and a numbered list of the top three tools by maturity from `AIFirst_Query::leaderboard( ['category_id' => …, 'limit' => 3] )`.

**4. `aifirst/maturity-badge` / `[aifirst_maturity tool="slug"]`**
- Attribute: `tool` (slug).
- Renders a compact inline pill with the tool name, score and maturity bars so authors can write "Jasper (7/10 █████████▁) ships the strongest native features…" without hand-maintaining the score in prose.
- Uses `display:inline-flex; vertical-align:middle` so it sits on a baseline and doesn't wrap-break the sentence.

### Editor-side rendering (no build step)

`assets/js/editor-blocks.js` is plain ES5 — `window.wp.element.createElement`, no JSX, no bundler. Each block's `edit` is produced by a shared `makeEditor(blockName, attrKey, controlLabel, controlHelp, placeholder)` factory, which returns:

- A sidebar `InspectorControls` → `PanelBody` → `TextControl` bound to the slug attribute.
- A content-area `ServerSideRender` (via `wp.serverSideRender`) that pulls the live `render_callback` output through the REST API. When the slug is empty the block shows a dashed placeholder instead (ServerSideRender flashes a spinner for every empty value otherwise).

`save` returns `null` on every block — nothing is serialised beyond the attributes, which is right for a dynamic block.

Enqueue chain: `wp-blocks`, `wp-element`, `wp-block-editor`, `wp-components`, `wp-server-side-render`, `wp-i18n`. The script dependency graph loads these without any manual script registration on the plugin side.

### Shortcode parity

Each block has a shortcode twin registered in the same class:

- `[aifirst_tool tool="slug"]`
- `[aifirst_compare tools="a,b,c"]`
- `[aifirst_category category="slug"]`
- `[aifirst_maturity tool="slug"]`

Shortcode callbacks call the same `render_*` statics as the block render callbacks, so there's exactly one HTML template per feature. Shortcodes also route through `ensure_front_assets()` so classic-editor posts get the CSS.

A `parse_slug_list()` helper splits on commas or whitespace, sanitize-titles each, and dedupes — accepts both `tools="a,b,c"` and `tools="a b c"`.

### Error surface

A bad slug (empty, no published tool, no term) never 500s or outputs raw `null`. It renders a muted dashed placeholder — block or inline flavour — with a plain message. Authors see the same placeholder in the editor and on the live site, so the failure mode is self-documenting.

### Enqueue strategy

- Editor: `enqueue_block_editor_assets` loads `editor-blocks.js` and the public stylesheet (so the ServerSideRender preview styles correctly inside the editor iframe).
- Front-end: `wp_enqueue_scripts` loops `has_block()` for the four block names and calls `ensure_front_assets()` on a hit. Shortcode render paths call the same helper directly, since `has_block()` doesn't catch shortcodes.

### What's unchanged

The existing `AIFirst_Blog` metabox ("Related AI tools" appended via `the_content` on single posts) is untouched. It's still the right tool for the bottom-of-post list — this session adds inline options, not a replacement.

### Files touched

- `aifirstsaas-directory.php` — version bump 0.8.8 → 0.8.9 in header docblock and `AIFIRST_VERSION`. No DB change; `AIFIRST_DB_VERSION` stays at 0.8.5.
- `includes/class-aifirst-blocks.php` — new.
- `includes/class-aifirst-plugin.php` — wires `AIFirst_Blocks` into `run()` beside the existing Session 5 block.
- `assets/js/editor-blocks.js` — new.

### Deferred

- Inline search for a tool slug inside the Inspector. For now the slug field is a plain `TextControl`. A `FormTokenField` backed by the REST `aifirst_tool` endpoint would be nicer but adds surface area; reconsider if authors complain about typo'd slugs.
- A deck-style "Category grid" block that lists every category (think the homepage's "Browse by category" strip). Out of scope here — the spec was four specific blocks.
- Per-block cache headers. Each render goes through `AIFirst_Query`, whose underlying methods are already transient-wrapped. No block-level caching added until we see traffic justifying it.

## Session 7.9 — Automatic tool logos with manual override (2026-12-01, 0.8.8)

> The incoming spec called this "Session 7.6 → 0.8.4", but 7.6 shipped the Categories Index at 0.8.5 and the tree is already at 0.8.7 after the per-page SEO work. Renumbered to 7.9 / 0.8.8 so the history stays strictly monotonic. Earlier Session 7.5 pending items (A–I from that session's roster) all shipped between 7.6 and 7.8; nothing from that backlog is still outstanding on arrival of this session.

Replaces the hardcoded "initials + colored circle" tool avatar with a layered logo resolver: a manual upload wins, then WordPress.org icons, then Google favicons, finally the initials circle as the DOM floor. No server-side HTTP; the browser walks the fallback chain via an `onerror` handler and a tiny `AIFirstLogoFallback` helper.

### Resolution order (per tool, top wins)

1. Manual attachment — `_aifirst_manual_logo_id` post meta.
2. Manual URL — `_aifirst_manual_logo_url` post meta (legacy / CSV-filled; see F below).
3. WordPress featured image (`has_post_thumbnail`). Kept because editors already use this path; the spec's priority order doesn't explicitly cover it but removing that fallback would silently break existing tools.
4. WordPress.org icon chain — `https://ps.w.org/{slug}/assets/icon-256x256.png`, then `.svg`, then `icon-128x128.png`, then `.jpg`, `.gif`. Only when `wp_org_slug` is set AND the `aifirst_logo_use_wporg` setting is on.
5. Google favicon — `https://www.google.com/s2/favicons?domain={domain}&sz=128`. Only when `website_url` has a parseable host AND the `aifirst_logo_use_favicon` setting is on.
6. `null` → render the initials circle.

### New class — `AIFirst_Logo`

File `includes/class-aifirst-logo.php`.

- `resolve( $post_id )` — returns the first-choice URL or `null`.
- `sources( $post_id )` — returns the full ordered chain `string[]`. The first entry is the preferred `src`; the rest are the fallbacks the browser cycles through on error.
- `data_sources_attr( $post_id )` — pipe-joined fallbacks for the `data-sources="…"` attribute (first entry excluded because it's already the `src`).
- `domain_from_url( $url )` — lowercase host with leading `www.` stripped.
- `use_wporg()` / `use_favicon()` — settings-aware guards.
- `aifirst_logo_sources` filter — themes/integrations can mutate the chain before it's handed to the component.

Nothing hits the network here. We only compute URLs and let the client load them. Serving-side remote-fetch probes were explicitly ruled out: they'd add 300–900 ms per card on a cold cache, and the browser does the same work for free and in parallel across the viewport.

### Avatar component (one touchpoint for every template)

`AIFirst_Components::avatar()` now always emits the initials circle (DOM floor), then overlays an `<img class="aifirst-avatar__logo">` when the resolver returned at least one candidate. The CSS has the `<img>` absolute-filled with `object-fit: contain` and a white background (so a Figma-dark PNG still reads on a dark card). On `onerror` the JS swaps `src` to the next entry in `data-sources` and strips it from the list; when the list is empty the `<img>` is removed from the DOM, which reveals the initials circle beneath without a reflow.

This means every template that currently shows a tool avatar — front-page leaderboard, single-tool header, archive grid, taxonomy archives, Stack page, single-comparison — gets logos automatically, because they all route through either `avatar()` directly or `tool_card()` which calls `avatar()` internally. The one template that showed names without avatars was `templates/public/compare.php`; added an avatar above each column title there.

### Manual logo field (admin UI)

Added a second metabox on the `aifirst_tool` edit screen titled "Logo", sitting next to the existing "Link attribute" box.

- 72×72 preview well. Shows the attachment thumbnail, the legacy manual URL, or a "No manual logo" placeholder with a muted hint of the current auto-resolution target.
- "Upload / choose logo" button — opens `wp.media()` with `library: { type: 'image' }`, `multiple: false`.
- "Clear manual logo" button — revealed only when a manual value exists; wipes both hidden inputs.
- Hidden `aifirst_manual_logo_id` + `aifirst_manual_logo_url` inputs, nonced separately (`aifirst_tool_metabox_logo`) from the link-follow box so saves are independent.
- `wp_enqueue_media()` fires only on `post.php`/`post-new.php` for the `aifirst_tool` post type (via `get_current_screen()`). Admin-wide enqueue avoided.

Storage choice: **post meta**, not a new column on `wp_aifirst_tool_meta`. The spec left "attachment ID (or URL)" open and said a schema column — I'm going post meta because (1) no dbDelta migration needed, (2) WordPress's media APIs expect attachment IDs on post meta, and (3) the value is a per-tool presentation flag, same treatment as the link-follow override we added in 7.7.

### Settings — "Tool logos" section

New section between "AI provider" and "Outbound links":

- `aifirst_logo_use_wporg` checkbox — default on.
- `aifirst_logo_use_favicon` checkbox — default on.
- Intro paragraph explains priority order and that turning both off falls through to initials.
- Shared `sanitize_bool_option` for both.

### CSV importer (F from spec)

Didn't drop the `logo_url` column — its value still writes to `wp_aifirst_tool_meta.logo_url` for back-compat. But a non-empty `logo_url` on intake now also mirrors to `_aifirst_manual_logo_url` post meta, so existing CSV-filled logos show up in the new resolver without a backfill script.

### JS — `AIFirstLogoFallback`

Added to `assets/js/public.js`. Parses `data-sources` as pipe-separated URLs, shifts the next one onto `img.src`, re-saves the remaining list, and when the list is empty removes the `<img>` entirely. Single global function, idempotent, safe to call on an already-removed element.

### CSS

- `.aifirst-avatar` now `position: relative; overflow: hidden`.
- `.aifirst-avatar__initials` — carries the letter text.
- `.aifirst-avatar__logo` — absolutely positioned, `object-fit: contain`, white background with 2 px padding, radius 50 %. White bg stays white in dark mode so plugin icons drawn for a light background remain legible.
- Legacy `.aifirst-avatar--image` rule retained (nothing uses it yet, but removing it would churn any custom themes).

### Files touched

- `aifirstsaas-directory.php` — version bump 0.8.7 → 0.8.8 in header and `AIFIRST_VERSION`.
- `includes/class-aifirst-logo.php` — new.
- `includes/class-aifirst-components.php` — `avatar()` rewritten to layer `<img>` + initials and consult the resolver.
- `includes/class-aifirst-tool-metabox.php` — second metabox + media-library wiring + save handler.
- `includes/class-aifirst-settings.php` — two new options + "Tool logos" section.
- `includes/class-aifirst-csv-importer.php` — mirrors `logo_url` to manual URL meta.
- `templates/public/compare.php` — avatar under each column title.
- `assets/css/public.css` — layered-avatar rules.
- `assets/js/public.js` — `AIFirstLogoFallback`.

### Deferred

- Server-side pre-fetch of wp.org / favicon URLs to pre-select the first working candidate. Costs more than it saves; revisit only if a future audit shows broken-image warnings in console on the bulk of cards.
- Attachment-ID resolution via the REST API from a headless front-end. Out of scope here — the field is editorial.
- Open Graph image emission from the same chain. A nice follow-up: feed the resolved URL into `og:image` for pages where we own the head (Rank Math still owns post / taxonomy pages).

## Session 7.8 — Per-page SEO for custom query-var pages (2026-11-29, 0.8.7)

Rank Math and other SEO plugins can only target things with a post ID or a term — so the plugin's virtual query-var pages (`/changelog/`, `/compare/`, `/features/`, `/submit/`, `/categories/`) sit in a blind spot. This session fills it with a tiny per-page SEO layer.

### New class

- `AIFirst_Page_SEO` (`includes/class-aifirst-page-seo.php`).
  - `register()` hooks `pre_get_document_title` at priority 100 and `wp_head` at priority 2.
  - `pages()` lists the five target slugs — `changelog`, `compare`, `features-index`, `submit`, `categories-index` — each with a `label` for the Settings UI, a `default_title` and a `default_description`. Defaults interpolate the site name from `get_bloginfo( 'name' )` with an `AIFirstSaaS` fallback.
  - `get_all()` reads option `aifirst_page_seo` and normalises the shape to `['<slug>' => ['title' => string, 'description' => string]]` for every known page (so the form always has row data even on first load).
  - `sanitize()` runs on save: `sanitize_text_field` on both fields, hard-trim at 180 (title) and 320 (description) as a defensive backstop in case someone bypasses the maxlength in the HTML.
  - `filter_title()` is the `pre_get_document_title` callback. Early-returns the incoming title for any non-query-var page (so posts and taxonomies stay owned by Rank Math or theme) and for pages where the escape hatch fires; otherwise returns the stored title or the default.
  - `print_meta_description()` is the `wp_head` emitter. Same gates as the title filter, then prints `<meta name="description" content="…" />` once. `echo` goes through `esc_attr()`.
  - `should_emit()` wraps a defensive Rank Math guard — `class_exists( 'RankMath' ) && has_filter( 'rank_math/frontend/canonical' ) && has_action( 'rank_math/head' )` — and the `aifirst_page_seo_disable` filter (default `false`, two args: `$disabled`, `$slug`). The guard currently always returns true even with RM detected, because RM physically cannot target these URLs; the filter is the real override hook for sites that work around that with custom code.

### Option

- `aifirst_page_seo` — associative array keyed by page slug. Empty by default; stays empty until the admin saves non-blank values. Each row is `['title' => '…', 'description' => '…']`.
- Registered in `AIFirst_Settings::register()` under the existing `aifirst_settings_group` so Settings API dispatch Just Works. Sanitize callback delegates to `AIFirst_Page_SEO::sanitize`.

### Settings UI

- New **Page SEO** section on the AI First Settings screen, between Outbound Links and Homepage. One intro paragraph explains the scope ("Rank Math handles post/term archives — this block handles the five virtual pages Rank Math can't see").
- Five `<tr>` rows, one per target page. Each row has:
  - Meta title: `<input type="text" maxlength="180">` with the default as `placeholder`.
  - Meta description: `<textarea rows="2" maxlength="320">` with the default as `placeholder`.
  - A `<p class="description">` repeating the default title inline so the admin doesn't have to click into the input to see what shipping as blank will produce.

### Plugin bootstrap

- `AIFirst_Plugin::run()` now `new`s `AIFirst_Page_SEO` alongside `AIFirst_Cache` and `AIFirst_Schema` under the Session 7 group. One registration, runs everywhere (including admin) because registration side-effects are read-only outside admin save.

### Hook priorities & Rank Math interaction

- `pre_get_document_title` uses priority 100 — intentionally late. The filter short-circuits on first non-empty return, so later priorities only run if earlier ones returned empty. In practice this never matters for our pages because no other callback has anything to return for them; the priority is just defensive.
- `wp_head` priority 2 keeps the description tag near the top of `<head>`, right after character set and viewport, where crawlers prefer to see it. `AIFirst_Schema` stays at 20 so JSON-LD still lands below.
- Rank Math's own output for post/term pages is untouched. We never fire on anything that isn't an `aifirst_page` query var.

### Edge cases

- `did_action( 'parse_query' )` guard inside `current_page()`: `get_query_var()` returns `''` before parse, which would make the class silently no-op. We lean on the guard so the methods are safe to call from unusual contexts (REST, cron) without warning.
- Empty description handling: `print_meta_description()` returns early on an empty string — no `<meta>` tag emitted at all — rather than output an empty `content=""`, which some linters treat as worse than absence.
- Title default and description default are translatable (`__()`), matching how the rest of the plugin handles UI strings.

### Files touched

- `aifirstsaas-directory.php` — version bump 0.8.6 → 0.8.7 in both the header docblock and the `AIFIRST_VERSION` constant. No DB schema change, so `AIFIRST_DB_VERSION` stays at 0.8.5.
- `includes/class-aifirst-page-seo.php` — new.
- `includes/class-aifirst-plugin.php` — wires the new class into `run()`.
- `includes/class-aifirst-settings.php` — registers the option, renders the Page SEO section.

### Deferred

- Open Graph / Twitter Card meta on these pages. Low lift (add two more lines per page) but out of scope for the immediate ask — Rank Math typically handles those via its own filters and we don't want to double-emit yet.
- Per-page canonical override. Our query-var pages have stable canonical URLs already (`home_url( '/changelog/' )` etc.) and WordPress emits a canonical through `rel_canonical`. Could be revisited if Rank Math starts picking these up.

## Session 7.7 — dofollow/nofollow control for tool website links (2026-11-29, 0.8.6)

Lets a directory editor control the `rel` attribute on every outbound Visit-Website link — site-wide default with a per-tool override.

### Data model

- **Global**: `aifirst_link_follow` (standalone top-level option, like `aifirst_own_home`). Values `nofollow` (default) | `dofollow`. Sanitized in `AIFirst_Settings::sanitize_link_follow()`.
- **Per-tool**: post meta `_aifirst_link_follow` on the `aifirst_tool` post. Values `dofollow` | `nofollow`. Absent (or `'default'`) means "fall back to the site-wide option" — stored as absence so a global switch flips every "default" tool at once. `AIFirst_Tool_Metabox::sanitize_choice()` normalises; `::get_choice()` reads.

### Admin UI

**Site-wide** — Tools → Settings → *Outbound links* section with two radios:

> **Default link attribute for tool website links**
> - **nofollow** — recommended for directories — doesn't pass SEO authority to third-party sites
> - **dofollow** — passes authority through — only use if you editorially vouch for every listed tool

**Per-tool** — new side metabox on the `aifirst_tool` edit screen titled *"Link attribute"* (`AIFirst_Tool_Metabox`). One dropdown:
- *Use site default (nofollow|dofollow)* — the label echoes the current global default
- *dofollow*
- *nofollow*

Nonce + `current_user_can( 'edit_post' )` on save. Choosing "Use site default" deletes the post meta so the global setting applies.

### CSV importer

Optional `link_follow` column added to the end of the canonical header (column 53). Accepts `default` | `dofollow` | `nofollow`. Empty / missing → treated as `default`. Handled directly in `AIFirst_CSV_Importer::import_file()` after each row's `AIFirst_Intake::save_record()` call so the meta lands on the newly-created post — it's a presentation flag, intentionally not part of the canonical record contract.

### Template helper

`AIFirst_Components::link_rel( $tool )` — accepts a post ID or a `tool_id` slug, returns the full `rel` string (always `noopener noreferrer`, conditionally `nofollow`).

```php
<a href="<?php echo esc_url( $meta->website_url ); ?>"
   target="_blank"
   rel="<?php echo esc_attr( AIFirst_Components::link_rel( $post_id ) ); ?>">
```

### Call sites updated

- `templates/public/single-aifirst_tool.php` — the **Visit Website ↗** button in the hero, the only template that renders `website_url` as an outbound anchor. Everywhere else `website_url` is rendered as plain text (admin lists, submission detail page). Tool cards link internally to `get_permalink()`, so no `rel` logic applies there.

### Why `noopener noreferrer` is always on

Every call site is `target="_blank"`. Without `noopener`, the target window gains `window.opener` access back to our tab — a long-standing reverse-tabnabbing vector. `noreferrer` is a privacy courtesy to the viewer. `nofollow` is the SEO-specific choice that this feature actually toggles.

### Deploy

Back up DB first. `AIFIRST_DB_VERSION` wasn't bumped — no schema change, and nothing in this patch needs the upgrader's rewrite-flush path. Just **Plugins → Add New → Upload Plugin → Replace current with uploaded** then verify the new section appears on the Settings page.

## Session 7.6 — Categories Index at `/categories/` (2026-11-26, 0.8.5)

The plugin had per-term category archives (`/categories/<slug>/`) but no root at `/categories/` — WordPress fell through to a generic empty response. This session adds the Categories Index that the design calls for.

### Routing

- New rewrite rule `^categories/?$ → index.php?aifirst_page=categories-index` registered at `'top'` priority alongside the existing `/changelog/`, `/submit/`, `/features/` rules.
- The taxonomy's own rewrite `/categories/<slug>/` is unchanged and still owns term archives — its auto-generated rule requires a term segment, so the new root-only rule never shadows it.
- `resolve_template()` map gained `'categories-index' => 'categories-index.php'`.
- `AIFIRST_DB_VERSION` bumped 0.8.4 → 0.8.5 so the upgrader sets `aifirst_needs_rewrite_flush = 1` on the next admin page load; the Session 4 consumer on `init` priority 99 binds the new rule without a manual Permalinks save.

### Template `templates/public/categories-index.php`

Four sections, top to bottom:

1. **Breadcrumbs + H1** — `Home / Categories` + "Categories" + lead.
2. **Filter pill row** — `.aifirst-tabs.aifirst-cat-pills` horizontal scroller with an "All" tab marked active + one tab per top-level category, icon-prefixed where `aifirst_category_meta.icon` is populated. Each tab links to the category archive. The horizontal-scroll + `nowrap` behaviour from Session 7.3 kicks in at ≤767 px automatically.
3. **Most Active Categories** — up to 3 cards, bordered in the brand accent. New query helper `AIFirst_Query::most_active_categories( $limit, $days )` JOINs `aifirst_radar` + `aifirst_tool_meta` + `wp_term_relationships` and counts verified/published radar entries per category in the last 30 days. Transient-cached via the Session 7a version-counter pattern (TTL 1 h).
4. **All Categories grid** — 3-col at desktop / 2-col at 1024 px / 1-col at 640 px. Each card:
   - Icon + category name (header-level link).
   - Stat line: `N tools · avg X.X/10` (from `AIFirst_Query::category_stats()`).
   - **If the category has child terms** (WordPress is the canonical example): swap the stat line to `N subcategories` and show a "Browse subcategories →" CTA instead of a top-tools list.
   - Otherwise: unordered list of the top 3 tools in the category with their maturity score, from `AIFirst_Query::leaderboard( ['category_id' => N, 'limit' => 3] )`.

### CSS

New section before the brand block in `public.css`:
- `.aifirst-cat-active` — 3-column grid with accent-bordered cards.
- `.aifirst-cat-grid` — 3-column grid, breakpoints 2-col at 1024 px, 1-col at 640 px.
- `.aifirst-cat-card` + `.aifirst-cat-card__title / __stats / __cta / __tools / __tool-name / __tool-score / __empty` — card internals with hover state.

### Walk-through

| URL | Expected |
|---|---|
| `/categories/` | The new index renders: pill row at top, Most Active rail, 3-col grid of category cards. |
| `/categories/cybersecurity/` | Unchanged — term archive renders. |
| `/categories/wordpress/` (has children) | Term archive renders; from the index page, the WordPress card shows **N subcategories** and a **Browse subcategories →** CTA. |
| Mobile 390 px | Pill row horizontally scrolls; Most Active + All Categories grids stack to 1 column. |

### Deploy

On the live site: back up DB first, then **Plugins → Add New → Upload Plugin → Replace current with uploaded**. The upgrader will:

- Bump stored `aifirst_db_version` to 0.8.5.
- Stamp `aifirst_needs_rewrite_flush = 1`. On the next frontend request's `init`, `maybe_flush_rewrites()` fires → `/categories/` binds.
- Bump the cache version counter (Session 7a). All prior transients become orphaned, including the new `most_active_categories` keys — safe default.

## Session 7.5 — Homepage & Radar activation hotfix (2026-11-25, 0.8.4)

(Session prompt said "v0.8.3-hotfix" but 0.8.3 was already live from Session 7.4 — shipped as **0.8.4** so the plugin header / `AIFIRST_VERSION` / `AIFIRST_DB_VERSION` can all move forward and the upgrader's rewrite-flush path fires.)

Two symptoms on the live site:

1. **`/` was blank** — `resolve_template()` had an opt-in guard `if ( get_option( 'aifirst_own_home' ) )`. The option was never set, so WordPress fell back to a placeholder Page (ID 249). Documented as a Backlog item from Session 4 — now it's actually on fire.
2. **`/changelog/` was blank** — the `aifirst_page=changelog` query var relies on a flushed rewrite. A file-replace update doesn't call `activate()`, so the Session 4 flush never ran on this install after one of the prior upgrades.

### Three changes

**A. Activator default.** `add_option( 'aifirst_own_home', 1 )` in `AIFirst_Activator::activate()`. `add_option` is a no-op when the option already exists, so an editor who later unchecks the toggle isn't clobbered.

**B. One-shot migration for live sites.** Same `add_option( 'aifirst_own_home', 1 )` in `AIFirst_Upgrader::maybe_upgrade()`. A file-replace update (which bypasses `activate`) picks up the default on the next admin page load without touching an explicit choice.

**C. Rewrite-flush confirmed.** Both paths already wired:
  - Activator calls `flush_rewrite_rules()` at the end of `activate()`.
  - Upgrader sets `aifirst_needs_rewrite_flush = 1`; `AIFirst_Public::maybe_flush_rewrites()` runs on `init` priority 99 and consumes the flag.

Bumping `AIFIRST_DB_VERSION` from `0.8.0` → `0.8.4` is what triggers both paths on the next admin page load after the file is in place.

### D. Tool-card title/category spacing fix

`.aifirst-tool-card__body` + its children were switched from `<div>` to `<span>` in Session 6 (so the stack-toggle button could be a legal sibling of the card link). The CSS never set `display: block` on them, so title and category ran inline — "1PasswordCybersecurity" on the live site. CSS-only one-line fix: `.aifirst-tool-card__body` is now `display: flex; flex-direction: column;` and both title and cat are explicit `display: block` with a 2 px `margin-top` on the cat row.

Shared component → applies everywhere `tool_card()` renders: `/tools/`, category archives, `/stack/`, blog post's "Related AI tools" block, "Popular picks" empty state on `/stack/`. Compare page uses a custom `.aifirst-card` layout, not `tool_card`, so it wasn't affected.

### E. Fix invisible "Visit Website" button text

The shell rule `.aifirst-shell a { color: var(--aif-accent); }` (specificity 0,1,1) outranks `.aifirst-btn--primary { color: #fff; }` (0,1,0). The primary button rendered as accent-blue text on an accent-blue background → text invisible at rest; it only became visible on hover because the `:hover` rule reasserts color later in the cascade.

CSS-only fix — scoped overrides win the specificity contest without `!important`:

```css
.aifirst-shell a.aifirst-btn              { color: var(--aif-text); text-decoration: none; }
.aifirst-shell a.aifirst-btn:hover        { color: var(--aif-text); text-decoration: none; }
.aifirst-shell a.aifirst-btn--primary     { color: #fff; }
.aifirst-shell a.aifirst-btn--primary:hover { color: #fff; text-decoration: none; }
```

Also kills the underline that `.aifirst-shell a:hover { text-decoration: underline }` was leaking onto button hovers. Affects every `aifirst-btn` / `aifirst-btn--primary` anchor: Visit Website on the tool page, Compare buttons, Save-this-stack, Share-this-stack, All Tools / Compare / Changelog CTAs on the homepage.

### F. Brand logo ("Stack" logo system)

Shipped as part of the plugin so templates and admin surfaces have a single source.

**Assets** — `assets/logos/`

| File | Use |
|---|---|
| `mark-color.svg` | Three stacked cards (gray → gray → indigo-gradient) + cyan AI spark. Primary mark. |
| `mark-mono-dark.svg` | Same silhouette, single-color `#0B1120` (navy) with opacity layers. For light backgrounds. |
| `mark-mono-light.svg` | Same silhouette, white with opacity layers. For dark backgrounds. |
| `lockup-horizontal.svg` | Mark + wordmark ("AIFirstSaaS") side by side at Inter 700 / `-1.1` tracking. |

**Palette** (new CSS tokens, additive — existing `--aif-accent` unchanged):

```
--aif-brand-ink:          #0B1120   /* wordmark */
--aif-brand-cyan:         #06B6D4   /* AI spark */
--aif-brand-indigo:       #4F46E5   /* gradient top */
--aif-brand-indigo-deep:  #1E1B4B   /* gradient bottom */
--aif-brand-card-gray:    #94A3B8   /* middle card */
--aif-brand-card-gray-2:  #CBD5E1   /* bottom card */
```

**Component** — `AIFirst_Components::brand_mark( array $args )`

```php
AIFirst_Components::brand_mark(); // 32-px color mark, inline SVG
AIFirst_Components::brand_mark( array( 'variant' => 'lockup', 'size' => 180 ) );
AIFirst_Components::brand_mark( array( 'variant' => 'mono-light', 'size' => 24, 'class' => 'site-footer__brand' ) );
```

- Reads the SVG from disk, strips the XML declaration + the outer SVG's width/height, injects our own `width` / `height` / `class` / `aria-label`, echoes inline so themes can style with `fill: currentColor` and the icon participates in reduced-motion / dark-mode / print rules.
- Variants: `color` (default), `mono-dark`, `mono-light`, `lockup`.
- Clamps `size` to 12–1024; lockup keeps a 360:80 aspect ratio automatically.

**Admin menu icon.** The CPT registration now uses `AIFirst_Components::brand_menu_icon_data_url()` as `menu_icon` — a `data:image/svg+xml;utf8,…` URL carrying the mono silhouette with `fill: currentColor` so WP's admin-menu hover color works. Falls back to `dashicons-screenoptions` if the components class isn't loaded yet (edge case on very early hook timing).

**What is NOT changed:** `--aif-accent` (the interactive color across buttons, bars, dots) stays `#2563EB`. To repaint the whole UI in the new brand palette, redefine the token on `:root`:

```css
:root { --aif-accent: var(--aif-brand-indigo); }
```

Left as an opt-in because it would shift every button, pill, tab, and chart bar across the plugin — a visual change the content team should sign off on separately.

### G. Settings toggle

New section **Tools → Settings → Homepage** with a single checkbox:

> **Use plugin homepage.** Let the directory plugin control the site's homepage layout.

Registered as a standalone `aifirst_own_home` setting (not nested under `aifirst_settings`, because `AIFirst_Public::resolve_template()` reads it as a top-level option). Sanitized via `AIFirst_Settings::sanitize_own_home()` to `0|1`.

### Deploy checklist

On aifirstsaas.com — the site is live:

1. **Back up the database first** (plugin auto-creates/alters nothing destructive this release, but the rule holds).
2. **Plugins → Add New → Upload Plugin → Replace current with uploaded.** Do not delete-then-reinstall.
3. Load any admin page once. The upgrader runs silently:
   - `aifirst_db_version` → 0.8.4
   - `aifirst_own_home` → 1 (only if unset)
   - `aifirst_needs_rewrite_flush` → 1 (consumed on `init` priority 99 of the next frontend request)
   - `aifirst_cache_version` bumps (Session 7's version-counter pattern)
4. Visit `/` — plugin homepage renders.
5. Visit `/changelog/` — radar feed renders.
6. If you ever want the theme to own `/` again: **Tools → Settings → Homepage** → uncheck.

## Session 7.4 — Mobile parity with the design (2026-11-23, 0.8.3)

Three targeted additions on top of Session 7.3's CSS-only layer. No other scope touched.

### 1. Filter toggle (≤767 px)

- `window.AIFirstFilterToggle({})` factory in `assets/js/public.js`. Reads `(min-width: 768px)` at init, keeps `open` in sync with a matchMedia change listener (addEventListener + legacy addListener fallback). `mobile` flag drives whether `is-closed` applies.
- Full-width button `<button class="aifirst-filter-toggle">⚙ Filters (n)</button>` sits above the filter area. `n` is counted server-side from the active GET filters; omitted when 0. `aria-expanded` binds to `open` for a11y.
- Applied on **two templates**:
  - `templates/public/archive-aifirst_tool.php` — wraps the `aifirst-threecol` block + its `<aside class="aifirst-filters">`.
  - `templates/public/taxonomy-aifirst_category.php` — the flat filter form is given `class="aifirst-filters"` so the same CSS collapses it. Wraps the whole block in a `<div>` carrying the Alpine data.
- CSS: `.aifirst-filter-toggle { display: none }` default; `@media (max-width: 767px) { display: block; }` and `.aifirst-filters.is-closed { display: none !important }`.
- Above 767 px the sidebar is always visible — `open` snaps to `true` on viewport change.

### 2. Table headers on phones (≤640 px)

- Added `data-label="…"` to every `<td>` in:
  - Features table on `single-aifirst_tool.php` (Features tab) — `Feature / Type / Plan / Status / Since`
  - "Tools that have it" table on `taxonomy-aifirst_feature.php` — `Tool / Plan / Status / Type / Maturity`
- CSS now matches the design's `.af-table` rules: the `<thead>` is **shown as small pill chips** above the stacked card list (rather than being hidden), and each non-first `<td>` with a `data-label` emits a `::before` with the label in small uppercase.
- **Plans aren't a table** in this plugin — rendered as a grid of `.aifirst-card` on the Plans tab, so there's no markup to add `data-label` to there. Noted in the walk-through.
- Other `.aifirst-table` usages that already had `<thead>`s but weren't on the mobile audit list (e.g. compare matrix *data* tables inside sections) inherit the same treatment automatically.

### 3. Compare grid — class-based `no-c` rule

- `templates/public/compare.php` + `templates/public/single-aifirst_comparison.php` now emit `class="aifirst-cmp"` on both grids (metric strip + feature matrix), plus `aifirst-cmp--no-c` when `$distinct_count < 3`.
- CSS replaces the Session 7.3 attribute-selector + 400-px `nth-child` hack with proper class rules:
  - `@media (max-width: 640px) .aifirst-cmp { grid-template-columns: 96px repeat(3, 1fr) }` — three-tool case
  - `@media (max-width: 640px) .aifirst-cmp--no-c { grid-template-columns: 112px repeat(2, 1fr) }` — two-tool case
- The stale 400-px `nth-child(4n) { display: none }` hack is **deleted** from `public.css`.

### Walk-through

**390 × 844 (phone)**

| URL | Expected |
|---|---|
| `/tools/` | Full-width **⚙ Filters** button above the list. Tap → sidebar drops down, tap again → closes. Button shows `(n)` once you pick a category / change the free-AI select / set min maturity. Above 768 px the button is hidden and the sidebar is always open. |
| `/categories/<slug>/` | Same pattern. Filter form is the collapsible target. |
| `/tools/<slug>/` → Features tab | Features table stacks. Thead shows as 5 pill chips (Feature / Type / Plan / Status / Since). Each stacked card: tool name spans both columns, then four mini-labeled cells. |
| `/ai-features/<slug>/` | "Tools that have it" stacks the same way (Tool / Plan / Status / Type / Maturity). |
| `/compare/jasper/grammarly/` | Two-tool case: grid is `112px + 2× 1fr` — no empty column. |
| `/compare/jasper/grammarly/hubspot/` | Three-tool case: grid is `96px + 3× 1fr`. |

**820 × 1180 (tablet)**

- Filter button hidden; sidebar always visible on `/tools/` and `/categories/<slug>/`.
- Feature tables render as normal HTML tables (thead above, rows below).
- Compare grid renders as the normal `180px + N × 1fr` wide layout.

### Install path reminder (site is live)

- **Back up the database first** before installing.
- In WP admin: **Plugins → Add New → Upload Plugin → Replace current with uploaded** (do **not** delete-then-reinstall; the custom tables + their rows would be dropped by the `uninstall.php` cleanup).

## Session 7.3 — Mobile responsive layer (2026-11-20, 0.8.2)

Pulled the full responsive layer from the canonical design artifact (`AIFitSaaS.dc.html` in the Session 7.3 uploads). The design's `af-*` classes don't exist in this plugin, so each rule was re-mapped onto the plugin's existing `aifirst-*` classes. **No markup changes.**

### Breakpoints

| BP | Target | What changes |
|---|---|---|
| **1024px** | tablet / small desktop | two- and three-column layouts collapse to single-column; grid-3 → 2 cols, grid-4 → 3 cols; About panel stacks; sidebars drop below main. |
| **767px** | large phone / small tablet | grid-3 → 1 col, grid-4 → 2 cols; footer links switch to two-column; tab bars become horizontal scrollers (no wrap). |
| **640px** | phone | hero typography shrinks (H1 24px, H2 18px); stat strip wraps + drops `·` separators; tool cards stack their stack toggle to full-width bottom row; tool-page avatar 64→48; all grids 1-col; tables become stacked cards (CSS-only — no `data-label` markup, headers hide); compare matrices tighten to `96px + tool cols`; newsletter stacks fields; filter rows become half-width tiles; floating badges stack vertically on the right. |
| **400px** | narrow phone | grid-4 → 1 col; the 10-bar maturity viz hides (score number stays); compare matrix drops the optional 3rd tool column. |

### Mapping af-* → aifirst-*

The design's layout names mapped to the plugin's class names:

| Design | Plugin |
|---|---|
| `af-main` | `aifirst-container` |
| `af-grid-3` / `af-grid-4` | `aifirst-grid-3` / `aifirst-grid-4` |
| `af-cat-layout` / `af-all-layout` / `af-side-layout` | `aifirst-twocol` / `aifirst-threecol` |
| `af-statbar` | `aifirst-stat-strip` |
| `af-table` | `aifirst-table` |
| `af-cmp` | the inline-styled grids in `compare.php` / `single-aifirst_comparison.php` (targeted by attribute selector on `grid-template-columns:180px` / `200px`) |
| `af-pillrow` | `aifirst-tabs` |
| `af-row-card` | `aifirst-tool-card` |
| `af-newsletter` | `aifirst-newsletter` |
| `af-footer-grid` | `aifirst-footer-links` |
| `af-about` | the `aifirst-card` on the home page with the inline 2-col grid style |
| `af-cl-row` | `aifirst-radar-row` |
| `af-faq-q` | `aifirst-faq__q` |
| `af-lb-bars` | `aifirst-bars` |
| `af-filters` / `af-filterbar` | `aifirst-filters` + generic form filter row |
| `af-tool-avatar` | the 64-px inline-styled hero avatar on `single-aifirst_tool.php` (attribute selector) |

### Notable compromises

- **Tables stack without `data-label`.** The design uses `<td data-label="…">` so each stacked cell shows its column header in miniature. This plugin's templates never set `data-label`, and this session was CSS-only, so the stacked-card rendering just hides the `<thead>` and lays the cells in a 2-col grid. The first cell (usually the tool name) spans both columns to keep the row identifiable.
- **Compare matrices targeted by attribute selector.** The matrices are inline-styled `display:grid; grid-template-columns:180px 1fr 1fr 1fr;`. No class to hook, so the rules select on `[style*="grid-template-columns:180px"]`. Narrow phone hides every 4th grid child to drop the third tool column.
- **Hero avatar size selector.** Same reason — the 64-px avatar is inline-styled; targeted via `[style*="width:64px"]` to shrink to 48 px.
- **Pills in category / feature headers** are already in `flex-wrap:wrap` containers; the only addition is `white-space:nowrap` so each pill's text doesn't fold mid-word.

### Walk-through

Open the live site at 390 × 844 and 820 × 1180 (DevTools mobile preset or the Responsive Preview in the design zip). Pages to click:

| Page | At 390 px |
|---|---|
| `/` | Hero stacks avatar / H1 / stats / button rail; "This week" card full-width; grid rails single-column; About panel stacks. |
| `/tools/` | A–Z jumper wraps; filter sidebar drops below main; tool cards stack with the stack toggle on its own row. |
| `/tools/<slug>/` | 64-px hero avatar shrinks to 48 px; stat strip wraps; tab bar horizontally scrolls; features/plans tables become stacked cards. |
| `/compare/<a>/<b>/` | Metric + feature matrices tighten to a 96 px label column + the two tool columns. At 400 px, the optional 3rd column is hidden. |
| `/stack/` | Sections stack; section-2 stat strip wraps; missing-features rows wrap cleanly. |
| `/submit/` | Each fieldset becomes full-width; every input, select, textarea stretches to 100%. |
| `/categories/` and `/categories/<slug>/` | Category grid 1-col; filter row becomes 2-up tiles; "Recent updates" sidebar drops below the main list. |
| Any page footer | Links row wraps to two columns at ≤767 px; single column at ≤640 px. |

### Deferred

- **`data-label` on `<td>`** in the Features and Plans tables on the tool page. Markup-touch change; later session. Until then the stacked cells show their value without a header mini-label.
- **A hamburger menu.** The plugin doesn't ship its own topbar (theme-provided); nothing to collapse into a burger here. Themes without a mobile menu are a theme-level concern.

## Session 7.2 (revised) — Submit nav + measured form (2026-11-13, 0.8.1)

**0.8.0 shipped the wrong thing.** The spec was for a minimal nav link and a tight form; the 0.8.0 build added a styled CTA pill, a floating fallback, a settings UI with three toggles, and a seven-extra-fields form. 0.8.1 is a corrective release that strips the over-build back to the revised spec.

### Part 1 — Plain "Submit" nav item

- `AIFirst_Public::inject_submit_into_nav()` hooks `wp_nav_menu_items` at priority 10.
- Detects the primary nav by matching `$args->theme_location` against `primary | primary-menu | main | main-menu | menu-1 | header | top`.
- Appends `<li class="menu-item aifirst-nav-submit"><a href="/submit/">Submit</a></li>` — no inline styles, no classes beyond `menu-item` + the targeting hook. The theme's menu-item styling wins.
- CSS is intentionally minimal: a single `display: list-item` safety net in case a theme hides unknown menu items.
- **No floating fallback.** If a theme doesn't register a matching location, the direct URL + the footer link below are the escape hatches.
- **No settings page.** Also removed in this release.

### Part 2 — Footer link row on `/`

`templates/public/front-page.php` now renders a `<nav class="aifirst-footer-links">` row with Categories / All Tools / Compare / AI Features / AI Radar / Submit a tool, matching the design's RESOURCES column. Small flex row, inherits typography, no shadow.

### Part 3 — Measured form at `/submit/`

Four grouped `<fieldset>`s replace the 0.8.0 three-section Alpine form:

- **About the tool** — `tool_name` *, `website` *, `excerpt` * (240 chars), `category` *
- **Pricing** — `pricing_url`, `pricing_model` (freemium / subscription / one-time / free / usage-based), `has_free_plan`, `starting_price_usd`
- **AI features** — `ai_features` *
- **Your contact info** — `email` *, `source_url`, `notes` (relabeled "Anything else you want the reviewer to know?")

**Dropped** vs 0.8.0: `logo_url`, `company_name`, `subcategory`, `submitter_name`, `relationship`, `why_ai_first`, `ai_on_free_plan`. These were causing form-fatigue and overlapped with fields the reviewer can set when polishing the draft.

The Alpine `x-model="hasFree"` dependency and the subcategory conditional are gone — the form is now almost pure HTML inside the two tab templates.

Server-side validation enforces every `*` field with explicit flash errors.

### Part 4 — Payload + admin review

`wp_aifirst_submissions.payload` stays (shipped in 0.8.0). The sanitizer and the admin detail-page label map are both trimmed to the 11 fields the 0.8.1 form actually collects.

`AIFirst_Submissions_Admin::approve_row()` canonical-record mapping:

- `tool.title` ← `tool_name`
- `tool.excerpt` ← `excerpt`
- `tool.content` ← **`notes`** (was `why_ai_first` in 0.8.0; reviewer context now lands in the draft body where it's easy to revise)
- `tool.categories[]` ← category name (resolved from slug via `get_term_by`, raw value as fallback)
- `tool.ai_features` → split on commas/newlines + `tool_features[]` rows (is_native=1)
- `tool.status` = `draft`
- `meta.website_url` ← `website`
- `meta.pricing_url` ← `pricing_url` (omitted when empty)
- `meta.pricing_model` ← `pricing_model` (omitted when empty)
- `meta.has_free_plan` ← 0/1
- `meta.starting_price_usd` ← float when provided; **not** set to 0 when omitted (was defaulting to 0 in 0.8.0; now simply left unset so the reviewer sees the missing value instead of a misleading zero)

Approval flash still carries the `Open draft: <Title>` direct link to the WP editor.

### Part 5 — Success copy

> *Thanks — your submission is in the queue. A reviewer will look at it within a few days. If we need more information we'll reach out at the email you provided.*

No transactional email sent — unchanged from 0.8.0.

### Walk-through

| # | URL | Expect |
|---|---|---|
| 1 | Any front-end page | Theme's primary nav shows a plain **Submit** link alongside existing menu items (matches the sibling menu-item styling exactly) |
| 2 | Click **Submit** | Lands on `/submit/` |
| 3 | `/submit/` | Four `<fieldset>`s render: About the tool / Pricing / AI features / Your contact info |
| 4 | Submit filled form | Success flash: *Thanks — your submission is in the queue…* |
| 5 | **Tools → Submissions** | New row with a **View submission** action in the row-action rail |
| 6 | **Approve & create draft tool** | New `aifirst_tool` draft created with every submitted field populated: website_url, pricing_url, pricing_model, has_free_plan, starting_price_usd, excerpt, content=notes, category assigned, tool_features rows seeded |

### Removed from 0.8.0 → 0.8.1

- `AIFirst_Components::submit_cta_nav_item()` → replaced by `submit_nav_item()`
- `AIFirst_Components::submit_cta_floating()` → deleted
- `AIFirst_Public::render_floating_submit_cta()` → deleted
- `AIFirst_Public::$submit_cta_injected_in_nav` → deleted (no longer needed with only one render path)
- `AIFirst_Settings` — `cta_in_nav`, `cta_floating`, `cta_label` fields + the "Submit Your Tool CTA" UI section
- `.aifirst-nav-submit-cta`, `.aifirst-float-submit-cta`, `.aifirst-submit-group`, `.aifirst-check` CSS

## Session 7.2 — Submit CTA + rich submission form (2026-11-13)

Version bumped to **0.8.0**. `AIFIRST_DB_VERSION` also bumped so the upgrader runs the new column migration on next admin page load.

### Part 1 — Global "Submit Your Tool" CTA

Two render paths so every theme gets it:

- **Nav injection (classic themes)** — `wp_nav_menu_items` filter appends a styled button `<li class="menu-item aifirst-nav-submit-cta-item">` only when the current menu's `theme_location` matches one of `primary | primary-menu | main | main-menu | header | top`. Tracked with the `submit_cta_injected_in_nav` instance flag so the floating fallback can't double-render.
- **Floating fallback (block themes or unknown locations)** — `wp_footer` prints `<a class="aifirst-float-submit-cta">` fixed at top-left (opposite corner from the stack badge + theme toggle). Shifts to top-right at ≤720 px with a small top offset to clear the badge.

Settings (Tools → Settings → *Submit Your Tool CTA*):

- `cta_in_nav` — show CTA in theme's primary nav menu (default on)
- `cta_floating` — show floating fallback when nav injection isn't possible (default on)
- `cta_label` — text override (default *"Submit Your Tool"*)

If both toggles are off, nothing renders.

### Part 2 — Rich submit form

Three grouped sections replace the Session 4 slim form:

**A. About the tool** — `tool_name` (required), `website` (required), `pricing_url`, `logo_url` (with help text), `company_name`, `category` (required; Alpine `x-model="cat"`), `subcategory` (only shown for category `wordpress` via `x-show="cat === 'wordpress'"`), `excerpt` (required, 240 chars max).

**B. About the AI features** — `ai_features` (required), `pricing_model` (dropdown: freemium / subscription / one-time / free / usage-based), `has_free_plan` (checkbox, Alpine `x-model="hasFree"`), `ai_on_free_plan` (checkbox, `:disabled="!hasFree"`, greyed-out styling via `:style="!hasFree && 'opacity:0.5;'"`), `starting_price_usd`, `why_ai_first` (required, 1500 chars max).

**C. About you** — `submitter_name`, `email` (required), `relationship` (I built this / I work at / I use it / I'm recommending), `source_url`, `notes`.

Honeypot `hp` and nonce stay intact. The "Update existing" tab is unchanged except for the common submitter fields at the bottom.

Server-side validation enforces the `*` fields; mismatches bounce to the flash with an explicit error.

### Schema change

`{prefix}aifirst_submissions` gains a `payload LONGTEXT NULL` column (after `body`). On existing installs the upgrader runs an `INFORMATION_SCHEMA` check and `ALTER TABLE ... ADD COLUMN` if missing — idempotent.

- `body` still carries the slim legacy shape (tool_name/website/category/ai_features/source_url/notes) so the admin list column renderer doesn't need rework.
- `payload` carries every rich-form field as a structured JSON blob. Approvals read `payload` first, fall back to `body` for pre-0.8.0 rows.

### Admin approval, enriched

`AIFirst_Submissions_Admin::approve_row()` now:

1. Decodes `payload` (falls back to `body`).
2. Builds a canonical record per the spec mapping:
   - `tool.title` = `tool_name`
   - `tool.excerpt` = `excerpt`
   - `tool.content` = `wp_kses_post(why_ai_first)`
   - `tool.categories[]` = category name (resolved from slug via `get_term_by`, falls back to the raw submitted value)
   - `tool.ai_features` → split on commas + `tool_features[]` rows with `is_native=1`
   - `tool.status` = `draft`
   - `meta.{company_name,website_url,pricing_url,logo_url,subcategory,pricing_model}` = submitted values
   - `meta.has_free_plan` / `meta.ai_on_free_plan` = 0/1
   - `meta.starting_price_usd` = submitted float, defaulting to 0
3. Runs `AIFirst_Record::validate()`, calls `AIFirst_Intake::save_record()`, marks the submission `approved` + stamps `reviewed_at`, and surfaces an `Open draft: <title>` link in the flash so the reviewer lands in the WP editor.

### Admin "View submission details"

New row action on the Submissions list (`view_details`) and a title-click that both go to `?view=<id>`. `AIFirst_Submissions_Admin::render_detail()` prints every decoded `payload` field in a clean two-column table plus Approve/Reject buttons inline. The full `why_ai_first` text + all meta fields are visible without opening the list-row bulk-action rail.

### Public-facing success state

Flash copy updated to the Session 7.2 spec:

> *Thanks — we've received your submission. A reviewer will look at it within a few days and either publish your tool or email you back if we need more information.*

No automated email is sent — infra decision (no transactional provider wired yet).

### Walk-through

| # | URL | Expect |
|---|---|---|
| 1 | Any theme front-end | *Submit Your Tool* CTA appears — either in the theme's primary nav bar or as a floating pill at top-left |
| 2 | **Tools → Settings** | Three new controls under *Submit Your Tool CTA*; flipping each kills the matching render path; flipping both kills the CTA entirely |
| 3 | `/submit/` | Three-section form renders (About the tool / AI features / About you) |
| 4 | Submit a filled form | Success flash: *Thanks — we've received your submission…* |
| 5 | **Tools → Submissions** | New row with Kind column linked to detail view |
| 6 | Click **View submission details** | Full payload rendered field-by-field, with Approve/Reject buttons |
| 7 | **Approve & create draft tool** | New `aifirst_tool` draft created with every submitted meta field populated; flash carries an *Open draft: Title* link |
| 8 | Open the draft | Editor shows the `why_ai_first` content, excerpt, all meta, taxonomies assigned |

### Deferred

- **Confirmation email to the submitter.** Deferred until a transactional provider is wired — the schema stores the email so a future job can relay from the admin's own email client manually, or automate once we pick a provider.
- **Richer subcategory list.** Hardcoded to the 8 WordPress subcats; when a real `wp_aifirst_category_meta` row exists we can switch to a live lookup.

## Session 7 — Performance + Schema.org + Design Polish (2026-11-12)

Version bumped to **0.7.0**. `AIFIRST_DB_VERSION` also bumped to 0.7.0 so the upgrader runs `AIFirst_Cache::bump_version()` and all prior transients become orphaned on first admin page load.

Committed in three slices so partial progress survived mid-session: `646603e` (7a), `9124e4f` (7b), this commit (7c).

### Part 7a — Performance caching

- New `AIFirst_Cache` class. Version-counter invalidation: every transient key is `aifirst_v<N>_<raw>`; bumping the `aifirst_cache_version` option by 1 orphans every prior key. Expiry handles cleanup — cheaper than walking `wp_options` to delete every matching transient.
- Hooks:
  - `save_post_aifirst_tool`, `deleted_post` (aifirst_tool), `edited_aifirst_category`, `edited_aifirst_feature` → `flush_tool_caches()`
  - `save_post_aifirst_comparison`, `deleted_post` (aifirst_comparison) → `flush_comparison_caches()`
  - Plugin upgrade (via `AIFirst_Upgrader::maybe_upgrade`) → `bump_version()`
- Wrapped `AIFirst_Query` methods:
  | Method | TTL | Key |
  |---|---|---|
  | `leaderboard` | 1h | `leaderboard_{limit}_{category_id}` |
  | `trending_comparisons` | 1h | `trending_cmp_{limit}` |
  | `comparisons_for_tool` | 1h | `cmp_for_{tool_id}_{limit}` |
  | `category_stats` | 15m | `catstats_{term_id}` |
  | `count_tools_in_category` | 15m | `catcount_{term_id}` |
  | `count_tools_with_feature` | 15m | `featcount_{feature_slug}` |
  | `radar_recent` | 30m | `radar_{md5 of args}` |
- Lazy-loaded home sections via the new public REST route `GET /aifirst/v1/home-section/{section}` (sections: `leaderboard`, `trending`; cached 30m server-side). `window.AIFirstLazy(cfg)` Alpine factory uses `IntersectionObserver` with a 400-px root margin to fetch each section on scroll-into-view. Hero + "This week in AI features" stay inline (LCP-friendly).

### Part 7b — Schema.org JSON-LD

`AIFirst_Schema` emits structured data in `wp_head` priority 20. Every builder reads real stored data; empty fields are omitted, not emitted as empty strings.

| Template | Schema |
|---|---|
| `single-aifirst_tool.php` | `SoftwareApplication` (name, description, applicationCategory, operatingSystem: Web, image, offers from `wp_aifirst_plans`, aggregateRating averaged from G2+Capterra sentiment with summed `reviewCount`, review[] from stored quotes) + `BreadcrumbList` + `FAQPage` |
| `single-aifirst_comparison.php` | `Article` with `about` → `SoftwareApplication[]` (the 2-3 compared tools) + `BreadcrumbList` |
| `taxonomy-aifirst_category.php` | `CollectionPage` + `ItemList` + `BreadcrumbList` + `FAQPage` |
| `taxonomy-aifirst_feature.php` | `CollectionPage` + `ItemList` + `BreadcrumbList` + `FAQPage` |
| `archive-aifirst_tool.php` | `CollectionPage` + `ItemList` + `BreadcrumbList` + `FAQPage` |
| single core post | `BlogPosting` with author, image, dates |

Output uses `wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)`.

### Part 7c — Design polish

Tokens were pulled verbatim from the decoded design artifact (`rootStyle` in the bundler template):

**Light**
```
--aif-bg:     #FAFAF8;
--aif-bg2:    #F3F1EC;
--aif-card:   #FFFFFF;
--aif-border: #E8E6E0;
--aif-text:   #1A1A1A;
--aif-sub:    #6B6B65;
--aif-accent: #2563EB;
--aif-good:   #16A34A;
--aif-warn:   #F59E0B;
--aif-bad:    #DC2626;
```

**Dark** (replaces every surface + text token above)
```
--aif-bg:     #171715;
--aif-bg2:    #1F1F1C;
--aif-card:   #1E1E1B;
--aif-border: #33322D;
--aif-text:   #F3F1EC;
--aif-sub:    #A6A399;
```

Plus typography scale (`--aif-size-h1/h2/h3/base/sm/xs`, weight tokens), spacing (`--aif-space-1` through `--aif-space-8` on an 8-px grid), border-radius tokens, three shadow tokens, and the font-family `Inter, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif`. Inter is enqueued from Google Fonts.

**10-bar maturity**. The design source uses a uniform `#2563EB` fill. To honour both the design *and* the spec's request for a visible gradient:

- Ten independent CSS custom properties `--bar-1` … `--bar-10` default to `var(--aif-accent)`. A theme can swap the ramp in one place by overriding these on `:root`.
- `.aifirst-bars--gradient` opt-in wrapper class ships the red → amber → green ramp (`#DC2626` → `#166534`).
- `AIFirst_Components::maturity_bars()` applies the gradient class by default; strip it from the wrapper class string to go back to uniform accent.

**Dark-mode toggle.** Three-state cycle (System → Light → Dark). Persisted to `localStorage['aifirst_theme']`. FOUC prevention: an inline `<script id="aifirst-fouc">` printed in `wp_head` priority 1 reads localStorage and sets `[data-theme]` on `<html>` before CSS paints. The toggle button is a floating pill at top-right (same corner as the stack badge); at ≤720 px it drops to its own row to avoid overlap. Alpine factory `window.AIFirstThemeToggle(cfg)` handles the state machine.

**Per-template visual audit is deferred.** The design token swap flows through the whole stylesheet because every component already pulls from CSS custom properties, so the site inherits the correct palette, typography, and shadows site-wide. But a per-template pass (hero spacing on `single-aifirst_tool.php`, filter row on `taxonomy-aifirst_category.php`, A-Z jumper on `archive-aifirst_tool.php`, etc.) hasn't been done yet. Tracking as a Session 7d backlog item — purely CSS tweaks, no markup needed.

### Walk-through

1. **Caching** — load home twice within 30 s. Second request's REST responses include `"cached": true`. Save any tool → reload a category page → counts update (invalidation fires via `save_post_aifirst_tool`).
2. **Schema** — `view-source:/tool/<slug>/`, grep `application/ld+json`. Expect three blocks: SoftwareApplication, BreadcrumbList, FAQPage (FAQ block present only when the tool has FAQ rows). Validate in [Google Rich Results Test](https://search.google.com/test/rich-results) after deployment.
3. **Dark mode** — click the top-right pill. Cycles System → Light → Dark. Reload: no flash of light mode when Dark is selected (FOUC script applies the attribute before CSS).
4. **Gradient bars** — `/tool/<slug>/` with maturity 10 shows the full red-to-green ramp. Lower scores show only the first N segments of the ramp.

### Deferred

- **Theme toggle in the actual site header.** Ships as a floating pill because no theme hook is portable across classic + block themes.
- **Design's rainbow bar colors verified against decoded source.** The design uses uniform accent; the ramp I shipped is semantically useful but editorial — a future session should pick one per the content team's preference.

### 7d — Per-template visual polish (2026-11-12, 0.7.1)

CSS-only pass; no markup changes. All improvements target existing class names so every template inherits them without edits.

- **Typography wired to tokens.** `.aifirst-h1 / h2 / h3` now consume `--aif-size-h1 / h2 / h3` with the design's letter-spacing and line-height. Prior inline sizes stay as fallback, but the token values win when the class is present.
- **Container padding** uses `--aif-space-6 / 7` on the 8-pt grid (32-px side gutters, matching the design); drops to `--aif-space-4` (16 px) at ≤720 px.
- **Focus-visible outlines.** Every interactive element inside `.aifirst-shell` paints a 2-px accent outline with 2-px offset on keyboard focus.
- **Card hover polish.** Tool cards lift subtly on hover (border → accent, small shadow). All hover/tab/filter transitions run at 120–160 ms; a `prefers-reduced-motion` rule kills every transition for users who opted out.
- **Tool card density tightened.** Padding, gap, title/sub sizes tuned to the design. On mobile the card wraps; the stack-toggle button drops to its own full-width row at the bottom.
- **Stat strip** matches the design's `14 × 18` padding at desktop and stacks vertically on mobile with the `·` separators hidden.
- **Filter sidebar + options** get consistent `--aif-space-*` paddings and a subtle hover background.
- **Table rows** gain a hover-highlight.
- **FAQ accordion** has roomier `--aif-space-4` padding around questions and a transition on the `+ / −` caret.
- **Radar rows, compare rows, newsletter**: tightened padding, added hover affordance, mobile stacking of the newsletter field group.
- **Two- and three-column layouts** now collapse at ≤900 px instead of only ≤1100 px, so tablets and medium viewports don't lose the filter sidebar off-screen.
- **A-Z jumper** gets `scroll-margin-top: 64px` on mobile so the letter anchor doesn't disappear behind any sticky site header.
- **Reduced motion** respected site-wide.

What's intentionally still inline in templates: one-off spacing like `margin-top:28px` on `<section>` wrappers in the tool page. These are stable across pages and don't need class extraction — the polish lives in the shared components (card / pill / tabs / stat strip / FAQ) which every template consumes.

### Walk-through (updated for 7d)

1. Hover any tool card → border flips to accent, small shadow, cursor on title. Keyboard-tab onto it → visible accent outline.
2. On `/tool/<slug>/`: hero stacks avatar / title / badges / button row at 720 px; stat strip stacks rows.
3. `/tools/` filter sidebar collapses above the main list at 900 px; A-Z jumper taps land on the right letter heading with offset.
4. Any FAQ accordion: question rows have the accent focus outline on keyboard-tab; caret transitions smoothly.
5. Toggle dark mode → all polish rules inherit correctly (hover backgrounds, shadows removed from avatars in dark, focus outline still visible).

## Session 0.6.1 — Hotfix (2026-11-11)

Version bumped to **0.6.1**. No schema changes.

### Changed

- **Share button on `/stack/` was broken.** The old inline `@click` called `navigator.clipboard.writeText()` without `await`ing it and wrapped the rest of the handler in a synchronous `try/catch`, so a rejected promise (insecure context, a user gesture gate, a permission denial) was never caught. The button appeared to succeed but nothing landed in the clipboard, and no fallback ran.
- Moved the Share logic to a factory `window.AIFirstShareStack(config)` in `assets/js/public.js` (same Session 5 hotfix pattern — one JSON-safe `x-data` call in the template). The factory tries three paths in order: (1) `navigator.clipboard.writeText()` with proper `await` in a secure context, (2) legacy `document.execCommand('copy')` on a hidden textarea, (3) `window.prompt()` so the viewer can copy out by hand. Success toasts and 2.5-second **Copied** state fire from the factory, not from the template.
- Audited every other inline multi-line `@click` in `templates/public/stack.php`. Only the **Save this stack** button in URL mode qualified — moved to a parallel factory `window.AIFirstSaveStack(config)` so the slug-replay logic lives in JS, not interpolated PHP. The factory also respects the 50-slug cap and emits a different toast when the cap is hit mid-save. The **Clear stack** button stays inline: it's single-line, all-sync, and only touches the exposed `window.AIFirstStack.clear()` + store state.
- `esc_js()` on a JS string literal was converted to `esc_attr( wp_json_encode( … ) )` in the Clear-stack confirm call for safety.

### How to verify

- `/stack/` with two tools → click **Share this stack** → button flips to **✓ Copied**, toast appears, paste anywhere to see `…/stack/slug+slug/`.
- Same page served from an insecure origin (HTTP) or an older browser → the `execCommand` fallback kicks in; same toast + button flip.
- Clipboard still refused → `window.prompt` appears with the URL pre-filled.
- Open a shared `/stack/slug+slug/` URL in a fresh browser → click **Save this stack** → cookie is written, badge updates. If the shared URL carries more than 50 slugs, the toast says "Saved what fit — stack is full at 50 tools."

## Session 6 — My Stack (2026-11-11)

Version bumped to **0.6.0**. `AIFIRST_DB_VERSION` bumped to 0.6.0 so the upgrader sets the rewrite-flush flag; no schema change this session (`create_tables()` is idempotent).

### Routes

- `/stack/` — reads the `aifirst_stack` cookie, renders the current viewer's stack.
- `/stack/jasper+grammarly+hubspot/` — URL-driven, shareable; parses the `+`-separated slugs, renders that stack without touching the viewer's cookie. The page offers a **Save this stack** button that copies the shared slugs into the cookie.

Both rules are registered in `AIFirst_Public::add_rewrites()`; query var `my_stack_tools` carries the URL segment. `template_include` maps `aifirst_page=stack` → `templates/public/stack.php`.

### Cookie contract

- Name: `aifirst_stack`
- Value: comma-separated `tool_id` slugs, each matched to `^[a-z0-9-]+$`, deduped
- Expiry: 180 days; `path=/`; `SameSite=Lax`; `Secure` only on HTTPS
- Hard cap: 50 entries — the Alpine store ignores adds beyond that and surfaces a toast via the Session 4 `AIFirstToast()` helper
- Mirror: the slug list is also written to `localStorage[aifirst_stack_v1]` so it still restores if the browser dropped the cookie but kept storage

### Alpine wiring

- **Store `aifStack`** — initialised on `alpine:init` from `aifReadStack()`, exposes `slugs`, `count`, `has(slug)`, `add(slug)`, `remove(slug)`. Writes go through `aifWriteStack()` which updates both the cookie and localStorage in one call.
- **Factory `window.AIFirstStackToggle(cfg)`** — the Session 5 hotfix pattern: one small `x-data="AIFirstStackToggle(<?php json ?>)"` call, factory lives in `assets/js/public.js`. Reads `this.$store.aifStack.has(cfg.toolId)` for its `inStack` state and calls `add()`/`remove()` with the right toast.
- **`window.AIFirstStack` helpers** — `read()`, `write()`, `clear()`, `max` — exposed for templates that need to clear the stack (the `/stack/` page's Clear-stack button).

### Components

- `AIFirst_Components::stack_toggle_button( $tool_id, $variant )` — renders the toggle button. `$variant` is `'card'` or `'hero'` for CSS size variants. Caller-safe: no-op when `$tool_id` is empty.
- `AIFirst_Components::stack_header_badge()` — floating pill (top-right, fixed). Injected via `wp_footer` on every plugin-owned screen (new `AIFirst_Public::render_stack_badge()`). `x-show="$store.aifStack.count > 0"` so it hides when the stack is empty.
- `AIFirst_Components::tool_card()` — restructured in 0.6.0: the card is now a `<div>` containing a `<a class="aifirst-tool-card__link">` plus a sibling `<button class="aifirst-stack-btn aifirst-stack-btn--card">` (buttons can't legally nest inside `<a>`). CSS keeps the exterior visual unchanged.

### Query helpers (`AIFirst_Query`)

All DB-side. Each one prepares every variable; each one caps result rows.

- `stack_slugs_from_request()` — single source of truth for "what slugs is this request asking about". Precedence: URL segment > cookie > empty. Returns `{ slugs, source }` (source ∈ `url|cookie|empty`).
- `stack_resolve_tool_ids( $slugs )` — maps slugs → `[ post_id => tool_meta row ]`, order preserved, published tools only.
- `stack_aggregate_features( $input )` — unique features across the stack, native/third-party totals, count of tools with free AI, sum of `starting_price_usd`. Accepts slugs, post_ids, or already-resolved rows.
- `stack_missing_features( $input, $limit )` — features present in the same categories but not in any stack tool, ranked by frequency. Each row also carries up to 3 top candidate tools (by maturity) so the template can render "Try: X, Y, Z".
- `stack_category_gaps( $input, $limit )` — categories not represented, ranked by category tool count. Each row carries the top 3 tools in that category.

### `/stack/` template sections

1. **Your stack** — `tool_card()` grid, empty-state with top-5 popular picks when empty. **Share this stack** copies `/stack/<slugs>/` to clipboard (Alpine + `navigator.clipboard.writeText` with a `window.prompt` fallback on refusal). **Clear stack** button (cookie mode only) confirms, calls `AIFirstStack.clear()`, empties the Alpine store, reloads.
2. **What you're already paying for** — stat strip with unique-feature count / native / third-party / free-AI tools / summed starting prices.
3. **AI features you might be missing** — up to 10 rows, each with feature name, tool count, and "Try: top 3 tools" linking out.
4. **Gaps in your stack** — up to 10 category cards, each linking to the category archive + listing the top 3 tools.

In URL mode, the page shows a **Save this stack** button instead of Clear.

### Why no server-side state

The spec is explicit: no login, no DB table. Per-visitor stack lives entirely in the client (cookie + localStorage mirror). Server reads it only via `$_COOKIE['aifirst_stack']` on request, sanitises every slug with `sanitize_title`, and validates each one against `wp_aifirst_tool_meta` through `stack_resolve_tool_ids()` so a tampered cookie can't cause a bad SQL query or a non-published tool to appear.

### URLs to verify

| Step | URL | Expect |
|---|---|---|
| 1 | `/tools/jasper/` | **+ Add to my stack** in hero → click → button becomes **✓ In your stack**, badge shows "My Stack 1" |
| 2 | `/tools/grammarly/` | Same flow, badge shows "My Stack 2" |
| 3 | `/tools/jasper/` (reload) | Button already reads **✓ In your stack** — cookie persisted |
| 4 | `/stack/` | "Your stack" shows Jasper + Grammarly; stat strip + missing features + gaps rendered |
| 5 | Click **Share this stack** | Clipboard carries `https://…/stack/jasper+grammarly/` |
| 6 | Open that URL in incognito | Same stack, no cookie set (observe `/stack/` in incognito is empty) |
| 7 | In incognito, click **Save this stack** | Cookie set, badge count updates |
| 8 | Click **Clear stack** (cookie mode only) | Confirmation → cookie cleared → empty state with popular picks |
| 9 | Toggle 51 different tools | 51st click is rejected with a "stack is full" toast |

### Deferred / simplified

- **Theme-header link** — spec allows a floating pill as a fallback "if the theme doesn't let you hook it". No theme hook is portable across classic + block themes, so the plugin ships only the floating pill. A theme can still render its own link; the badge coexists.
- **Monthly cost estimate** — summed `starting_price_usd` is a lower-bound estimate (pricing often scales with seats, annual vs monthly, etc.). Surfaced as "Starting at …" so the label matches the honesty of the data.
- **No `aifirst_stack_meta` admin-side analytics** — stacks are client-only by design; if we ever want "N users have Jasper in their stack", we'd add an opt-in, consented endpoint later.

## Session 0.5.1 — Hotfix (2026-11-11)

Version bumped to **0.5.1**. No schema change, no `AIFIRST_DB_VERSION` bump.

### Changed

- **Fix 1 — Blog metabox context.** `AIFirst_Blog::add_metabox()` now registers the "Related AI tools" box with context `'normal'` (was `'side'`). Gutenberg renders `'side'` boxes in a drawer that is sometimes hidden or won't expand; `'normal'` puts the box below the main editor as an always-expanded section.
- Added a defensive `ensure_post_type_support()` on `init` priority 20 that calls `add_post_type_support( 'post', 'custom-fields' )` when a theme / another plugin has stripped it. Core keeps it on by default, so this is belt-and-braces.

### Verified only (no code changes)

- **Fix 2 — "Related comparisons" sidebar.** Already correct. Session 5 stores the comparison tool_ids via `wp_json_encode()`, which produces `["jasper","grammarly"]`. WordPress's `maybe_serialize()` leaves string values alone, so the stored `meta_value` is that same JSON string verbatim — **not** PHP's `a:2:{…}` format. The `LIKE %"<slug>"%` needle in `AIFirst_Query::comparisons_for_tool()` and `comparison_for_tool_pair()` matches correctly. Verified with a round-trip check locally.

### How to verify locally

| Fix | URL | Expected |
|---|---|---|
| 1 | `wp-admin/post-new.php` | "Related AI tools" box appears expanded **below** the main editor |
| 1 | Publish a post with `jasper, grammarly` in the box, then visit it on the frontend | Post renders a "Related AI tools" block at the end with tool cards for both |
| 2 | `/tool/jasper/` | "Related comparisons" sidebar card lists the Jasper vs Grammarly comparison |
| 2 | `/tool/grammarly/` | Same comparison appears |
| 2 | `/tool/mailchimp/` (no comparison references it) | No "Related comparisons" card (block hides when the list is empty) |

## Session 5 — Comparisons, admin inboxes, subscribers, blog (2026-11-09)

Version bumped to **0.5.0**. `AIFIRST_DB_VERSION` is `0.5.0` — the upgrader auto-adds the new `aifirst_subscribers` table + `reviewed_at` columns + backfills `pending → new` on the next admin page load.

### Hotfix (0.4.2)

- Report-modal `x-data` was blowing up because the multiline JS body contained JSON-encoded strings whose double quotes terminated the HTML attribute. Moved the Alpine component to a factory `window.AIFirstReportModal()` in `assets/js/public.js`; `report_modal_trigger()` now passes a JSON-safe config through one small `x-data="AIFirstReportModal(...)"` call.
- Audited every `x-data` in the codebase. The report modal was the only broken one. The newsletter form was simple-literal but we converted it to the same factory pattern (`AIFirstNewsletter`) because Session 5 needed an actual backend anyway. The remaining three (`{ tab: 'features' }`, `{ tab: 'new' }`, `{ open: null }`) are safe and unchanged.

### Carry-over verification

- Compare edge cases (empty / one-tool / same-tool / distinct) — **already correct**, verified only. No changes to the 4.5 implementation.
- Maturity breakdown colors — **already correct**, verified only. `.aifirst-score--green/amber/red` are present in `assets/css/public.css` and the template renders the whitelisted color.

### New: Comparison CPT

- `AIFirst_Comparison` registers `aifirst_comparison` (public, show_in_rest, supports title/editor/revisions/excerpt, rewrite `vs`, menu icon `dashicons-columns`, menu under Tools).
- Post meta (all persisted by the save handler after nonce + capability check + enum validation):
  - `_aifirst_vs_tool_ids` — JSON array of 2–3 slugs; the save handler drops any slug that isn't present in `wp_aifirst_tool_meta` so bogus slugs can't persist.
  - `_aifirst_vs_verdict_budget`
  - `_aifirst_vs_verdict_enterprise`
  - `_aifirst_vs_verdict_use_case_a`
  - `_aifirst_vs_verdict_use_case_b`
- Admin metaboxes `Tools in this comparison` and `Verdicts` on the Comparison edit screen.
- Public: `/vs/<slug>/` renders `templates/public/single-aifirst_comparison.php` (hero, 2–3 tool cards, verdict banner, metric matrix, feature matrix, long-form body).

### Compare runtime integrates curated content

- `templates/public/compare.php` calls `AIFirst_Query::comparison_for_tool_pair()` on the current unique column set. Match is **order-independent** (set equality). On a hit, the verdict banner replaces the Session 4 placeholder and the comparison body appears under "What This Comparison Actually Means" (+ a link to the full `/vs/<slug>/` page). On a miss, the Session 4 placeholder copy stays.

### New query helpers (`AIFirst_Query`)

- `comparisons_for_tool( $tool_id, $limit )` — published comparisons mentioning a tool, newest first. LIKE-match on the JSON meta_value.
- `comparison_for_tool_pair( array $slugs )` — returns the one matching comparison (set equality after sanitising and sorting both sides) or null.
- `trending_comparisons( $limit )` — most recent published comparisons for the home "Trending Comparisons" section.

### New components

- `AIFirst_Components::tool_comparisons_sidebar( $tool_id )` — sidebar card listing comparisons that include the current tool. Rendered on `single-aifirst_tool.php`.
- `AIFirst_Components::trending_comparisons( $limit = 6 )` — home-page rail. Replaces the placeholder block from Session 4.
- `AIFirst_Components::comparison_link_row( $post )` — reusable "A vs B →" row.
- `AIFirst_Components::related_tools_block( $slugs )` — block injected at the end of core WP posts.

### Admin inbox — Reports

- `AIFirst_Reports_Admin` + `AIFirst_Reports_List_Table` under **Tools → Reports** with a `(N)` badge counting `status='new'`.
- Columns: Tool, Kind, Body excerpt (60 chars), Email, Status, Submitted.
- Filters: Status, Tool, Kind. Search over body + email.
- Row actions: Mark reviewed / Mark resolved / Reject / Delete. Bulk actions mirror the row actions.
- Status column backfilled from `pending` → `new` by the upgrader. `reviewed_at` added by dbDelta — the column is nullable; status transitions write `current_time('mysql')` to it.

### Admin inbox — Submissions

- `AIFirst_Submissions_Admin` + `AIFirst_Submissions_List_Table` under **Tools → Submissions** with a `(N)` badge.
- Columns: Kind (new tool / update), Target tool, Body (parsed JSON summary), Email, Status, Submitted.
- Filters: Status, Kind. Search over body + email + tool_id.
- Row actions: Approve / Reject / Delete. Bulk: same.
- **Approve workflow**: for both `new` and `update` submissions, the handler reconstructs a canonical record from the stored JSON (title, website, category, ai_features, notes → tool_features / meta), runs it through `AIFirst_Record::validate()`, then calls `AIFirst_Intake::save_record()` with `status: draft`. On success, the submission row is marked `approved` and `reviewed_at` is stamped. Validation failures flash the exact reasons on the admin page.

### Newsletter subscribers

- New table `{prefix}aifirst_subscribers` created by the upgrader. Columns: `sub_id, email (UNIQUE), scope (all|category|tool|feature), scope_target, source, confirmed, confirmed_at, source_ip, created_at`. Indexes: `uniq_email`, `(scope, scope_target)`, `confirmed`.
- AJAX endpoint `aifirst_subscribe` (anonymous allowed) — nonce, honeypot, 5/hour-per-IP transient throttle. Upserts on email.
- Newsletter form now calls `window.AIFirstNewsletter()` factory from `assets/js/public.js`, posts to the AJAX endpoint, shows a toast on success and an inline error on failure. The form carries hidden `scope` / `scope_target` / `source` fields so a signup from a tool page can be stored with the right scope later (today everything pages pass `all`/`home`; tool/category forms can pass `tool`/<tool_id> etc. when we wire them in).
- Admin page **Tools → Subscribers** — filtered list (scope, confirmed), server-side pagination, and a nonce-protected **Export CSV** button that streams the currently-filtered rows.

### Blog related-tools

- `AIFirst_Blog` adds a sidebar metabox on the core post editor with a comma/newline-separated slug list. Stored in post meta `_aifirst_related_tools` as a JSON slug array (max 10).
- At render time, `the_content` filter appends a "Related AI tools" block when the meta is present on a singular post. Block reuses `AIFirst_Components::tool_card()` so the styling matches the directory pages.
- The plugin's `public.css` is enqueued on blog posts that carry related tools, so the block works on any theme.

### Schema changes (0.5.0)

- `{prefix}aifirst_subscribers` — new table (fields above).
- `{prefix}aifirst_reports` — `status DEFAULT 'new'`; new `reviewed_at DATETIME NULL`. Existing `pending` rows backfilled to `new`.
- `{prefix}aifirst_submissions` — `status DEFAULT 'new'`; new `reviewed_at DATETIME NULL`. Existing `pending` rows backfilled to `new`.
- `AIFirst_Activator::migrate_post_dbdelta()` carries both backfills, idempotent.
- The 0.4.2 → 0.5.0 upgrade requires no reactivation. The upgrader's rewrite-flush flag (added in Session 4) covers the new `/vs/` CPT rewrite.

### Security

Every admin page enforces `manage_options`; every action handler is nonce-protected (`check_admin_referer`). The subscribe AJAX endpoint is anonymous-allowed by design — guarded by nonce + honeypot + per-IP rate limit. Approval workflows validate the canonical record through `AIFirst_Record::validate()` before calling intake. All output escaped (`esc_html`, `esc_url`, `esc_attr`, `wp_kses_post`).

### Known-deferred

- **Double opt-in for subscribers.** The `confirmed` column is populated but we don't send a confirmation email yet. Deferred until we pick a transactional provider.
- **Comparisons admin list column.** Standard WP CPT listing is adequate for now; a dedicated "pending approval" column makes sense when we add editorial review.
- **Blog related-tools metabox UX.** Currently a plaintext slug list. Autocomplete against `wp_aifirst_tool_meta` would be nicer; deferred.

## Session 4.5 — Polish (2026-11-09)

Version bumped to **0.4.1**. No schema changes, no new tables.

### Code changes

- **Fix 1 — tool_card shows the right category.** `AIFirst_Components::tool_card()` now checks `is_tax( 'aifirst_category' )` and, when the viewer is on a category archive, uses the matching term from the tool's categories instead of the alphabetically first one. Falls back to `$cats[0]` on every other screen.
- **Fix 2 — Compare empty / single / same-tool states.** `templates/public/compare.php` now dedupes columns by `tool_id` and only renders the matrix blocks when `$distinct_count >= 2`. When fewer than two distinct tools are resolved it shows "Pick at least two tools to compare."; when the viewer repeated a tool across two slots it shows a flash warning "Pick different tools to compare." and skips the matrices.
- **Fix 3 — Maturity breakdown score color.** `templates/public/single-aifirst_tool.php` now reads `score_color` per row, whitelists it to `green|amber|red`, and emits `.aifirst-score--<color>`. CSS defines the three classes (`--green/#15C39A`, `--amber/#F59E0B`, `--red/#EF4444`). Unknown / empty values fall back to amber.
- **Fix 5 — Breadcrumb includes the category.** The tool page breadcrumb is now `Home / Tools / <first category (link)> / <tool title>`. The category link comes from the tool's first category by term order — `get_the_terms()` hands them back in that order and `$cat` was already computed at the top of the template for the hero pill, so no extra query.
- **Fix 6 — Report-a-change modal switches to AJAX.** The modal now intercepts submit, posts to `admin-ajax.php` with action `aifirst_submit_report`, closes on success, and fires a transient toast "Thanks — your report was recorded." via the new `window.AIFirstToast()` helper. New `AIFirst_Reports::handle_ajax()` handler reuses the same nonce (bound to the tool), honeypot, and 60-s-per-IP throttle as the admin-post handler and talks JSON via `wp_send_json_success/error()`. The admin-post handler stays as a no-JS graceful fallback. Enum changed to the Session 4.5 spec: `wrong_info, pricing_changed, feature_added, feature_removed, other` (column is `VARCHAR(60)`, no migration needed).

### Verified-only (no code changes)

- **Fix 4 — "Same company" sidebar.** Already correct in Session 4. The block is wrapped in `<?php if ( ! empty( $same_co ) ) : ?>`, so the entire card is skipped when no siblings share the current tool's `company_group_id`. The "hide entirely when there are no siblings" choice from the spec was already in place.

### URLs to click to verify

| Fix | URL | Expected |
|---|---|---|
| 1 | `/category/email-marketing/` (or whatever slug you have) | Each card's sub-label shows the queried category, not `Content Marketing` |
| 2a | `/compare/` | Empty selectors + "Pick at least two tools to compare." No matrices |
| 2b | `/compare/jasper/jasper/` | Warning banner + skipped matrices |
| 2c | `/compare/jasper/grammarly/` | Full metric matrix + feature matrix |
| 3 | `/tool/jasper/` | AI Maturity breakdown rows render in mixed green/amber/red per `score_color` |
| 4 | `/tool/mailchimp/` | Sidebar's "Same company" block appears only when a sibling exists |
| 5 | `/tool/jasper/` | Breadcrumb reads `Home / Tools / <category> / Jasper`, category is clickable |
| 6 | `/tool/jasper/` | Click "Report a change" → modal opens → submit → modal closes + toast appears |

## Session 4 — Public frontend (2026-11-08)

Version bumped to **0.4.0**. Every page in the design now renders from the plugin.

### What shipped

| Route | Template | Data it reads |
|---|---|---|
| `/` (opt-in) | `front-page.php` | counters, radar last 14 d, leaderboard, universal features, home FAQ |
| `/tools/` | `archive-aifirst_tool.php` | CPT archive with filter sidebar + A–Z jumper |
| `/tools/:slug/` | `single-aifirst_tool.php` | tool_meta + 6 child tables + relationships + same-company siblings |
| `/categories/:slug/` | `taxonomy-aifirst_category.php` | category_meta + CPT list + radar sidebar |
| `/features/` | `features-index.php` | aifirst_feature grouped by `feature_meta.feature_type` |
| `/ai-features/:slug/` | `taxonomy-aifirst_feature.php` | feature_meta + tools_with_feature + tools_without_feature |
| `/changelog/` | `changelog.php` | radar table with tool/type/period filters + subscribe |
| `/compare/:a/:b/:c?` | `compare.php` | metric matrix + feature matrix across up to three tools |
| `/submit/` | `submit.php` | two-tab form posting to `admin-post.php` → `aifirst_submissions` |
| Overlay | `single-aifirst_tool.php` modal | form posting to `admin-post.php` → `aifirst_reports` |

Templates live in `templates/public/`. Themes override by placing a file at `theme/aifirst/<same-filename>` — the dispatcher checks `locate_template()` before falling back to the plugin copy.

### New plumbing

- `AIFirst_Public` — registers the four pretty-URL rewrites (`/changelog/`, `/submit/`, `/compare/*`, `/features/`), four query vars (`aifirst_page`, `aifirst_cmp_a/b/c`), the `template_include` filter, and conditional asset enqueue (only on plugin-owned screens).
- `AIFirst_Query` — every read-side SQL call the templates need, in one place. Each method takes a plain argument and returns rows; no inline `$wpdb->prepare()` in templates.
- `AIFirst_Components` — reusable render functions. Public API: `maturity_bars()`, `free_ai_badge()`, `plan_pill()`, `category_pill()`, `tool_card()`, `faq_block()`, `avatar()`, `breadcrumbs()`, `newsletter_form()`, `report_modal_trigger()`, `date_display()`.
- `AIFirst_Submissions` — processes the `/submit/` form. Writes to the new `aifirst_submissions` table; nonce + honeypot + 60-s-per-IP throttle.
- `AIFirst_Reports` — processes the Report-a-change modal on tool pages. Writes to the new `aifirst_reports` table with the same security envelope.

### Template override pattern

```
# plugin ships
wp-content/plugins/aifirstsaas-directory/templates/public/single-aifirst_tool.php

# theme can override by placing
wp-content/themes/my-theme/aifirst/single-aifirst_tool.php
```

`template_include` consults `locate_template( array( 'aifirst/<basename>' ) )` first and falls back to the plugin copy. Overrides work on any theme (classic or block) because the dispatcher returns a template path — WordPress still renders it inside the current theme's `get_header()` / `get_footer()`.

### New tables

| Table | Purpose |
|---|---|
| `aifirst_submissions` | New-tool / update-existing form submissions. `(kind, tool_id, body JSON, email, status, source_ip, created_at)` — indexed on `status, created_at` and `tool_id`. |
| `aifirst_reports` | Change-report modal entries. `(tool_id, kind, body, email, status, source_ip, created_at)` — indexed on `(tool_id, created_at)` and `status`. |

Both carry an IP for abuse review. Neither exposes any admin UI yet — Session 5 will add a moderation screen.

### Front page is opt-in

The dispatcher only intercepts the home page when `get_option( 'aifirst_own_home' )` is truthy. Otherwise the theme's home runs as-is. To enable: in wp-admin, `Tools → All Tools → …` isn't the right place yet — for now flip the option directly:

```bash
wp option update aifirst_own_home 1
```

A proper toggle on the Settings page lands in Session 5.

### Rewrite flush

The 0.3.0 upgrader now also stores an `aifirst_needs_rewrite_flush = 1` flag, which `AIFirst_Public::maybe_flush_rewrites()` consumes on the next `init` (priority 99) and clears. One extra flush per upgrade. After that the new `/compare/`, `/submit/`, `/changelog/`, `/features/` rules are bound.

### Assets

- `assets/css/public.css` — tokens (`--aif-bg`, `--aif-bg2`, `--aif-card`, `--aif-border`, `--aif-text`, `--aif-sub`, `--aif-accent`, plus `--aif-good/warn/bad`), both light and dark via `prefers-color-scheme` **and** an explicit `data-theme="dark|light"` override. Component styles for every reusable piece. Mobile breakpoints at 1100/960/720/600.
- `assets/js/public.js` — tiny companion to Alpine: clears URL flash params after 3s and provides `AIFirstGoCompare( a, b, c )` for the compare selector.
- `alpinejs@3.14.1` loaded from `cdn.jsdelivr.net` with `defer`. No build step, no React.

### Decisions

- **Dispatcher, not the WP template hierarchy, decides routing.** `template_include` short-circuits with a plugin file for our screens, so themes don't need to know about the CPT/taxonomy. Themes that want to override still can — the override check runs first.
- **Taxonomy slug stays at `ai-features`.** Changing it to `features` would collide with the `/features/` index rewrite. The design calls the top-level section "AI Features" and hits `/features/` for the index; the detail pages live under `/ai-features/<slug>/`. Documented here so later sessions don't try to "fix" it.
- **Compare is query-driven in Session 4.** No curated comparison CPT yet. The page renders a metric matrix + the union of features across the picked tools. Curated long-form comparison pages (and the home "Trending Comparisons" list) land in Session 5.
- **Alpine for interactivity.** Zero build chain, CDN-loaded, defer-attributed. Used by: tool-page tab bar, FAQ accordion, report modal, submit-form tab toggle. Any filter today is POST-to-GET form submit — good enough for the current scale (dataset is small, and server rendering keeps crawlable URLs).
- **Submissions and reports are public forms.** Bound to nonces + honeypot + IP throttle; no capability check (otherwise logged-out visitors couldn't submit). The REST write path (`POST /aifirst/v1/tool`) stays `manage_options`-only and is untouched.
- **`aifirst_own_home` guards the homepage.** On a site where the directory is the whole site, the plugin owns `/`. On a site where the plugin lives inside a bigger brand, the theme's home still runs. One line to flip.
- **No shortcode this session.** The front-page template handles the home. If a shortcode is needed for mid-page composition in Session 5 we can wrap the same components — they're all callable statics.

### Backlog for Session 5

- Admin moderation screens for submissions + reports (list, approve, reject, archive).
- Curated comparison CPT with long-form "What This Comparison Actually Means" copy + related comparisons.
- Blog using core WP Posts with a `blog_category` taxonomy and an `aifirst_related_tools` post meta.
- My Stack derived view (depends on richer feature data per tool).
- Newsletter subscriber persistence (currently the form fires but doesn't save).
- Settings-page toggle for `aifirst_own_home`.
- Full-text search / indexed search for tools + features + categories.

## Session 3 — Design-aligned schema expansion (2026-11-08)

Version bumped to **0.3.0**. Scope: close every schema gap between the plugin and the published design, plus the four tool-shape items pulled forward from Session 4 so the tool contract is now frozen.

### New tables (all `{wpdb->prefix}aifirst_…`)

| Table | Purpose | Key cols |
|---|---|---|
| `tool_features` | The rich per-tool feature join. A taxonomy term tags a tool with a feature; this row says *at what plan, status, since when, native or 3rd-party*. | `(tool_id, feature_slug)` unique |
| `maturity_breakdown` | Per-criterion rows that back the "AI Maturity breakdown" card on the tool page. | `(tool_id, order_index)` |
| `industries` | Industries served, with a percentage per row. Backs the "Top industries" bars on the tool page. | `(tool_id, order_index)` |
| `sentiment` | Review-source scores (G2, Capterra, …) with review counts and the deep-link URL. | `(tool_id, source)` unique |
| `quotes` | Short user quotes with speaker role, for the Sentiment tab. | `(tool_id, order_index)` |
| `category_meta` | Long-form content for the Category detail page (icon, intro, what AI does well, what's immature, honest observation, most-common AI, fastest-growing, buyer's checklist JSON). | `term_id` unique |
| `feature_meta` | Long-form content for the Feature detail page (color, universal vs category-specific, description, why it matters, evaluate[], related features[], how it works surface/deeper, vendors-don't-tell-you[], buyer's checklist[]). | `term_id` unique |

### Column changes on existing tables

- **`tool_meta.company_size_smb / _mid / _ent`** — type changed from `TINYINT(1)` boolean to `TINYINT UNSIGNED` percentage (0–100). The three fields together represent the company-size distribution the design renders as horizontal bars.
- **`tool_meta.company_group_id`** — new `VARCHAR(191) NOT NULL DEFAULT ''` with its own index. A free-form slug (e.g. `atlassian`) shared across sibling tools made by the same company. Backs the "Same company" sidebar block on the tool page.
- **`cannot_do.workaround`** — new `TEXT NULL`. The design shows a short grey workaround line under every `✗` limitation.

### DB upgrade path

New `AIFirst_Upgrader` class runs on `plugins_loaded` priority 5. It compares the stored `aifirst_db_version` option with the `AIFIRST_DB_VERSION` constant and, if behind, calls `AIFirst_Activator::create_tables()` + `migrate_post_dbdelta()`. Both routines are idempotent: `create_tables()` is pure `dbDelta`, `migrate_post_dbdelta()` issues defensive `ALTER TABLE MODIFY COLUMN` for the three `company_size_*` fields in case dbDelta's type-change path missed them.

This means: from 0.2.0 to 0.3.0, the user does **nothing** — the first admin page load after `git pull` runs the migration. No reactivation required.

### Canonical record contract (0.3.0)

Top-level keys of a record are now:

```
tool, meta, plans, faq, radar, cannot_do, relationships,
tool_features, maturity_breakdown, industries, sentiment, quotes,
category_meta, feature_meta
```

- `tool.ai_features` (the flat tag list) is still accepted but is **auto-derived from `tool_features`** when both are present — the sanitizer merges the names out of `tool_features` back into `ai_features` so the taxonomy relationship still fires.
- `meta.company_group_id` — slug-sanitized.
- `meta.company_size_{smb,mid,ent}` — integers 0–100 (clamped). Formerly 0/1.
- `meta.expert_take` — upgraded from `sanitize_textarea_field` to `wp_kses_post` so the design's 3-paragraph HTML survives.
- `cannot_do[].workaround` — new `TEXT`.
- Radar `change_type` accepts **design labels as aliases** (`"New Feature"`, `"Plan Change"`, `"Removed"`) in addition to the canonical kebab-case (`new-feature`, `pricing-change`, `deprecated`). Storage is always canonical; display re-labels at the frontend.
- `tool_features[]` entries: `{feature_name, feature_slug (auto), plan (Free|Starter|Pro|Enterprise|Add-on), status (stable|beta|alpha|deprecated|coming-soon), is_native (0|1), since, feature_note}`. Dedup by `feature_slug` — last one wins.
- `maturity_breakdown[]` entries: `{order_index, criterion, score_display, score_numeric, score_color}`.
- `industries[]` entries: `{order_index, name, pct}`.
- `sentiment[]` entries: `{source, score (0–5), review_count, source_url}`.
- `quotes[]` entries: `{order_index, quote_text, role}`.
- `category_meta[]` entries: `{term, icon, intro, what_ai_does_well, whats_immature, honest_observation, most_common_ai, fastest_growing, buyers_checklist[]}`. Buyer's checklist is stored as JSON. Terms are created in `aifirst_category` if missing.
- `feature_meta[]` entries: `{term, color (#RRGGBB), feature_type (universal|category-specific), description, why_matters, evaluate[], related_features[], how_it_works_surface, how_it_works_deeper, vendors_dont_tell_you[], buyers_checklist[]}`. Array fields stored as JSON. Terms are created in `aifirst_feature` if missing.

### Updated CSV header

Add these columns to the end of the Session 2 header:

```
company_group_id,
tool_features, maturity_breakdown, industries, sentiment, quotes,
category_meta, feature_meta
```

Multi-row cells use the same `||` row / `~` field / `=` key-value syntax as Session 2.

Example `tool_features` cell with two features:
```
feature_name=Lead Scoring~plan=Pro~status=stable~is_native=1~since=2023||feature_name=Call Summary~plan=Enterprise~status=beta~is_native=1~since=2026-09
```

Example `industries` cell:
```
name=SaaS~pct=40||name=Agencies~pct=25||name=E-commerce~pct=20||name=Other~pct=15
```

Example `category_meta` cell (nests a JSON-array via the pipe syntax — the sanitizer accepts arrays, newline strings, or pipe strings):
```
term=HR SaaS~icon=👥~what_ai_does_well=Resume parsing...~whats_immature=Bias auditing...~buyers_checklist=Discloses model?|Human review?|Bias audit public?
```

### Updated AI parse prompt

The system instruction now describes every new top-level key with its field shape. `tool_features` is explicitly flagged as the richer path (plan / status / native / since) and `ai_features` is noted as optional because it gets auto-derived. Percentages for company size and industries are explained (industries sum to ~100). `expert_take` is marked as HTML-allowed.

### Decisions

- **Terms created at intake.** When `tool_features` or `*_meta` references a feature/category by name, the term is created in `aifirst_feature` / `aifirst_category` on the fly. Keeps the intake single-pass; the cost is that typos create one-off terms. Mitigated by a de-dup step (`sanitize_term_list` + `term_exists` resolving by name first, slug second).
- **No separate tool_groups table.** Per your call. `tool_meta.company_group_id` is a free-form slug. Gives us the "Same company" block without a second join. Downside: no company metadata (website, logo) — the design doesn't show any, so we don't need one yet.
- **Radar enum stays canonical.** We accept design labels as input aliases but never store them. One canonical set in the DB; display translation happens at the frontend. Keeps queries clean and makes both the admin UI and existing Session 2 data valid.
- **Term content in dedicated tables, not `wp_termmeta`.** We need schema (indexed `feature_type`, consistent columns) and the freedom to JSON-encode the array fields. `wp_termmeta` works but every read becomes a lookup-by-key. Belt-and-braces: `uniq_term` on `term_id` means only one meta row per term.
- **Admin repeaters inflate the form.** The Quick Add page now has 10 repeaters. That's a lot to scroll. We accept the cost in Session 3 to lock the contract; in Session 4 we can either collapse sections by default or split the review form into tabs that mirror the Tool detail page's tab bar.
- **Dedup on tool_features.** Two rows with the same `feature_slug` are collapsed — the last wins. Repeating a feature by accident doesn't break the unique-index insert.
- **ai_features still works stand-alone.** Users who don't want to fill plan/status/since can keep typing names in the simple "AI features (comma-separated)" field. The structured path is additive.

### Deferred (unchanged from the Session 4+ list, minus the four pulled forward)

Everything else from my earlier Session 4/5 list stays where it is: comparison long-form content, change-report submissions, submission intake, newsletter subscribers, blog (core WP Posts), My Stack view, derived home-page sections.

### Backlog carried from Session 1/2

- Slug-drift migration (`tool_id` rewrites across child tables).
- Composer autoload.
- Multisite uninstall loop.
- Translation `.pot`.
- CSV preview + chunked import for very large files.

## Session 2 — Intake + AI parse + CSV + REST (2026-11-07)

Version bumped to **0.2.0**.

### What's new

- `AIFirst_Record` — canonical record shape, validator and sanitizer. The single source of truth for the record contract. Every other piece (admin UI, CSV, REST, AI client) produces or consumes this exact shape.
- `AIFirst_Intake::save_record()` — the single write path. Idempotent upsert keyed on `tool_id` (stored as post meta `_aifirst_tool_id` on the CPT, and as a column on every custom table). Writes the CPT post, assigns taxonomies, upserts `tool_meta`, then delete-and-inserts rows for `plans`, `faq`, `radar`, `cannot_do`, `relationships`. Called from both the admin UI and the REST endpoint.
- `AIFirst_AI_Client` — Anthropic (`/v1/messages`) and OpenAI (`/v1/chat/completions`, JSON mode) adapters. One method `parse_tool_text( $raw, $site )` returns a canonical record array or `WP_Error`. Only the pasted text and the schema instruction are sent to the provider.
- `AIFirst_REST` — namespace `aifirst/v1`. One endpoint today: `POST /aifirst/v1/tool`. Permission callback requires `manage_options`, so it works with both nonce-authenticated admin calls and Application Password calls.
- `AIFirst_Admin` + `AIFirst_Quick_Add` + `AIFirst_Settings` + `AIFirst_Ajax` — two admin pages under the Tools menu: Quick Add (paste & parse + bulk CSV) and Settings (provider, model, API key, test connection).
- `AIFirst_CSV_Importer` — deterministic bulk import. No AI involved.
- `assets/css/admin-quick-add.css` + `assets/js/admin-quick-add.js` — enqueued only on the two admin screens. jQuery-based (bundled with WP); no build step.

### REST endpoint

**`POST /wp-json/aifirst/v1/tool`**

Requires `manage_options`. Send either a WordPress REST nonce (`X-WP-Nonce` header) or Basic auth with an Application Password.

Returns:
- `201 Created` on first save of a `tool_id`
- `200 OK` on update (same `tool_id` already existed)
- `400 Bad Request` with `errors: []` on validation failure
- `500` on write failure

#### Minimal example payload

```json
{
  "tool": {
    "tool_id": "jasper",
    "title": "Jasper",
    "content": "<p>AI writing platform.</p>",
    "excerpt": "AI writing for marketing teams.",
    "categories": ["Content Marketing", "Writing"],
    "ai_features": ["AI Writing", "Templates"],
    "status": "draft"
  },
  "meta": {
    "company_name": "Jasper AI, Inc.",
    "website_url": "https://www.jasper.ai",
    "pricing_url": "https://www.jasper.ai/pricing",
    "pricing_model": "subscription",
    "has_free_plan": 0,
    "starting_price_usd": 39.00,
    "ai_type": "native",
    "ai_maturity_score": 9,
    "last_verified": "2026-11-07",
    "meta_title": "Jasper — AI writing platform",
    "meta_description": "Marketing-focused AI writing with templates and brand voice.",
    "h1": "Jasper"
  },
  "plans": [
    { "plan_name": "Creator", "tier_order": 1, "price_usd_monthly": 39, "billing_cycle": "monthly", "is_most_popular": 1 }
  ],
  "faq": [
    { "faq_order": 1, "question": "Does Jasper have a free plan?", "answer": "No, trial only." }
  ],
  "radar": [
    { "change_date": "2026-09-01", "change_type": "new-feature", "what_changed": "Launched X.", "confidence": "high", "row_status": "verified" }
  ],
  "cannot_do": [
    { "order_index": 1, "limitation_text": "No fine-tuning on your own corpus." }
  ],
  "relationships": [
    { "target_tool_id": "copy-ai", "relationship_type": "alternative" }
  ]
}
```

#### curl with an Application Password

Create one at **Users → Profile → Application Passwords** (e.g. `aifirstsaas`) and copy the generated secret.

```bash
curl -i -X POST https://YOUR-SITE.example/wp-json/aifirst/v1/tool \
  -u "admin:xxxx xxxx xxxx xxxx xxxx xxxx" \
  -H 'Content-Type: application/json' \
  --data-binary @tool.json
```

Re-running the same payload returns `200 OK` and updates in place — this endpoint is idempotent on `tool_id`.

### CSV header (bulk import)

Expected columns (header row, lowercase):

```
title, tool_id, status, excerpt, content,
categories, ai_features,
company_name, website_url, pricing_url, initials, avatar_color, logo_url,
wp_org_slug, subcategory, founded_year, headquarters,
pricing_model, has_free_plan, starting_price_usd, pricing_note,
ai_maturity_score, ai_since, ai_type, ai_on_free_plan,
total_ai_features, native_ai_count, thirdparty_ai_count,
last_ai_update, last_verified,
company_size_smb, company_size_mid, company_size_ent,
notable_customers, best_for, expert_take,
meta_title, meta_description, h1,
plans, faq, radar, cannot_do, relationships
```

- `categories` / `ai_features` — comma- or pipe-separated names.
- `plans`, `faq`, `radar`, `cannot_do`, `relationships` — multi-row cells:
  - row separator: `||`
  - field separator within a row: `~`
  - key/value separator: `=`

Example `plans` cell with two plans:
```
plan_name=Free~tier_order=1~price_usd_monthly=0~billing_cycle=free~is_free=1||plan_name=Pro~tier_order=2~price_usd_monthly=29~billing_cycle=monthly~is_most_popular=1
```

Missing columns are fine — they fall back to the record skeleton defaults.

### API key storage

- Default: stored under `aifirst_settings['api_key']` (option). The Settings page shows only the last 4 characters and uses a `__AIFIRST_KEEP__` sentinel so re-saving the form never leaks the stored value back into the DOM.
- Override: define `AIFIRST_AI_API_KEY` in `wp-config.php` to take the key out of the DB. When set, the Settings page displays "Set via wp-config" and the password field is hidden.
- The key is **never** passed to the browser and **never** sent anywhere other than the configured provider's own auth header.

### Decisions

- **Billing cycle enum narrowed for this session.** Session 1 schema accepted `monthly, annual, one-time, usage-based, custom`. The Session 2 record validator accepts `monthly, annual, one-time, free` as the spec instructs. The underlying `VARCHAR(20)` column will store either set; this is an application-layer tightening only. Logged in Backlog if we want to restore the wider set.
- **`tool_id` is the only join key.** The CPT also stores it as post meta `_aifirst_tool_id`, so finding a post from a `tool_id` is one join rather than a slug match. Session 1 Backlog item about slug drift still stands — if we ever rename a tool, the join column needs rewriting in five tables.
- **Delete-and-insert for child rows.** `plans`, `faq`, `radar`, `cannot_do`, `relationships` are fully replaced on every save. Simpler than diffing and matches how editors think ("the set of plans I just typed is the set of plans"). Consequence: these tables have no durable row ids an external tool can bookmark; if/when we need that, add a stable surrogate key or switch to a per-row upsert.
- **No in-page CSV preview.** Submit → import → results table. Keeps the code small; the results table is the preview.
- **AJAX, not REST, for admin Quick Add.** The admin UI posts to `admin-ajax.php` with the standard admin nonce. REST is reserved for programmatic callers (the future MCP adapter, external tooling). Both still call `AIFirst_Intake::save_record()`.
- **JSON mode for OpenAI, system message for Anthropic.** OpenAI gets `response_format: json_object` so the reply is guaranteed-JSON. Anthropic doesn't have that switch today, so the client strips code fences defensively and falls back to a last-resort "between first `{` and last `}`" extraction. Either way a bad reply returns `WP_Error` with a raw snippet for the UI to show.
- **No form submit button; all saves are AJAX.** The paste-tab form has `<button type="button">` on Save/Publish so the browser's default form submission never fires. Prevents a stray Enter press from reloading the page and losing the draft.
- **Enqueues are screen-scoped** via `admin_enqueue_scripts`'s hook-suffix check — nothing added to assets on screens that don't need it.

### Deferred to Backlog

- **Row-level validator feedback in the admin UI.** Today, validation errors are shown as a bullet list under the result panel. Mapping them to the exact field would be nicer.
- **CSV preview step.** Parse the file, show the first 5 rows + detected columns, then let the user click "Import". Not required for small files.
- **Per-tool update via REST.** Currently only `POST /tool` (idempotent upsert). A `PATCH /tool/{tool_id}` with partial updates is a Session 4 or 5 addition.
- **Rate limiting + queueing.** A big CSV calls the intake one row at a time, synchronously. For hundreds of rows we should chunk via AJAX or move to an async job.
- **Taxonomy term name vs. slug.** The intake assigns terms by name; if two tools disagree on casing ("Writing" vs. "writing") they currently create one term because `term_exists()` is case-insensitive, but it's worth testing when the catalog grows.
- **AI prompt hardening.** The system instruction tells the model to use `""` / `null` / `[]` for unknowns. In practice some models still invent numbers (pricing, scores). Flagged in Session 2 heads-up: check pricing and feature counts by hand on the first batch.
- **Unit tests.** None yet — the record sanitizer and intake upsert are both good candidates.

## Session 1 — Foundation (2026-11-06)

### Decisions

- **Autoloader strategy.** Built a simple SPL autoloader (`AIFirst_Autoloader`) that maps `AIFirst_Foo_Bar` → `includes/class-aifirst-foo-bar.php`. No Composer, no vendor/ — plugin stays dependency-free. Non-class files (activator logic, the main plugin file's bootstrap) load via `require_once` where needed.
- **Activator / deactivator / uninstall split.** Table creation lives in `AIFirst_Activator::activate()`. Deactivation only clears scheduled hooks and flushes rewrites — no data touched. Destructive teardown (DROP TABLE, delete options) lives in `uninstall.php` only, which WordPress runs on plugin delete.
- **Activation notice.** Set an option `aifirst_show_activation_notice` at activation; `AIFirst_Plugin::maybe_show_activation_notice()` reads it on `admin_notices`, prints the one-shot notice, then deletes the option. This survives the redirect after activation (a plain `register_activation_hook` notice does not).
- **`dbDelta` quirks respected.** Two spaces after `PRIMARY KEY`, `KEY` (not `INDEX`), no backticks on names, column defs on their own lines, `CREATE TABLE` not `CREATE TABLE IF NOT EXISTS`. Each table runs as its own `dbDelta()` call so one broken statement cannot block the others.
- **`tool_id` duplicated alongside `post_id`.** Spec keeps `tool_id` (post slug) on every custom table and uses it as the join key in the auxiliary tables (plans, faq, radar, cannot_do, relationships). `tool_meta` stores both so either join path works; a slug change needs a migration pass that rewrites `tool_id` across every table — flagged in Backlog.
- **`uniq_relationship` UNIQUE KEY.** Constraint is `(source_tool_id, target_tool_id, relationship_type)` — two tools can legitimately be both `alternative` and `complement`, so relationship_type is part of the key.
- **CPT `rest_base = 'tools'`.** So the default WP REST endpoint is `/wp-json/wp/v2/tools`, not `/wp-json/wp/v2/aifirst_tool`. Same pattern for taxonomies (`categories`, `ai-features`). The custom `aifirst/v1` namespace is reserved for later endpoints — nothing registered there yet.
- **Rewrite flush.** Done in both activator and deactivator. Activator loads and registers the CPT + taxonomies before flushing, since `register_activation_hook` fires before `init` — without that step the flush writes rules that don't yet include ours.
- **`index.php` silence files** dropped into every folder (includes, admin, public, assets, assets/css, assets/js, templates) in case the host doesn't disable directory indexes.
- **No strict types pragma** in any file this session. Can be added file-by-file later without breaking anything.

### Deferred to Backlog

- **Slug migration path.** If a tool's post slug changes, `tool_id` is stale in five auxiliary tables. Decide whether to switch joins to `post_id` everywhere, add a `save_post` hook that rewrites `tool_id` in place, or both. Needs doing before any public launch where editors can rename tools.
- **Enum validation at the data layer.** Columns like `pricing_model`, `ai_type`, `relationship_type` are VARCHAR today. Validation happens at the admin UI (Session 2) — add CHECK constraints or an application-layer validator if we ever accept external writes.
- **CPT capability model.** Using `capability_type = 'post'` so editors can manage tools. If we want a dedicated role later, switch to a custom capability type and map capabilities on activation.
- **Custom REST endpoints** under `aifirst/v1` (Session 5 or later): featured tool-of-the-week, filtered listings, radar feed.
- **Translation template** (`languages/aifirstsaas.pot`) — generate once strings stabilize.
- **Composer autoload** if we ever pull in a third-party library; until then the hand-rolled autoloader is enough.
- **Uninstall multisite loop.** Current `uninstall.php` only touches the current site's tables. If this plugin ever goes network-active, loop over `get_sites()` and drop per-site tables.
- **DB upgrade path.** `aifirst_db_version` option is written on activate; no upgrade routine yet. First schema change will need a version-compare branch in the activator.
