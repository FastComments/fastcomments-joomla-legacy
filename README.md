# FastComments for Joomla 3

[![CI](https://github.com/FastComments/fastcomments-joomla-legacy/actions/workflows/ci.yml/badge.svg)](https://github.com/FastComments/fastcomments-joomla-legacy/actions/workflows/ci.yml)
[![Joomla 3.9 and 3.10](https://img.shields.io/badge/Joomla-3.9%20%7C%203.10-blue)](https://www.joomla.org/)
[![License: GPL v2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](LICENSE)

Add real-time commenting, live chat, collaborative chat and image chat to a Joomla 3 site with [FastComments](https://fastcomments.com), on Joomla articles and on K2 items.

This package is for sites that still run Joomla 3. For Joomla 4.4, 5 and 6, use [FastComments for Joomla](https://github.com/FastComments/fastcomments-joomla) instead. Both use the same settings and the same thread identifiers, so a site keeps its comments when it upgrades Joomla.

![FastComments in place of K2's own comments on a K2 item](docs/screenshots/k2-item.webp)

The package installs:

- **Content - FastComments**, a plugin that adds the comment widget to articles and comment counts to article lists, and holds the settings
- **K2 - FastComments**, a plugin that replaces K2's own comments on K2 items, with counts in K2 listings
- **FastComments - Widget**, a module that places comments, live chat, collab chat or image chat on any page
- **FastComments - Recent Comments**, **Recent Discussions** and **Top Pages** modules
- a shared library the plugins and modules use

## Features

- Threaded comments with @mentions, voting, rich text, images and GIFs, updating in real time
- Five commenting styles: Comments, Live Chat, Collab Chat (discussions on selected text), Collab Chat + Comments, and Image Chat
- K2 support: comments on K2 items, counts in K2 listings, page sync and author emails for K2 items, and thread identifiers that match the Disqus and JComments K2 plugins
- Secure SSO (HMAC-SHA256) or Simple SSO, so Joomla users comment under their Joomla account; Super Users become FastComments admins
- Per-article and per-category control, a custom thread identifier per article, and a viewing access level
- Comment counts in category, blog, featured and archive views
- Page titles and URLs kept in sync with your articles and K2 items, and comments removed when one is deleted
- Email to the author of an article or K2 item when a new comment is approved
- United States or European Union data region
- Server-rendered comments for visitors and crawlers without JavaScript
- No inline scripts: the widget config travels in a data attribute
- Automatic updates from the Joomla update manager

## Requirements

- Joomla 3.9 or 3.10
- PHP 5.6 or later
- K2 is optional. The K2 plugin is tested with the current K2 release, and uses comment events K2 has had since 2.x releases from 2020 and earlier.
- A [FastComments](https://fastcomments.com) account. Plans start at $0.99/mo, and you can try it free.

## Installation

1. Download `pkg_fastcomments-joomla3-<version>.zip` from the [latest release](https://github.com/FastComments/fastcomments-joomla-legacy/releases/latest).
2. In the Joomla administrator, go to **Extensions > Manage > Install** and upload the ZIP.
3. Follow the link in the confirmation message to the plugin's settings, or go to **Extensions > Plugins** and open **Content - FastComments**. Both FastComments plugins are enabled on install.
4. Enter your **Tenant ID**. It is under [Settings > API/SSO](https://fastcomments.com/auth/my-account/api) in your FastComments account ([EU accounts](https://eu.fastcomments.com/auth/my-account/api)).

Comments now appear below every article and K2 item, and visitors comment as guests or with a FastComments account. To sign Joomla users in to the comments, also enter your **API Secret** from the same page and set **SSO Mode** to **Secure** on the Single Sign-On tab. The API Secret also turns on page sync and email notifications. New versions show up under **Extensions > Manage > Update**.

## K2

The **K2 - FastComments** plugin answers K2's comment events, so K2 shows FastComments in place of its own comments. It uses the settings of **Content - FastComments**: Tenant ID, region, commenting style, SSO and who sees comments.

- **Where comments show** follows K2: the **Comments** options of each K2 category and item, and K2's global comment setting. An item with comments turned off gets no widget and no count.
- **Counts** show in K2 listings when the category's comments anchor option is on, linking to the item's comments. Old links to `#itemCommentsAnchor` still land on the comments.
- **Thread identifiers**: the **K2** tab of **Content - FastComments** sets how each item's thread is named. **Item ID** (the default) names it after the bare item ID, such as `9263`, which is what the Disqus and JComments K2 plugins use. **k2-item-ID** names it `k2-item-9263`.

![Comment counts in a K2 category listing](docs/screenshots/k2-listing.webp)

### Moving from Disqus

If your K2 items used the Disqus plugin, their Disqus threads are named after the K2 item ID. Keep **K2 Thread Identifier** on **Item ID**, then import your Disqus export under [Import](https://fastcomments.com/auth/my-account/manage-data/import) in your FastComments account and tick **Use Disqus Identifiers instead of page URLs**. Each item then shows its old Disqus comments.

## Plugin settings

**Extensions > Plugins > Content - FastComments**

### FastComments tab

| Setting | Description |
|---|---|
| **Tenant ID** | Your FastComments Tenant ID. The K2 plugin and the modules use it too, unless a module sets its own. |
| **API Secret** | Needed for Secure SSO, page sync and email notifications. |
| **Data Region** | **United States** for accounts at fastcomments.com, **European Union** for accounts at eu.fastcomments.com. **Custom** shows CDN URL and Site URL fields for a dedicated deployment. |
| **Commenting Style** | Comments, Collab Chat + Comments, Collab Chat, Live Chat or Image Chat, for articles and K2 items. |
| **Comment Counts in Listings** | Shows each article's comment count in category, blog, featured and archive views. K2 listings follow K2's own options. |

### Where to Show tab

| Setting | Description |
|---|---|
| **Who Sees Comments** | The viewing access level a visitor needs to see comments and counts, on articles and K2 items. Public by default. Use this rather than the plugin's own **Access** setting, which should stay Public, because FastComments webhooks arrive as a guest. |
| **Categories** | Which article categories get comments: all, only the selected ones, or all except the selected ones. Subcategories are not included automatically. |

Each article can override these rules in the **FastComments** tab of the article editor: **Comments** (use plugin settings, show or hide) and **Thread Identifier** (empty uses `joomla-article-<id>`; set it to keep an existing thread or to share one thread between articles).

### K2 tab

| Setting | Description |
|---|---|
| **K2 Thread Identifier** | **Item ID**, such as `123`, or **k2-item-ID**, such as `k2-item-123`. See [K2](#k2). |

### Single Sign-On tab

| Setting | Description |
|---|---|
| **SSO Mode** | **None** (the default) lets visitors comment as guests or with a FastComments account. **Secure** signs the user's identity with your API Secret, and is the recommended choice once the secret is set; until then it works as None, so comments are never blocked by a login prompt. **Simple** passes the user's name, email and avatar unsigned. |
| **Commenter Name** | Show the Joomla **Name** or the **Username**. |
| **Gravatar Avatars** | Use each user's Gravatar. The Gravatar URL contains a hash of the user's email address. |

### Sync and Notifications tab

| Setting | Description |
|---|---|
| **Sync Pages** | When an article or K2 item is saved, update its title and URL in FastComments. When one is deleted (emptied from the trash), delete its comments in FastComments, unless another article shares its thread. On by default; needs the API Secret. |
| **Email Authors** | Email the author of an article or K2 item when a new comment is approved on it. Needs the API Secret and the webhook below. |

To set up the webhook, go to **Settings > Webhooks** in your FastComments account and add a webhook for new and updated comments with this URL, using your site's address:

```
https://example.com/index.php?option=com_ajax&group=content&plugin=fastcomments&format=raw
```

The plugin checks each request's HMAC signature against your API Secret and answers unsigned requests with 403. Each comment emails the author once. Comments waiting for moderation email when they are approved, if that happens within a day of posting, and spam and the author's own comments never email.

## Modules

Add modules under **Extensions > Modules > New**, then choose a position, and use **Menu Assignment** and **Access** to choose where and for whom they show.

- **FastComments - Widget** places comments, live chat, collab chat or image chat on any page. Without a **Thread Identifier** each page gets its own thread: an article's or K2 item's page uses its own thread, other pages use their URL. With one, every page the module shows on shares that thread, for example a site-wide live chat. The module never mounts a widget the page already has for that thread.
- **FastComments - Recent Comments** shows the latest comments across your site.
- **FastComments - Recent Discussions** shows the pages with the latest discussion activity.
- **FastComments - Top Pages** shows your most-commented pages.

## Changing the SSO user data

Before the user data is signed, the plugin triggers `onFastCommentsUserData` on plugins in the `fastcomments` group. For example, to show a label on staff comments and make Managers moderators:

```php
class PlgFastcommentsStaffLabels extends JPlugin
{
    public function onFastCommentsUserData($user, &$userData, $mode)
    {
        if (in_array(6, $user->getAuthorisedGroups())) {
            $userData['displayLabel'] = 'Staff';
            $userData['isModerator']  = true;
        }
    }
}
```

`$mode` is `secure` or `simple`. In Simple mode only `username`, `email` and `avatar` are used.

## Upgrading Joomla

This package refuses to install on Joomla 4 and later. Once the site's core is on Joomla 4.4, 5 or 6, Joomla offers [FastComments for Joomla](https://github.com/FastComments/fastcomments-joomla) under **System > Update > Extensions**, because this package also registers its update server, which lists only Joomla 4.4 and later. Install that update, or download the package and install it over this one. It is the same `pkg_fastcomments` package with the same plugin and setting names, so it keeps the plugin settings, and articles keep their thread identifiers. Comments keep working between the core upgrade and installing the new package. K2 runs on Joomla 3 only, so K2 items need a new home before the upgrade.

The route is tested: `test/run-upgrade.mjs` upgrades a Joomla 3.10 site with this package to Joomla 4.4, checks it for guests and logged-in users, checks that Joomla offers the update only after the core upgrade, installs FastComments for Joomla over it, and checks the settings, threads, SSO, modules, emails and page sync.

## Building from source

```
npm run build
```

writes `dist/pkg_fastcomments-joomla3-<version>.zip`, plus `dist/pkg_fastcomments.zip` for the test stack and `dist/pkg_fastcomments-update.xml` for the update server. The version is set in `package.json` only; the build writes it into every manifest.

The package code is written for PHP 5.6, the oldest PHP that Joomla 3.9 sites still run.

## Testing

Unit tests cover the library's settings, SSO signing, webhook signatures, notification rules and thread rules:

```
composer install
vendor/bin/phpunit
```

Integration tests boot Joomla 3, MariaDB, Mailpit and a mock FastComments API in Docker, install Joomla and K2, install the built package through the administrator, seed articles and K2 items, and test the site over HTTP: the widget on articles and K2 items, counts, per-article, category and K2 rules, SSO login and logout, the modules, the webhook and its emails, and page sync for articles and K2 items.

```
npm run build
node test/run-integration.mjs                                         # Joomla 3.10, PHP 7.4
JOOMLA_IMAGE=joomla:3.9-php5.6-apache node test/run-integration.mjs   # Joomla 3.9, PHP 5.6
```

See [test/README.md](test/README.md). CI runs both suites on every push, against Joomla 3.9 on PHP 5.6 and 7.4, and Joomla 3.10 on PHP 8.0.

## Releasing

1. Set the version in `package.json` and add a section to `CHANGELOG.md`.
2. Commit, then push a tag such as `v1.0.1`, or create a release with that tag on GitHub.

The Release workflow builds and tests the package, then attaches the ZIP and the update manifest to the release, creating the release if the tag was pushed without one. Installed sites read the manifest from `https://github.com/FastComments/fastcomments-joomla-legacy/releases/latest/download/pkg_fastcomments-update.xml`.

## License

GNU General Public License v2 or later. See [LICENSE](LICENSE).
