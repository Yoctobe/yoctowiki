=== Yoctowiki ===
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
License: GPL-2.0-or-later

A fast encyclopedia-style theme for content sites.

== Speed ==
* One stylesheet, inlined in the page head: no render-blocking CSS request.
* One self-hosted text font (Inter, 50 KB), preloaded, with a size-matched fallback so text does not jump. The code font
  (JetBrains Mono, 9 KB) and the italic download only on pages that use them.
* No jQuery and no script files from the theme. One small inline script, assembled per page from the parts that page needs.

== Layout ==
* Documentation layout: one top bar (logo, menu, search, colour mode), section navigation on the left, the article in the
  middle, "In this article" on the right. Below 1024px both side columns move into the menu button's panel.
* Section navigation: the article's top-level category, its sub-categories as collapsible groups and the articles in them.
  For pages, the page tree under the top-level parent. Cached; refreshed when articles or categories change.
  Order: Appearance > Customize > Yoctowiki > Section navigation order.
* Home: topic cards (top-level categories with their descriptions and article counts), then the latest articles.
* Text font: Inter (default) or Source Serif 4 - Appearance > Customize > Yoctowiki > Reading font.
* Light and dark mode: follows the device, remembers the visitor's choice. Ctrl+K / Cmd+K opens search.

== Content details ==
* An article's excerpt, when written, appears as the introduction under the headline.
* Page tools: copy the link, or copy the article as Markdown.
* Code blocks: Copy button. Add class="language-python" (or language-hl7, language-sql, language-bash, language-json,
  language-yaml, language-php, language-js ...) to the <pre> or <code> for syntax colours, added on the server.
* Cards: class="note", "tip" or "warning" on a paragraph or div. Start with <strong>Title.</strong> to set the card's title.
* Images: click (or Enter) to view larger; click again for full size; Esc closes.
* Featured video: paste a YouTube, Vimeo or .mp4 link in the "Featured video" box of the editor (post meta "yw_video",
  also writable through the REST API). It takes the place of the featured image, which becomes the poster.
  Nothing loads from the video host until the visitor presses play. Add #portrait to the link for a vertical video.

== Promotions ==
* Menu "Promotions": ads for your own products and services. Three styles: card, banner (your picture, or a coloured text
  banner when there is none) and one line of text.
* Shows by itself inside articles, after them, in the right column or on the home page. Options: topics, start and end date.
  Several for one place take turns, a different one each day; topic matches come first; none appears twice on a page.
* By hand: the Promotion block, the Promotion widget or the shortcode [promo id="12"].
* Promotions > Settings: position in the text, how many per article, label, campaign (UTM) tags, starter promotions.
* "No automatic promotions on this page" is a tick box on each article and page.
* Links to other sites carry rel="sponsored"; promotions are kept out of search snippets, structured data and Markdown copies.

== Social profiles ==
* Appearance > Social profiles: links and follower counts for 14 networks, in the footer, right column or after articles.
  Also a widget, a block and the shortcode [social].
* Automatic counts, twice a day in the background: GitHub, Bluesky and Mastodon need nothing; YouTube needs a free API key;
  Facebook and Instagram need a Meta page token. For the other networks, type the number.
* If a network does not answer, the last known number stays. Visitors' browsers never contact the networks.

== Polylang ==
* Works with Polylang: articles, topics, navigation, search, related articles and the theme's own words follow the language.
* A language button appears in the top bar when there are two or more languages. It leads to the same article when that is
  translated, else to the home page of that language. Turn it off in Appearance > Customize > Yoctowiki.
* Each promotion can be for one language or for all. Topics ticked in one language also count in the others.

== Widget areas ==
* Right column, After the article, Home page, Footer.

== SEO ==
* Breadcrumbs, Article / WebSite / BreadcrumbList JSON-LD, meta description and Open Graph tags.
  These switch off automatically when Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework or Slim SEO is active.
* VideoObject JSON-LD for posts with a featured video.

== Updates ==
* The theme updates itself from github.com/Yoctobe/yoctowiki, usually within the hour after a release.
* A page or image that was deleted no longer leaves an empty logo or a dead menu link.
* With Yoast, articles without a written description get one from their summary or first lines.

== Brands ==
* Presets picked by domain (Magazine Science, ayoubb, Analytical Toxicology); change under Appearance > Customize > Yoctowiki.
* English and French interface strings built in.

Social icons: Simple Icons (CC0).
Fonts: Inter, JetBrains Mono, Source Serif 4 (all SIL OFL 1.1; Inter and JetBrains Mono are trimmed to the weights and
characters used here).
