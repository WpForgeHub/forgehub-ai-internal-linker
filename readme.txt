=== ForgeHub AI Internal Linker ===
Contributors: wpforgehub
Tags: internal links, seo, ai, anchor text, orphan pages
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

BYOK AI internal linking assistant. Suggest top 3 relevant internal links with anchor text in the editor, plus Pro bulk linking and orphan detection.

== Description ==

**ForgeHub AI Internal Linker** is a lightweight, Bring-Your-Own-Key (BYOK) semantic internal linking assistant for editorial teams and site owners. Right inside the post editor metabox, it compares your current article title and content against your site's published posts and pages, then recommends the top 3 most relevant internal links with natural anchor text and one-click copy or insert.

No monthly SaaS markups, no external crawl servers, and zero aggressive upsell banners—just direct API calls to your preferred AI provider.

### Key Features (Free Version)
* **Editor Metabox Suggestions**: Compares the current post title and content against your published posts and pages and returns the top 3 (configurable 1–5) most relevant internal links with natural anchor text and relevance score.
* **One-Click Copy & Insert**: Copy the ready-to-use HTML link or insert it directly into Gutenberg, Classic TinyMCE, or Text editors in a single click.
* **BYOK Multi-AI Support**: Connect your own **OpenAI (GPT-4o / GPT-4o Mini)**, **Anthropic Claude (3.5 Haiku / Sonnet)**, **Google Gemini (2.0 Flash / 1.5 Pro)**, **OpenRouter**, **DeepSeek**, or any **Custom OpenAI-Compatible** endpoint (Ollama, Groq, vLLM).
* **Custom Model Override & Connection Tester**: Choose a preset model or enter any custom model ID, and verify connectivity directly from the settings screen.
* **Duplicate Link Guard**: Automatically excludes URLs that are already linked in the current article.
* **Zero-Nag Architecture**: Clean, WCAG 2.1 AA high-contrast admin UI with no intrusive banners or locked tabs.

### Pro Features (Separate Commercial Plugin)
Scaling internal SEO across hundreds of articles? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/ai-internal-linker/) and is not bundled in this free plugin:
* **Bulk AJAX Batch Internal Linking Engine**: Process published posts safely one-by-one via AJAX with live progress tracking, stop control, and safe anchor injection that never touches headings or existing links.
* **Orphan Page Detector**: Scan your published catalog to pinpoint posts and pages with zero inbound internal links, complete with outbound link counts and quick edit links.
* **Keyword to URL Automation Rules**: Define reusable keyword-to-URL rules that automatically link exact terms on render with per-post caps and protection for headings, code blocks, and existing anchors.

== Installation ==

1. Upload the `forgehub-ai-internal-linker` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu.
3. Navigate to **Settings > AI Internal Linker**, select your AI provider, enter your BYOK API key, and click **Test API Connection**.
4. Open any post or page in the editor and click **Suggest Internal Links** inside the **ForgeHub AI Internal Linker (BYOK)** metabox.

== Frequently Asked Questions ==

= Do I need a paid subscription or proxy account? =
No. ForgeHub AI Internal Linker is 100% Bring-Your-Own-Key (BYOK). Your site communicates directly with OpenAI, Anthropic, Google Gemini, OpenRouter, DeepSeek, or your custom endpoint using your own API key.

= Will it suggest links that are already in my post? =
No. The built-in duplicate link guard scans your current post content and skips URLs that are already linked.

= Does it work with both Gutenberg and Classic Editor? =
Yes. One-click Insert supports the Gutenberg Block Editor, Classic TinyMCE, and the plain HTML textarea, plus one-click Copy HTML for manual placement.

= Where is my API key stored? =
Your API key is stored locally in your site's own `wp_options` table and is only sent directly to the AI provider endpoint you configure.

== Screenshots ==

1. ForgeHub AI Internal Linker settings screen with BYOK multi-AI provider selection, custom model override, link guard options, and Pro bulk/orphan/keyword automation workspace.

== Changelog ==

= 1.0.0 =
* Initial stable release with BYOK Multi-AI support (OpenAI, Anthropic Claude, Google Gemini, OpenRouter, DeepSeek, Custom), post editor metabox with top 3 relevant internal link suggestions, anchor text, one-click copy/insert, duplicate link guard, and Pro bulk AJAX batch linking, orphan page detector, and keyword-to-URL automation rules.
