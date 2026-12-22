<?php
/**
 * Download Center for phpBB 3.3.x
 *
 * @package mundophpbb/downloadcenter
 * @copyright (c) 2026 Chico Gois
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace mundophpbb\downloadcenter\concern;

/**
 * Compact counters for public pages: 999, 1.2K, 15K, 3.4M (pt_br: 1,2 mil, 3,4 mi).
 */
trait number_format
{
	/**
	 * Downloads shown on public pages: the total minus the downloads known to come from bots.
	 * Guest downloads recorded before 1.3.13 ("not classified") stay in the figure.
	 *
	 * @param int $total Download counter (item_downloads or version_downloads)
	 * @param int $bots  Bot downloads counted for the same item or version
	 * @return int
	 */
	protected function people_downloads($total, $bots)
	{
		return max(0, (int) $total - (int) $bots);
	}

	/**
	 * SQL expression for people_downloads() of an item; never negative, as the columns are unsigned.
	 *
	 * @param string $alias Table alias of the items table, e.g. "i"
	 * @return string
	 */
	protected function people_downloads_sql($alias)
	{
		$alias = preg_replace('/[^a-z0-9_]/i', '', (string) $alias);

		return 'CASE WHEN ' . $alias . '.item_downloads > ' . $alias . '.item_bot_downloads THEN '
			. $alias . '.item_downloads - ' . $alias . '.item_bot_downloads ELSE 0 END';
	}

	/**
	 * @param int        $number
	 * @param \phpbb\user $user
	 * @return string
	 */
	protected function format_compact_number($number, $user = null)
	{
		$number = max(0, (int) $number);

		if ($user === null)
		{
			global $user;
		}

		$lang = function ($key, $fallback) use ($user) {
			return (is_object($user) && isset($user->lang[$key])) ? $user->lang[$key] : $fallback;
		};

		if ($number < 1000)
		{
			return (string) $number;
		}

		$units = [
			1000000000 => $lang('DOWNLOADCENTER_NUMBER_BILLION', '%sB'),
			1000000 => $lang('DOWNLOADCENTER_NUMBER_MILLION', '%sM'),
			1000 => $lang('DOWNLOADCENTER_NUMBER_THOUSAND', '%sK'),
		];

		foreach ($units as $divisor => $pattern)
		{
			if ($number < $divisor)
			{
				continue;
			}

			// Truncate instead of rounding so 999,999 never shows as "1000K".
			$value = $number / $divisor;
			$decimals = ($value < 10) ? 1 : 0;
			$factor = pow(10, $decimals);
			$value = floor($value * $factor) / $factor;

			$formatted = number_format($value, $decimals, $lang('DOWNLOADCENTER_NUMBER_DECIMAL_SEP', '.'), '');
			if ($decimals > 0)
			{
				$formatted = preg_replace('/[^0-9]0$/', '', $formatted);
			}

			return sprintf($pattern, $formatted);
		}

		return (string) $number;
	}
}
