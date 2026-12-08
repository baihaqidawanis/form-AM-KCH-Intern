<?php
/**
 * Leaderboard pelaksana Form AM per area, filter mingguan/bulanan.
 * Terbuka untuk semua akun yang sudah login (lihat ACL::$exclude_page_check).
 * @category Controller
 */
class LeaderboardController extends SecureController
{
	public function index()
	{
		$filters = AmLeaderboard::resolveFilters($_GET);
		$this->view->page_title = 'Leaderboard AM';

		$rows = array();
		$loadError = false;
		try {
			$rows = AmLeaderboard::assignRanks(AmLeaderboard::ranking($this->GetModel(), $filters));
		} catch (Throwable $e) {
			error_log('Leaderboard aggregation failed: ' . $e->getMessage());
			$loadError = true;
		}

		$selfId = intval(USER_ID);
		$self = null;
		foreach ($rows as $row) {
			if ($row['user_id'] !== null && $row['user_id'] === $selfId) {
				$self = $row;
				break;
			}
		}

		$total = count($rows);
		$totalPages = max(1, (int)ceil($total / AmLeaderboard::PER_PAGE));
		$page = min($filters['page'], $totalPages);

		$data = array(
			'filters' => $filters,
			'areas' => AmMachineCatalog::areas(),
			'rows' => array_slice($rows, ($page - 1) * AmLeaderboard::PER_PAGE, AmLeaderboard::PER_PAGE),
			'page' => $page,
			'total_pages' => $totalPages,
			'total_users' => $total,
			'total_points' => array_sum(array_column($rows, 'points')),
			'self' => $self,
			'self_id' => $selfId,
			'load_error' => $loadError,
		);
		$this->render_view('leaderboard/index.php', $data, 'main_layout.php');
	}
}
