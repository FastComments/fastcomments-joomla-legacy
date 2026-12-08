<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Sso;

\defined('_JEXEC') or die;

use FastComments\Library\Settings;
use FastComments\Library\SiteUrl;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;

/**
 * Builds the SSO part of a widget config for the current Joomla user.
 */
final class SsoBuilder
{
    /**
     * Triggered before the user data is signed, so other extensions can change it.
     * A plugin in the fastcomments group receives ($user, &$userData, $mode).
     */
    const USER_DATA_EVENT = 'onFastCommentsUserData';

    /**
     * @param  string  $returnUrl  Where login and logout send the user back to.
     *
     * @return array|null  The config key (sso or simpleSSO) and its value, or null without SSO.
     */
    public static function build(Settings $settings, $returnUrl)
    {
        $mode = $settings->ssoMode();
        if ($mode === Settings::SSO_NONE) {
            return null;
        }

        $user     = Factory::getUser();
        $userData = !$user->guest ? self::userData($settings, $user, $mode) : null;
        $loginUrl = self::loginUrl($returnUrl);

        if ($mode === Settings::SSO_SIMPLE) {
            return array('simpleSSO', SsoPayload::simple($userData, $loginUrl));
        }

        return array('sso', SsoPayload::secure($userData, $settings->apiSecret(), $loginUrl, self::logoutUrl($returnUrl), round(microtime(true)) * 1000));
    }

    /**
     * @return string
     */
    public static function loginUrl($returnUrl)
    {
        return SiteUrl::route('index.php?option=com_users&view=login&return=' . urlencode(base64_encode($returnUrl)));
    }

    /**
     * @return string
     */
    public static function logoutUrl($returnUrl)
    {
        return SiteUrl::route(
            'index.php?option=com_users&task=user.logout&' . Session::getFormToken() . '=1&return=' . urlencode(base64_encode($returnUrl))
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function userData(Settings $settings, $user, $mode)
    {
        $displayName = $settings->ssoDisplayName() === 'username' ? $user->username : $user->name;

        $userData = array(
            'id'                   => (string) $user->id,
            'email'                => (string) $user->email,
            'username'             => (string) $displayName,
            'isAdmin'              => (bool) $user->authorise('core.admin'),
            'optedInNotifications' => true,
        );

        if ($settings->gravatarEnabled()) {
            $avatar = SsoPayload::gravatarUrl((string) $user->email);
            if ($avatar !== '') {
                $userData['avatar'] = $avatar;
            }
        }

        PluginHelper::importPlugin('fastcomments');
        $altered = $userData;
        // Through the application, not JEventDispatcher: a site that upgrades its
        // core to Joomla 4 runs this code until it installs the newer package,
        // and Joomla 4 has no JEventDispatcher.
        Factory::getApplication()->triggerEvent(self::USER_DATA_EVENT, array($user, &$altered, $mode));

        return \is_array($altered) ? $altered : $userData;
    }
}
