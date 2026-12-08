<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Widget;

\defined('_JEXEC') or die;

use FastComments\Library\ArticleThread;
use FastComments\Library\K2Thread;
use FastComments\Library\PageUrl;
use FastComments\Library\PluginSettings;
use FastComments\Library\Settings;
use FastComments\Library\Sso\SsoBuilder;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;

/**
 * The FastComments - Widget module: any widget style, on any page.
 */
final class ModuleWidget
{
    /**
     * @return string  The widget HTML, empty when no Tenant ID is set.
     */
    public static function render(Registry $params)
    {
        $app = Factory::getApplication();
        if (!$app->isClient('site')) {
            return '';
        }

        $settings = PluginSettings::load();
        if ($settings->tenantId() === '') {
            return '';
        }

        // Not "style": Joomla reads that module param as the module chrome.
        $style = (string) $params->get('widget_style', Styles::COMMENTS);
        if (!\in_array($style, Styles::articleStyles(), true)) {
            $style = Styles::COMMENTS;
        }

        $pageUrl = PageUrl::clean(Uri::getInstance()->toString());
        $urlId   = trim((string) $params->get('identifier', ''));
        if ($urlId === '') {
            $urlId = self::currentThreadUrlId($settings);
            if ($urlId === null) {
                $urlId = $pageUrl;
            }
        }
        if (WidgetRenderer::hasRendered($style, $urlId)) {
            // The plugin already mounts this widget on this thread below the article or item.
            return '';
        }

        $config = array(
            'tenantId' => $settings->tenantId(),
            'urlId'    => $urlId,
            'url'      => $pageUrl,
            'locale'   => Factory::getLanguage()->getTag(),
        );
        $title = Factory::getDocument()->getTitle();
        if ($title !== '') {
            $config['pageTitle'] = $title;
        }

        $sso = SsoBuilder::build($settings, $pageUrl);
        if ($sso !== null) {
            $config[$sso[0]] = $sso[1];
        }

        $selector = trim((string) $params->get('content_selector', ''));
        $html     = WidgetRenderer::render($settings, $style, $config, $selector !== '' ? $selector : WidgetRenderer::ARTICLE_CONTENT_SELECTOR);
        if ($html !== '' && Styles::hasNoscript($style)) {
            $html .= WidgetRenderer::noscript($settings, $urlId, $pageUrl, $sso !== null && $sso[0] === 'sso' ? $sso[1] : null);
        }

        return $html;
    }

    /**
     * On an article's or K2 item's page, its own thread, so the module and the plugins agree.
     *
     * @return string|null
     */
    private static function currentThreadUrlId(Settings $settings)
    {
        $input = Factory::getApplication()->input;
        $id    = $input->getInt('id');
        if ($id <= 0 || $input->getCmd('view') === '') {
            return null;
        }

        if ($input->getCmd('option') === 'com_k2' && $input->getCmd('view') === 'item') {
            return K2Thread::urlId($settings, $id);
        }

        if ($input->getCmd('option') !== 'com_content' || $input->getCmd('view') !== 'article') {
            return null;
        }

        $db      = Factory::getDbo();
        $attribs = (string) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('attribs'))
                ->from($db->quoteName('#__content'))
                ->where($db->quoteName('id') . ' = ' . (int) $id)
        )->loadResult();

        return ArticleThread::urlId($id, $attribs === '' ? array() : (new Registry($attribs))->toArray());
    }
}
