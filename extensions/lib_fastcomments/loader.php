<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 *
 * Registers the library's classes. Joomla 3 has no namespace element for
 * libraries, so each FastComments extension includes this file.
 */

\defined('_JEXEC') or die;

\JLoader::registerNamespace('FastComments\\Library', __DIR__ . '/src', false, false, 'psr4');
