<?php
/**
 * Approval Queue Controller (Pure Approval Inbox — Zero N+1 Queries)
 * Menggabungkan seluruh antrean approval & riwayat persetujuan lintas modul mesin
 * dalam maksimal 2 query database (1 agregasi ringkasan + 1 query halaman terpaginasi).
 * @category Controller
 */
class ApprovalController extends SecureController
{
	function __construct()
	{
		parent::__construct();
		$this->tablename = "approval";
	}

	/** Daftar modul mesin yang boleh diakses user aktif (konsisten dengan Dashboard & ACL). */
	private function allowedMachines()
	{
		$role = intval(get_active_user('user_role_id'));
		$area = get_active_user('area');
		return array_values(array_filter(AmMachineCatalog::all(), function ($machine) use ($role, $area) {
			return ACL::is_machine_allowed($machine['key'], $role, $area);
		}));
	}

	/**
	 * Query 1 (tunggal): Hitung ringkasan pending, lewat 24 jam, dan disetujui
	 * per area & per modul mesin dalam 1 round-trip database.
	 */
	private function summaryCounts(array $machines)
	{
		$summary = array(
			'pending_total' => 0,
			'overdue_total' => 0,
			'approved_total' => 0,
			'all_total' => 0,
			'area_pending' => array(),
			'machine_pending' => array(),
		);
		if (empty($machines)) {
			return $summary;
		}

		$branches = array();
		foreach ($machines as $m) {
			$key = (string)$m['key'];
			if (!preg_match('/^[a-z0-9_]+$/', $key)) {
				continue;
			}
			$areaSql = str_replace("'", "''", (string)$m['area']);
			$branches[] = "SELECT '{$areaSql}' AS area, '{$key}' AS machine_key, approval, created_at FROM tb_mesin_{$key}";
		}
		if (empty($branches)) {
			return $summary;
		}

		$sql = "SELECT area, machine_key,
				COUNT(*) AS total_rows,
				COUNT(*) FILTER (WHERE approval IS NULL OR TRIM(approval) = '') AS pending_rows,
				COUNT(*) FILTER (WHERE (approval IS NULL OR TRIM(approval) = '') AND created_at <= (NOW() - INTERVAL '24 hours')) AS overdue_rows,
				COUNT(*) FILTER (WHERE approval = 'Approved') AS approved_rows
			FROM (" . implode("\nUNION ALL\n", $branches) . ") s
			GROUP BY area, machine_key";

		$rows = $this->GetModel()->rawQuery($sql);
		if (!is_array($rows)) {
			return $summary;
		}

		foreach ($rows as $r) {
			$area = (string)($r['area'] ?? '');
			$mk = (string)($r['machine_key'] ?? '');
			$pending = intval($r['pending_rows'] ?? 0);
			$overdue = intval($r['overdue_rows'] ?? 0);
			$approved = intval($r['approved_rows'] ?? 0);
			$total = intval($r['total_rows'] ?? 0);

			$summary['pending_total'] += $pending;
			$summary['overdue_total'] += $overdue;
			$summary['approved_total'] += $approved;
			$summary['all_total'] += $total;
			$summary['area_pending'][$area] = intval($summary['area_pending'][$area] ?? 0) + $pending;
			$summary['machine_pending'][$mk] = $pending;
		}

		return $summary;
	}

	/**
	 * Query 2 (tunggal): Ambil 1 halaman data antrean/riwayat approval lengkap dengan
	 * jumlah part NOK dan total baris terfilter via window function COUNT(*) OVER().
	 */
	private function fetchQueueRows(array $targetMachines, array $filters, $page, $limit)
	{
		if (empty($targetMachines)) {
			return array('rows' => array(), 'total' => 0);
		}

		$tab = $filters['tab'];
		$condition = $filters['condition'];
		$dateFrom = $filters['date_from'];
		$dateTo = $filters['date_to'];
		$search = $filters['search'];
		$sort = $filters['sort'];

		$branches = array();
		$params = array();

		foreach ($targetMachines as $m) {
			$key = (string)$m['key'];
			if (!preg_match('/^[a-z0-9_]+$/', $key)) {
				continue;
			}
			$table = 'tb_mesin_' . $key;
			$issueTable = 'kendala_' . $key;
			$idCol = 'id_' . $key;
			$areaSql = str_replace("'", "''", (string)$m['area']);
			$labelSql = str_replace("'", "''", (string)$m['label']);

			$wheres = array();
			if ($tab === 'pending') {
				$wheres[] = "(f.approval IS NULL OR TRIM(f.approval) = '')";
			} elseif ($tab === 'approved') {
				$wheres[] = "f.approval = 'Approved'";
			}

			if ($condition === 'nok') {
				$wheres[] = "COALESCE(k.nok_count, 0) > 0";
			} elseif ($condition === 'overdue') {
				$wheres[] = "(f.approval IS NULL OR TRIM(f.approval) = '') AND f.created_at <= (NOW() - INTERVAL '24 hours')";
			} elseif ($condition === 'ok') {
				$wheres[] = "COALESCE(k.nok_count, 0) = 0";
			}

			if ($dateFrom !== '') {
				$wheres[] = "COALESCE(f.operational_date, DATE(f.created_at)) >= ?";
				$params[] = $dateFrom;
			}
			if ($dateTo !== '') {
				$wheres[] = "COALESCE(f.operational_date, DATE(f.created_at)) <= ?";
				$params[] = $dateTo;
			}
			if ($search !== '') {
				$like = '%' . $search . '%';
				$wheres[] = "(COALESCE(NULLIF(m.nama_mesin, ''), '{$labelSql}') ILIKE ? OR '{$labelSql}' ILIKE ? OR COALESCE(f.user_create, '') ILIKE ? OR COALESCE(f.user_approve, '') ILIKE ?)";
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
			}

			$whereSql = !empty($wheres) ? ("\nWHERE " . implode(' AND ', $wheres)) : '';

			$branches[] = "SELECT '{$key}' AS machine_key,
					'{$areaSql}' AS area,
					'{$labelSql}' AS module_label,
					f.{$idCol} AS form_id,
					f.mesin AS mesin_id,
					COALESCE(NULLIF(m.nama_mesin, ''), '{$labelSql}') AS machine_name,
					COALESCE(f.operational_date, DATE(f.created_at)) AS operational_date,
					f.created_at,
					COALESCE(NULLIF(CAST(f.shift AS TEXT), ''), '1') AS shift,
					CAST(f.user_create AS TEXT) AS user_create,
					CAST(f.approval AS TEXT) AS approval,
					CAST(f.user_approve AS TEXT) AS user_approve,
					CAST(f.tanggal_perubahan AS TEXT) AS tanggal_perubahan,
					COALESCE(k.nok_count, 0) AS nok_count
				FROM {$table} f
				LEFT JOIN mesin m ON m.id = f.mesin
				LEFT JOIN (
					SELECT id_am, COUNT(DISTINCT nama_bagian) AS nok_count
					FROM {$issueTable}
					GROUP BY id_am
				) k ON k.id_am = f.{$idCol}{$whereSql}";
		}

		if (empty($branches)) {
			return array('rows' => array(), 'total' => 0);
		}

		if ($sort === 'oldest') {
			$orderSql = "q.created_at ASC, q.form_id ASC";
		} elseif ($sort === 'nok') {
			$orderSql = "q.nok_count DESC, q.created_at ASC, q.form_id DESC";
		} elseif ($tab === 'approved') {
			$orderSql = "COALESCE(NULLIF(q.tanggal_perubahan, ''), TO_CHAR(q.created_at, 'YYYY-MM-DD HH24:MI:SS')) DESC, q.created_at DESC, q.form_id DESC";
		} else {
			$orderSql = "q.created_at DESC, q.form_id DESC";
		}

		$offset = max(0, ($page - 1) * $limit);
		$params[] = $limit;
		$params[] = $offset;

		$sql = "SELECT COUNT(*) OVER() AS total_filtered, q.*
			FROM (" . implode("\nUNION ALL\n", $branches) . ") q
			ORDER BY {$orderSql}
			LIMIT ? OFFSET ?";

		$rows = $this->GetModel()->rawQuery($sql, $params);
		if (!is_array($rows)) {
			return array('rows' => array(), 'total' => 0);
		}

		$total = !empty($rows) ? intval($rows[0]['total_filtered'] ?? 0) : 0;
		$timezone = new DateTimeZone('Asia/Jakarta');
		$nowTs = (new DateTimeImmutable('now', $timezone))->getTimestamp();

		foreach ($rows as &$row) {
			$isPending = trim((string)($row['approval'] ?? '')) === '';
			$createdAt = !empty($row['created_at']) ? new DateTimeImmutable((string)$row['created_at'], $timezone) : null;
			$pendingHours = ($isPending && $createdAt) ? max(0, intval(floor(($nowTs - $createdAt->getTimestamp()) / 3600))) : 0;
			$row['is_pending'] = $isPending;
			$row['pending_hours'] = $pendingHours;
			$row['is_overdue'] = $isPending && $pendingHours >= 24;
			$row['nok_count'] = intval($row['nok_count'] ?? 0);
			$row['shift'] = preg_replace('/^shift\s*/i', '', trim((string)($row['shift'] ?? ''))) ?: '1';
		}
		unset($row);

		return array('rows' => $rows, 'total' => $total);
	}

	/**
	 * Halaman Pure Approval Queue (terpaginasi di /approval sendiri).
	 */
	function index($fieldname = null, $fieldvalue = null)
	{
		$request = $this->request;
		$allowedMachines = $this->allowedMachines();
		$allowedKeys = array();
		$allowedAreas = array();
		foreach ($allowedMachines as $m) {
			$allowedKeys[$m['key']] = $m;
			if (!in_array($m['area'], $allowedAreas, true)) {
				$allowedAreas[] = $m['area'];
			}
		}

		$tab = strtolower(trim((string)($request->tab ?? 'pending')));
		if (!in_array($tab, array('pending', 'approved', 'all'), true)) {
			$tab = 'pending';
		}

		$area = ACL::display_area($request->area ?? '');
		if ($area !== '' && !in_array($area, $allowedAreas, true)) {
			$area = '';
		}

		$machine = strtolower(trim((string)($request->machine ?? '')));
		if ($machine !== '' && (!isset($allowedKeys[$machine]) || ($area !== '' && $allowedKeys[$machine]['area'] !== $area))) {
			$machine = '';
		}

		$condition = strtolower(trim((string)($request->condition ?? '')));
		if (!in_array($condition, array('', 'nok', 'overdue', 'ok'), true)) {
			$condition = '';
		}

		$dateFrom = trim((string)($request->date_from ?? ''));
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
			$dateFrom = '';
		}
		$dateTo = trim((string)($request->date_to ?? ''));
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
			$dateTo = '';
		}

		$search = trim((string)($request->search ?? ''));

		$sort = strtolower(trim((string)($request->sort ?? 'newest')));
		if (!in_array($sort, array('newest', 'oldest', 'nok'), true)) {
			$sort = 'newest';
		}

		$limit = intval($request->limit ?? 15);
		if (!in_array($limit, array(10, 15, 25, 50), true)) {
			$limit = 15;
		}

		$page = max(1, intval($request->page ?? 1));

		$filters = array(
			'tab' => $tab,
			'area' => $area,
			'machine' => $machine,
			'condition' => $condition,
			'date_from' => $dateFrom,
			'date_to' => $dateTo,
			'search' => $search,
			'sort' => $sort,
			'limit' => $limit,
		);

		$targetMachines = array_values(array_filter($allowedMachines, function ($m) use ($area, $machine) {
			if ($area !== '' && $m['area'] !== $area) {
				return false;
			}
			if ($machine !== '' && $m['key'] !== $machine) {
				return false;
			}
			return true;
		}));

		$loadError = null;
		$summary = array(
			'pending_total' => 0,
			'overdue_total' => 0,
			'approved_total' => 0,
			'all_total' => 0,
			'area_pending' => array(),
			'machine_pending' => array(),
		);
		$result = array('rows' => array(), 'total' => 0);

		try {
			$summary = $this->summaryCounts($allowedMachines);
			$result = $this->fetchQueueRows($targetMachines, $filters, $page, $limit);
			if ($page > 1 && empty($result['rows'])) {
				$page = 1;
				$result = $this->fetchQueueRows($targetMachines, $filters, $page, $limit);
			}
		} catch (Throwable $e) {
			error_log('ApprovalController query error: ' . $e->getMessage());
			$loadError = 'Gagal memuat antrean approval. Silakan coba muat ulang halaman.';
		}

		$totalRecords = intval($result['total']);
		$totalPages = max(1, intval(ceil($totalRecords / $limit)));
		$userRole = intval(get_active_user('user_role_id'));
		$canApprove = in_array($userRole, array(1, 3), true);

		$this->view->page_title = "Approval";
		$this->render_view("approval/list.php", array(
			'rows' => $result['rows'],
			'total_records' => $totalRecords,
			'page' => $page,
			'limit' => $limit,
			'total_pages' => $totalPages,
			'filters' => $filters,
			'summary' => $summary,
			'areas' => $allowedAreas,
			'machines' => $allowedMachines,
			'can_approve' => $canApprove,
			'load_error' => $loadError,
		));
	}

	/**
	 * Inline editing tidak tersedia pada halaman antrean approval agregat.
	 */
	function editfield($rec_id = null, $formdata = null)
	{
		http_response_code(403);
		return render_error('Inline editing tidak tersedia pada tabel approval agregat.', 403);
	}
}
