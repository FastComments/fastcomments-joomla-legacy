<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Widget;

\defined('_JEXEC') or die;

use FastComments\Library\Settings;
use FastComments\Library\Sso\SsoBuilder;
use Joomla\CMS\Factory;

/**
 * The widget below an article or K2 item: the configured style, SSO and the noscript fallback.
 */
final class ThreadWidget
{
    /**
     * @param  string  $style    One of Styles::articleStyles().
     * @param  string  $urlId    The thread identifier.
     * @param  string  $pageUrl  The page's canonical, absolute URL.
     * @param  string  $title    The page title, or an empty string.
     *
     * @return string
     */
    public static function render(Settings $settings, $style, $urlId, $pageUrl, $title)
    {
        $config = array(
            'tenantId' => $settings->tenantId(),
            'urlId'    => $urlId,
            'url'      => $pageUrl,
            'locale'   => Factory::getLanguage()->getTag(),
        );
        if ($title !== '') {
            $config['pageTitle'] = $title;
        }

        $sso = SsoBuilder::build($settings, $pageUrl);
        if ($sso !== null) {
            $config[$sso[0]] = $sso[1];
        }

        $html = WidgetRenderer::render($settings, $style, $config);
        if ($html !== '' && Styles::hasNoscript($style)) {
            $html .= WidgetRenderer::noscript($settings, $urlId, $pageUrl, $sso !== null && $sso[0] === 'sso' ? $sso[1] : null);
        }

        return $html;
    }
}
