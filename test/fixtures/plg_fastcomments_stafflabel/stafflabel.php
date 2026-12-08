<?php

/**
 * Test plugin: the README's onFastCommentsUserData example. Labels Super Users
 * as staff and makes them moderators.
 */

defined('_JEXEC') or die;

class PlgFastcommentsStafflabel extends JPlugin
{
    public function onFastCommentsUserData($user, &$userData, $mode)
    {
        if (in_array(8, $user->getAuthorisedGroups())) {
            $userData['displayLabel'] = 'Staff';
            $userData['isModerator']  = true;
        }
    }
}
