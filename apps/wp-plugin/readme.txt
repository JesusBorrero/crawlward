=== Crawlward – AI Bot Analytics, Blocker & llms.txt ===
Contributors: jesusborrero
Tags: ai, bots, crawlers, robots.txt, llms.txt
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which AI bots crawl your site, verify them, choose who gets in, and compare what they take with the visits they send back.

== Description ==

AI companies send bots to read your pages. Some of them train models, some answer questions in AI search and assistants, and some only pretend to be one of those. Crawlward answers three questions for your site:

* **Who reads my site?** Every AI bot visit is counted per bot and per company, with the pages it read.
* **Is it really them?** Bots that claim to be from OpenAI, Anthropic, Google, Microsoft, Perplexity, Apple and other companies that publish their addresses are checked against those addresses. Fake bots are counted apart, and can be blocked. A bot whose company publishes no addresses is counted as one that cannot be checked.
* **What do I get back?** Visitors who arrive from ChatGPT, Perplexity, Gemini, Claude and other assistants are counted, so you can compare what each company reads with the visits it sends you.

= Features =

* **Rules by intent.** Choose a starting point (Open, Balanced or Strict) and change it per kind of bot (training, AI search, assistants, scrapers) or per bot. Search engines stay allowed unless you confirm otherwise. Balanced also blocks the name Google uses for both AI training and its Gemini app, so Gemini may stop citing you; Google Search is not affected.
* **A real block.** Blocked bots get a short 403 page from WordPress, not only a line in robots.txt that they may ignore.
* **Verification.** Bots are confirmed by their address; fake ones are counted apart and can be blocked.
* **Crawl-to-visit ratio.** Pages read by each company next to the visits it sent you.
* **Cache coverage.** Page caches can hide bots from WordPress. Crawlward tests your pages, tells you how much it sees, and can keep supported cache plugins configured so bot visits reach it.
* **robots.txt and llms.txt.** Your rules are added to the robots.txt WordPress makes. An optional /llms.txt lists your pages for AI tools. When you block AI training, robots.txt also carries the new shared "do not train" signal that Google, Microsoft, OpenAI and Anthropic have announced they will support.
* **Weekly email.** A short summary to your site's admin address (off until you switch it on).
* **Local first.** Everything is counted and stored on your own site. Single visits (with the shortened address) are kept for 30 days by default (7 to 90); daily totals are kept until you uninstall.
* **Health.** One screen that says what works, what does not, and how to fix it.

Questions, ideas or problems? Please tell us on the [support forum](https://wordpress.org/support/plugin/crawlward/). Settings has a "Send feedback" link to it too.

= Privacy and outside services =

Crawlward stores what it counts on your own site. Visitor addresses are never stored whole: only the address range a bot came from is kept. Nothing about your visitors leaves your site.

The plugin connects to two outside addresses, both run by Crawlward. Both can be switched off.

**The bot list** (on by default; Settings → "Keep the bot list up to date"). Once a day the plugin downloads the public list of AI bots from `https://registry.crawlward.com/registry.json`, with its checksum (`registry.json.sha256`) and signature (`registry.json.sig`). The request carries only `User-Agent: Crawlward/<version>` and an `If-None-Match` tag: no site address, settings or visitor data. The host sees your server's IP address. When it is off, the bot list you have stays in use.

**Anonymous usage numbers** (off by default; Settings → "Send anonymous usage numbers"). Only if you switch it on, once a week the plugin sends a small report to `https://ping.crawlward.com/v1/ping`: a random number for the site (made on the site, never from its address), the versions of Crawlward, WordPress, PHP and the bot list, the starting point of the rules, whether they were changed and whether blocking is on, whether bot visits reach the plugin past the cache, and a range of bot visits in the last 7 days. Never the site's address, pages, visitors or email. The host sees your server's IP address but does not store it. Switching off deletes the site's random number. Settings → "See what is sent" shows the exact report.

Terms of use: https://crawlward.com/terms
Privacy policy: https://crawlward.com/privacy

Nothing else leaves your site:

* **Counting visitors from AI companies** (on by default; Settings → "Count visitors from AI companies"). A small inline script, without cookies or IDs, tells your own site when a visitor arrives from a known AI assistant. Only a daily count per page and company is stored. To limit abuse, a scrambled bucket number is kept for about a minute, never an IP address.
* **The weekly email** (off by default) is sent by your own WordPress to your admin address. Nothing goes to us.
* **Cache plugins.** Crawlward changes another plugin's settings only after you switch on "Keep my cache plugin configured". It undoes the changes when you switch it off, deactivate or delete Crawlward. The cache test requests your own pages from your server; nothing leaves it.

= Security =

* Bot list updates are signed, checked against a checksum and fetched over HTTPS only. A list that fails a check is not installed; the one you have stays in use.
* All outside connections use HTTPS with certificate checks and refuse redirects.
* The admin screens and their API are for administrators only.
* Found a security problem? Please write to security@crawlward.com and do not post it on the forum.

= Source code =

The admin screens are written in TypeScript and React. Their readable source ships with the plugin: `admin/src`, with the shared types and checks in `admin/shared`. `build/index.js` is built from it with `@wordpress/scripts` (see `webpack.config.cjs`).

== Installation ==

1. Install Crawlward from Plugins → Add New, or upload the zip, and activate it.
2. Open **Crawlward** in the admin menu. A short setup asks which starting point you want for your rules.
3. If your site uses a page cache, clear it once after installing: pages cached before have no counting script, and cached copies can keep bots away from WordPress.
4. If your site is behind a CDN or proxy (Cloudflare, a host's load balancer), open Health → "Visitor addresses" and choose the header your CDN sets. Otherwise every visitor seems to come from the CDN's address: bots cannot be verified, and visitors share one address and the limit of 10 counted visits per minute.

== Frequently Asked Questions ==

= Why do I see fewer bot visits than I expected? =

Page caches answer many requests before WordPress runs, so neither Crawlward nor any other plugin sees them. Health → "Seeing every visit" tests your pages and says how much Crawlward sees. For supported cache plugins, switch on "Keep my cache plugin configured" so bot visits reach WordPress.

= My host or CDN caches pages. What can I do? =

Caches outside WordPress (at your host or a CDN) cannot be changed by a plugin. Health says when it finds one. Ask your host to let requests from AI bots pass, or to not cache pages for them.

= I changed cache settings with WP-CLI. Is anything left to do? =

Some cache plugins (WP Rocket, W3 Total Cache) write their server rules only when an admin page loads. If Crawlward's cache settings change from WP-CLI, Health says "needs one more step": open any page of your site's admin as an administrator and it finishes.

= Bots show up, but none is verified. Why? =

Your site is probably behind a CDN or proxy that WordPress does not know about. Every visit then seems to come from the same address. Open Health → "Visitor addresses" and choose the header your CDN sets. If your CDN is not in the list, choose the header it documents for the visitor's address.

= Does it work on a multisite network? =

Crawlward works on single sites. On a network, activate it on each site where you want it, not for the whole network. On a network it does not change the settings of your cache plugins.

= Is robots.txt enough? =

robots.txt is a request, not a lock: well-behaved bots follow it, others ignore it or pretend to be someone else. Crawlward writes your rules into robots.txt and also blocks bots you chose to block with a real 403 answer.

= The weekly email does not arrive. =

The email is sent by your site's own mail setup. Settings has "Send a test email", which says whether WordPress could send it. If it could and nothing arrives, ask your host or use an SMTP plugin.

= Can I turn off all outside connections? =

Yes. Switch off "Keep the bot list up to date" (the bot list you have stays in use) and leave "Send anonymous usage numbers" off. Nothing else connects outside your site.

= Where do I send feedback or ask for help? =

On the [support forum](https://wordpress.org/support/plugin/crawlward/). For security problems, write to security@crawlward.com.

== Screenshots ==

1. Overview: who read your site this week, and what it sent back.
2. Companies: pages read, visits sent and the ratio per AI company.
3. Rules: choose who gets in, per kind of bot or per bot.
4. Health: what works, what does not, and how to fix it.
5. Setup: pick a starting point for your rules.

== Changelog ==

= 0.1.0 =
* Initial release.
