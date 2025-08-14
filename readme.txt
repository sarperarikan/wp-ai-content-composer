=== WP AI Content Composer ===
Contributors: sarperarikan
Tags: ai, content, generator, gemini, accessibility, wcag
Requires at least: 5.8
Tested up to: 6.5
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate SEO-friendly post titles and content using Google Gemini models directly from the post editor. Includes configurable prompts, multilingual support (TR/EN), accessibility (WCAG) guidance, and token usage preview.

== Description ==

WP AI Content Composer helps authors create structured, SEO-friendly content. It integrates with Google Generative Language (Gemini) API to generate title and HTML content, with optional WCAG accessibility guidance.

Features:
- Choose Gemini models and parameters (temperature, max tokens)
- Per-language system prompts (TR/EN) and templates with variables
- Generates title and content into the block editor
- Token usage preview
- Secure admin-only endpoints with nonces and capability checks
- Fully translatable, text domain: `wp-ai-content-composer`

Privacy & Data Use:
- When generating content or listing models, the plugin sends your prompt and parameters to Google Generative Language API. No personal data is intentionally collected by the plugin. Please review your privacy policy accordingly.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install the ZIP via Plugins → Add New → Upload.
2. Activate the plugin.
3. Go to Admin → AI Content to set your API key and model.
4. Open a post and use the "AI Content Composer" metabox to generate content.

== Frequently Asked Questions ==

= Do I need an API key? =
Yes. You must provide a valid Google Generative Language API key.

= Is it compatible with Classic Editor? =
The plugin targets the block editor but falls back to classic fields when possible.

= How is the title extracted? =
The plugin attempts to parse the first Markdown H1 or HTML <h1>. If not found, it truncates the first text to build a title.

== Screenshots ==
1. Settings screen with API and prompt configuration
2. Metabox in the post editor

== Changelog ==

= 1.0.0 =
Initial release.
* Compatibility: PHP 7.4 support (removed usage of str_starts_with)
* Security: Nonce checks and capability checks on all admin/AJAX endpoints
* Internationalization: Loaded text domain, TR/EN translatable strings throughout admin/metabox/JS
* JavaScript: Localized status and token messages; token usage preview in editor
* Admin UI: Settings tabs, accessible ARIA attributes, admin CSS enqueue on settings page
* Usage Guide: Added TR/EN “Kullanım Kılavuzu / Usage Guide” tab in settings with step-by-step instructions
* Developer Info: Added author links and email in plugin headers and guide
* Gemini API: Switched to v1 endpoints; added model listing and content generation endpoints
* API Key Handling: Added wpaic_get_api_key with priority constant > environment variable > plugin option
* Editor Metabox: Added free-form prompt field to generate title + content in one click
* Editor Integration: Preview-and-approve flow; then automatically inserts title/content. Auto-suggests keywords and auto-creates/assigns category and tags on approval.
* Uninstall: Cleanly removes plugin options on uninstall
* Docs & License: Added README with privacy note and GPLv2 LICENSE file

== Upgrade Notice ==

= 1.0.0 =
First public version.


