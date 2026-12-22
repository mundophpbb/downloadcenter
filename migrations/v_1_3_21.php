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
 * Version 1.3.21: site each download came from.
 */
class v_1_3_21 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['mundophpbb_downloadcenter_version'])
			&& version_compare($this->config['mundophpbb_downloadcenter_version'], '1.3.21', '>=');
	}

	public static function depends_on()
	{
		return ['\mundophpbb\downloadcenter\migrations\v_1_3_20'];
	}

	public function update_schema()
	{
		return [
			'add_columns' => [
				$this->table_prefix . 'downloadcenter_downloads' => [
					'download_origin' => ['VCHAR:255', ''],
				],
				$this->table_prefix . 'downloadcenter_logs' => [
					'log_origin' => ['VCHAR:255', ''],
				],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_columns' => [
				$this->table_prefix . 'downloadcenter_downloads' => ['download_origin'],
				$this->table_prefix . 'downloadcenter_logs' => ['log_origin'],
			],
		];
	}

	public function update_data()
	{
		return [
			['config.update', ['mundophpbb_downloadcenter_version', '1.3.21']],
		];
	}
}
