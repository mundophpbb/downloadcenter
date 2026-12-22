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
 * Version 1.3.18: bot downloads counted per item and version, so public pages
 * can show the downloads without them.
 */
class v_1_3_18 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['mundophpbb_downloadcenter_version'])
			&& version_compare($this->config['mundophpbb_downloadcenter_version'], '1.3.18', '>=');
	}

	public static function depends_on()
	{
		return ['\mundophpbb\downloadcenter\migrations\v_1_3_17'];
	}

	public function update_schema()
	{
		return [
			'add_columns' => [
				$this->table_prefix . 'downloadcenter_items' => [
					'item_bot_downloads' => ['UINT', 0],
				],
				$this->table_prefix . 'downloadcenter_versions' => [
					'version_bot_downloads' => ['UINT', 0],
				],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_columns' => [
				$this->table_prefix . 'downloadcenter_items' => ['item_bot_downloads'],
				$this->table_prefix . 'downloadcenter_versions' => ['version_bot_downloads'],
			],
		];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'count_bot_downloads']]],
			['config.update', ['mundophpbb_downloadcenter_version', '1.3.18']],
		];
	}

	/**
	 * Fill the new columns from the download history (download_source 1 = bot).
	 */
	public function count_bot_downloads()
	{
		$downloads = $this->table_prefix . 'downloadcenter_downloads';

		$sql = 'SELECT item_id AS row_id, COUNT(download_id) AS bot_downloads
			FROM ' . $downloads . '
			WHERE download_source = 1
			GROUP BY item_id';
		foreach ($this->bot_totals($sql) as $item_id => $total)
		{
			$this->db->sql_query('UPDATE ' . $this->table_prefix . 'downloadcenter_items
				SET item_bot_downloads = ' . (int) $total . '
				WHERE item_id = ' . (int) $item_id);
		}

		$sql = 'SELECT version_id AS row_id, COUNT(download_id) AS bot_downloads
			FROM ' . $downloads . '
			WHERE download_source = 1
			GROUP BY version_id';
		foreach ($this->bot_totals($sql) as $version_id => $total)
		{
			$this->db->sql_query('UPDATE ' . $this->table_prefix . 'downloadcenter_versions
				SET version_bot_downloads = ' . (int) $total . '
				WHERE version_id = ' . (int) $version_id);
		}
	}

	/**
	 * @param string $sql Query returning row_id and bot_downloads
	 * @return int[] Bot downloads by row id
	 */
	protected function bot_totals($sql)
	{
		$totals = [];
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$totals[(int) $row['row_id']] = (int) $row['bot_downloads'];
		}
		$this->db->sql_freeresult($result);

		return $totals;
	}
}
