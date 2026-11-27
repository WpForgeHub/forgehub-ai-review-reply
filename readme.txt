=== ForgeHub AI Review & Comment Responder ===
Contributors: wpforgehub
Tags: ai reply, comments, woocommerce reviews, openai, gemini
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

BYOK AI comment and review responder. Draft polite replies in one click via OpenAI, Claude, or Gemini, plus Pro brand voice and bulk reply queue.

== Description ==

**ForgeHub AI Review & Comment Responder** is a lightweight, Bring-Your-Own-Key (BYOK) AI reply assistant for bloggers, community managers, and WooCommerce store owners. Directly inside the Comments screen, click **AI Reply Draft** on any comment to open the native reply box and automatically fill it with a polite, context-aware draft—ready to review, tweak, and publish.

Zero monthly seat fees, zero proxy servers, and zero aggressive admin banners—your site connects directly to your own OpenAI, Anthropic Claude, Google Gemini, or OpenAI-compatible API key.

### Key Features (Free Version)
* **One-Click "AI Reply Draft" in Comments**: Adds an **AI Reply Draft** action button under every comment that opens the native inline reply box and fills it with a tailored draft.
* **BYOK Multi-AI Support**: Works with your own **OpenAI (GPT-4o / GPT-4o-mini)**, **Anthropic Claude (3.5 Haiku / Sonnet)**, **Google Gemini (2.5 Flash / Pro)**, or any **Custom OpenAI-Compatible** endpoint (OpenRouter, DeepSeek, Ollama).
* **Tone, Length & Auto-Language Control**: Pick from 5 reply tones, 3 length presets, automatic language matching, optional post/product title context, and custom sign-off signatures.
* **Custom Model Override & Connection Tester**: Type any custom model ID and verify your API key in one click from Settings.
* **Zero-Nag Architecture**: Clean, WCAG 2.1 AA high-contrast admin UI with no intrusive banners or locked tabs.

### Pro Features (Separate Commercial Plugin)
Running an active WooCommerce store? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/ai-review-reply/) and is not bundled in this free plugin:
* **WooCommerce Product Reviews Brand Voice & Auto-Draft**: Define your store's Brand Voice and guidelines, and optionally auto-generate ready-to-publish AI drafts whenever new product reviews arrive.
* **1-2 Star Negative Review Apology & Support Escalation Template**: Automatically detects 1-star and 2-star product reviews and switches to an empathetic apology prompt with your support email and helpdesk link.
* **Bulk AJAX Comment & Review Reply Queue**: Process unanswered comments, WooCommerce product reviews, or 1-2 star reviews one by one via AJAX—either saving drafts for moderation or publishing replies immediately.

== Installation ==

1. Upload the `forgehub-ai-review-reply` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu.
3. Go to **Settings > AI Review Responder**, choose your AI provider, enter your BYOK API key, and click **Test API Connection**.
4. Open **Comments**, hover over any comment, and click **AI Reply Draft** to generate and fill a reply draft inside the inline reply box.

== Frequently Asked Questions ==

= Do I need a paid subscription or proxy account? =
No. ForgeHub AI Review & Comment Responder is 100% Bring-Your-Own-Key (BYOK). Your site communicates directly with OpenAI, Anthropic, Google Gemini, or your custom endpoint using your own API key.

= Does the Free version auto-publish replies without my review? =
Never. In the Free version, clicking **AI Reply Draft** fills the native inline reply textarea so you can always inspect or edit the message before clicking Reply.

= Does it work in languages other than English? =
Yes. By default, the Reply Language setting is `auto`, which instructs the AI to reply in the exact same language as the commenter. You can also force a specific language.

= Where is my API key stored? =
Your API key is stored locally in your site's own `wp_options` table and sent only to the AI provider endpoint you configure.

== Screenshots ==

1. ForgeHub AI Review & Comment Responder settings screen with BYOK multi-AI provider selection, reply tone/length controls, and Pro brand voice, 1-2 star apology template, and bulk reply queue workspace.

== Changelog ==

= 1.0.0 =
* Initial stable release with BYOK Multi-AI support (OpenAI, Anthropic Claude, Google Gemini, Custom OpenAI-Compatible), one-click "AI Reply Draft" action in Comments, and Pro WooCommerce brand voice, 1-2 star apology & support escalation template, and Bulk AJAX Reply Queue.
