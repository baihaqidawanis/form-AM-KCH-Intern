<?php

/**
 *  Csrf - Cross Site Request Forgery
 * @category  Security
 */
class Csrf
{
	public static $token = null;

	public static function init()
	{
		$token = get_session('csrf_token');
		if (empty($token)) {
			$token = hash_value(random_str(12));
			set_session('csrf_token', $token);		//set new token in session if not available
		}
		self::$token = $token;
		return $token;
	}

	function __construct()
	{
		self::init();
	}

	/**
	 *  Csrf - Verify if the request is coming from our origin
	 * @category  Security
	 */
	public static function cross_check()
	{
		$current_token = get_session('csrf_token');

		$req_token = "";
		if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
			$req_token = $_SERVER['HTTP_X_CSRF_TOKEN'];
		} elseif (!empty($_REQUEST['csrf_token'])) {
			$req_token = $_REQUEST['csrf_token'];
		}

		if (!is_string($current_token) || $current_token === '' || !is_string($req_token) || !hash_equals($current_token, $req_token)) {
			self::reject();
		}

		return null;
	}

	/**
	 * Hentikan request yang token-nya tidak cocok. Request TIDAK PERNAH diproses;
	 * yang dibedakan cuma cara memberi tahu user. Token paling sering basi karena
	 * sesi berganti (halaman lama terbuka/idle, sesi dibersihkan server), jadi
	 * operator harus dapat jalan kembali, bukan layar 403 bawaan browser.
	 */
	private static function reject()
	{
		$page = (string) Router::$page_name;
		$action = (string) Router::$page_action;
		$is_background = is_ajax() || !empty($_SERVER['HTTP_X_CSRF_TOKEN']);

		if (!$is_background && $page === 'index') {
			$logged_in = user_login_status();
			// Logout paksa terhadap sesi aktif tetap ditolak dengan 403 di bawah.
			if ($action === 'login' || $action === 'register' || !$logged_in) {
				if (!$logged_in && $action !== 'logout') {
					set_flash_msg('Halaman tadi sudah kedaluwarsa. Silakan isi kembali.', 'warning', true, 15000);
				}
				$target = ($action === 'register' && !$logged_in) ? 'index/register' : '';
				header('Location: ' . SITE_ADDR . $target, true, 303);
				exit;
			}
		}

		error_log('CSRF token mismatch: ' . $page . '/' . $action);
		if ($is_background) {
			render_error("Cross-Site request Forgery Detected. Please Contact The System Administrator For More Information", 403);
		}
		http_response_code(403);
		$view = new BaseView();
		$view->format = 'html';
		$view->render('errors/session_expired.php', null, 'info_layout.php');
		exit;
	}
}
