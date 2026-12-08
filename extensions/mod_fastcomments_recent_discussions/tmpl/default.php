<?php

/**
 * @package     FastComments\Module\RecentDiscussions
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * @var string                    $widget  The widget HTML, empty when no Tenant ID is set.
 * @var \Joomla\Registry\Registry $params
 */

\defined('_JEXEC') or die;

if ($widget === '') {
    return;
}
?>
<div class="mod-fastcomments-recent-discussions<?php echo htmlspecialchars((string) $params->get('moduleclass_sfx', ''), ENT_QUOTES, 'UTF-8'); ?>">
    <?php echo $widget; ?>
</div>
