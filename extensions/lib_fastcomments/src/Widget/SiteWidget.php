<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Widget;

\defined('_JEXEC') or die;

use FastComments\Library\PluginSettings;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

/**
 * The site-wide widgets behind the Recent Comments, Recent Discussions and Top Pages modules.
 */
final class SiteWidget
{
    /**
     * @param  Registry  $params     The module params: tenant_id (optional) and count.
     * @param  string    $style      One of the Styles list constants.
     * @param  bool      $withCount  Whether the widget takes a count.
     *
     * @return string
     */
    public static function render(Registry $params, $style, $withCount)
    {
        $app = Factory::getApplication();
        if (!$app->isClient('site')) {
            return '';
        }

        $settings = PluginSettings::load()->withTenantId((string) $params->get('tenant_id', ''));
        if ($settings->tenantId() === '') {
            return '';
        }

        $config = array(
            'tenantId' => $settings->tenantId(),
            'locale'   => Factory::getLanguage()->getTag(),
        );
        if ($withCount) {
            $config['count'] = max(1, min(50, (int) $params->get('count', 5)));
        }

        return WidgetRenderer::render($settings, $style, $config);
    }
}
