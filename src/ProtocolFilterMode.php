<?php
/**
 * SafeHTML Parser
 *
 * PHP version 8.4
 *
 * @category	HTML
 * @package		SafeHTML
 * @author		Roman Ivanov <thingol@mail.ru>
 * @author		Miguel Vazquez Gocobachi <demrit@mx.gnu.org>
 * @copyright	2004-2026 Roman Ivanov, Miguel Vazquez Gocobachi, WackoWiki Team
 * @license		http://www.debian.org/misc/bsd.license  BSD License (3 Clause)
 * @version		1.4.1
 * @link		https://wackowiki.org/doc/Dev/Projects/SafeHTML
 */

declare(strict_types=1);

namespace SafeHTML;

/**
 * Protocol filtering mode for URL sanitisation.
 */
enum ProtocolFilterMode: string
{
	case BLACKLIST = 'black';
	case WHITELIST = 'white';
}
