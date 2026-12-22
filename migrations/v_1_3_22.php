<?php
/**
 * Download Center for phpBB 3.3.x
 *
 * @package mundophpbb/downloadcenter
 * @copyright (c) 2026 Chico Gois
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace mundophpbb\downloadcenter\migrations;

/**
 * Version 1.3.22: guest confirmation on attachment links and a check when guests download too much.
 */
class v_1_3_22 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['mundophpbb_downloadcenter_version'])
			&& version_compare($this->config['mundophpbb_downloadcenter_version'], '1.3.22', '>=');
	}

	public static function depends_on()
	{
		return ['\mundophpbb\downloadcenter\migrations\v_1_3_21'];
	}

	public function update_data()
	{
		return [
			['config.add', ['mundophpbb_downloadcenter_guest_confirm_attach', 1]],
			['config.add', ['mundophpbb_downloadcenter_guest_burst_limit', 10]],
			['config.add', ['mundophpbb_downloadcenter_guest_burst_window', 600]],
			['config.update', ['mundophpbb_downloadcenter_version', '1.3.22']],
		];
	}
}
