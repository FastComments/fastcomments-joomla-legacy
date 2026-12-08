# Changelog

## 1.0.0

First release, for Joomla 3.9 and 3.10 on PHP 5.6 or later. It brings FastComments for Joomla 1.0.0 to Joomla 3, with the same settings and thread identifiers, and adds K2 support.

- **Content - FastComments** plugin: the comment widget below articles, in five styles: Comments, Live Chat, Collab Chat, Collab Chat + Comments, and Image Chat.
- **K2 - FastComments** plugin: FastComments in place of K2's own comments on K2 items, following K2's comment options, with comment counts in K2 listings that link to the item's comments.
- K2 thread identifiers: the bare item ID by default, as the Disqus and JComments K2 plugins use, so imported comments land on the right items, or `k2-item-<id>`.
- Comment counts in category, blog, featured and archive views, loaded for the whole page in one request.
- Per-article control in a FastComments tab of the article editor: show, hide, or follow the plugin's rules, plus a custom thread identifier for imported or shared threads.
- Category rules (all categories, only selected, or all except selected) and a viewing access level for the widget, on articles and K2 items.
- Secure SSO (HMAC-SHA256) or Simple SSO, with a commenter name setting (name or username) and a Gravatar switch. SSO Mode defaults to None, and Secure works as None until an API Secret is set, so comments are never blocked by a login prompt.
- The `onFastCommentsUserData` event, so other plugins can change the SSO user data before it is signed.
- Page sync for articles and K2 items: saving updates the title and URL in FastComments; deleting deletes the comments, unless another article shares the thread.
- Email to the author of an article or K2 item when a new comment is approved, through a signed FastComments webhook.
- Data Region setting: United States, European Union, or custom URLs for a dedicated deployment.
- **FastComments - Widget**, **Recent Comments**, **Recent Discussions** and **Top Pages** modules.
- Server-rendered comments for visitors and crawlers without JavaScript, and no inline scripts.
- Automatic updates through the Joomla update server. Once the site's core is upgraded to Joomla 4.4 or later, Joomla offers FastComments for Joomla as the update.
- Installing checks the Joomla and PHP versions first, refuses Joomla 4 and later (Joomla 4.4, 5 and 6 use FastComments for Joomla), and enables both plugins.
