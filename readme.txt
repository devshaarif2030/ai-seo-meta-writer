=== AI Meta Writer for Rank Math ===
Contributors: devshaarif
Tags: seo, meta description, rank math, ai, bulk edit
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Write SEO titles and meta descriptions in bulk with AI, review them, and save them to Rank Math. Bring your own API key. Every save can be undone.

== Description ==

AI Meta Writer finds posts, pages and products with no custom SEO title or meta description, drafts them with the AI provider you choose, and shows them in a review table with character counters and a search result preview. Nothing is saved until you approve it. Saved values go to the Rank Math fields, and you can undo a single post or a whole batch.

* Providers: Google Gemini, Groq, OpenAI, Anthropic Claude
* Demo mode with no AI and no key, to try the workflow
* Filters: post type, category, search, missing title or description
* Keeps existing focus keywords
* Rate limit handling with automatic wait and retry
* API keys can be defined in wp-config.php

== External services ==

This plugin connects to an AI provider only after you save your own API key and click Generate or Test saved connection. It sends the post title, URL slug, category names, excerpt, the first 2,500 characters of the content, and for WooCommerce products the price and stock status. The reply is a suggested SEO title, meta description and focus keyword.

* Google Gemini API (generativelanguage.googleapis.com). Terms: https://ai.google.dev/gemini-api/terms Privacy: https://policies.google.com/privacy
* Groq API (api.groq.com). Terms: https://groq.com/terms-of-use/ Privacy: https://groq.com/privacy-policy/
* OpenAI API (api.openai.com). Terms: https://openai.com/policies/terms-of-use/ Privacy: https://openai.com/policies/privacy-policy/
* Anthropic API (api.anthropic.com). Terms: https://www.anthropic.com/legal/commercial-terms Privacy: https://www.anthropic.com/legal/privacy

Only the provider you select is contacted. Demo mode makes no external requests.

== Installation ==

1. Upload the plugin and activate it.
2. Make sure Rank Math SEO is active.
3. Go to AI Meta Writer > Settings, choose a provider and paste your API key.
4. Go to AI Meta Writer > Bulk Writer, select items, Generate, review, Save to Rank Math.

== Frequently Asked Questions ==

= Does it work without Rank Math? =

It writes to the Rank Math fields. Without Rank Math active, the values are stored but not shown on your site.

= Is anything saved automatically? =

No. You review and approve every row. Every save can be undone.

= Which provider is free? =

Gemini and Groq both offer free tiers with rate limits. The default pause between requests keeps you under typical limits.

== Changelog ==

= 1.0.0 =
* First release.
