<?php

/**
 * @package     FastComments\Module\TopPages
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * @var \Joomla\Registry\Registry $params
 * @var object                    $module
 */

\defined('_JEXEC') or die;

if (!is_file(JPATH_LIBRARIES . '/fastcomments/loader.php')) {
    return;
}
require_once JPATH_LIBRARIES . '/fastcomments/loader.php';

$widget = \FastComments\Library\Widget\SiteWidget::render($params, \FastComments\Library\Widget\Styles::TOP_PAGES, false);

require \JModuleHelper::getLayoutPath('mod_fastcomments_top_pages', $params->get('layout', 'default'));
