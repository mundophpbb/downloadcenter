<?php

namespace mundophpbb\downloadcenter\event;

use phpbb\config\config;
use phpbb\controller\helper;
use phpbb\template\template;
use phpbb\user;
use phpbb\auth\auth;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class listener implements EventSubscriberInterface
{
	use \mundophpbb\downloadcenter\concern\number_format;

	protected $config;
	protected $helper;
	protected $template;
	protected $user;
	protected $auth;
	protected $download_controller;
	protected $request;

	public function __construct(config $config, helper $helper, template $template, user $user, auth $auth, \mundophpbb\downloadcenter\controller\download_controller $download_controller, \phpbb\request\request_interface $request)
	{
		$this->request = $request;
		$this->config = $config;
		$this->helper = $helper;
		$this->template = $template;
		$this->user = $user;
		$this->auth = $auth;
		$this->download_controller = $download_controller;
	}

	public static function getSubscribedEvents()
	{
		return [
			'core.page_header' => 'add_page_header_vars',
			'core.permissions' => 'add_permissions',
			'core.download_file_send_to_browser_before' => 'track_topic_attachment_download',
			'core.parse_attachments_modify_template_data' => 'compact_topic_attachment_download_count',
		];
	}

	/**
	 * Registers the Download Center permission category and labels in the ACP.
	 *
	 * @param \phpbb\event\data $event
	 */
	public function add_permissions($event)
	{
		$categories = $event['categories'];
		$categories['downloadcenter'] = 'ACL_CAT_DOWNLOADCENTER';
		$event['categories'] = $categories;

		$permissions = $event['permissions'];
		foreach (['u_downloadcenter_view', 'u_downloadcenter_download', 'u_downloadcenter_submit', 'm_downloadcenter_approve', 'a_downloadcenter_manage'] as $permission)
		{
			$permissions[$permission] = [
				'lang' => 'ACL_' . strtoupper($permission),
				'cat' => 'downloadcenter',
			];
		}
		$event['permissions'] = $permissions;
	}

	public function add_page_header_vars()
	{
		$this->user->add_lang_ext('mundophpbb/downloadcenter', 'common');

		// Remember the site the visitor arrived from, to record it with a later download.
		if (!empty($this->config['mundophpbb_downloadcenter_enabled']) && !defined('ADMIN_START'))
		{
			\mundophpbb\downloadcenter\service\origin::capture($this->request, $this->user, $this->config);
		}

		$this->template->assign_vars([
			'S_DOWNLOADCENTER_ENABLED' => !empty($this->config['mundophpbb_downloadcenter_enabled']) && $this->can_view(),
			'U_DOWNLOADCENTER' => $this->helper->route('mundophpbb_downloadcenter_index'),
		]);
	}



	/**
	 * Asks guests to confirm and tracks phpBB attachment downloads linked to Download Center versions.
	 * Thumbnail and inline image requests are excluded from file download statistics.
	 *
	 * @param \phpbb\event\data $event
	 */
	public function track_topic_attachment_download($event)
	{
		if (empty($this->config['mundophpbb_downloadcenter_enabled']))
		{
			return;
		}

		$attachment = $event['attachment'];
		$attach_id = isset($event['attach_id']) ? (int) $event['attach_id'] : (isset($attachment['attach_id']) ? (int) $attachment['attach_id'] : 0);
		if ($attach_id <= 0 || !empty($event['thumbnail']))
		{
			return;
		}

		// Inline image views must not be treated as explicit downloads.
		if (isset($attachment['mimetype']) && strpos((string) $attachment['mimetype'], 'image/') === 0)
		{
			return;
		}

		// Guests confirm the download here too; otherwise this link would skip the confirmation.
		$confirmation = $this->download_controller->guest_attachment_confirmation($attach_id);
		if ($confirmation !== null)
		{
			$confirmation->send();
			garbage_collection();
			exit_handler();
		}

		$this->download_controller->track_phpbb_attachment_download($attach_id);
	}

	/**
	 * Shows the "Downloaded N times" line of Download Center files in topics
	 * with a compact number once it reaches 1,000 (1.2K / 1,2 mil).
	 *
	 * @param \phpbb\event\data $event
	 */
	public function compact_topic_attachment_download_count($event)
	{
		$attachment = $event['attachment'];
		$block_array = $event['block_array'];
		$count = isset($attachment['download_count']) ? (int) $attachment['download_count'] : 0;

		if ($count < 1000 || empty($block_array['L_DOWNLOAD_COUNT']) || empty($attachment['attach_id']))
		{
			return;
		}

		if (!$this->download_controller->is_downloadcenter_attachment((int) $attachment['attach_id']))
		{
			return;
		}

		$this->user->add_lang_ext('mundophpbb/downloadcenter', 'common');
		$text = (string) $block_array['L_DOWNLOAD_COUNT'];
		$position = strpos($text, (string) $count);
		if ($position === false)
		{
			return;
		}

		$block_array['L_DOWNLOAD_COUNT'] = substr_replace($text, $this->format_compact_number($count, $this->user), $position, strlen((string) $count));
		$event['block_array'] = $block_array;
	}

	protected function can_view()
	{
		if (isset($this->config['mundophpbb_downloadcenter_permission_mode']) && $this->config['mundophpbb_downloadcenter_permission_mode'] === 'acl')
		{
			return $this->is_admin() || $this->auth->acl_get('u_downloadcenter_view');
		}

		return $this->access_allowed(isset($this->config['mundophpbb_downloadcenter_view_access']) ? $this->config['mundophpbb_downloadcenter_view_access'] : 'all');
	}

	protected function access_allowed($mode)
	{
		switch ($mode)
		{
			case 'admin':
				return $this->is_admin();

			case 'registered':
				return (int) $this->user->data['user_id'] !== ANONYMOUS;

			case 'all':
			default:
				return true;
		}
	}

	protected function is_admin()
	{
		return ((int) $this->user->data['user_type'] === USER_FOUNDER) || $this->auth->acl_get('a_board') || $this->auth->acl_get('a_downloadcenter_manage');
	}
}
