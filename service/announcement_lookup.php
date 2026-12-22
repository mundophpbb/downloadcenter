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
 * Finds the announcement topic of an extension from its own ZIP file.
 *
 * The composer.json inside the ZIP says where the version check file lives
 * (extra > version-check). That file is downloaded and its "announcement"
 * link is returned. Nothing is guessed: no composer.json, no version check or
 * no announcement link means no result.
 */
class announcement_lookup
{
	/** Folders never searched (bundled libraries and system files). */
	const SKIPPED_FOLDERS = ['vendor', 'node_modules', '.git', '__macosx', 'tests', 'test'];

	/** Larger composer.json or version check files are ignored. */
	const MAX_FILE_BYTES = 262144;

	/** Archives with more entries are not scanned. */
	const MAX_ENTRIES = 20000;

	/** Seconds to wait for the version check file. */
	const TIMEOUT = 5;

	/** The link is stored in a VCHAR:255 column. */
	const MAX_URL_CHARS = 255;

	/** @var array Results of this request, by version check address */
	protected static $fetched = [];

	/** @var array Hosts that did not answer during this request */
	protected static $failed_hosts = [];

	/**
	 * Announcement link for the extension inside a ZIP file.
	 *
	 * status is "ok" (link found), "none" (the file was read and has no
	 * announcement link, or the ZIP has no version check) or "failed" (the
	 * version check file could not be downloaded right now).
	 *
	 * @param string $path    Path of the stored ZIP on disk
	 * @param string $version Version number of that file
	 * @return array{status: string, url: string}
	 */
	public static function from_zip($path, $version)
	{
		$check = self::version_check_from_zip($path);
		if (!$check)
		{
			return ['status' => 'none', 'url' => ''];
		}

		$key = ($check['ssl'] ? 'https://' : 'http://') . $check['host'] . $check['directory'] . '/' . $check['filename'];
		if (!isset(self::$fetched[$key]))
		{
			self::$fetched[$key] = isset(self::$failed_hosts[$check['host']]) ? false : self::fetch($check);
			if (self::$fetched[$key] === false)
			{
				self::$failed_hosts[$check['host']] = true;
			}
		}

		if (self::$fetched[$key] === false)
		{
			return ['status' => 'failed', 'url' => ''];
		}

		$url = self::announcement_from_json(self::$fetched[$key], $version);

		return ['status' => $url !== '' ? 'ok' : 'none', 'url' => $url];
	}

	/**
	 * The version check settings of the composer.json closest to the root of a ZIP.
	 *
	 * @param string $path
	 * @return array|false host, directory, filename and ssl; false when there is none
	 */
	public static function version_check_from_zip($path)
	{
		if (!class_exists('ZipArchive') || !is_file($path) || is_link($path) || !is_readable($path))
		{
			return false;
		}

		$zip = new \ZipArchive();
		if ($zip->open($path) !== true)
		{
			return false;
		}

		try
		{
			$candidates = [];
			$count = min($zip->numFiles, self::MAX_ENTRIES);

			for ($i = 0; $i < $count; $i++)
			{
				$name = (string) $zip->getNameIndex($i);
				$parts = explode('/', strtolower(str_replace('\\', '/', $name)));
				if (array_pop($parts) !== 'composer.json' || array_intersect($parts, self::SKIPPED_FOLDERS))
				{
					continue;
				}

				$candidates[] = ['index' => $i, 'name' => $name, 'depth' => count($parts)];
			}

			usort($candidates, function ($a, $b) {
				return [$a['depth'], $a['name']] <=> [$b['depth'], $b['name']];
			});

			foreach ($candidates as $entry)
			{
				$stat = $zip->statIndex($entry['index']);
				if (!$stat || (int) $stat['size'] > self::MAX_FILE_BYTES)
				{
					continue;
				}

				$check = self::version_check_from_composer((string) $zip->getFromIndex($entry['index']));
				if ($check)
				{
					return $check;
				}
			}
		}
		finally
		{
			$zip->close();
		}

		return false;
	}

	/**
	 * Read and validate extra > version-check of a composer.json.
	 *
	 * @param string $json
	 * @return array|false
	 */
	public static function version_check_from_composer($json)
	{
		if (strncmp($json, "\xEF\xBB\xBF", 3) === 0)
		{
			$json = substr($json, 3);
		}

		$data = json_decode($json, true);
		if (!is_array($data) || !isset($data['extra']['version-check']) || !is_array($data['extra']['version-check']))
		{
			return false;
		}

		$check = $data['extra']['version-check'];
		$host = isset($check['host']) && is_string($check['host']) ? strtolower(trim($check['host'])) : '';
		$directory = isset($check['directory']) && is_string($check['directory']) ? '/' . trim($check['directory'], "/ \t") : '';
		$filename = isset($check['filename']) && is_string($check['filename']) ? trim($check['filename']) : '';

		if ($directory === '/')
		{
			$directory = '';
		}

		// A plain host name, a plain path and a plain file name. Anything else is refused.
		if (!preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)
			|| ($directory !== '' && !preg_match('#^(/[A-Za-z0-9._~\-]+)+$#', $directory))
			|| strpos($directory, '..') !== false
			|| !preg_match('/^[A-Za-z0-9._~\-]{1,120}$/', $filename)
			|| strpos($filename, '..') !== false)
		{
			return false;
		}

		return [
			'host' => $host,
			'directory' => $directory,
			'filename' => $filename,
			'ssl' => !empty($check['ssl']),
		];
	}

	/**
	 * The "announcement" link of a phpBB version check file.
	 *
	 * The branch whose current version is the requested one wins, then the
	 * branch the version belongs to ("1.3" for 1.3.17), then the first stable
	 * branch that has a link.
	 *
	 * @param string $json
	 * @param string $version
	 * @return string '' when there is no usable link
	 */
	public static function announcement_from_json($json, $version)
	{
		$data = json_decode((string) $json, true);
		if (!is_array($data))
		{
			return '';
		}

		$version = ltrim(trim((string) $version), 'vV');
		$exact = $branch_match = $first = '';

		foreach (['stable', 'unstable'] as $stability)
		{
			if (!isset($data[$stability]) || !is_array($data[$stability]))
			{
				continue;
			}

			foreach ($data[$stability] as $branch => $entry)
			{
				if (!is_array($entry) || !isset($entry['announcement']))
				{
					continue;
				}

				$url = self::clean_url($entry['announcement']);
				if ($url === '')
				{
					continue;
				}

				if ($exact === '' && $version !== '' && isset($entry['current']) && (string) $entry['current'] === $version)
				{
					$exact = $url;
				}
				if ($branch_match === '' && $version !== '' && strpos($version . '.', (string) $branch . '.') === 0)
				{
					$branch_match = $url;
				}
				if ($first === '')
				{
					$first = $url;
				}
			}
		}

		return $exact !== '' ? $exact : ($branch_match !== '' ? $branch_match : $first);
	}

	/**
	 * Only plain http(s) links that are safe inside [url=...] are accepted.
	 *
	 * @param mixed $url
	 * @return string
	 */
	public static function clean_url($url)
	{
		if (!is_string($url))
		{
			return '';
		}

		$url = trim($url);
		if ($url === '' || strlen($url) > self::MAX_URL_CHARS
			|| !preg_match('#^https?://[^\s\[\]<>"\'\\\\\x00-\x1F\x7F]+$#i', $url)
			|| !filter_var($url, FILTER_VALIDATE_URL))
		{
			return '';
		}

		return $url;
	}

	/**
	 * Download the version check file.
	 *
	 * The host name comes from an uploaded file, so it must resolve to public
	 * addresses only: the board never calls its own network on behalf of a ZIP.
	 *
	 * @param array $check
	 * @return string|false Body of the file, false when it could not be downloaded
	 */
	protected static function fetch(array $check)
	{
		$ips = @gethostbynamel($check['host']);
		if (!$ips)
		{
			return false;
		}

		foreach ($ips as $ip)
		{
			if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
			{
				return false;
			}
		}

		$port = $check['ssl'] ? 443 : 80;

		if (function_exists('curl_init'))
		{
			$body = '';
			$too_big = false;
			$curl = curl_init(($check['ssl'] ? 'https://' : 'http://') . $check['host'] . $check['directory'] . '/' . $check['filename']);
			curl_setopt_array($curl, [
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_CONNECTTIMEOUT => 3,
				CURLOPT_TIMEOUT => self::TIMEOUT,
				CURLOPT_USERAGENT => 'phpBB Download Center',
				// Connect to the address that was just checked.
				CURLOPT_RESOLVE => [$check['host'] . ':' . $port . ':' . $ips[0]],
				CURLOPT_WRITEFUNCTION => function ($curl, $chunk) use (&$body, &$too_big) {
					$body .= $chunk;
					if (strlen($body) > self::MAX_FILE_BYTES)
					{
						$too_big = true;
						return 0;
					}
					return strlen($chunk);
				},
			]);
			if (defined('CURLOPT_PROTOCOLS'))
			{
				curl_setopt($curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
			}

			$ok = curl_exec($curl);
			$status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
			curl_close($curl);

			return ($ok !== false && !$too_big && $status === 200) ? $body : false;
		}

		// No cURL: use phpBB's own downloader, the one the ACP version check uses.
		global $phpbb_container;

		if (!$phpbb_container || !$phpbb_container->has('file_downloader'))
		{
			return false;
		}

		try
		{
			$body = $phpbb_container->get('file_downloader')->get($check['host'], $check['directory'], $check['filename'], $port, self::TIMEOUT);
		}
		catch (\Exception $e)
		{
			return false;
		}

		return (is_string($body) && $body !== '' && strlen($body) <= self::MAX_FILE_BYTES) ? $body : false;
	}
}
