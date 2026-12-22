<?php

namespace mundophpbb\downloadcenter\controller;

use mundophpbb\downloadcenter\service\audit_log;
use mundophpbb\downloadcenter\service\bot_detector;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class download_controller
{
	use \mundophpbb\downloadcenter\concern\access_rules;
	use \mundophpbb\downloadcenter\concern\table_name;

	protected $config;
	protected $helper;
	protected $user;
	protected $auth;
	protected $db;
	protected $root_path;
	protected $php_ext;
	protected $template;
	protected $request;

	/** Whether the guest behind this download solved the CAPTCHA */
	protected $guest_checked = false;

	/** Seconds a confirmed guest download link stays valid. */
	const GUEST_TOKEN_TTL = 600;

	/** Result of checking a guest token: wrong or expired, confirmed by a click, confirmed by the CAPTCHA. */
	const TOKEN_INVALID = 0;
	const TOKEN_CLICKED = 1;
	const TOKEN_CHECKED = 2;

	/** Form key shared by the download buttons and the confirmation page. */
	const GUEST_FORM_KEY = 'mundophpbb_downloadcenter_download';

	public function __construct(\phpbb\config\config $config, \phpbb\controller\helper $helper, \phpbb\user $user, \phpbb\auth\auth $auth, \phpbb\db\driver\driver_interface $db, $root_path, $php_ext, \phpbb\template\template $template, \phpbb\request\request_interface $request)
	{
		$this->template = $template;
		$this->request = $request;
		$this->config = $config;
		$this->helper = $helper;
		$this->user = $user;
		$this->auth = $auth;
		$this->db = $db;
		$this->root_path = $root_path;
		$this->php_ext = $php_ext;
	}

	public function download($version_id)
	{
		$this->user->add_lang_ext('mundophpbb/downloadcenter', 'common');

		if (empty($this->config['mundophpbb_downloadcenter_enabled']))
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_DISABLED'));
		}

		if ($this->guest_login_unlocks_download())
		{
			login_box($this->login_redirect_for_version($version_id), $this->user->lang('DOWNLOADCENTER_LOGIN_REQUIRED_DOWNLOAD'));
		}

		if (!$this->can_download())
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_NOT_AUTHORISED_DOWNLOAD'));
		}

		$min_posts = (int) $this->config['mundophpbb_downloadcenter_min_posts'];
		if ($min_posts > 0 && (int) $this->user->data['user_posts'] < $min_posts)
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_MIN_POSTS_REQUIRED', $min_posts));
		}

		$sql = 'SELECT v.*, i.item_id, i.item_name, i.item_enabled, i.item_approved
			FROM ' . $this->table('downloadcenter_versions') . ' v
			INNER JOIN ' . $this->table('downloadcenter_items') . ' i ON i.item_id = v.item_id
			INNER JOIN ' . $this->table('downloadcenter_categories') . ' c ON c.category_id = i.category_id
			WHERE v.version_id = ' . (int) $version_id . '
				AND v.version_enabled = 1
				AND i.item_enabled = 1
				AND i.item_approved = 1
				AND c.category_enabled = 1';
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$row)
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_VERSION_NOT_FOUND'));
		}

		$confirmation = $this->guest_confirmation($row);
		if ($confirmation !== null)
		{
			return $confirmation;
		}

		if ($this->is_rate_limited((int) $row['version_id']))
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_RATE_LIMITED'));
		}

		if ($row['download_type'] === 'external')
		{
			$external_url = $this->safe_external_url((string) $row['download_url']);
			if ($external_url === '')
			{
				trigger_error($this->user->lang('DOWNLOADCENTER_FILE_NOT_AVAILABLE'));
			}

			$this->register_download($row, 'DOWNLOADCENTER_LOG_EXTERNAL_REDIRECT');
			$response = new RedirectResponse($external_url);
			$this->apply_no_store_headers($response);

			return $response;
		}

		$attachment = $this->get_phpbb_attachment_file($row['download_file']);
		$file = $attachment ? $attachment['path'] : $this->local_file_path($row['download_file']);
		if (!$row['download_file'] || !is_file($file))
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_FILE_NOT_AVAILABLE'));
		}

		$download_filename = $attachment ? (string) $attachment['real_filename'] : $this->download_filename($row, $file);
		$this->register_download($row, 'DOWNLOADCENTER_LOG_CATALOG_DOWNLOAD', [$download_filename]);
		if ($attachment)
		{
			$this->increment_phpbb_attachment_downloads((int) $attachment['attach_id']);
		}

		$response = new BinaryFileResponse($file);
		$this->prepare_binary_response($response, $file);
		$response->headers->set('Content-Type', 'application/octet-stream');
		$response->setContentDisposition(
			ResponseHeaderBag::DISPOSITION_ATTACHMENT,
			$download_filename,
			$this->ascii_filename_fallback($download_filename)
		);
		$this->apply_private_download_headers($response);

		return $response;
	}

	public function screenshot($screenshot_id)
	{
		$this->user->add_lang_ext('mundophpbb/downloadcenter', 'common');

		if (empty($this->config['mundophpbb_downloadcenter_enabled']))
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_DISABLED'));
		}

		if (!$this->can_view())
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_NOT_AUTHORISED_VIEW'));
		}

		$sql = 'SELECT s.*, i.item_enabled, i.item_approved, c.category_enabled
			FROM ' . $this->table('downloadcenter_screenshots') . ' s
			INNER JOIN ' . $this->table('downloadcenter_items') . ' i ON i.item_id = s.item_id
			INNER JOIN ' . $this->table('downloadcenter_categories') . ' c ON c.category_id = i.category_id
			WHERE s.screenshot_id = ' . (int) $screenshot_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$row)
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_SCREENSHOT_NOT_FOUND'));
		}

		if ((!$row['item_enabled'] || !$row['item_approved'] || !$row['category_enabled']) && !$this->is_admin())
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_SCREENSHOT_NOT_FOUND'));
		}

		$file = $this->screenshot_file_path($row['image_file']);
		if (!$row['image_file'] || !is_file($file))
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_SCREENSHOT_NOT_FOUND'));
		}

		$response = new BinaryFileResponse($file);
		$this->prepare_binary_response($response, $file);
		$mime = $this->safe_mime_type($file, 'image/jpeg');
		$response->headers->set('Content-Type', $mime);
		$response->setContentDisposition(
			ResponseHeaderBag::DISPOSITION_INLINE,
			basename($file),
			$this->ascii_filename_fallback(basename($file))
		);
		$this->apply_private_asset_headers($response);

		return $response;
	}

	public function item_image($file_name)
	{
		$this->user->add_lang_ext('mundophpbb/downloadcenter', 'common');

		if (empty($this->config['mundophpbb_downloadcenter_enabled']))
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_DISABLED'));
		}

		if (!$this->can_view())
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_NOT_AUTHORISED_VIEW'));
		}

		$file_name = basename((string) $file_name);
		if ($file_name === '')
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_ITEM_IMAGE_NOT_FOUND'));
		}

		$file = $this->item_image_file_path($file_name);
		if (!is_file($file))
		{
			trigger_error($this->user->lang('DOWNLOADCENTER_ITEM_IMAGE_NOT_FOUND'));
		}

		$response = new BinaryFileResponse($file);
		$this->prepare_binary_response($response, $file);
		$mime = $this->safe_mime_type($file, 'image/jpeg');
		$response->headers->set('Content-Type', $mime);
		$response->setContentDisposition(
			ResponseHeaderBag::DISPOSITION_INLINE,
			basename($file),
			$this->ascii_filename_fallback(basename($file))
		);
		$this->apply_private_asset_headers($response);

		return $response;
	}

	/**
	 * After logging in the member lands on the item page (not on the file itself,
	 * which would leave the browser on the login page while the download starts).
	 */
	protected function login_redirect_for_version($version_id)
	{
		$sql = 'SELECT i.item_id
			FROM ' . $this->table('downloadcenter_versions') . ' v
			INNER JOIN ' . $this->table('downloadcenter_items') . ' i ON i.item_id = v.item_id
			INNER JOIN ' . $this->table('downloadcenter_categories') . ' c ON c.category_id = i.category_id
			WHERE v.version_id = ' . (int) $version_id . '
				AND v.version_enabled = 1
				AND i.item_enabled = 1
				AND i.item_approved = 1
				AND c.category_enabled = 1';
		$result = $this->db->sql_query($sql);
		$item_id = (int) $this->db->sql_fetchfield('item_id');
		$this->db->sql_freeresult($result);

		return ($item_id > 0)
			? $this->helper->route('mundophpbb_downloadcenter_item', ['item_id' => $item_id], false)
			: $this->helper->route('mundophpbb_downloadcenter_index', [], false);
	}

	/**
	 * Guest confirmation: a visitor only receives a file after a real click.
	 *
	 * The download buttons send a POST with a phpBB form token; a valid POST is
	 * answered with a redirect to a short-lived signed link, and only that link
	 * delivers the file. Crawlers follow links but do not submit forms, so a plain
	 * GET by a guest gets a small confirmation page instead of the file, and
	 * nothing is counted. Registered members are never asked.
	 *
	 * @param array $row Version row being downloaded
	 * @return \Symfony\Component\HttpFoundation\Response|null Null when the download may proceed
	 */
	protected function guest_confirmation(array $row)
	{
		if (!$this->guest_confirmation_required())
		{
			return null;
		}

		$version_id = (int) $row['version_id'];

		return $this->guest_gate(
			'v' . $version_id,
			$row,
			$this->helper->route('mundophpbb_downloadcenter_download', ['version_id' => $version_id]),
			function ($token) use ($version_id)
			{
				return $this->helper->route('mundophpbb_downloadcenter_download', ['version_id' => $version_id, 'dct' => $token], false);
			}
		);
	}

	/**
	 * The same confirmation for the phpBB attachment link (download/file.php) of a
	 * Download Center file, which delivers the file without passing through the catalog.
	 * Forum permissions were already checked by phpBB at this point.
	 *
	 * @param int $attach_id
	 * @return \Symfony\Component\HttpFoundation\Response|null Null when the download may proceed
	 */
	public function guest_attachment_confirmation($attach_id)
	{
		$attach_id = (int) $attach_id;
		if (!$this->guest_confirmation_required() || !$this->attachment_confirmation_enabled())
		{
			return null;
		}

		$sql = 'SELECT v.version_number, i.item_id, i.item_name, i.item_enabled, i.item_approved, c.category_enabled
			FROM ' . $this->table('downloadcenter_versions') . ' v
			INNER JOIN ' . $this->table('downloadcenter_items') . ' i ON i.item_id = v.item_id
			LEFT JOIN ' . $this->table('downloadcenter_categories') . " c ON c.category_id = i.category_id
			WHERE v.download_type = 'local'
				AND v.download_file = 'attach:" . (int) $attach_id . "'
			ORDER BY v.version_enabled DESC, v.version_id DESC";
		$result = $this->db->sql_query_limit($sql, 1);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$row)
		{
			return null;
		}

		$this->user->add_lang_ext('mundophpbb/downloadcenter', 'common');
		// Without the host name, so that the visitor stays on the address (www or not) that has the session cookie.
		$file_url = substr(generate_board_url(), strlen(generate_board_url(true))) . '/download/file.' . $this->php_ext;

		return $this->guest_gate(
			'a' . $attach_id,
			$row,
			append_sid($file_url, 'id=' . $attach_id),
			function ($token) use ($file_url, $attach_id)
			{
				return append_sid($file_url, 'id=' . $attach_id . '&dct=' . $token, false);
			}
		);
	}

	/**
	 * Decides whether a guest gets the file, the signed link or the confirmation page.
	 *
	 * When guests as a whole download too much in a short time, the page also asks
	 * for the board's own anti-spam check (CAPTCHA). Nobody is blocked, and it works
	 * against bots that change IP address on every download.
	 *
	 * @param string   $file_key   What the token is valid for: "v" + version or "a" + attachment
	 * @param array    $row        Item name, version number and item id for the page
	 * @param string   $action     Address the confirmation form posts to (HTML-escaped)
	 * @param callable $signed_url Returns the download address for a token
	 * @return \Symfony\Component\HttpFoundation\Response|null
	 */
	protected function guest_gate($file_key, array $row, $action, callable $signed_url)
	{
		$activity = $this->guest_activity();
		$limit = $this->guest_burst_limit();
		$check_required = $limit > 0 && $activity['downloads'] >= $limit;

		$token = (string) $this->request->variable('dct', '', false, \phpbb\request\request_interface::GET);
		$token_state = $token !== '' ? $this->check_guest_token($file_key, $token) : self::TOKEN_INVALID;

		// A link signed before the rush does not skip the check.
		if ($token_state === self::TOKEN_CHECKED || ($token_state === self::TOKEN_CLICKED && !$check_required))
		{
			$this->guest_checked = $token_state === self::TOKEN_CHECKED;

			return null;
		}

		$posted = $this->request->is_set_post('dc_confirm');
		$valid_post = $posted && check_form_key(self::GUEST_FORM_KEY);
		$captcha = $check_required ? $this->guest_captcha() : null;
		$captcha_error = '';
		$passed = $valid_post;

		if ($captcha !== null)
		{
			$passed = false;
			if ($valid_post && $this->request->is_set_post('dc_check'))
			{
				$captcha_error = $captcha->validate();
				$captcha_error = is_string($captcha_error) ? $captcha_error : '';
				$passed = $captcha_error === '' && $captcha->is_solved() !== false;
			}
		}

		if ($passed)
		{
			if ($captcha !== null)
			{
				$captcha->reset();
			}

			$response = new RedirectResponse($signed_url($this->guest_token($file_key, $captcha !== null)), 303);
			$this->apply_no_store_headers($response);

			return $response;
		}

		$this->config->increment('mundophpbb_downloadcenter_guest_confirm_shown', 1, false);

		if ($captcha !== null)
		{
			$this->template->assign_vars([
				'S_DOWNLOADCENTER_CHECK'            => true,
				'DOWNLOADCENTER_CHECK_ERROR'        => $captcha_error,
				'DOWNLOADCENTER_CAPTCHA_TEMPLATE'   => $captcha->get_template(),
			]);
			// Replaces the text about posting messages that some CAPTCHAs show.
			$this->template->assign_vars([
				'L_CONFIRM_EXPLAIN' => $this->user->lang('DOWNLOADCENTER_CHECK_HINT'),
				'CONFIRM_EXPLAIN'   => $this->user->lang('DOWNLOADCENTER_CHECK_HINT'),
			]);
		}

		$item_public = !isset($row['category_enabled']) || (!empty($row['item_enabled']) && !empty($row['item_approved']) && !empty($row['category_enabled']) && $this->can_view());

		add_form_key(self::GUEST_FORM_KEY);
		$this->template->assign_vars([
			'DOWNLOADCENTER_CONFIRM_ITEM'    => $row['item_name'],
			'DOWNLOADCENTER_CONFIRM_VERSION' => $row['version_number'],
			'S_DOWNLOADCENTER_NOINDEX'       => true,
			'S_DOWNLOADCENTER_CONFIRM_EXPIRED' => ($posted && !$valid_post) || ($token !== '' && $token_state === self::TOKEN_INVALID),
			'U_DOWNLOADCENTER_CONFIRM_ACTION' => $action,
			'U_DOWNLOADCENTER_CONFIRM_ITEM'  => $item_public ? $this->helper->route('mundophpbb_downloadcenter_item', ['item_id' => (int) $row['item_id']]) : '',
			'U_DOWNLOADCENTER_INDEX'         => $this->helper->route('mundophpbb_downloadcenter_index'),
		]);

		$response = $this->helper->render('@mundophpbb_downloadcenter/downloadcenter_confirm.html', $this->user->lang('DOWNLOADCENTER_CONFIRM_TITLE'));
		$this->apply_no_store_headers($response);
		$response->headers->set('X-Robots-Tag', 'noindex, nofollow');

		return $response;
	}

	/**
	 * The CAPTCHA chosen in ACP > General > Spambot countermeasures.
	 */
	protected function guest_captcha()
	{
		// Not a constructor argument: files may be replaced while phpBB still has the old services cached.
		global $phpbb_container;
		$factory = $phpbb_container->get('captcha.factory');
		$captcha = null;
		try
		{
			$captcha = $factory->get_instance($this->config['captcha_plugin']);
		}
		catch (\Exception $e)
		{
			// The plugin was removed from the board; the simple one below always exists.
		}

		if ($captcha === null || !$captcha->is_available())
		{
			$captcha = $factory->get_instance('core.captcha.plugins.nogd');
		}
		$captcha->init(CONFIRM_POST);

		return $captcha;
	}

	/**
	 * Whether the current visitor must confirm before receiving a file.
	 *
	 * @return bool
	 */
	protected function guest_confirmation_required()
	{
		if (isset($this->config['mundophpbb_downloadcenter_guest_confirm']) && empty($this->config['mundophpbb_downloadcenter_guest_confirm']))
		{
			return false;
		}

		return empty($this->user->data['is_registered']);
	}

	/**
	 * Whether the attachment links in topics ask for the confirmation too.
	 *
	 * @return bool
	 */
	protected function attachment_confirmation_enabled()
	{
		return !isset($this->config['mundophpbb_downloadcenter_guest_confirm_attach']) || !empty($this->config['mundophpbb_downloadcenter_guest_confirm_attach']);
	}

	/**
	 * Downloads by all guests together that turn the check on; 0 turns it off.
	 *
	 * @return int
	 */
	protected function guest_burst_limit()
	{
		return isset($this->config['mundophpbb_downloadcenter_guest_burst_limit']) ? max(0, (int) $this->config['mundophpbb_downloadcenter_guest_burst_limit']) : 10;
	}

	/**
	 * Start of the period in which guest downloads are added up.
	 *
	 * @return int Unix time
	 */
	protected function guest_burst_since()
	{
		$window = isset($this->config['mundophpbb_downloadcenter_guest_burst_window']) ? max(60, (int) $this->config['mundophpbb_downloadcenter_guest_burst_window']) : 600;

		return time() - $window;
	}

	/**
	 * Recent downloads by all guests together, whatever their IP address.
	 *
	 * @return int[] 'downloads' and 'versions' (different files among them)
	 */
	protected function guest_activity()
	{
		if ($this->guest_burst_limit() <= 0)
		{
			return ['downloads' => 0, 'versions' => 0];
		}

		$sql = 'SELECT COUNT(download_id) AS downloads, COUNT(DISTINCT version_id) AS versions
			FROM ' . $this->table('downloadcenter_downloads') . '
			WHERE download_time >= ' . (int) $this->guest_burst_since() . '
				AND user_id = ' . ANONYMOUS . '
				AND download_source <> ' . (int) bot_detector::SOURCE_BOT;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return ['downloads' => (int) $row['downloads'], 'versions' => (int) $row['versions']];
	}

	/**
	 * Guests downloading many different files in a short time look like one bot
	 * going through the catalog, so their recent downloads become suspect. Many
	 * downloads of the same file do not count: that is what a new release looks like.
	 */
	protected function mark_guest_sweep()
	{
		$limit = $this->guest_burst_limit();
		if ($limit <= 0 || $this->guest_activity()['versions'] < $limit)
		{
			return;
		}

		$since = (int) $this->guest_burst_since();
		$this->db->sql_query('UPDATE ' . $this->table('downloadcenter_downloads') . '
			SET download_source = ' . (int) bot_detector::SOURCE_SUSPECT . '
			WHERE download_time >= ' . (int) $since . '
				AND user_id = ' . ANONYMOUS . '
				AND download_source = ' . (int) bot_detector::SOURCE_HUMAN);
		$this->db->sql_query('UPDATE ' . $this->table('downloadcenter_logs') . '
			SET log_source = ' . (int) bot_detector::SOURCE_SUSPECT . "
			WHERE log_action = 'download'
				AND log_time >= " . (int) $since . '
				AND user_id = ' . ANONYMOUS . '
				AND log_source = ' . (int) bot_detector::SOURCE_HUMAN);
	}

	/**
	 * Signed, short-lived token for one file and one session.
	 *
	 * @param string $file_key
	 * @param bool   $checked Whether the visitor solved the CAPTCHA
	 * @param int    $expires Unix time; 0 for a new token
	 * @return string
	 */
	protected function guest_token($file_key, $checked, $expires = 0)
	{
		$expires = $expires > 0 ? (int) $expires : time() + self::GUEST_TOKEN_TTL;
		$checked = $checked ? '1' : '0';
		$hash = hash_hmac('sha256', $file_key . '|' . $expires . '|' . $checked . '|' . (string) $this->user->session_id, $this->guest_secret());

		return $expires . '-' . $checked . '-' . substr($hash, 0, 40);
	}

	/**
	 * @param string $file_key
	 * @param string $token
	 * @return int One of the TOKEN_* constants
	 */
	protected function check_guest_token($file_key, $token)
	{
		if ((string) $this->user->session_id === '' || !preg_match('/^(\d{1,12})-([01])-[0-9a-f]{40}$/D', (string) $token, $matches))
		{
			return self::TOKEN_INVALID;
		}

		$expires = (int) $matches[1];
		$checked = $matches[2] === '1';
		if ($expires < time() || $expires > time() + self::GUEST_TOKEN_TTL || !hash_equals($this->guest_token($file_key, $checked, $expires), (string) $token))
		{
			return self::TOKEN_INVALID;
		}

		return $checked ? self::TOKEN_CHECKED : self::TOKEN_CLICKED;
	}

	/**
	 * Board secret that signs the tokens; created on first use if the migration did not.
	 *
	 * @return string
	 */
	protected function guest_secret()
	{
		$secret = isset($this->config['mundophpbb_downloadcenter_guest_secret']) ? (string) $this->config['mundophpbb_downloadcenter_guest_secret'] : '';
		if (strlen($secret) < 32)
		{
			$secret = bin2hex(random_bytes(20));
			$this->config->set('mundophpbb_downloadcenter_guest_secret', $secret);
		}

		return $secret;
	}

	/**
	 * Returns a URL that is safe to redirect to, or an empty string.
	 *
	 * request->variable() stores "&" as "&amp;", so the entities are decoded
	 * first. Only plain http(s) URLs with a host and without embedded
	 * credentials or control characters are accepted.
	 */
	protected function safe_external_url($url)
	{
		$url = trim(htmlspecialchars_decode($url, ENT_QUOTES));

		if ($url === '' || strlen($url) > 2000 || preg_match('/[\x00-\x20\x7f]/', $url))
		{
			return '';
		}

		if (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL))
		{
			return '';
		}

		$parts = parse_url($url);
		if (empty($parts['host']) || isset($parts['user']) || isset($parts['pass']))
		{
			return '';
		}

		return $url;
	}

	protected function prepare_binary_response(BinaryFileResponse $response, $file)
	{
		if (method_exists($response, 'setAutoEtag'))
		{
			$response->setAutoEtag();
		}

		if (method_exists($response, 'setAutoLastModified'))
		{
			$response->setAutoLastModified();
		}

		if (is_file($file))
		{
			$response->headers->set('Content-Length', (string) filesize($file));
		}

		$response->headers->set('X-Content-Type-Options', 'nosniff');
		$response->headers->set('Accept-Ranges', 'bytes');
	}

	protected function apply_private_download_headers($response)
	{
		$this->apply_no_store_headers($response);
		$response->headers->set('X-Download-Options', 'noopen');
	}

	protected function apply_private_asset_headers($response)
	{
		$response->headers->set('Cache-Control', 'private, max-age=3600, must-revalidate');
		$response->headers->set('Pragma', '');
		$response->headers->set('X-Content-Type-Options', 'nosniff');
	}

	protected function apply_no_store_headers($response)
	{
		$response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
		$response->headers->set('Pragma', 'no-cache');
		$response->headers->set('Expires', '0');
		$response->headers->set('X-Content-Type-Options', 'nosniff');
	}

	protected function download_filename(array $row, $file)
	{
		$extension = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
		$name = isset($row['item_name']) ? (string) $row['item_name'] : 'download';
		$version = isset($row['version_number']) ? (string) $row['version_number'] : '';

		$base = trim($name . ($version !== '' ? '-' . $version : ''));
		$base = $this->clean_filename_part($base);

		if ($base === '')
		{
			$base = 'download';
		}

		return $extension !== '' ? $base . '.' . $extension : $base;
	}

	protected function clean_filename_part($value)
	{
		$value = html_entity_decode((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$value = preg_replace('#[\\/\?%\*:|"<>]+#u', '-', $value);
		$value = preg_replace('#\s+#u', ' ', $value);
		$value = trim($value, " .\t\n\r\0\x0B-_");

		return $value;
	}

	protected function ascii_filename_fallback($filename)
	{
		$filename = $this->clean_filename_part($filename);
		$extension = pathinfo($filename, PATHINFO_EXTENSION);
		$base = $extension !== '' ? substr($filename, 0, -(strlen($extension) + 1)) : $filename;

		if (function_exists('iconv'))
		{
			$converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base);
			if ($converted !== false)
			{
				$base = $converted;
			}
		}

		$base = preg_replace('#[^A-Za-z0-9._-]+#', '-', $base);
		$base = trim($base, '.-_');
		if ($base === '')
		{
			$base = 'download';
		}

		$extension = preg_replace('#[^A-Za-z0-9]+#', '', (string) $extension);

		return $extension !== '' ? $base . '.' . strtolower($extension) : $base;
	}

	protected function safe_mime_type($file, $fallback = 'application/octet-stream')
	{
		$mime = function_exists('mime_content_type') ? @mime_content_type($file) : '';
		if (!is_string($mime) || $mime === '')
		{
			return $fallback;
		}

		if (strpos($mime, "\n") !== false || strpos($mime, "\r") !== false)
		{
			return $fallback;
		}

		return $mime;
	}

	protected function screenshot_file_path($file_name)
	{
		return $this->root_path . 'files/mundophpbb/downloadcenter/screenshots/' . basename((string) $file_name);
	}

	protected function item_image_file_path($file_name)
	{
		return $this->root_path . 'files/mundophpbb/downloadcenter/item_images/' . basename((string) $file_name);
	}

	protected function local_file_path($file_name)
	{
		return $this->root_path . 'files/mundophpbb/downloadcenter/' . basename((string) $file_name);
	}

	protected function get_phpbb_attachment_file($file_name)
	{
		if (!defined('ATTACHMENTS_TABLE') || !preg_match('/^attach:(\d+)$/', (string) $file_name, $matches))
		{
			return false;
		}

		$sql = 'SELECT attach_id, physical_filename, real_filename, filesize, mimetype
			FROM ' . ATTACHMENTS_TABLE . '
			WHERE attach_id = ' . (int) $matches[1];
		$result = $this->db->sql_query_limit($sql, 1);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$row)
		{
			return false;
		}

		$upload_path = isset($this->config['upload_path']) ? (string) $this->config['upload_path'] : 'files';
		$row['path'] = $this->root_path . trim($upload_path, '/\\') . '/' . basename((string) $row['physical_filename']);

		return $row;
	}

	protected function increment_phpbb_attachment_downloads($attach_id)
	{
		if (!defined('ATTACHMENTS_TABLE') || $attach_id <= 0)
		{
			return;
		}

		$this->db->sql_query('UPDATE ' . ATTACHMENTS_TABLE . '
			SET download_count = download_count + 1
			WHERE attach_id = ' . (int) $attach_id);
	}


	/**
	 * Mirrors a native phpBB attachment download into Download Center statistics.
	 * Only enabled, approved items with a matching local version are considered.
	 * The regular duplicate-download window also applies to topic downloads.
	 *
	 * @param int $attach_id
	 */
	public function track_phpbb_attachment_download($attach_id)
	{
		if ($attach_id <= 0)
		{
			return;
		}

		$sql = 'SELECT v.version_id, v.version_number, i.item_id, i.item_name
			FROM ' . $this->table('downloadcenter_versions') . ' v
			INNER JOIN ' . $this->table('downloadcenter_items') . ' i ON i.item_id = v.item_id
			INNER JOIN ' . $this->table('downloadcenter_categories') . ' c ON c.category_id = i.category_id
			WHERE v.download_type = \'local\'
				AND v.download_file = \'attach:' . (int) $attach_id . '\'
				AND v.version_enabled = 1
				AND i.item_enabled = 1
				AND i.item_approved = 1
				AND c.category_enabled = 1';
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		if ($row)
		{
			$this->user->add_lang_ext('mundophpbb/downloadcenter', 'common');
			do
			{
				$this->register_download($row, 'DOWNLOADCENTER_LOG_TOPIC_ATTACHMENT', [(int) $attach_id]);
			}
			while ($row = $this->db->sql_fetchrow($result));
		}
		$this->db->sql_freeresult($result);
	}

	/**
	 * Whether a phpBB attachment is the file of a Download Center version.
	 *
	 * @param int $attach_id
	 * @return bool
	 */
	public function is_downloadcenter_attachment($attach_id)
	{
		$attach_id = (int) $attach_id;
		if ($attach_id <= 0)
		{
			return false;
		}

		$sql = 'SELECT version_id
			FROM ' . $this->table('downloadcenter_versions') . '
			WHERE download_type = \'local\'
				AND download_file = \'attach:' . (int) $attach_id . '\'';
		$result = $this->db->sql_query_limit($sql, 1);
		$found = (bool) $this->db->sql_fetchfield('version_id');
		$this->db->sql_freeresult($result);

		return $found;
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

	protected function is_rate_limited($version_id)
	{
		$limit = isset($this->config['mundophpbb_downloadcenter_rate_limit_count']) ? (int) $this->config['mundophpbb_downloadcenter_rate_limit_count'] : 0;
		if ($limit <= 0 || $this->is_admin())
		{
			return false;
		}

		$window = isset($this->config['mundophpbb_downloadcenter_rate_limit_window']) ? max(10, (int) $this->config['mundophpbb_downloadcenter_rate_limit_window']) : 60;
		$since = time() - $window;
		$user_id = (int) $this->user->data['user_id'];
		$user_ip = (string) $this->user->ip;

		// All guests share one user id, so a guest is told apart by the IP address only.
		$account_id = ($user_id === ANONYMOUS) ? 0 : $user_id;

		$sql = 'SELECT COUNT(*) AS total
			FROM ' . $this->table('downloadcenter_downloads') . '
			WHERE download_time >= ' . (int) $since . '
				AND (user_id = ' . (int) $account_id . " OR user_ip = '" . $this->db->sql_escape($user_ip) . "')";
		$result = $this->db->sql_query($sql);
		$total = (int) $this->db->sql_fetchfield('total');
		$this->db->sql_freeresult($result);

		return $total >= $limit;
	}

	protected function register_download(array $row, $message_key, array $log_context = [])
	{
		$item_id = (int) $row['item_id'];
		$version_id = (int) $row['version_id'];
		$now = time();
		$user_id = (int) $this->user->data['user_id'];
		$user_ip = $this->user->ip;
		$duplicate_window = isset($this->config['mundophpbb_downloadcenter_duplicate_window']) ? (int) $this->config['mundophpbb_downloadcenter_duplicate_window'] : 3600;
		$window = $now - max(0, $duplicate_window);

		$sql = 'SELECT download_id
			FROM ' . $this->table('downloadcenter_downloads') . '
			WHERE version_id = ' . (int) $version_id . '
				AND user_id = ' . (int) $user_id . '
				AND user_ip = \'' . $this->db->sql_escape($user_ip) . '\'
				AND download_time >= ' . (int) $window;
		$result = $this->db->sql_query_limit($sql, 1);
		$recent = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if ($recent)
		{
			return;
		}

		// Bots still count in the totals; the source only lets the ACP tell them apart.
		$source = bot_detector::classify($this->user);
		$suspicions = [];
		if ($source === bot_detector::SOURCE_HUMAN && $user_id === ANONYMOUS)
		{
			$suspicions = bot_detector::suspicions(bot_detector::user_agent($this->user), $now);
			if ($suspicions)
			{
				$source = bot_detector::SOURCE_SUSPECT;

				// Privacy tools hide the referring page too, so alone this means nothing.
				if ((string) $this->request->header('Referer') === '')
				{
					$suspicions[] = 'NO_REFERER';
				}
			}
		}

		$sql_ary = [
			'item_id'         => $item_id,
			'version_id'      => $version_id,
			'user_id'         => $user_id,
			'user_ip'         => $user_ip,
			'download_time'   => $now,
			'download_source' => $source,
			'user_agent'      => bot_detector::user_agent($this->user),
		];

		// Site the visitor arrived from (the column exists from 1.3.21 on).
		$origin = null;
		if (\mundophpbb\downloadcenter\service\origin::supported($this->config))
		{
			$origin = \mundophpbb\downloadcenter\service\origin::current($this->request, $this->user, $this->config);
			$sql_ary['download_origin'] = $origin;
		}

		$this->db->sql_query('INSERT INTO ' . $this->table('downloadcenter_downloads') . ' ' . $this->db->sql_build_array('INSERT', $sql_ary));
		// Bot downloads are also counted apart: public pages show the total minus this figure.
		$bot = ($source === bot_detector::SOURCE_BOT) ? 1 : 0;
		$this->db->sql_query('UPDATE ' . $this->table('downloadcenter_versions') . ' SET version_downloads = version_downloads + 1, version_bot_downloads = version_bot_downloads + ' . $bot . ' WHERE version_id = ' . (int) $version_id);
		$this->db->sql_query('UPDATE ' . $this->table('downloadcenter_items') . ' SET item_downloads = item_downloads + 1, item_bot_downloads = item_bot_downloads + ' . $bot . ' WHERE item_id = ' . (int) $item_id);
		$message = $this->user->lang($message_key, $row['item_name'], $row['version_number'], ...$log_context);
		if ($suspicions)
		{
			$reasons = [];
			foreach ($suspicions as $suspicion)
			{
				$reasons[] = $this->user->lang('DOWNLOADCENTER_SUSPECT_' . $suspicion);
			}
			$message .= ' ' . $this->user->lang('DOWNLOADCENTER_LOG_SUSPECT', implode(', ', $reasons));
		}
		audit_log::add($this->db, $this->table('downloadcenter_logs'), $this->user, 'download', $message, $item_id, $version_id, $source, $origin);

		// Somebody who solved the CAPTCHA is not part of a sweep.
		if ($user_id === ANONYMOUS && !$this->guest_checked && $source !== bot_detector::SOURCE_BOT)
		{
			$this->mark_guest_sweep();
		}
	}
}
