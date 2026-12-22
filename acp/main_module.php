<?php

namespace mundophpbb\downloadcenter\acp;

class main_module
{
	use \mundophpbb\downloadcenter\acp\section\categories;
	use \mundophpbb\downloadcenter\acp\section\dashboard;
	use \mundophpbb\downloadcenter\acp\section\diagnostics;
	use \mundophpbb\downloadcenter\acp\section\files;
	use \mundophpbb\downloadcenter\acp\section\integrity;
	use \mundophpbb\downloadcenter\acp\section\items;
	use \mundophpbb\downloadcenter\acp\section\logs;
	use \mundophpbb\downloadcenter\acp\section\paging;
	use \mundophpbb\downloadcenter\acp\section\pending;
	use \mundophpbb\downloadcenter\acp\section\screenshots;
	use \mundophpbb\downloadcenter\acp\section\settings;
	use \mundophpbb\downloadcenter\acp\section\support_topic;
	use \mundophpbb\downloadcenter\acp\section\uploads;
	use \mundophpbb\downloadcenter\concern\text_tools;
	use \mundophpbb\downloadcenter\concern\archive_changelog_fill;
	use \mundophpbb\downloadcenter\concern\upload_rules;
	use \mundophpbb\downloadcenter\concern\upload_deduplication;

	/** Help sections, in order; the texts are DCA_HELP_<SECTION>_TITLE/_BODY in language/<lang>/acp_help.php */
	const HELP_SECTIONS = ['START', 'ITEMS', 'SUBMISSIONS', 'FILES', 'ACCESS', 'PEOPLE', 'ORIGINS', 'LOGS', 'MAINTENANCE', 'UPDATING'];

	public $u_action;
	public $tpl_name;
	public $page_title;

	/** @var string */
	protected $table_prefix;

	public function main($id, $mode)
	{
		global $auth, $config, $db, $request, $template, $user, $phpbb_container, $table_prefix, $phpbb_root_path, $phpEx;

		$user->add_lang_ext('mundophpbb/downloadcenter', 'acp');

		if (!$auth->acl_get('a_board') && !$auth->acl_get('a_downloadcenter_manage'))
		{
			trigger_error($user->lang('ACP_DOWNLOADCENTER_NOT_AUTHORISED'));
		}

		$this->table_prefix = $table_prefix;
		$this->tpl_name = 'acp_downloadcenter';
		$this->page_title = $user->lang('ACP_DOWNLOADCENTER_TITLE');

		add_form_key('mundophpbb_downloadcenter_' . $mode);

		// Help is a tab inside the dashboard mode, so no new module mode (and no migration) is needed.
		$help = ($mode === 'dashboard' && $request->variable('dca_tab', '') === 'help');
		$this->navigation($template, $user, $config, $db, $mode, $help);

		if ($help)
		{
			$this->show_help($template, $user);
		}

		switch ($help ? 'help' : $mode)
		{
			case 'help':
			break;

			case 'dashboard':
				$this->handle_dashboard($db, $template, $user, $config);
			break;

			case 'diagnostics':
				$this->handle_diagnostics($db, $request, $template, $user, $config);
			break;

			case 'integrity':
				$this->handle_integrity($db, $request, $template, $user, $config, $phpbb_root_path, $phpEx);
			break;

			case 'categories':
				$this->handle_categories($db, $request, $template, $user);
			break;

			case 'items':
				$this->handle_items($db, $request, $template, $user, $config, $phpbb_root_path, $phpEx);
			break;

			case 'pending':
				$this->handle_pending($db, $request, $template, $user);
			break;

			case 'files':
				$this->handle_files($db, $request, $template, $user, $config);
			break;

			case 'logs':
				$this->handle_logs($db, $request, $template, $user);
			break;

			case 'settings':
			default:
				$this->handle_settings($config, $request, $template, $user);
			break;
		}

		$pending_total_global = $this->count_pending_items($db);

		$public_url = '';
		try
		{
			$public_url = $phpbb_container->get('controller.helper')->route('mundophpbb_downloadcenter_index');
		}
		catch (\Exception $e)
		{
			$public_url = '';
		}

		$template->assign_vars([
			'U_ACTION' => $this->u_action,
			'S_DCA_HELP' => $help,
			'S_MODE_DASHBOARD' => $mode === 'dashboard' && !$help,
			'S_MODE_DIAGNOSTICS' => $mode === 'diagnostics',
			'S_MODE_INTEGRITY' => $mode === 'integrity',
			'S_MODE_SETTINGS' => $mode === 'settings',
			'S_MODE_CATEGORIES' => $mode === 'categories',
			'S_MODE_ITEMS' => $mode === 'items',
			'S_MODE_PENDING' => $mode === 'pending',
			'S_MODE_FILES' => $mode === 'files',
			'S_MODE_LOGS' => $mode === 'logs',
			'U_DASHBOARD' => $this->u_action_for_mode('dashboard'),
			'U_DIAGNOSTICS' => $this->u_action_for_mode('diagnostics'),
			'U_INTEGRITY' => $this->u_action_for_mode('integrity'),
			'U_SETTINGS' => $this->u_action_for_mode('settings'),
			'U_CATEGORIES' => $this->u_action_for_mode('categories'),
			'U_ITEMS' => $this->u_action_for_mode('items'),
			'U_PENDING' => $this->u_action_for_mode('pending'),
			'U_FILES' => $this->u_action_for_mode('files'),
			'U_LOGS' => $this->u_action_for_mode('logs'),
			'U_DOWNLOADCENTER_PUBLIC' => $public_url,
			'PENDING_TOTAL_GLOBAL' => $pending_total_global,
			'S_HAS_PENDING_GLOBAL' => $pending_total_global > 0,
			'DOWNLOADCENTER_EXTENSION_VERSION' => $this->extension_version($phpbb_container, $config),
			'DOWNLOADCENTER_BETA_STAGE' => $user->lang('ACP_DOWNLOADCENTER_BETA_STAGE'),
		]);
	}

	/**
	 * Version shown in the header: the one in composer.json, so it is right even before the migration runs.
	 */
	protected function extension_version($container, $config)
	{
		try
		{
			return (string) $container->get('ext.manager')->create_extension_metadata_manager('mundophpbb/downloadcenter')->get_metadata('version');
		}
		catch (\Exception $e)
		{
			return isset($config['mundophpbb_downloadcenter_version']) ? (string) $config['mundophpbb_downloadcenter_version'] : '';
		}
	}

	/**
	 * Sidebar menu, tab title, state chip and contextual help link. Call once per page.
	 */
	protected function navigation($template, $user, $config, $db, $mode, $help)
	{
		$icons = [
			'dashboard' => 'fa-tachometer', 'settings' => 'fa-cog', 'items' => 'fa-cubes', 'pending' => 'fa-clock-o',
			'categories' => 'fa-folder-open', 'files' => 'fa-file-archive-o', 'integrity' => 'fa-check-square-o',
			'diagnostics' => 'fa-stethoscope', 'logs' => 'fa-list-alt', 'help' => 'fa-question-circle',
		];
		$titles = [
			'dashboard' => 'ACP_DOWNLOADCENTER_DASHBOARD', 'settings' => 'ACP_DOWNLOADCENTER_SETTINGS', 'items' => 'ACP_DOWNLOADCENTER_ITEMS',
			'pending' => 'ACP_DOWNLOADCENTER_PENDING_ITEMS', 'categories' => 'ACP_DOWNLOADCENTER_CATEGORIES', 'files' => 'ACP_DOWNLOADCENTER_FILES',
			'integrity' => 'ACP_DOWNLOADCENTER_INTEGRITY', 'diagnostics' => 'ACP_DOWNLOADCENTER_DIAGNOSTICS', 'logs' => 'ACP_DOWNLOADCENTER_LOGS',
			'help' => 'DCA_HELP',
		];
		$groups = [
			'general' => ['DCA_GROUP_GENERAL', ['dashboard', 'settings']],
			'catalog' => ['DCA_GROUP_CATALOG', ['items', 'pending', 'categories', 'files']],
			'maintenance' => ['DCA_GROUP_MAINTENANCE', ['integrity', 'diagnostics', 'logs']],
			'support' => ['DCA_GROUP_SUPPORT', ['help']],
		];
		// Help section that matches each tab.
		$topics = [
			'dashboard' => 'start', 'settings' => 'access', 'items' => 'items', 'pending' => 'submissions', 'categories' => 'items',
			'files' => 'files', 'integrity' => 'maintenance', 'diagnostics' => 'maintenance', 'logs' => 'logs',
		];

		$current = $help ? 'help' : (isset($titles[$mode]) ? $mode : 'settings');
		$help_url = $this->u_action_for_mode('dashboard') . '&amp;dca_tab=help';
		$pending = $this->count_pending_items($db);

		foreach ($groups as $key => $group)
		{
			$template->assign_block_vars('dca_groups', ['TITLE' => $user->lang($group[0]), 'KEY' => $key]);

			foreach ($group[1] as $tab)
			{
				$template->assign_block_vars('dca_groups.tabs', [
					'TITLE' => $user->lang($titles[$tab]),
					'URL' => ($tab === 'help') ? $help_url : $this->u_action_for_mode($tab),
					'ACTIVE' => $tab === $current,
					'ICON' => $icons[$tab],
					'COUNT' => ($tab === 'pending' && $pending > 0) ? $pending : '',
				]);
			}
		}

		$template->assign_vars([
			'S_DCA_ENABLED' => !empty($config['mundophpbb_downloadcenter_enabled']),
			// Files replaced without running the new migration: the origin of downloads is not recorded yet.
			'S_DCA_NEEDS_MIGRATION' => !\mundophpbb\downloadcenter\service\origin::supported($config),
			'DCA_TAB_TITLE' => $user->lang($titles[$current]),
			'DCA_TAB_ICON' => $icons[$current],
			'U_DCA_HELP' => isset($topics[$current]) ? $help_url . '#dca-help-' . $topics[$current] : '',
		]);
	}

	/**
	 * Built-in help.
	 */
	protected function show_help($template, $user)
	{
		$user->add_lang_ext('mundophpbb/downloadcenter', 'acp_help');

		$number = 1;
		foreach (self::HELP_SECTIONS as $slug)
		{
			$template->assign_block_vars('dca_help', [
				'ID' => 'dca-help-' . strtolower($slug),
				'NUMBER' => $number++,
				'TITLE' => $user->lang('DCA_HELP_' . $slug . '_TITLE'),
				'BODY' => $user->lang('DCA_HELP_' . $slug . '_BODY'),
			]);
		}
	}
}
