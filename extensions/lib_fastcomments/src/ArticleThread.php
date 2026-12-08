<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library;

\defined('_JEXEC') or die;

/**
 * Which articles get a comment thread, and the thread's identifier (urlId).
 *
 * The identifiers match the FastComments package for Joomla 4.4 and later, so a
 * site keeps its comments when it upgrades Joomla.
 *
 * Per-article choices live in the article's attribs, under the keys below.
 */
final class ArticleThread
{
    const ATTRIB_ENABLED = 'fastcomments_enabled';
    const ATTRIB_IDENTIFIER = 'fastcomments_identifier';

    const PREFIX = 'joomla-article-';

    /**
     * @param  int                   $articleId
     * @param  array<string, mixed>  $attribs  The article's attribs.
     *
     * @return string
     */
    public static function urlId($articleId, array $attribs = array())
    {
        $custom = isset($attribs[self::ATTRIB_IDENTIFIER]) ? $attribs[self::ATTRIB_IDENTIFIER] : '';
        if (\is_string($custom) && trim($custom) !== '') {
            return trim($custom);
        }

        return self::PREFIX . (int) $articleId;
    }

    /**
     * The article id in a default identifier, or null for a custom one.
     *
     * @return int|null
     */
    public static function articleIdFromUrlId($urlId)
    {
        if (!preg_match('/^' . preg_quote(self::PREFIX, '/') . '([1-9][0-9]*)$/', (string) $urlId, $m)) {
            return null;
        }

        return (int) $m[1];
    }

    /**
     * An explicit per-article choice wins; otherwise the category rule decides.
     *
     * @param  int                   $categoryId
     * @param  array<string, mixed>  $attribs
     *
     * @return bool
     */
    public static function isEnabled(Settings $settings, $categoryId, array $attribs = array())
    {
        $override = isset($attribs[self::ATTRIB_ENABLED]) ? $attribs[self::ATTRIB_ENABLED] : '';
        if ($override === '1' || $override === 1) {
            return true;
        }
        if ($override === '0' || $override === 0) {
            return false;
        }

        $mode = $settings->categoryMode();
        if ($mode === 'all') {
            return true;
        }

        $listed = \in_array((int) $categoryId, $settings->categories(), true);

        return $mode === 'include' ? $listed : !$listed;
    }
}
