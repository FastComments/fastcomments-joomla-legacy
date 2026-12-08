<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Widget;

\defined('_JEXEC') or die;

use FastComments\Library\Settings;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

/**
 * Renders widget containers and adds their scripts to the document.
 *
 * The widget config travels in an HTML-escaped data attribute and is mounted by
 * media/lib_fastcomments/js/fastcomments.js, so pages need no inline script and
 * work under a strict Content Security Policy.
 */
final class WidgetRenderer
{
    /**
     * Content elements tried in order when a style mounts into the page content.
     * Covers Joomla 3 articles, K2 items and generic templates.
     */
    const ARTICLE_CONTENT_SELECTOR = '[itemprop="articleBody"], .itemFullText, .item-page, .itemView, main, [role="main"]';

    private static $counter = 0;

    /**
     * @var array<string, array<string, bool>>  For each thread (urlId), the widget init functions mounted on this page.
     */
    private static $renderedThreads = array();

    /**
     * @var array<string, bool>  Threads with a noscript fallback on this page.
     */
    private static $noscriptThreads = array();

    /**
     * Whether rendering this style would mount a widget the page already has for
     * the thread. Different widgets on one thread, such as a live chat beside the
     * comments, are fine; the same one twice is not.
     *
     * @return bool
     */
    public static function hasRendered($style, $urlId)
    {
        foreach (Styles::steps($style) as $step) {
            if (isset(self::$renderedThreads[$urlId][$step['fn']])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $config           The widget config (tenantId, urlId, url, sso...).
     * @param  string                $contentSelector  CSS selector of the element collab and image chat attach to.
     *
     * @return string  The widget HTML, or an empty string when the page cannot load scripts.
     */
    public static function render(Settings $settings, $style, array $config, $contentSelector = self::ARTICLE_CONTENT_SELECTOR)
    {
        $document = self::htmlDocument();
        if ($document === null) {
            return '';
        }

        $steps = Styles::steps($style);
        foreach ($steps as $step) {
            self::addCdnScript($document, $settings, $step['script']);
        }
        self::addLoader($document);

        $mountSteps = array();
        foreach ($steps as $step) {
            $mountSteps[] = array('fn' => $step['fn'], 'mode' => $step['mode']);
        }

        $json = json_encode(
            array('steps' => $mountSteps, 'config' => $config, 'content' => $contentSelector),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if ($json === false) {
            return '';
        }

        if (isset($config['urlId']) && \is_string($config['urlId'])) {
            foreach ($steps as $step) {
                self::$renderedThreads[$config['urlId']][$step['fn']] = true;
            }
        }

        $id = 'fastcomments-widget-' . ++self::$counter;

        return '<div id="' . $id . '" class="fastcomments-widget" data-fastcomments-widget="' . self::attr($json) . '"></div>';
    }

    /**
     * The server-rendered comment list for visitors without JavaScript.
     *
     * @param  array<string, mixed>|null  $sso  The secure SSO config, so logged-in users see their own view.
     *
     * @return string
     */
    public static function noscript(Settings $settings, $urlId, $pageUrl, $sso = null)
    {
        // Comments and a live chat on one thread share one server-rendered list.
        if (isset(self::$noscriptThreads[$urlId])) {
            return '';
        }
        self::$noscriptThreads[$urlId] = true;

        $query = array(
            'tenantId' => $settings->tenantId(),
            'urlId'    => $urlId,
            'url'      => $pageUrl,
        );
        if (\is_array($sso)) {
            $query['sso'] = json_encode($sso, JSON_UNESCAPED_SLASHES);
        }
        $src = $settings->siteUrl() . '/ssr/comments?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return '<noscript><iframe src="' . self::attr($src) . '" title="FastComments" width="100%" height="1500"'
            . ' style="width: 1px; min-width: 100%; border: none; overflow: hidden;"></iframe></noscript>';
    }

    /**
     * A comment count badge for a list view, filled in by the bulk count script.
     *
     * @return string
     */
    public static function countBadge(Settings $settings, $urlId)
    {
        $document = self::htmlDocument();
        if ($document === null) {
            return '';
        }

        self::addCdnScript($document, $settings, 'embed-widget-comment-count-bulk.min.js');
        self::addLoader($document);

        return '<span class="fast-comments-count" data-fast-comments-url-id="' . self::attr($urlId)
            . '" data-fastcomments-tenant="' . self::attr($settings->tenantId()) . '"></span>';
    }

    /**
     * @return string
     */
    public static function attr($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @return \Joomla\CMS\Document\HtmlDocument|null
     */
    private static function htmlDocument()
    {
        $document = Factory::getDocument();

        return $document->getType() === 'html' ? $document : null;
    }

    private static function addLoader($document)
    {
        $document->addScript(Uri::root(true) . '/media/lib_fastcomments/js/fastcomments.js', array('version' => 'auto'), array('defer' => true));
    }

    private static function addCdnScript($document, Settings $settings, $file)
    {
        // The CDN versions its own files, so no Joomla version query is appended.
        $document->addScript($settings->cdnUrl() . '/js/' . $file, array(), array('defer' => true));
    }
}
