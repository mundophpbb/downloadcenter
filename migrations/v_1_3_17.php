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
 * Version 1.3.17: guest download confirmation (form token + signed link).
 */
class v_1_3_17 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['mundophpbb_downloadcenter_version'])
			&& version_compare($this->config['mundophpbb_downloadcenter_version'], '1.3.17', '>=');
	}

	public static function depends_on()
	{
		return ['\mundophpbb\downloadcenter\migrations\v_1_3_16'];
	}

	public function update_data()
	{
		return [
			['config.add', ['mundophpbb_downloadcenter_guest_confirm', 1]],
			['config.add', ['mundophpbb_downloadcenter_guest_secret', bin2hex(random_bytes(20))]],
			['config.add', ['mundophpbb_downloadcenter_guest_confirm_shown', 0, true]],
			['config.update', ['mundophpbb_downloadcenter_version', '1.3.17']],
		];
	}
}
