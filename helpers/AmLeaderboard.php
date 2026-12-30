<?php
/**
 * Leaderboard pelaksana Form AM.
 *
 * Satu formulir AM yang tersimpan = 1 poin untuk akun yang mengisinya.
 * Tanggal yang dihitung adalah tanggal operasional formulir (fallback ke
 * tanggal dibuat untuk data lama), sama seperti Dashboard AM.
 * @category Helper
 */
class AmLeaderboard
{
	const PER_PAGE = 10;

	/**
	 * Normalisasi filter dari query string.
	 * period: range|month (week tetap diterima sebagai alias range);
	 * start/end: "YYYY-MM-DD"; month: "YYYY-MM"; area: nama area atau kosong.
	 * @return array{period:string,start:string,end:string,label:string,value:string,prev:string,next:string,prev_start:string,prev_end:string,next_start:string,next_end:string,is_current:bool,area:string,page:int}
	 */
	public static function resolveFilters(array $query, $today = null)
	{
		$tz = new DateTimeZone('Asia/Jakarta');
		$todayDate = new DateTimeImmutable($today ?: self::operationalToday(), $tz);

		$period = (($query['period'] ?? 'range') === 'month') ? 'month' : 'range';
		$area = trim((string)($query['area'] ?? ''));
		if (!in_array($area, AmMachineCatalog::areas(), true)) {
			$area = '';
		}
		$page = max(1, intval($query['page'] ?? 1));

		$prevStart = '';
		$prevEnd = '';
		$nextStart = '';
		$nextEnd = '';

		if ($period === 'month') {
			$raw = (string)($query['month'] ?? '');
			$anchor = preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $raw, $m)
				? $todayDate->setDate((int)$m[1], (int)$m[2], 1)
				: $todayDate->modify('first day of this month');
			$start = $anchor->modify('first day of this month');
			$end = $start->modify('last day of this month');
			$value = $start->format('Y-m');
			$prev = $start->modify('-1 month')->format('Y-m');
			$next = $start->modify('+1 month')->format('Y-m');
			$label = self::monthName((int)$start->format('n')) . ' ' . $start->format('Y');
			$isCurrent = $value === $todayDate->format('Y-m');
		} else {
			$rawStart = trim((string)($query['start'] ?? ''));
			$rawEnd = trim((string)($query['end'] ?? ''));
			$validStart = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawStart) === 1;
			$validEnd = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawEnd) === 1;

			if ($validStart && $validEnd) {
				$start = new DateTimeImmutable($rawStart, $tz);
				$end = new DateTimeImmutable($rawEnd, $tz);
			} elseif ($validStart) {
				$start = new DateTimeImmutable($rawStart, $tz);
				$end = $start->modify('+6 days');
			} elseif ($validEnd) {
				$end = new DateTimeImmutable($rawEnd, $tz);
				$start = $end->modify('-6 days');
			} else {
				// Kompatibilitas link lama ?week=YYYY-Www; default minggu berjalan (Senin-Minggu).
				$rawWeek = (string)($query['week'] ?? '');
				if (preg_match('/^(\d{4})-W(\d{2})$/', $rawWeek, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 53) {
					$start = $todayDate->setISODate((int)$m[1], (int)$m[2], 1);
				} else {
					$start = $todayDate->setISODate((int)$todayDate->format('o'), (int)$todayDate->format('W'), 1);
				}
				$end = $start->modify('+6 days');
			}

			if ($start > $end) {
				$tmp = $start;
				$start = $end;
				$end = $tmp;
			}

			$spanDays = (int)$start->diff($end)->days + 1;
			$prevStart = $start->modify('-' . $spanDays . ' days')->format('Y-m-d');
			$prevEnd = $end->modify('-' . $spanDays . ' days')->format('Y-m-d');
			$nextStart = $start->modify('+' . $spanDays . ' days')->format('Y-m-d');
			$nextEnd = $end->modify('+' . $spanDays . ' days')->format('Y-m-d');

			$value = $start->format('Y-m-d') . '..' . $end->format('Y-m-d');
			$prev = $prevStart;
			$next = $nextStart;
			if ($start->format('Y-m-d') === $end->format('Y-m-d')) {
				$label = self::shortDate($start) . ' ' . $start->format('Y');
			} elseif ($start->format('Y') !== $end->format('Y')) {
				$label = self::shortDate($start) . ' ' . $start->format('Y') . ' – ' . self::shortDate($end) . ' ' . $end->format('Y');
			} else {
				$label = self::shortDate($start) . ' – ' . self::shortDate($end) . ' ' . $end->format('Y');
			}
			$isCurrent = $end >= $todayDate;
		}

		return array(
			'period' => $period,
			'start' => $start->format('Y-m-d'),
			'end' => $end->format('Y-m-d'),
			'label' => $label,
			'value' => $value,
			'prev' => $prev,
			'next' => $next,
			'prev_start' => $prevStart,
			'prev_end' => $prevEnd,
			'next_start' => $nextStart,
			'next_end' => $nextEnd,
			'is_current' => $isCurrent,
			'area' => $area,
			'page' => $page,
		);
	}

	/**
	 * Peringkat seluruh pelaksana pada rentang & area filter.
	 * @return array<int,array{user_id:?int,nama:string,user_area:string,points:int,machines:int,last_at:?string}>
	 */
	public static function ranking($db, array $filters)
	{
		$machines = AmMachineCatalog::byArea($filters['area'] !== '' ? $filters['area'] : null);
		if (empty($machines)) {
			return array();
		}

		$branches = array();
		$params = array();
		foreach ($machines as $machine) {
			$key = $machine['key'];
			if (!preg_match('/^[a-z0-9_]+$/', $key)) {
				throw new RuntimeException('Invalid leaderboard machine key.');
			}
			$notOffSql = 'NOT (' . ShiftWindow::offRecordSqlCondition('f') . ')';
			$branches[] = "SELECT '{$key}' AS machine_key, f.created_by_user_id, f.user_create, f.created_at
				FROM tb_mesin_{$key} f
				WHERE COALESCE(f.operational_date, DATE(f.created_at)) BETWEEN ? AND ?
					AND {$notOffSql}";
			$params[] = $filters['start'];
			$params[] = $filters['end'];
		}

		// Data lama belum punya created_by_user_id: cocokkan lewat username (user_create).
		$sql = "WITH src AS (\n" . implode("\nUNION ALL\n", $branches) . "\n),
			resolved AS (
				SELECT COALESCE(u.id_user, un.id_user) AS user_id,
					COALESCE(u.nama, un.nama, NULLIF(TRIM(src.user_create), ''), 'Tanpa Nama') AS nama,
					COALESCE(u.area, un.area, '') AS user_area,
					src.machine_key, src.created_at
				FROM src
				LEFT JOIN users u ON u.id_user = src.created_by_user_id
				LEFT JOIN users un ON src.created_by_user_id IS NULL
					AND LOWER(un.username) = LOWER(TRIM(src.user_create))
			)
			SELECT user_id, nama, user_area, COUNT(*) AS points,
				COUNT(DISTINCT machine_key) AS machines, MAX(created_at) AS last_at
			FROM resolved
			GROUP BY user_id, nama, user_area
			ORDER BY points DESC, machines DESC, nama ASC";

		$rows = $db->rawQuery($sql, $params);
		$out = array();
		foreach ((array)$rows as $row) {
			$out[] = array(
				'user_id' => $row['user_id'] !== null ? intval($row['user_id']) : null,
				'nama' => (string)$row['nama'],
				'user_area' => (string)$row['user_area'],
				'points' => intval($row['points']),
				'machines' => intval($row['machines']),
				'last_at' => $row['last_at'],
			);
		}
		return $out;
	}

	/**
	 * Peringkat bersama (competition ranking): poin sama = peringkat sama, contoh 1, 2, 2, 4.
	 */
	public static function assignRanks(array $rows)
	{
		$rank = 0;
		$lastPoints = null;
		foreach ($rows as $i => $row) {
			if ($row['points'] !== $lastPoints) {
				$rank = $i + 1;
				$lastPoints = $row['points'];
			}
			$rows[$i]['rank'] = $rank;
		}
		return $rows;
	}

	private static function operationalToday()
	{
		$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
		if ($now->format('H:i') < '06:45') {
			$now = $now->modify('-1 day');
		}
		return $now->format('Y-m-d');
	}

	private static function monthName($n)
	{
		$names = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
		return $names[$n];
	}

	private static function shortDate(DateTimeImmutable $d)
	{
		$names = array(1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des');
		return $d->format('j') . ' ' . $names[(int)$d->format('n')];
	}
}
