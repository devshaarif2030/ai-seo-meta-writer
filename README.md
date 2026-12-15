# AI SEO Meta Writer

A WordPress plugin that writes SEO titles and meta descriptions in bulk with AI, lets you review and edit every one, then saves them to your SEO plugin: **Rank Math, Yoast SEO, All in One SEO, SEOPress or The SEO Framework**. Bring your own API key. Every save can be undone.

![Bulk review screen](docs/01-review.png)

**Live demo:** [Open in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/devshaarif2030/ai-seo-meta-writer/main/blueprint.json) (runs in your browser, no signup. Starts in Demo mode with sample posts and Rank Math installed.)

## The problem

Most WordPress sites have dozens or hundreds of posts, pages and products with no custom SEO title or meta description. The SEO plugin then falls back to a default template, so search results show a cut-off title and a random first sentence.

Writing them by hand takes a few minutes per page. Generic AI tools write one at a time, and you copy and paste each into the SEO plugin box.

## What it does

1. **Find the gaps.** Filter by post type, category, search, and "missing title or description".
2. **Generate in bulk.** One click runs the AI over the selected items, one request at a time, with a pause between requests so free tiers don't hit rate limits.
3. **Review before anything is saved.** Each row shows the current value, the new title and description in editable fields, live character counters and a search result preview.
4. **Save to your SEO plugin.** Approved rows are written to the title, description and focus keyword fields of the active SEO plugin (auto-detected, or pick one in Settings).
5. **Undo.** Undo the last save on a single post, or a whole batch at once. The last 5 changes per post are kept.

## Features

- **Works with the top SEO plugins:** Rank Math, Yoast SEO, All in One SEO, SEOPress, The SEO Framework. See the field table below.
- Providers: **Google Gemini** and **Groq** (both have free tiers), **OpenAI**, **Anthropic Claude**. Model name is editable.
- **Demo mode** (no AI, no key): simple rule-based drafts so you can try the workflow. Clearly labelled, never presented as AI output.
- Works with posts, pages, WooCommerce products and any public custom post type.
- **Rule checks with one retry:** if the AI breaks a rule (title too long, keyword missing, title that is only the keyword, lowercase title), its answer is sent back once with the problems listed. Anything still wrong shows as a warning on the row.
- Uses only facts from the page. The prompt forbids invented prices, numbers or claims. For products it passes the real price and stock status.
- Site context, tone, language and length rules in Settings. Defaults: title up to 60 characters, description 120 to 155.
- Adds the separator and site name using each SEO plugin's own variables (optional), so your separator setting still applies.
- **Your own keywords:** type a target keyword per row before generating. The AI must use it in the title and description, and it is saved as the focus keyword. Leave it empty and the AI suggests one (saved only if the field is empty). An existing focus keyword is used automatically.
- **One keyword for many pages:** select rows, type a keyword once, click Apply to selected. Each page still gets its own title and description from its own content. Rows that share a keyword are flagged so you can check for overlap.
- Rate limit handling: waits 20 seconds and retries once on HTTP 429.
- API keys are never printed back into the page. You can also set them in `wp-config.php`.
- No build step, no external libraries. Plain PHP and vanilla JS using the WordPress REST API.

## Supported SEO plugins

| SEO plugin | Title | Description | Focus keyword | Site name variables |
|---|---|---|---|---|
| Rank Math | `rank_math_title` | `rank_math_description` | `rank_math_focus_keyword` | `%sep% %sitename%` |
| Yoast SEO | `_yoast_wpseo_title` | `_yoast_wpseo_metadesc` | `_yoast_wpseo_focuskw` | `%%sep%% %%sitename%%` |
| All in One SEO | AIOSEO table + `_aioseo_title` | AIOSEO table + `_aioseo_description` | AIOSEO table (focus keyphrase) | `#separator_sa #site_title` |
| SEOPress | `_seopress_titles_title` | `_seopress_titles_desc` | `_seopress_analysis_target_kw` | `%%sep%% %%sitetitle%%` |
| The SEO Framework | `_genesis_title` | `_genesis_description` | no keyword field | added by TSF itself |

Undo always restores into the plugin the value was saved to, even if you switch plugins later.

## Screenshots

| Settings | After saving |
|---|---|
| ![Settings](docs/02-settings.png) | ![Saved with undo](docs/03-saved.png) |

## Install

1. Download this repo as a ZIP (Code > Download ZIP), or clone it into `wp-content/plugins/ai-seo-meta-writer`.
2. In WordPress go to **Plugins > Add New > Upload Plugin**, upload the ZIP and activate.
3. Make sure one of the supported SEO plugins is active. The plugin detects it. You can also pick one in Settings.
4. Go to **AI Meta Writer > Settings**, pick a provider, paste your API key, save, then click **Test saved connection**.
5. Go to **AI Meta Writer > Bulk Writer**, select items, click **Generate**, review, then **Save**.

### Free API keys

- Gemini: [aistudio.google.com/apikey](https://aistudio.google.com/apikey)
- Groq: [console.groq.com/keys](https://console.groq.com/keys)

### Keep the key out of the database (optional)

Add one of these to `wp-config.php`. A constant wins over the saved key.

```php
define( 'AIMW_GEMINI_KEY', 'your-key' );
define( 'AIMW_GROQ_KEY', 'your-key' );
define( 'AIMW_OPENAI_KEY', 'your-key' );
define( 'AIMW_ANTHROPIC_KEY', 'your-key' );
```

## How it works

```
Bulk screen (vanilla JS)
  -> GET  /wp-json/aimw/v1/items      list posts + current SEO values
  -> POST /wp-json/aimw/v1/generate   one post at a time, nothing saved
        builds prompt from title, content, categories, product price
        calls the provider with wp_remote_post, parses JSON, checks lengths
  -> POST /wp-json/aimw/v1/save       writes approved rows to the SEO plugin,
                                      stores old values for undo
  -> POST /wp-json/aimw/v1/undo       one post or a whole batch
```

| File | What it does |
|---|---|
| `includes/class-aimw-providers.php` | One function for Gemini, Groq, OpenAI and Claude |
| `includes/class-aimw-generator.php` | Prompt, JSON parsing, length checks, Demo mode |
| `includes/class-aimw-seo.php` | Read/write fields for each SEO plugin, history and undo |
| `includes/class-aimw-rest.php` | REST endpoints with capability checks |
| `includes/class-aimw-settings.php` | Settings and key storage |
| `assets/admin.js` | Bulk review screen |
| `demo/setup.php` | Sample content for the Playground demo |

Filters for developers: `aimw_post_types` (which post types appear), `aimw_post_context` (what facts are sent to the AI) and `aimw_seo_targets` (add another SEO plugin).

## Privacy and external services

The plugin only contacts an AI provider after you add your own key and click Generate or Test. It sends the post title, URL slug, categories, excerpt, the first 2,500 characters of the content, and for products the price and stock status. Nothing is sent to the plugin author. Each provider's terms apply:
[Google](https://ai.google.dev/gemini-api/terms), [Groq](https://groq.com/terms-of-use/), [OpenAI](https://openai.com/policies/terms-of-use/), [Anthropic](https://www.anthropic.com/legal/commercial-terms).

Uninstalling removes the plugin's settings, keys and undo history. Titles and descriptions you saved stay in your SEO plugin.

## Stack

WordPress 6.2+, PHP 7.4+, any supported SEO plugin, WordPress REST API, `wp-api-fetch`, vanilla JS and CSS.

## Testing

- `tests/providers-mock-test.php` checks every AI provider's request format and reply parsing with mocked HTTP responses, plus the 429 handling and length guard.
- `tests/seo-targets-test.php` saves and undoes values for every supported SEO plugin's fields.
- `tests/keyword-retry-test.php` checks that a bad first answer is retried and the keyword ends up in Title Case.

```bash
wp eval-file tests/providers-mock-test.php
wp eval-file tests/seo-targets-test.php
wp eval-file tests/keyword-retry-test.php
```

## Limits

- Generation runs in the browser tab, one item at a time. Keep the tab open for large runs. Very large sites (thousands of items) should run in pages of 50 to 100.
- The field mapping for every SEO plugin is covered by `tests/seo-targets-test.php`. The All in One SEO table write and the Yoast cache refresh use those plugins' own code, so check them on a live site with that plugin before a big run.
- Character counts are a guide. Google cuts titles by pixel width, not characters.
- AI output is a first draft. Review it before saving, which is why nothing saves automatically.
- In the Playground demo, calls to AI providers depend on the browser allowing them. Demo mode always works.

## License

GPL-2.0-or-later.

---

Built by [DevShaarif](https://devshaarif.com)
