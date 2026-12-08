<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Widget;

\defined('_JEXEC') or die;

/**
 * Maps each widget style to its CDN scripts, init functions and mount targets.
 *
 * A step's mode is one of: widget (the widget's own container), content (the
 * page's content element) or images (each image inside the content element).
 */
final class Styles
{
    const COMMENTS = 'comments';
    const LIVE_CHAT = 'livechat';
    const COLLAB_CHAT = 'collabchat';
    const COLLAB_CHAT_COMMENTS = 'collabchat_comments';
    const IMAGE_CHAT = 'imagechat';
    const RECENT_COMMENTS = 'recent_comments';
    const RECENT_DISCUSSIONS = 'recent_discussions';
    const TOP_PAGES = 'top_pages';

    private static $styles;

    /**
     * The styles that attach to one page's thread, as opposed to the site-wide lists.
     *
     * @return string[]
     */
    public static function articleStyles()
    {
        return array(self::COMMENTS, self::LIVE_CHAT, self::COLLAB_CHAT, self::COLLAB_CHAT_COMMENTS, self::IMAGE_CHAT);
    }

    /**
     * @return bool
     */
    public static function exists($style)
    {
        $styles = self::styles();

        return isset($styles[$style]);
    }

    /**
     * @return array<int, array{script: string, fn: string, mode: string}>
     */
    public static function steps($style)
    {
        $styles = self::styles();

        return isset($styles[$style]) ? $styles[$style]['steps'] : $styles[self::COMMENTS]['steps'];
    }

    /**
     * Whether the style can fall back to server-rendered comments without JavaScript.
     *
     * @return bool
     */
    public static function hasNoscript($style)
    {
        $styles = self::styles();

        return isset($styles[$style]) && $styles[$style]['noscript'];
    }

    /**
     * Whether the style needs the page's content element to mount into.
     *
     * @return bool
     */
    public static function needsContent($style)
    {
        foreach (self::steps($style) as $step) {
            if ($step['mode'] !== 'widget') {
                return true;
            }
        }

        return false;
    }

    private static function styles()
    {
        if (self::$styles !== null) {
            return self::$styles;
        }

        $comments = array('script' => 'embed-v2.min.js', 'fn' => 'FastCommentsUI', 'mode' => 'widget');
        $collab   = array('script' => 'embed-collab-chat.min.js', 'fn' => 'FastCommentsCollabChat', 'mode' => 'content');

        return self::$styles = array(
            self::COMMENTS => array(
                'steps'    => array($comments),
                'noscript' => true,
            ),
            self::LIVE_CHAT => array(
                'steps'    => array(array('script' => 'embed-live-chat.min.js', 'fn' => 'FastCommentsLiveChat', 'mode' => 'widget')),
                'noscript' => true,
            ),
            self::COLLAB_CHAT => array(
                'steps'    => array($collab),
                'noscript' => false,
            ),
            self::COLLAB_CHAT_COMMENTS => array(
                'steps'    => array($collab, $comments),
                'noscript' => true,
            ),
            self::IMAGE_CHAT => array(
                'steps'    => array(array('script' => 'embed-image-chat.min.js', 'fn' => 'FastCommentsImageChat', 'mode' => 'images')),
                'noscript' => false,
            ),
            self::RECENT_COMMENTS => array(
                'steps'    => array(array('script' => 'widget-recent-comments-v2.min.js', 'fn' => 'FastCommentsRecentCommentsV2', 'mode' => 'widget')),
                'noscript' => false,
            ),
            self::RECENT_DISCUSSIONS => array(
                'steps'    => array(array('script' => 'widget-recent-discussions-v2.min.js', 'fn' => 'FastCommentsRecentDiscussionsV2', 'mode' => 'widget')),
                'noscript' => false,
            ),
            self::TOP_PAGES => array(
                'steps'    => array(array('script' => 'widget-top-pages-v2.min.js', 'fn' => 'FastCommentsTopPagesV2', 'mode' => 'widget')),
                'noscript' => false,
            ),
        );
    }
}
