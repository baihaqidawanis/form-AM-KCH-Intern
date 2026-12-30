<?php 

/**
 * Dashboard Monitoring AM Controller (Modular)
 * @category  Controller
 */
class DashboardController extends SecureController{
	/** Definisi tunggal ada di AmMachineCatalog (dipakai juga oleh Leaderboard AM). */
	private function dashboardMachines(){
		return AmMachineCatalog::all();
	}

	private function operationalDate($at = null){
		$time = $at ? new DateTimeImmutable($at, new DateTimeZone('Asia/Jakarta')) : new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
		if($time->format('H:i') < '06:45'){
			$time = $time->modify('-1 day');
		}
		return $time->format('Y-m-d');
	}

	private function allowedDashboardMachines(){
		$role = intval(get_active_user('user_role_id'));
		$area = get_active_user('area');
		return array_values(array_filter($this->dashboardMachines(), function($machine) use ($role, $area){
			return ACL::is_machine_allowed($machine['key'], $role, $area);
		}));
	}

	/**
	 * Satu round-trip database untuk seluruh sumber AM yang dapat diakses user.
	 * UNION ALL lebih murah daripada UNION karena form_id hanya unik di tabel asal.
	 */
	private function dashboardFormRows($machines, $startDate){
		if(empty($machines)){
			return array();
		}

		$branches = array();
		$params = array();
		foreach($machines as $machine){
			$key = $machine['key'];
			if(!preg_match('/^[a-z0-9_]+$/', $key)){
				throw new RuntimeException('Invalid dashboard machine key.');
			}
			$table = 'tb_mesin_' . $key;
			$issueTable = 'kendala_' . $key;
			$idColumn = 'id_' . $key;
			$area = str_replace("'", "''", $machine['area']);
			$label = str_replace("'", "''", $machine['label']);

			$notOffSql = 'NOT (' . ShiftWindow::offRecordSqlCondition('f') . ')';
			if($startDate !== null){
				$whereClause = "
				WHERE {$notOffSql}
					AND (COALESCE(f.operational_date, DATE(f.created_at)) >= ?
					OR (f.approval IS NULL AND k.id_am IS NOT NULL))";
				$params[] = $startDate;
			} else {
				$whereClause = "
				WHERE {$notOffSql}";
			}

			$branches[] = "
				SELECT '{$key}' AS machine_key, '{$area}' AS area, '{$label}' AS module_label,
					f.{$idColumn} AS form_id, f.mesin AS mesin_id,
					COALESCE(NULLIF(m.nama_mesin, ''), '{$label}') AS machine_name,
					COALESCE(f.operational_date, DATE(f.created_at)) AS operational_date,
					f.created_at, f.updated_at, COALESCE(NULLIF(f.shift, ''), '1') AS shift,
					f.approval, COUNT(DISTINCT k.nama_bagian) AS nok_count
				FROM {$table} f
				LEFT JOIN mesin m ON m.id = f.mesin
				LEFT JOIN {$issueTable} k ON k.id_am = f.{$idColumn}{$whereClause}
				GROUP BY f.{$idColumn}, f.mesin, m.nama_mesin, f.operational_date,
					f.created_at, f.updated_at, f.shift, f.approval";
		}

		return $this->GetModel()->rawQuery(implode("\nUNION ALL\n", $branches), $params);
	}

	/**
	 * Hitung unit fisik aktif/nonaktif sekaligus daftar unit per modul dalam 1 query tunggal.
	 */
	private function physicalUnitStats(array $machines){
		$keys = array();
		foreach($machines as $m){
			if(!empty($m['key']) && preg_match('/^[a-z0-9_]+$/', $m['key'])){
				$keys[] = $m['key'];
			}
		}
		if(empty($keys)){
			return array(
				'total_units' => 0,
				'active_units' => 0,
				'deactivated_units' => 0,
				'by_module' => array(),
			);
		}
		try{
			$placeholders = implode(', ', array_fill(0, count($keys), '?'));
			$unitRows = $this->GetModel()->rawQuery(
				"SELECT u.machine_key, u.mesin_id, m.nama_mesin,
					CASE WHEN h.id IS NOT NULL THEN 1 ELSE 0 END AS is_deactivated
				 FROM machine_module_units u
				 JOIN mesin m ON m.id = u.mesin_id
				 LEFT JOIN riwayat_status_mesin h ON h.mesin_id = m.id AND h.ended_at IS NULL
				 WHERE u.machine_key IN ({$placeholders})
				 ORDER BY u.machine_key, m.nama_mesin",
				$keys
			);
			if(is_array($unitRows) && !empty($unitRows)){
				$globalUnits = array();
				$byModule = array();
				$seenModuleUnit = array();
				foreach($unitRows as $ur){
					$mKey = (string)($ur['machine_key'] ?? '');
					$mId = intval($ur['mesin_id'] ?? 0);
					$mName = trim((string)($ur['nama_mesin'] ?? ''));
					$deactivated = intval($ur['is_deactivated'] ?? 0) === 1;
					if($mKey === '' || $mId <= 0 || $mName === ''){
						continue;
					}
					if(!isset($globalUnits[$mId])){
						$globalUnits[$mId] = $deactivated;
					} elseif(!$deactivated){
						$globalUnits[$mId] = false;
					}
					$pairKey = $mKey . ':' . $mId;
					if(isset($seenModuleUnit[$pairKey])){
						continue;
					}
					$seenModuleUnit[$pairKey] = true;
					$byModule[$mKey][] = array(
						'id' => $mId,
						'name' => $mName,
						'deactivated' => $deactivated,
					);
				}
				foreach($byModule as $mKey => &$list){
					usort($list, function($a, $b){
						return strnatcasecmp($a['name'], $b['name']);
					});
				}
				unset($list);

				$totalUnits = count($globalUnits);
				$deactivatedUnits = 0;
				foreach($globalUnits as $isOff){
					if($isOff){
						$deactivatedUnits++;
					}
				}
				if($totalUnits > 0){
					return array(
						'total_units' => $totalUnits,
						'active_units' => $totalUnits - $deactivatedUnits,
						'deactivated_units' => $deactivatedUnits,
						'by_module' => $byModule,
					);
				}
			}
		}catch(Throwable $e){
			error_log('Dashboard physical unit count fallback: ' . $e->getMessage());
		}
		return array(
			'total_units' => count($keys),
			'active_units' => count($keys),
			'deactivated_units' => 0,
			'by_module' => array(),
		);
	}

	private function buildDashboardData($days){
		$isAll = ($days === 'all');
		$timezone = new DateTimeZone('Asia/Jakarta');
		$now = new DateTimeImmutable('now', $timezone);
		$operationalDate = $this->operationalDate($now->format('Y-m-d H:i:s'));
		$today = new DateTimeImmutable($operationalDate, $timezone);
		$start = $isAll ? null : $today->modify('-' . ($days - 1) . ' days');
		$machines = $this->allowedDashboardMachines();
		$rows = $this->dashboardFormRows($machines, $start ? $start->format('Y-m-d') : null);

		$areaLabels = array('Compounding', 'Filling', 'Packaging');
		$trend = array();
		$volumeTrend = array();
		$areaSubmissions = array();
		$areaNokParts = array();
		$labels = array();
		$dateKeys = array();

		if($isAll){
			$minMonth = null;
			$maxMonth = $today->format('Y-m');
			foreach($rows as $r){
				$ym = substr((string)($r['operational_date'] ?? ''), 0, 7);
				if(preg_match('/^\d{4}-\d{2}$/', $ym)){
					if($minMonth === null || $ym < $minMonth){ $minMonth = $ym; }
					if($ym > $maxMonth){ $maxMonth = $ym; }
				}
			}
			if($minMonth === null){
				$minMonth = $maxMonth;
			}
			$cursor = new DateTimeImmutable($minMonth . '-01', $timezone);
			$endMonth = new DateTimeImmutable($maxMonth . '-01', $timezone);
			$monthIdx = 0;
			// Batasi maksimum 36 bulan kontinu agar sumbu grafik tetap ringkas.
			while($cursor <= $endMonth && $monthIdx < 36){
				$ym = $cursor->format('Y-m');
				$dateKeys[$ym] = $monthIdx;
				$labels[] = $cursor->format('M Y');
				$cursor = $cursor->modify('+1 month');
				$monthIdx++;
			}
			$bucketCount = count($labels);
		} else {
			for($i = 0; $i < $days; $i++){
				$date = $start->modify('+' . $i . ' days');
				$dateKeys[$date->format('Y-m-d')] = $i;
				$labels[] = $date->format('d M');
			}
			$bucketCount = $days;
		}

		foreach($areaLabels as $area){
			$trend[$area] = array_fill(0, $bucketCount, 0);
			$volumeTrend[$area] = array_fill(0, $bucketCount, 0);
			$areaSubmissions[$area] = 0;
			$areaNokParts[$area] = 0;
		}

		$todayTotal = 0;
		$todayApproved = 0;
		$periodTotal = 0;
		$periodApproved = 0;
		$periodPending = 0;
		$periodNokSessions = 0;
		$periodNokParts = 0;
		$overdueTotal = 0;
		$shiftPeriod = array('1' => 0, '2' => 0, '3' => 0);
		$shiftToday = array('1' => 0, '2' => 0, '3' => 0);
		$urgent = array();
		$todayByMachine = array();
		$filledUnitsToday = array();
		$filledUnitNamesToday = array();
		foreach($machines as $machine){
			$todayByMachine[$machine['key']] = 0;
		}

		foreach($rows as $row){
			$rowDate = substr((string)$row['operational_date'], 0, 10);
			$nokCount = intval($row['nok_count'] ?? 0);
			$approved = (($row['approval'] ?? null) === 'Approved');
			$shiftRaw = preg_replace('/^shift\s*/i', '', trim((string)($row['shift'] ?? '1')));
			$shiftKey = in_array($shiftRaw, array('1', '2', '3'), true) ? $shiftRaw : '1';

			$bucketKey = $isAll ? substr($rowDate, 0, 7) : $rowDate;
			$inPeriod = $isAll || isset($dateKeys[$bucketKey]);
			if($inPeriod){
				$periodTotal++;
				if($approved){
					$periodApproved++;
				} else {
					$periodPending++;
				}
				if($nokCount > 0){
					$periodNokSessions++;
					$periodNokParts += $nokCount;
				}
				$shiftPeriod[$shiftKey]++;
				if(isset($trend[$row['area']])){
					$areaSubmissions[$row['area']] += 1;
					$areaNokParts[$row['area']] += $nokCount;
					if(isset($dateKeys[$bucketKey])){
						$trend[$row['area']][$dateKeys[$bucketKey]] += $nokCount;
						$volumeTrend[$row['area']][$dateKeys[$bucketKey]] += 1;
					}
				}
			}
			if($rowDate === $operationalDate){
				$todayTotal++;
				$shiftToday[$shiftKey]++;
				$todayByMachine[$row['machine_key']] = intval($todayByMachine[$row['machine_key']] ?? 0) + 1;
				$normName = strtolower(trim((string)($row['machine_name'] ?? '')));
				$unitIdentifier = !empty($row['mesin_id']) ? ('id:' . intval($row['mesin_id'])) : ($row['machine_key'] . ':' . $normName);
				$filledUnitsToday[$unitIdentifier] = true;
				if($normName !== ''){
					$filledUnitNamesToday[$row['machine_key']][$normName] = true;
				}
				if($approved){
					$todayApproved++;
				}
			}

			$createdAt = !empty($row['created_at']) ? new DateTimeImmutable($row['created_at'], $timezone) : $now;
			// Hanya temuan riil (memiliki part NOK) dan belum diapprove yang masuk antrean review dashboard
			if(!$approved && $nokCount > 0){
				$pendingHours = max(0, intval(floor(($now->getTimestamp() - $createdAt->getTimestamp()) / 3600)));
				$row['nok_count'] = $nokCount;
				$row['pending_hours'] = $pendingHours;
				$row['is_overdue'] = ($pendingHours >= 24);
				if($row['is_overdue']){
					$overdueTotal++;
				}
				$row['action_label'] = 'Review';
				// Masuk ke halaman view mesin agar reviewer dapat memeriksa detail temuan sebelum melakukan approval
				$row['action_path'] = $row['machine_key'] . '/view/' . rawurlencode($row['form_id']);
				$urgent[] = $row;
			}
		}

		usort($urgent, function($a, $b){
			$diff = intval($b['nok_count']) - intval($a['nok_count']);
			if($diff !== 0){
				return $diff;
			}
			return strcmp((string)$b['created_at'], (string)$a['created_at']);
		});

		$unitStats = $this->physicalUnitStats($machines);
		$unitsByModule = $unitStats['by_module'] ?? array();

		$machineGroups = array();
		foreach($areaLabels as $area){
			$machineGroups[$area] = array();
		}
		foreach($machines as $machine){
			$mKey = $machine['key'];
			$machine['today_count'] = intval($todayByMachine[$mKey] ?? 0);
			$rawUnits = $unitsByModule[$mKey] ?? array();
			$unitItems = array();
			$unitsDone = 0;
			$unitsActive = 0;
			if(!empty($rawUnits)){
				foreach($rawUnits as $ru){
					$isOff = !empty($ru['deactivated']);
					$uNameKey = strtolower(trim((string)$ru['name']));
					$isDone = isset($filledUnitsToday['id:' . intval($ru['id'])])
						|| isset($filledUnitNamesToday[$mKey][$uNameKey]);
					if(!$isOff){
						$unitsActive++;
						if($isDone){
							$unitsDone++;
						}
					}
					$unitItems[] = array(
						'name' => $ru['name'],
						'done' => $isDone,
						'deactivated' => $isOff,
					);
				}
			} else {
				// Fallback jika tabel machine_module_units belum tersedia (mis. DB test)
				$isDone = $machine['today_count'] > 0;
				$unitsActive = 1;
				$unitsDone = $isDone ? 1 : 0;
				$unitItems[] = array(
					'name' => $machine['label'],
					'done' => $isDone,
					'deactivated' => false,
				);
			}
			$machine['units'] = $unitItems;
			$machine['units_done'] = $unitsDone;
			$machine['units_active'] = $unitsActive;
			$machineGroups[$machine['area']][] = $machine;
		}

		$activeModulesToday = 0;
		foreach($todayByMachine as $cnt){
			if($cnt > 0){
				$activeModulesToday++;
			}
		}
		$filledPhysicalUnitsToday = count($filledUnitsToday);
		$firstPassOkSessions = max(0, $periodTotal - $periodNokSessions);
		$firstPassOkRate = $periodTotal > 0 ? round(($firstPassOkSessions / $periodTotal) * 100) : 100;
		$periodApprovalRate = $periodTotal > 0 ? round(($periodApproved / $periodTotal) * 100) : 0;

		return array(
			'days' => $days,
			'operational_date' => $operationalDate,
			'summary' => array(
				'today_total' => $todayTotal,
				'urgent_total' => count($urgent),
				'approved_total' => $todayApproved,
				'approved_percent' => $todayTotal > 0 ? round(($todayApproved / $todayTotal) * 100) : 0,
			),
			'analytics' => array(
				'period_total' => $periodTotal,
				'period_approved' => $periodApproved,
				'period_pending' => $periodPending,
				'period_nok_sessions' => $periodNokSessions,
				'period_nok_parts' => $periodNokParts,
				'first_pass_ok_rate' => $firstPassOkRate,
				'period_approval_rate' => $periodApprovalRate,
				'overdue_total' => $overdueTotal,
				'active_modules_today' => $activeModulesToday,
				'total_modules' => count($machines),
				'filled_units_today' => $filledPhysicalUnitsToday,
				'active_units_total' => $unitStats['active_units'],
				'deactivated_units_total' => $unitStats['deactivated_units'],
				'area_submissions' => $areaSubmissions,
				'area_nok_parts' => $areaNokParts,
				'shift_period' => $shiftPeriod,
				'shift_today' => $shiftToday,
				'volume_trend' => array('labels' => $labels, 'areas' => $volumeTrend),
			),
			'trend' => array('labels' => $labels, 'areas' => $trend),
			'queue' => $urgent,
			'queue_total' => count($urgent),
			'machine_groups' => $machineGroups,
			'packaging_progress' => PackagingProgress::forDate($machines, $rows, $operationalDate),
			'has_restricted_scope' => in_array(intval(get_active_user('user_role_id')), array(4, 5), true),
		);
	}

	/**
     * Index Action
     * @return View
     */
	function index(){
		$rawDays = isset($this->request->days) ? strtolower(trim((string)$this->request->days)) : '7';
		if($rawDays === 'all'){
			$days = 'all';
		} else {
			$days = intval($rawDays);
			if(!in_array($days, array(7, 30), true)){
				$days = 7;
			}
		}
		$this->view->page_title = 'Dashboard AM';
		try{
			$data = $this->buildDashboardData($days);
			$data['load_error'] = false;
		}catch(Throwable $e){
			error_log('Dashboard aggregation failed: ' . $e->getMessage());
			$data = array(
				'days' => $days,
				'operational_date' => $this->operationalDate(),
				'summary' => array('today_total' => 0, 'urgent_total' => 0, 'approved_total' => 0, 'approved_percent' => 0),
				'analytics' => array(
					'period_total' => 0, 'period_approved' => 0, 'period_pending' => 0,
					'period_nok_sessions' => 0, 'period_nok_parts' => 0,
					'first_pass_ok_rate' => 0, 'period_approval_rate' => 0,
					'overdue_total' => 0, 'active_modules_today' => 0, 'total_modules' => 0,
					'filled_units_today' => 0, 'active_units_total' => 0, 'deactivated_units_total' => 0,
					'area_submissions' => array(), 'area_nok_parts' => array(),
					'shift_period' => array('1' => 0, '2' => 0, '3' => 0),
					'shift_today' => array('1' => 0, '2' => 0, '3' => 0),
					'volume_trend' => array('labels' => array(), 'areas' => array()),
				),
				'trend' => array('labels' => array(), 'areas' => array()),
				'queue' => array(), 'queue_total' => 0, 'machine_groups' => array(),
				'has_restricted_scope' => in_array(intval(get_active_user('user_role_id')), array(4, 5), true),
				'load_error' => true,
			);
		}
		$this->render_view("dashboard/index.php", $data, "main_layout.php");
	}
}
