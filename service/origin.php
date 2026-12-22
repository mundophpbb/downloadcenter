<?php
/**
 * Download Center for phpBB 3.3.x
 *
 * @package mundophpbb/downloadcenter
 * @copyright (c) 2026 Chico Gois
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace mundophpbb\downloadcenter\service;

/**
 * Where a visitor came from before downloading.
 *
 * The page a download is requested from is almost always the Download Center
 * itself, so that says nothing. What matters is the site the visitor was on
 * when they arrived at the board. That address is remembered in a cookie that
 * lasts until the browser is closed and is written next to the download.
 *
 * Only "host/path" is kept: no scheme, no query string, no fragment. Search
 * terms and tracking parameters are never stored.
 */
class origin
{
	/** Cookie name, without the board's cookie prefix. */
	const COOKIE = 'dc_origin';

	/** First version whose tables have the origin columns. */
	const SINCE_VERSION = '1.3.21';

	/** Longest value kept. */
	const MAX_LENGTH = 200;

	/**
	 * Do the tables already have the origin columns? Files may be replaced
	 * before the migration runs.
	 */
	public static function supported($config)
	{
		return isset($config['mundophpbb_downloadcenter_version'])
			&& version_compare($config['mundophpbb_downloadcenter_version'], self::SINCE_VERSION, '>=');
	}

	/**
	 * Remember the site the visitor arrived from. Called on every page: it only
	 * acts when the page was reached from another site and nothing was
	 * remembered yet in this browser session.
	 */
	public static function capture($request, $user, $config)
	{
		if (!self::supported($config) || !empty($user->data['is_bot']) || self::from_cookie($request, $config) !== '')
		{
			return;
		}

		$origin = self::from_referer($request, $user, $config);

		if ($origin !== '')
		{
			// Cookie time 0: gone when the browser is closed.
			$user->set_cookie(self::COOKIE, $origin, 0);
		}
	}

	/**
	 * Origin to record with a download: the remembered one, or the page the
	 * download itself was requested from when that is another site.
	 */
	public static function current($request, $user, $config)
	{
		if (!self::supported($config))
		{
			return '';
		}

		$origin = self::from_cookie($request, $config);

		return ($origin !== '') ? $origin : self::from_referer($request, $user, $config);
	}

	/**
	 * Host part of a stored origin ("example.com/forum/topic" -> "example.com").
	 */
	public static function host($origin)
	{
		$origin = (string) $origin;
		$pos = strpos($origin, '/');

		return ($pos === false) ? $origin : substr($origin, 0, $pos);
	}

	protected static function from_cookie($request, $config)
	{
		$name = (isset($config['cookie_name']) ? $config['cookie_name'] : '') . '_' . self::COOKIE;
		$value = $request->variable($name, '', true, \phpbb\request\request_interface::COOKIE);

		return self::clean(htmlspecialchars_decode($value, ENT_QUOTES));
	}

	protected static function from_referer($request, $user, $config)
	{
		$referer = htmlspecialchars_decode((string) $request->header('Referer'), ENT_QUOTES);

		if ($referer === '' || !preg_match('~^https?://~i', $referer))
		{
			return '';
		}

		$parts = parse_url($referer);

		if (empty($parts['host']))
		{
			return '';
		}

		$host = self::plain_host($parts['host']);

		// Pages of this board are not an origin.
		$own = [self::plain_host((string) $config['server_name'])];
		if (!empty($user->host))
		{
			$own[] = self::plain_host((string) $user->host);
		}

		if ($host === '' || in_array($host, $own, true))
		{
			return '';
		}

		$path = isset($parts['path']) ? rtrim($parts['path'], '/') : '';

		return self::clean($host . $path);
	}

	protected static function plain_host($host)
	{
		$host = strtolower(trim($host));
		$host = preg_replace('~:\d+$~', '', $host);

		return (strpos($host, 'www.') === 0) ? substr($host, 4) : (string) $host;
	}

	/**
	 * Keep only what looks like "host/path"; anything else is discarded.
	 */
	protected static function clean($value)
	{
		$value = trim((string) $value);

		if ($value === '' || !preg_match('~^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(/[A-Za-z0-9._\~%!$&\'()*+,;=:@/-]*)?$~D', $value))
		{
			return '';
		}

		return (strlen($value) > self::MAX_LENGTH) ? substr($value, 0, self::MAX_LENGTH) : $value;
	}
}
