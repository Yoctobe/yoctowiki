# Yoctowiki

A fast documentation-style WordPress theme by [Yoctobe](https://yoctobe.com): section navigation, "In this article" contents, code blocks with a copy button, zoomable images, featured video, LaTeX maths, a project portfolio, comment rules, visitor statistics without cookies, security guard and site check, two-step sign-in, light and dark mode, promotions for your own products, social profiles with follower counts, and built-in SEO markup. Works with Polylang and Yoast SEO.

Requires WordPress 6.1 and PHP 7.4 or newer. Licence: GPL-2.0-or-later.

## Releases update live sites

Sites running this theme read the version number in `style.css` on the `main` branch once an hour. When it is higher than theirs, they download `main` and install it.

To release, raise the version in **both** `style.css` (`Version:`) and `functions.php` (`YW_VER`), test, then push `main`. Do unfinished work on another branch.

To make a site look straight away, open `/wp-json/yoctowiki/v1/update` on it.

Because `main` is installed on live sites, whoever can push to it controls those sites. Keep two-step sign-in on for every account with write access, and protect the `main` branch.
