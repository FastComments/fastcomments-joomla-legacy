<?php

/**
 * @package     FastComments\Plugin\K2\FastComments
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use FastComments\Library\K2Thread;
use FastComments\Library\PluginSettings;
use FastComments\Library\Settings;
use FastComments\Library\Widget\ThreadWidget;
use FastComments\Library\Widget\WidgetRenderer;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;

if (is_file(JPATH_LIBRARIES . '/fastcomments/loader.php')) {
    require_once JPATH_LIBRARIES . '/fastcomments/loader.php';
}

/**
 * FastComments on K2 items. K2 hides its own comments when a plugin answers its
 * comment events, and K2's comment options decide where the events fire.
 *
 * Uses the Tenant ID, region and SSO settings of the Content - FastComments plugin.
 */
class PlgK2Fastcomments extends CMSPlugin
{
    /**
     * Keeps old links to K2's own comments working.
     */
    const ANCHOR = 'itemCommentsAnchor';

    /**
     * @var \Joomla\CMS\Application\CMSApplication  Set by Joomla.
     */
    protected $app;

    /**
     * @var array<int, bool>  Items whose widget was rendered this request.
     */
    private $renderedItems = array();

    /**
     * The comment widget below a K2 item.
     *
     * @return string
     */
    public function onK2CommentsBlock(&$item, &$params, $limitstart)
    {
        $settings = $this->settings();
        if ($settings === null || empty($item->id) || isset($this->renderedItems[(int) $item->id])) {
            return '';
        }
        $this->renderedItems[(int) $item->id] = true;

        $urlId = K2Thread::urlId($settings, (int) $item->id);
        $style = $settings->commentStyle();
        if (WidgetRenderer::hasRendered($style, $urlId)) {
            return '';
        }

        $html = ThreadWidget::render($settings, $style, $urlId, $this->itemUrl($item), isset($item->title) ? (string) $item->title : '');

        return $html === '' ? '' : '<a name="' . self::ANCHOR . '" id="' . self::ANCHOR . '"></a>' . $html;
    }

    /**
     * The comment count, on the item page and in K2 listings, linking to the comments.
     *
     * @return string
     */
    public function onK2CommentsCounter(&$item, &$params, $limitstart)
    {
        $settings = $this->settings();
        if ($settings === null || empty($item->id)) {
            return '';
        }
        if (!$this->commentsOn($item)) {
            // Any output keeps K2 from adding its own link to comments the item does not have.
            return '<span class="fastcomments-k2-no-comments"></span>';
        }

        $badge =WidgetRenderer::countBadge($settings, K2Thread::urlId($settings, (int) $item->id));
        if ($badge === '') {
            return '';
        }

        return '<a class="itemCommentsLink k2Anchor" href="' . WidgetRenderer::attr($this->itemUrl($item) . '#' . self::ANCHOR) . '">' . $badge . '</a>';
    }

    /**
     * The shared settings, or null when FastComments should not show here.
     *
     * @return Settings|null
     */
    private function settings()
    {
        if (!class_exists('FastComments\\Library\\PluginSettings') || !$this->app->isClient('site')) {
            return null;
        }

        $settings = PluginSettings::load();
        if ($settings->tenantId() === '' || !\in_array($settings->accessLevel(), Factory::getUser()->getAuthorisedViewLevels(), false)) {
            return null;
        }

        return $settings;
    }

    /**
     * K2 fires the counter in listings even for items with comments turned off,
     * which would link to an item without a comment section.
     *
     * @return bool
     */
    private function commentsOn($item)
    {
        if (!isset($item->params) || !\is_object($item->params) || !method_exists($item->params, 'get')) {
            return true;
        }

        return (string) $item->params->get('itemComments', '1') !== '0';
    }

    /**
     * @return string
     */
    private function itemUrl($item)
    {
        $categoryAlias = '';
        if (isset($item->category) && \is_object($item->category) && isset($item->category->alias)) {
            $categoryAlias = (string) $item->category->alias;
        } elseif (isset($item->categoryalias)) {
            $categoryAlias = (string) $item->categoryalias;
        }

        return K2Thread::url((int) $item->id, isset($item->alias) ? (string) $item->alias : '', isset($item->catid) ? (int) $item->catid : 0, $categoryAlias);
    }
}
