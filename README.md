# AI Meta Writer for Rank Math

A WordPress plugin that writes SEO titles and meta descriptions in bulk with AI, lets you review and edit every one, then saves them to Rank Math. Bring your own API key. Every save can be undone.

![Bulk review screen](docs/01-review.png)

**Live demo:** [Open in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/devshaarif2030/ai-meta-writer-for-rank-math/main/blueprint.json) (runs in your browser, no signup. Starts in Demo mode with sample posts and Rank Math installed.)

## The problem

Most WordPress sites have dozens or hundreds of posts, pages and products with no custom SEO title or meta description. Rank Math then falls back to a default template, so search results show a cut-off title and a random first sentence.

Writing them by hand takes a few minutes per page. Generic AI tools write one at a time, and you copy and paste each into the Rank Math box.

## What it does

1. **Find the gaps.** Filter by post type, category, search, and "missing title or description".
2. **Generate in bulk.** One click runs the AI over the selected items, one request at a time, with a pause between requests so free tiers don't hit rate limits.
3. **Review before anything is saved.** Each row shows the current value, the new title and description in editable fields, live character counters and a search result preview.
4. **Save to Rank Math.** Approved rows are written to `rank_math_title`, `rank_math_description` and (if empty) `rank_math_focus_keyword`.
5. **Undo.** Undo the last save on a single post, or a whole batch at once. The last 5 changes per post are kept.

## Features

- Providers: **Google Gemini** and **Groq** (both have free tiers), **OpenAI**, **Anthropic Claude**. Model name is editable.
- **Demo mode** (no AI, no key): simple rule-based drafts so you can try the workflow. Clearly labelled, never presented as AI output.
- Works with posts, pages, WooCommerce products and any public custom post type.
- Uses only facts from the page. The prompt forbids invented prices, numbers or claims. For products it passes the real price and stock status.
- Site context, tone, language and length rules in Settings. Defaults: title up to 60 characters, description 120 to 155.
- Adds `%sep% %sitename%` to titles (optional), so Rank Math keeps your separator and site name.
- **Your own keywords:** type a target keyword per row before generating. The AI must use it in the title and description, and it is saved as the Rank Math focus keyword. Leave it empty and the AI suggests one (saved only if the field is empty). An existing focus keyword is used automatically.
- Rate limit handling: waits 20 seconds and retries once on HTTP 429.
- API keys are never printed back into the page. You can also set them in `wp-config.php`.
- No build step, no external libraries. Plain PHP and vanilla JS using the WordPress REST API.

## Screenshots

| Settings | After saving |
|---|---|
| ![Settings](docs/02-settings.png) | ![Saved with undo](docs/03-saved.png) |

## Install

1. Download this repo as a ZIP (Code > Download ZIP), or clone it into `wp-content/plugins/ai-meta-writer-for-rank-math`.
2. In WordPress go to **Plugins > Add New > Upload Plugin**, upload the ZIP and activate.
3. Make sure **Rank Math SEO** (free) is active.
4. Go to **AI Meta Writer > Settings**, pick a provider, paste your API key, save, then click **Test saved connection**.
5. Go to **AI Meta Writer > Bulk Writer**, select items, click **Generate**, review, then **Save to Rank Math**.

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
  -> GET  /wp-json/aimw/v1/items      list posts + current Rank Math values
  -> POST /wp-json/aimw/v1/generate   one post at a time, nothing saved
        builds prompt from title, content, categories, product price
        calls the provider with wp_remote_post, parses JSON, checks lengths
  -> POST /wp-json/aimw/v1/save       writes approved rows to Rank Math meta,
                                      stores old values for undo
  -> POST /wp-json/aimw/v1/undo       one post or a whole batch
```

| File | What it does |
|---|---|
| `includes/class-aimw-providers.php` | One function for Gemini, Groq, OpenAI and Claude |
| `includes/class-aimw-generator.php` | Prompt, JSON parsing, length checks, Demo mode |
| `includes/class-aimw-rank-math.php` | Read/write Rank Math meta, history and undo |
| `includes/class-aimw-rest.php` | REST endpoints with capability checks |
| `includes/class-aimw-settings.php` | Settings and key storage |
| `assets/admin.js` | Bulk review screen |
| `demo/setup.php` | Sample content for the Playground demo |

Filters for developers: `aimw_post_types` (which post types appear) and `aimw_post_context` (what facts are sent to the AI).

## Privacy and external services

The plugin only contacts an AI provider after you add your own key and click Generate or Test. It sends the post title, URL slug, categories, excerpt, the first 2,500 characters of the content, and for products the price and stock status. Nothing is sent to the plugin author. Each provider's terms apply:
[Google](https://ai.google.dev/gemini-api/terms), [Groq](https://groq.com/terms-of-use/), [OpenAI](https://openai.com/policies/terms-of-use/), [Anthropic](https://www.anthropic.com/legal/commercial-terms).

Uninstalling removes the plugin's settings, keys and undo history. Titles and descriptions you saved stay in Rank Math.

## Stack

WordPress 6.2+, PHP 7.4+, Rank Math SEO (free), WordPress REST API, `wp-api-fetch`, vanilla JS and CSS.

## Testing

`tests/providers-mock-test.php` checks every provider's request format and reply parsing with mocked HTTP responses, plus the 429 handling and length guard:

```bash
wp eval-file tests/providers-mock-test.php
```

## Limits

- Generation runs in the browser tab, one item at a time. Keep the tab open for large runs. Very large sites (thousands of items) should run in pages of 50 to 100.
- Character counts are a guide. Google cuts titles by pixel width, not characters.
- AI output is a first draft. Review it before saving, which is why nothing saves automatically.
- In the Playground demo, calls to AI providers depend on the browser allowing them. Demo mode always works.

## License

GPL-2.0-or-later.

---

Built by [DevShaarif](https://devshaarif.com)
