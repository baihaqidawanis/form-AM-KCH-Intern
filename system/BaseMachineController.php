<?php
/**
 * Base class generik buat semua 17 controller mesin AM (Filling/Packaging/Compounding).
 * Tiap modul cuma perlu declare 3 property: $machineKey, $displayName, $parts.
 * Method di sini (index/list2/add/view/edit/edit_data/editfield/delete) sama
 * persis polanya di 17 modul sebelum di-refactor -- lihat DOCS_MD/FINAL_IMPROVEMENT.md
 * buat histori kenapa/gimana refactor ini dikerjain.
 */
require_once dirname(__DIR__) . '/helpers/CheckSheetPeriod.php';
require_once dirname(__DIR__) . '/helpers/OperationalCalendar.php';

abstract class BaseMachineController extends SecureController
{
	/** @var string nama tabel utama, contoh 'chimei', 'sig' */
	protected $machineKey;

	/** @var string label buat judul halaman/laporan, contoh 'Chimei', 'Illapak 1 - 2' */
	protected $displayName;

	/** @var array field_name => label part (OK/NOK), urutan menentukan urutan tampil */
	protected $parts = array();

	/**
	 * Field TAMBAHAN di luar $parts yang wajib diisi pas add()/edit_data() tapi
	 * BUKAN field OK/NOK part (jadi gak ikut dicek di logic auto-approve).
	 * Dipakai SIG buat 'value_tekanan_angin'.
	 * @var array
	 */
	protected $extraFields = array();
	/** TRUE: setelah simpan kembali ke pemilih unit yang hanya memuat unit belum terisi. */
	protected $fillUnitsInSequence = false;
	private $hasRetriedTransientRead = false;

	private $snapshotSchema = null;
	private $preparedNokPhotos = array();
	private $nokHseCategoryCache = null;
	private $newPhotoPaths = array();
	private $rtwtActivePartFieldCache = array();
	function __construct()
	{
		parent::__construct();
		$this->tablename = $this->machineKey;
		$this->loadDynamicParts();
		if ($this->machineUsesConfiguredShift() && !in_array('shift', $this->extraFields, true)) { $this->extraFields[] = 'shift'; }
	}

	/**
	 * Kalau superadmin udah nambahin part lewat menu Master Data Part
	 * (Master_partController) buat mesin ini, $parts di-override dari database
	 * (urutan sesuai kolom urutan) -- kalau belum ada row master_part sama
	 * sekali buat mesin ini, tetap pakai $parts hardcoded di subclass (mesin
	 * yang belum dimigrasikan ke master data).
	 */
	/** Shift aktif mengatur form BARU dan dropdown shift. */
	private function machineUsesConfiguredShift()
	{
		$db = $this->GetModel();
		$db->where('machine_key', $this->machineKey)->where('taken_out_at', null, 'IS')->where("(shift_schedule LIKE '%2%' OR shift_schedule LIKE '%3%')");
		return $db->has('master_part');
	}

	/** Shift historis mengatur cara membaca report lama setelah takeout. */
	private function machineHasShiftHistory()
	{
		$db = $this->GetModel();
		$db->where('machine_key', $this->machineKey)->where("(shift_schedule LIKE '%2%' OR shift_schedule LIKE '%3%')");
		return $db->has('master_part');
	}
	/** Shift yang benar-benar tersedia pada part aktif mesin ini. */
	protected function getConfiguredShifts()
	{
		$db = $this->GetModel();
		$rows = $db->where('machine_key', $this->machineKey)->where('taken_out_at', null, 'IS')->get('master_part', null, array('shift_schedule'));
		$shifts = array('1');
		foreach ($rows as $row) {
			foreach (explode(',', (string)($row['shift_schedule'] ?? '')) as $shift) {
				$shift = trim($shift);
				if (in_array($shift, array('1', '2', '3'), true)) { $shifts[] = $shift; }
			}
		}
		$shifts = array_values(array_unique($shifts));
		sort($shifts, SORT_NUMERIC);
		return $shifts;
	}

	/** Unit aktif yang belum diisi pada tanggal operasional berjalan, beserta progresnya. */
	private function unfilledUnits(array $units, $shift)
	{
		$date = $this->operationalDate();
		$filled = $this->GetModel()->rawQuery(
			'SELECT DISTINCT mesin FROM ' . $this->sqlTable() . " WHERE operational_date = ? AND COALESCE(NULLIF(shift, ''), '1') = ?",
			array($date, (string)$shift)
		) ?: array();
		$filled = array_map('intval', array_column($filled, 'mesin'));
		$remaining = array(); $done = 0; $active = 0;
		foreach ($units as $unit) {
			$is_filled = in_array(intval($unit['id']), $filled, true);
			if (!$is_filled && $this->isUnitDeactivated(intval($unit['id']), $date)) { continue; }
			$active++;
			if ($is_filled) { $done++; } else { $remaining[] = $unit; }
		}
		return array('units' => $remaining, 'done' => $done, 'total' => $active);
	}

	/** Unit fisik yang sah untuk modul ini. NULL berarti migrasi mapping belum tersedia. */
	private function mappedMachineUnits()
	{
		try {
			return $this->GetModel()->rawQuery(
				'SELECT m.id, m.nama_mesin, m.nomor_seri FROM machine_module_units u JOIN mesin m ON m.id = u.mesin_id WHERE u.machine_key = ? ORDER BY NULLIF(substring(m.nama_mesin FROM \'([0-9]+)[[:space:]]*$\'), \'\')::int NULLS LAST, m.nama_mesin ASC',
				array($this->machineKey)
			) ?: array();
		} catch (Throwable $e) {
			// Kode tetap dapat dipakai sementara update.sql belum dijalankan.
			return null;
		}
	}

	/** Record yang sudah memakai kombinasi unit, tanggal operasional, dan shift. */
	private function existingShiftRecord($mesin_id, $shift)
	{
		return $this->GetModel()->rawQueryOne(
			'SELECT created_at, user_create FROM ' . $this->sqlTable() . " WHERE mesin = ? AND operational_date = ? AND COALESCE(NULLIF(shift, ''), '1') = ? ORDER BY created_at DESC LIMIT 1",
			array(intval($mesin_id), $this->operationalDate(), (string)$shift)
		);
	}

	/**
	 * Konteks pemeriksaan dipilih sebelum checklist dirender. Modul multi-unit
	 * selalu meminta unit; pemilih shift hanya muncul bila memang dikonfigurasi.
	 */
	private function renderAddPreflightIfNeeded()
	{
		$units = $this->mappedMachineUnits();
		if ($units === null || empty($units)) { return null; }
		$uses_shift = in_array('shift', $this->extraFields, true);
		$single_unit = count($units) === 1;
		if (!$uses_shift && $single_unit) {
			$this->view->inspection_unit_id = intval($units[0]['id']);
			return null;
		}

		$shifts = $uses_shift ? $this->getConfiguredShifts() : array('1');
		$shift = $uses_shift ? trim((string)($this->request->shift ?? '')) : '1';
		$mesin_id = intval($this->request->mesin ?? 0);
		if ($single_unit) { $mesin_id = intval($units[0]['id']); }

		$valid_shift = in_array($shift, $shifts, true);
		$selected_unit = null;
		foreach ($units as $unit) {
			if (intval($unit['id']) === $mesin_id) { $selected_unit = $unit; break; }
		}

		$duplicate = null;
		$mark_off = !empty($this->request->mark_off);
		if (!$mark_off && $valid_shift && $selected_unit) {
			$duplicate = $this->existingShiftRecord($mesin_id, $shift);
			if (!$duplicate) {
				$this->view->preselected_machine_id = $mesin_id;
				$this->view->preselected_machine_name = $selected_unit['nama_mesin'];
				return null;
			}
		}

		$progress = null;
		if ($this->fillUnitsInSequence) {
			$progress = $this->unfilledUnits($units, $shift);
			$units = $progress['units'];
		}

		$this->view->page_title = 'Pilih Pemeriksaan AM ' . $this->displayName;
		$this->render_view('machine_add_preflight.php', array(
			'machine_key' => $this->machineKey,
			'display_name' => $this->displayName,
			'shifts' => $shifts,
			'uses_shift' => $uses_shift,
			'selected_shift' => $valid_shift ? $shift : '',
			'units' => $units,
			'selected_machine_id' => $selected_unit ? $mesin_id : 0,
			'single_unit' => $single_unit,
			'duplicate' => $duplicate,
			'progress' => $progress,
			'saved_id' => max(0, intval($this->request->saved ?? 0)),
			'operational_date' => $this->operationalDate(),
			'mark_off' => $mark_off,
		));
		return true;
	}

	private function loadDynamicParts()
	{
		$db = $this->GetModel();
		// Part yang sudah takeout tidak boleh muncul pada form baru. Data historis
		// memakai partsForRecord(), bukan daftar aktif ini.
		$db->where('machine_key', $this->machineKey)->where('taken_out_at', null, 'IS')->orderBy('urutan', 'ASC');
		$rows = $db->get('master_part', null, array('field_name', 'label'));
		if (!empty($rows)) {
			$parts = array();
			foreach ($rows as $row) { $parts[$row['field_name']] = $row['label']; }
			$this->parts = $parts;
		}
	}

	protected function idColumn() { return 'id_' . $this->machineKey; }
	protected function kendalaTable() { return 'kendala_' . $this->machineKey; }
	/** Nama tabel fisik di DB, terpisah dari $machineKey (yang tetap dipakai buat URL/nama folder view/idColumn). */
	protected function sqlTable() { return 'tb_mesin_' . $this->machineKey; }
	protected function part_fields() { return array_keys($this->parts); }
	/** Field master yang pernah ada, termasuk part takeout, untuk membaca histori. */
	protected function historicalPartFields()
	{
		$db = $this->GetModel();
		$rows = $db->where('machine_key', $this->machineKey)->orderBy('urutan', 'ASC')->get('master_part', null, array('field_name'));
		if (empty($rows)) { return $this->part_fields(); }
		return array_values(array_unique(array_map(function ($row) { return $row['field_name']; }, $rows)));
	}

	/** Tanggal operasional dimulai 06:45 dan berganti pada 06:45 esok harinya. */
	protected function operationalDate($at = null)
	{
		$time = $at ? new DateTime($at, new DateTimeZone('Asia/Jakarta')) : new DateTime('now', new DateTimeZone('Asia/Jakarta'));
		if ($time->format('H:i') < '06:45') { $time->modify('-1 day'); }
		return $time->format('Y-m-d');
	}

	/** Daftar part sesuai saat record dibuat; takeout tengah hari tidak mengubah form shift lama. */
	protected function partsForRecord($operational_date, $record_created_at = null, $form_id = null)
	{
		if ($form_id) {
			$columns = array('field_name', 'label');
			if (!empty($this->snapshotSchema()['is_applicable'])) { $columns[] = 'is_applicable'; }
			$snapshots = $this->GetModel()->where('machine_key', $this->machineKey)->where('form_id', intval($form_id))->orderBy('urutan', 'ASC')->get('form_part_snapshot', null, $columns);
			if (!empty($snapshots)) {
				$parts = array();
				$legacy_values = null;
				foreach ($snapshots as $snapshot) {
					if (isset($snapshot['is_applicable']) && !in_array($snapshot['is_applicable'], array(true, 1, '1', 't', 'true'), true)) {
						// Form lama mungkin sudah menyimpan nilai sebelum filter override diperbaiki.
						if ($legacy_values === null) { $legacy_values = $this->GetModel()->where($this->idColumn(), intval($form_id))->getOne($this->sqlTable()); }
						if (empty($legacy_values[$snapshot['field_name']])) { continue; }
					}
					$parts[$snapshot['field_name']] = $snapshot['label'];
				}
				return $parts;
			}
		}
		$db = $this->GetModel();
		$db->where('machine_key', $this->machineKey)->where('active_from', $operational_date, '<=');
		if ($record_created_at) {
			// active_from hanya DATE. created_at memastikan part yang dibuat belakangan
			// pada hari sama tidak masuk ke form yang sudah lebih dulu disubmit.
			$db->where('(created_at IS NULL OR created_at <= ?)', array($record_created_at));
			$db->where('(taken_out_at IS NULL OR taken_out_at > ?)', array($record_created_at));
		} else { $db->where('(taken_out_at IS NULL OR taken_out_at::date > ?)', array($operational_date)); }
		$db->orderBy('urutan', 'ASC');
		$rows = $db->get('master_part', null, array('field_name', 'label'));
		if (empty($rows)) {
			// Fallback hanya untuk mesin lama yang BENAR-BENAR belum punya master part;
			// jangan jadikan daftar aktif hari ini sebagai isi form historis yang kosong.
			$has_master = $this->GetModel()->where('machine_key', $this->machineKey)->has('master_part');
			return $has_master ? array() : $this->parts;
		}
		$parts = array(); foreach ($rows as $row) { $parts[$row['field_name']] = $row['label']; }
		return $parts;
	}

	protected function partDetailsForRecord($operational_date, $record_created_at = null, $form_id = null)
	{
		if ($form_id) {
			$snapshots = $this->GetModel()->where('machine_key', $this->machineKey)->where('form_id', intval($form_id))->orderBy('urutan', 'ASC')->get('form_part_snapshot');
			if (!empty($snapshots)) { return $snapshots; }
		}
		$db = $this->GetModel();
		$db->where('machine_key', $this->machineKey)->where('active_from', $operational_date, '<=');
		if ($record_created_at) {
			$db->where('(created_at IS NULL OR created_at <= ?)', array($record_created_at));
			$db->where('(taken_out_at IS NULL OR taken_out_at > ?)', array($record_created_at));
		} else { $db->where('(taken_out_at IS NULL OR taken_out_at::date > ?)', array($operational_date)); }
		$db->orderBy('urutan', 'ASC');
		return $db->get('master_part');
	}

	/** Union part yang benar-benar berlaku pada semua row sebuah report. */
	protected function partsForRows($rows, $operational_date)
	{
		$parts = array();
		foreach ($rows as $row) {
			$row_date = $row['operational_date'] ?? $operational_date;
			foreach ($this->partsForRecord($row_date, $row['created_at'] ?? null, $row[$this->idColumn()] ?? null) as $field => $label) { $parts[$field] = $label; }
		}
		return (!empty($parts) || !empty($rows)) ? $parts : $this->partsForRecord($operational_date);
	}

	/** Preflight skema dilakukan sebelum transaksi AM dimulai agar query gagal tidak meng-abort PostgreSQL transaction. */
	private function snapshotSchema()
	{
		if ($this->snapshotSchema !== null) { return $this->snapshotSchema; }
		try {
			$rows = $this->GetModel()->rawQuery("SELECT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'form_part_snapshot') AS has_snapshot_table, EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'form_part_snapshot' AND column_name = 'shift_schedule') AS has_shift_schedule, EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'form_part_snapshot' AND column_name = 'is_applicable') AS has_is_applicable");
			$row = $rows[0] ?? array();
			$truthy = array(true, 1, '1', 't', 'true');
			$this->snapshotSchema = array(
				'table' => in_array($row['has_snapshot_table'] ?? null, $truthy, true),
				'shift_schedule' => in_array($row['has_shift_schedule'] ?? null, $truthy, true),
				'is_applicable' => in_array($row['has_is_applicable'] ?? null, $truthy, true)
			);
		} catch (\Throwable $e) {
			error_log('Snapshot schema preflight skipped: ' . $e->getMessage());
			$this->snapshotSchema = array('table' => false, 'shift_schedule' => false, 'is_applicable' => false);
		}
		return $this->snapshotSchema;
	}

	/**
	 * Simpan snapshot metadata part ke form_part_snapshot saat form di-submit.
	 * Skema sudah diperiksa sebelum BEGIN; tabel lama tetap kompatibel tanpa
	 * shift_schedule. Error write lain diteruskan agar transaksi di-rollback.
	 * @param int   $form_id   ID record baru yang baru saja di-INSERT
	 * @param array $parts_meta Part yang berlaku dan diisi pada saat submit (field_name => label)
	 */
	private function partMachineOverrides($mesin_id)
	{
		if (!$mesin_id) { return array(); }
		try {
			$rows = $this->GetModel()->rawQuery('SELECT mp."field_name", o."is_applicable", o."durasi" FROM "master_part_machine_override" o JOIN "master_part" mp ON mp."id" = o."master_part_id" WHERE mp."machine_key" = ? AND o."mesin_id" = ? AND (SELECT COUNT(*) FROM "machine_module_units" u WHERE u."machine_key" = mp."machine_key") > 1', array($this->machineKey, intval($mesin_id)));
			$result = array();
			foreach (($rows ?: array()) as $row) {
				$result[$row['field_name']] = array(
					'is_applicable' => in_array($row['is_applicable'] ?? null, array(true, 1, '1', 't', 'true'), true),
					'durasi' => $row['durasi'] !== null ? (string)$row['durasi'] : null,
				);
			}
			return $result;
		} catch (Throwable $e) {
			// Tetap kompatibel saat kode di-pull sebelum update.sql dijalankan.
			return array();
		}
	}

	private function snapshotOverrides($form_id)
	{
		if (!$form_id || empty($this->snapshotSchema()['is_applicable'])) { return array(); }
		try {
			$rows = $this->GetModel()->where('machine_key', $this->machineKey)->where('form_id', intval($form_id))->get('form_part_snapshot', null, array('field_name', 'is_applicable', 'durasi'));
			$result = array();
			foreach (($rows ?: array()) as $row) {
				$result[$row['field_name']] = array(
					'is_applicable' => in_array($row['is_applicable'] ?? null, array(true, 1, '1', 't', 'true'), true),
					'durasi' => $row['durasi'] !== null ? (string)$row['durasi'] : null,
				);
			}
			return $result;
		} catch (Throwable $e) { return array(); }
	}

	protected function savePartSnapshot($form_id, $parts_meta, $snapshot_schema = null, $mesin_id = null, $shift = '1')
	{
		if (empty($parts_meta) || !$form_id) { return; }
		$schema = $snapshot_schema ?: $this->snapshotSchema();
		if (empty($schema['table'])) { return; }
		$db = $this->GetModel();
		$overrides = $this->partMachineOverrides($mesin_id);
		$excluded_fields = array();
		if (!empty($schema['is_applicable'])) {
			foreach ($overrides as $field => $override) {
				if (empty($override['is_applicable'])) { $excluded_fields[] = $field; }
			}
		}
		$field_names = array_values(array_unique(array_merge(array_keys($parts_meta), $excluded_fields)));
		$db->where('machine_key', $this->machineKey)->where('field_name', $field_names, 'in')->where('taken_out_at', null, 'IS');
		$master_rows = $db->get('master_part');
		if (empty($master_rows)) { return; }
		foreach ($master_rows as $row) {
			$field = $row['field_name'];
			$override = $overrides[$row['field_name']] ?? null;
			$is_applicable = $override === null || !empty($override['is_applicable']);
			if (!isset($parts_meta[$field])) {
				if ($is_applicable) { continue; }
				$shifts = array_filter(array_map('trim', explode(',', (string)($row['shift_schedule'] ?? '')))) ?: array('1');
				if (!in_array((string)$shift, $shifts, true)) { continue; }
			}
			if ($override !== null && $override['durasi'] !== null) { $row['durasi'] = $override['durasi']; }
			$columns = 'machine_key, form_id, field_name, label, section, metode, alat, standard, durasi, pelaksanaan, highlight, image_path, urutan';
			$values = '?,?,?,?,?,?,?,?,?,?,?,?,?';
			$params = array($this->machineKey, $form_id, $row['field_name'], $row['label'], $row['section'] ?? null, $row['metode'] ?? null, $row['alat'] ?? null, $row['standard'] ?? null, $row['durasi'] ?? null, $row['pelaksanaan'] ?? null, $row['highlight'] ?? null, $row['image_path'] ?? null, $row['urutan'] ?? null);
			if (!empty($schema['shift_schedule'])) {
				$columns .= ', shift_schedule';
				$values .= ',?';
				$sched_list = array_filter(array_map('trim', explode(',', (string)($row['shift_schedule'] ?? '')))) ?: array('1');
				if (isset($parts_meta[$field]) && in_array((string)$shift, array('1', '2', '3'), true) && !in_array((string)$shift, $sched_list, true)) {
					$sched_list[] = (string)$shift;
					$sched_list = array_values(array_unique($sched_list));
					sort($sched_list, SORT_NUMERIC);
				}
				$params[] = implode(',', $sched_list);
			}
			if (!empty($schema['is_applicable'])) {
				$columns .= ', is_applicable';
				$values .= ',?';
				$params[] = $is_applicable;
			}
			$query = 'INSERT INTO "form_part_snapshot" (' . $columns . ', snapshot_at) VALUES (' . $values . ',CURRENT_TIMESTAMP) ON CONFLICT (machine_key, form_id, field_name) DO NOTHING';
			if ($db->rawQuery($query, $params) === false) {
				throw new \RuntimeException($db->getLastError() ?: 'Gagal menyimpan snapshot part.');
			}
		}
	}
	/** Metadata PDF harus mengikuti snapshot part yang sama dengan report form. */
	protected function partDetailsForRows($rows, $operational_date)
	{
		$details = array();
		foreach ($rows as $row) {
			$row_date = $row['operational_date'] ?? $operational_date;
			foreach ($this->partDetailsForRecord($row_date, $row['created_at'] ?? null, $row[$this->idColumn()] ?? null) as $part) {
				if (!isset($details[$part['field_name']])) { $details[$part['field_name']] = $part; }
			}
		}
		return !empty($details) || !empty($rows) ? array_values($details) : $this->partDetailsForRecord($operational_date);
	}

	/**
	 * Part yang wajib diisi pada halaman add. Default-nya seluruh part aktif.
	 * Subclass boleh override untuk memilih part berdasarkan konteks form, misalnya
	 * shift kerja. Daftar ini dipakai juga saat validasi/simpan, bukan hanya view,
	 * supaya field yang sengaja dikirim dari browser tidak bisa melewati filter.
	 */
	protected function rollbackTransactionSafely($db, $context)
	{
		try { $db->rollback(); }
		catch (Throwable $e) { error_log($context . ' rollback failed: ' . $e->getMessage()); }
	}

	/** Retry sekali setelah DDL hanya untuk error prepared-plan PostgreSQL yang terbukti transient. */
	private function retryTransientSchemaRead(\PDOException $e, $context)
	{
		if ($this->hasRetriedTransientRead) { return false; }
		$code = (string)$e->getCode(); $message = strtolower($e->getMessage());
		$is_cached_plan = $code === '0A000' && strpos($message, 'cached plan must not change result type') !== false;
		$is_missing_prepared = $code === '26000' && strpos($message, 'prepared statement') !== false;
		if (!$is_cached_plan && !$is_missing_prepared) { return false; }
		$this->hasRetriedTransientRead = true;
		error_log('Transient PostgreSQL schema read retry [' . $context . '] SQLSTATE=' . $code . ': ' . $e->getMessage());
		// PDODb tidak persistent, tetapi instance request ini tetap diganti agar
		// SELECT kedua diprepare lewat koneksi baru tanpa plan lama.
		$this->db = null;
		return true;
	}

	/** Jadwal shift historis per part untuk membedakan data tidak dijadwalkan dari belum diisi. */
	protected function partShiftSchedulesForRows($rows, $operational_date)
	{
		$schedules = array();
		$master_schedules = array();
		try {
			$db = $this->GetModel();
			$mp_rows = $db->where('machine_key', $this->machineKey)->get('master_part', null, array('field_name', 'shift_schedule'));
			foreach ($mp_rows as $mp) {
				$master_schedules[$mp['field_name']] = $mp['shift_schedule'];
			}
		} catch (\Throwable $e) {
			error_log('partShiftSchedulesForRows master_part fallback skipped: ' . $e->getMessage());
		}

		foreach ($rows as $row) {
			$row_date = $row['operational_date'] ?? $operational_date;
			$record_id = $row[$this->idColumn()] ?? null;
			foreach ($this->partDetailsForRecord($row_date, $row['created_at'] ?? null, $row[$this->idColumn()] ?? null) as $part) {
				$field = $part['field_name'] ?? null;
				if (!$field || !$record_id) { continue; }
				$raw_sched = !empty($part['shift_schedule']) ? $part['shift_schedule'] : ($master_schedules[$field] ?? '1');
				$values = array_filter(array_map('trim', explode(',', (string)$raw_sched)));
				$values = array_values(array_intersect($values, array('1', '2', '3')));
				$schedules[$record_id][$field] = $values ?: array('1');
			}
		}
		return $schedules;
	}

	private function lockPeriodMutation($db, $mesinId, $operationalDate)
	{
		$date = new DateTime($operationalDate);
		foreach (CheckSheetPeriod::coveringKeys((int)$date->format('j')) as $period) {
			$key = 'form-am:' . $this->machineKey . ':' . intval($mesinId) . ':' . $date->format('Y-m') . ':p' . $period;
			$db->rawQuery('SELECT pg_advisory_xact_lock(hashtext(?))', array($key));
		}
	}

	/**
	 * Cek status shift sebelumnya di tanggal operasional berjalan untuk aturan carry-over:
	 * - Carry-over poin Shift 1 ke Shift 2/3 hanya aktif jika Shift 1 tercatat Mesin OFF
	 *   dan belum ada shift sebelumnya yang diisi ON hari itu.
	 * - Jika Shift 1 masih kosong (belum ON & belum OFF), tidak otomatis carry-over —
	 *   cukup beri pengingat agar operator mengecek/menandai Shift 1 dulu.
	 */
	protected function priorShiftState($mesin_id, $shift, $operational_date = null)
	{
		$state = array(
			'carry_shifts' => array(),
			'reminder' => null,
			'shift1_off' => false,
			'shift2_off' => false,
		);
		$shift = ShiftWindow::normalize($shift);
		if (!$mesin_id || !in_array('shift', $this->extraFields, true) || !in_array($shift, array('2', '3'), true)) {
			return $state;
		}
		$date = $operational_date ?: $this->operationalDate();
		$rows = $this->GetModel()->rawQuery(
			'SELECT shift, kendala, user_create FROM ' . $this->sqlTable() . ' WHERE mesin = ? AND operational_date = ?',
			array(intval($mesin_id), $date)
		) ?: array();
		$byShift = array();
		foreach ($rows as $r) {
			$s = ShiftWindow::normalize($r['shift'] ?? '1');
			$byShift[$s] = $r;
		}

		$earlierShifts = $shift === '2' ? array('1') : array('1', '2');
		$earlierOn = false;
		foreach ($earlierShifts as $es) {
			if (isset($byShift[$es]) && !ShiftWindow::isOffRecord($byShift[$es])) {
				$earlierOn = true;
				break;
			}
		}
		$shift1Off = isset($byShift['1']) && ShiftWindow::isOffRecord($byShift['1']);
		$shift2Off = isset($byShift['2']) && ShiftWindow::isOffRecord($byShift['2']);
		$state['shift1_off'] = $shift1Off;
		$state['shift2_off'] = $shift2Off;

		if ($earlierOn) {
			return $state;
		}

		if ($shift1Off) {
			$state['carry_shifts'][] = '1';
			if ($shift === '3' && $shift2Off) {
				$state['carry_shifts'][] = '2';
			} elseif ($shift === '3' && !isset($byShift['2'])) {
				$state['reminder'] = array(
					'missing_shift' => '2',
					'mesin_id' => intval($mesin_id),
					'machine_key' => $this->machineKey,
				);
			}
		} elseif (!isset($byShift['1'])) {
			$state['reminder'] = array(
				'missing_shift' => '1',
				'mesin_id' => intval($mesin_id),
				'machine_key' => $this->machineKey,
			);
		}
		return $state;
	}

	/** Part yang boleh diedit harus sama dengan checklist pada shift record itu. */
	protected function editablePartsForRecord(array $record)
	{
		if (ShiftWindow::isOffRecord($record)) {
			return $this->partsForAdd(array(
				'mesin' => $record['mesin'] ?? 0,
				'shift' => $record['shift'] ?? '1',
				'_operational_date' => $record['operational_date'] ?? null,
			));
		}
		$parts = $this->partsForRecord($record['operational_date'] ?? null, $record['created_at'] ?? null, $record[$this->idColumn()] ?? null);
		if (!in_array('shift', $this->extraFields, true)) { return $parts; }
		$shift = trim((string)($record['shift'] ?? '')) ?: '1';
		$schedules = $this->partShiftSchedulesForRows(array($record), $record['operational_date'] ?? null);
		$recordSchedules = $schedules[$record[$this->idColumn()] ?? 0] ?? array();
		return array_filter($parts, function ($label, $field) use ($recordSchedules, $shift) {
			return in_array($shift, $recordSchedules[$field] ?? array('1'), true);
		}, ARRAY_FILTER_USE_BOTH);
	}
	protected function partsForAdd($formdata = null)
	{
		$mesin_id = is_array($formdata) ? intval($formdata['mesin'] ?? 0) : intval($this->request->mesin ?? ($this->view->inspection_unit_id ?? 0));
		$operational_date = (is_array($formdata) && !empty($formdata['_operational_date'])) ? (string)$formdata['_operational_date'] : null;
		if (!in_array('shift', $this->extraFields, true)) { return $this->filterApplicablePartsForUnit($this->parts, $mesin_id); }
		$shift = is_array($formdata) ? (string) ($formdata['shift'] ?? '') : (string) ($this->request->shift ?? '');
		$this->view->uses_shift = true; $this->view->selected_shift = $shift;
		$this->view->configured_shifts = $this->getConfiguredShifts();
		if (!in_array($shift, $this->view->configured_shifts, true)) { return array(); }
		$prior_state = $this->priorShiftState($mesin_id, $shift, $operational_date);
		$this->view->shift_carryover = $prior_state;
		$effective_shifts = array_values(array_unique(array_merge(array($shift), $prior_state['carry_shifts'])));
		$db = $this->GetModel(); $parts = array();
		$rows = $db->where('machine_key', $this->machineKey)->where('taken_out_at', null, 'IS')->orderBy('urutan', 'ASC')->get('master_part', null, array('field_name', 'label', 'shift_schedule'));
		foreach ($rows as $row) {
			$shifts = array_filter(array_map('trim', explode(',', (string)($row['shift_schedule'] ?? '')))) ?: array('1');
			if (!empty(array_intersect($effective_shifts, $shifts))) { $parts[$row['field_name']] = $row['label']; }
		}
		return $this->filterApplicablePartsForUnit($parts, $mesin_id);
	}

	/** Unit-specific applicability must be enforced before validation and insert. */
	protected function filterApplicablePartsForUnit(array $parts, $mesin_id)
	{
		if (!$mesin_id) { return $parts; }
		foreach ($this->partMachineOverrides($mesin_id) as $field => $override) {
			if (isset($parts[$field]) && empty($override['is_applicable'])) { unset($parts[$field]); }
		}
		return $parts;
	}

	/**
	 * Field tambahan yang relevan untuk checklist yang sedang ditampilkan.
	 * Default mempertahankan perilaku semua mesin; SIG meng-override hook ini
	 * supaya BAR hanya ikut Shift yang memuat part tekanan angin.
	 */
	protected function extraFieldsForParts(array $parts)
	{
		return $this->extraFields;
	}

	/** Return pesan error bila konteks Add tidak sah, atau null bila valid. */
	protected function addContextError($formdata)
	{
		if (!in_array('shift', $this->extraFields, true)) { return null; }
		return in_array((string) ($formdata['shift'] ?? ''), $this->getConfiguredShifts(), true) ? null : 'Shift yang dipilih tidak tersedia untuk mesin ini.';
	}

	private function page_data($records, $total)
	{
		$data = new stdClass; $data->records = $records; $data->record_count = count($records);
		$data->total_records = intval($total->totalCount); $data->total_page = ceil($data->total_records / MAX_RECORD_COUNT);
		// Dikirim ke list2.php biar badge OK/NOK di overview ikut part yang
		// AKTIF SEKARANG (termasuk yang baru ditambah/dihapus lewat Master
		// Data Part) -- sebelum ini tiap list2.php nge-hardcode daftar nama
		// field sendiri, jadi part baru gak pernah ke-deteksi NOK-nya di
		// overview (padahal view.php udah bener, karena itu baca $parts dinamis).
		$data->part_fields = $this->historicalPartFields();
		$data->machine_key = $this->machineKey;
		$data->display_name = $this->displayName;
		$data->id_column = $this->idColumn();
		$data->machine_serial = null;
		foreach ($records as $record) {
			if (empty($record['mesin'])) { continue; }
			$serial = $this->GetModel()->where('id', intval($record['mesin']))->getValue('mesin', 'nomor_seri');
			if (!empty($serial)) { $data->machine_serial = $serial; break; }
		}
		// Kontrol UI ini hanya pelengkap; otorisasi penghapusan tetap diverifikasi
		// ulang di delete(), sehingga URL tidak bisa dipakai oleh role lain.
		$data->can_delete_reports = intval(get_active_user('user_role_id')) === 1;
		$data->bulk_delete_url = SITE_ADDR . $this->machineKey . '/delete/{sel_ids}/';
		return $data;
	}

	private function set_report_props($title, $orientation = 'portrait')
	{
		$this->view->report_filename = date('Y-m-d') . '-' . $title;
		$this->view->report_title = $title;
		$this->view->report_layout = 'report_layout.php';
		$this->view->report_paper_size = 'A4';
		$this->view->report_orientation = $orientation;
	}

	function index($fieldname = null, $fieldvalue = null) { return $this->list2($fieldname, $fieldvalue); }

	function list2($fieldname = null, $fieldvalue = null)
	{
		$table = $this->machineKey; $sql = $this->sqlTable(); $idcol = $this->idColumn();
		$request = $this->request; $db = $this->GetModel();
		$fields = array("$sql.$idcol", "$sql.mesin", "$sql.operational_date", 'mesin.nama_mesin AS nm_mesin', "$sql.created_at", "$sql.user_create", "$sql.user_approve", "$sql.approval", "$sql.tanggal_perubahan", "$sql.user_perubah", "$sql.updated_at", "$sql.kendala");
		$has_shift_history = $this->machineHasShiftHistory();
		$fields[] = "$sql.shift";
		foreach ($this->historicalPartFields() as $part) { $fields[] = "$sql.$part"; }
		if (!empty($request->search)) {
			$like = '%' . trim($request->search) . '%';
			$search_fields = array_merge(array('mesin.nama_mesin', "$sql.user_create", "$sql.user_approve", "$sql.approval", "$sql.kendala"), array_map(function ($part) use ($sql) { return "$sql.$part"; }, $this->historicalPartFields()));
			$conditions = array(); $params = array();
			foreach ($search_fields as $f) { $conditions[] = "$f ILIKE ?"; $params[] = $like; }
			$db->where('(' . implode(' OR ', $conditions) . ')', $params);
			$this->view->search_template = "$table/search.php";
		}
		if (!empty($request->date_from)) { $db->where("$sql.created_at", trim($request->date_from) . ' 00:00:00', '>='); }
		if (!empty($request->date_to)) { $db->where("$sql.created_at", trim($request->date_to) . ' 23:59:59', '<='); }
		if (!empty($request->mesin)) { $db->where("$sql.mesin", $request->mesin); }
		$status_filter = strtolower(trim((string)($request->status ?? '')));
		if (in_array($status_filter, array('nok', 'pending', 'ok'), true)) {
			$hist_parts = $this->historicalPartFields();
			$nok_expr_parts = array();
			foreach ($hist_parts as $part) {
				if (preg_match('/^[a-z0-9_]+$/', $part)) {
					$nok_expr_parts[] = "COALESCE($sql.$part, '') = 'NOK'";
				}
			}
			$nok_sql = !empty($nok_expr_parts)
				? ('(' . implode(' OR ', $nok_expr_parts) . ')')
				: ("EXISTS (SELECT 1 FROM " . $this->kendalaTable() . " k_chk WHERE k_chk.id_am = $sql.$idcol)");
			if ($status_filter === 'nok') {
				$db->where($nok_sql);
			} elseif ($status_filter === 'pending') {
				$db->where("($sql.approval IS NULL OR TRIM($sql.approval) = '')");
			} elseif ($status_filter === 'ok') {
				$db->where("NOT $nok_sql");
			}
		} else {
			$status_filter = '';
		}
		if ($fieldname) {
			$allowed_filters = array($idcol => "$sql.$idcol", 'mesin' => "$sql.mesin", 'operational_date' => "$sql.operational_date", 'approval' => "$sql.approval", 'user_create' => "$sql.user_create", 'user_approve' => "$sql.user_approve");
			if (!array_key_exists($fieldname, $allowed_filters)) {
				http_response_code(404);
				return $this->render_view('errors/notfound.php', null, 'info_layout.php');
			}
			$db->where($allowed_filters[$fieldname], $fieldvalue);
		}
		$db->join('mesin', "$sql.mesin = mesin.id", 'LEFT')->orderBy("$sql.$idcol", ORDER_TYPE);
		$pagination = $this->get_pagination(MAX_RECORD_COUNT); $tc = $db->withTotalCount(); $records = $db->get($sql, $pagination, $fields);
		$this->view->page_title = $this->displayName; $this->set_report_props($this->displayName, 'landscape');
		$data = $this->page_data($records, $tc);
		// Filter overview harus memakai unit fisik yang dipetakan ke modul ini,
		// bukan menebak dari teks nama modul. Ini menjaga semua unit pada modul
		// multi-unit (mis. Ilapak 3-12) tetap tersedia meski nama modul berupa
		// rentang atau penamaan master berubah.
		$mapped_units = $this->mappedMachineUnits();
		$data->machine_options = array();
		if (is_array($mapped_units)) {
			foreach ($mapped_units as $unit) {
				if (!empty($unit['id']) && trim((string)($unit['nama_mesin'] ?? '')) !== '') {
					$data->machine_options[] = array(
						'value' => $unit['id'],
						'label' => $unit['nama_mesin'],
					);
				}
			}
		}
		// Begitu sebuah mesin memakai shift, overview harus menjadi satu report
		// harian seperti Illapak, bukan tiga form yang terpisah.
		$data->uses_shift = $has_shift_history;
		$data->status_filter = $status_filter;
		$data->overtime_days = array();
		if ($data->uses_shift && !empty($records)) {
			$op_dates = array();
			foreach ($records as $rec_row) {
				$od = !empty($rec_row['operational_date']) ? substr((string)$rec_row['operational_date'], 0, 10) : substr((string)($rec_row['created_at'] ?? ''), 0, 10);
				if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $od)) { $op_dates[] = $od; }
			}
			if (!empty($op_dates)) {
				$min_od = min($op_dates);
				$max_od = max($op_dates);
				try {
					$cal_rows = $this->GetModel()->where('operational_date', $min_od, '>=')->where('operational_date', $max_od, '<=')->get('operational_calendar') ?: array();
					$data->overtime_days = OperationalCalendar::flags($min_od, $max_od, $cal_rows);
				} catch (Throwable $e) {
					$data->overtime_days = OperationalCalendar::flags($min_od, $max_od, array());
				}
			}
		}
		// Manager dan QA hanya melihat/review; sembunyikan tombol Add New di semua overview mesin.
		if (in_array(intval(get_active_user('user_role_id')), array(2, 6), true)) { $this->view->show_header = false; }
		return $this->render_view($data->uses_shift ? 'machine_shift_list.php' : "$table/list2.php", $data);
	}


	/** Kompatibilitas sementara untuk adapter RTWT lama yang belum diintegrasikan. */
	protected function noWrForField(array $formdata, $field) { return null; }

	private function uploadedPhotoForField($field)
	{
		$name = 'foto_before_' . $field;
		if (isset($_FILES[$name]) && intval($_FILES[$name]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) { return $_FILES[$name]; }
		return null;
	}

	private function storeNokPhoto(array $file)
	{
		$error = intval($file['error'] ?? UPLOAD_ERR_NO_FILE);
		if ($error !== UPLOAD_ERR_OK) {
			$messages = array(
				UPLOAD_ERR_INI_SIZE => 'Foto Before melebihi batas upload server. Pilih foto yang lebih kecil dari 5 MB.',
				UPLOAD_ERR_FORM_SIZE => 'Foto Before melebihi batas ukuran form. Pilih foto yang lebih kecil dari 5 MB.',
				UPLOAD_ERR_PARTIAL => 'Upload Foto Before terputus sebelum selesai. Periksa koneksi, pilih ulang foto, lalu coba lagi.',
				UPLOAD_ERR_NO_FILE => 'Foto Before belum dipilih.',
				UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara upload server tidak tersedia. Hubungi administrator.',
				UPLOAD_ERR_CANT_WRITE => 'Foto Before tidak dapat ditulis ke server. Hubungi administrator.',
				UPLOAD_ERR_EXTENSION => 'Upload Foto Before dihentikan oleh konfigurasi server. Hubungi administrator.',
			);
			throw new RuntimeException($messages[$error] ?? 'Upload Foto Before gagal. Coba pilih ulang foto dan kirim kembali.');
		}
		if (intval($file['size'] ?? 0) <= 0 || intval($file['size']) > 5 * 1024 * 1024) { throw new RuntimeException('Foto Before maksimal 5 MB.'); }
		$finfo = new finfo(FILEINFO_MIME_TYPE); $mime = $finfo->file($file['tmp_name']);
		if (!in_array($mime, array('image/jpeg', 'image/png', 'image/webp'), true)) { throw new RuntimeException('Foto Before harus JPEG, PNG, atau WebP.'); }
		$raw = @file_get_contents($file['tmp_name']); $src = $raw === false ? false : @imagecreatefromstring($raw);
		if (!$src) { throw new RuntimeException('Isi Foto Before tidak valid.'); }
		$width = imagesx($src); $height = imagesy($src); $scale = min(1, 1920 / max($width, $height));
		$newWidth = max(1, (int)round($width * $scale)); $newHeight = max(1, (int)round($height * $scale));
		$dst = imagecreatetruecolor($newWidth, $newHeight);
		imagecopyresampled($dst, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height); imagedestroy($src);
		$relativeDir = rtrim(UPLOAD_IMG_DIR, '/\\') . '/nok/' . date('Y/m'); $absoluteDir = ROOT . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
		if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) { imagedestroy($dst); throw new RuntimeException('Folder Foto Before tidak dapat dibuat.'); }
		$relative = $relativeDir . '/' . bin2hex(random_bytes(16)) . '.jpg'; $absolute = ROOT . str_replace('/', DIRECTORY_SEPARATOR, $relative);
		if (!imagejpeg($dst, $absolute, 85)) { imagedestroy($dst); throw new RuntimeException('Foto Before tidak dapat disimpan.'); }
		imagedestroy($dst); $this->newPhotoPaths[] = $absolute;
		return array('foto_before' => $relative, 'foto_before_sha256' => hash_file('sha256', $absolute),
			'foto_before_mime' => 'image/jpeg', 'foto_before_size' => filesize($absolute));
	}
	private function prepareNokPhotos(array $formdata, array $part_fields, array $existing = array())
	{
		$this->preparedNokPhotos = array(); $valid = true;
		foreach ($part_fields as $field => $label) {
			if (($formdata[$field] ?? null) !== 'NOK') { continue; }
			try {
				$file = $this->uploadedPhotoForField($field);
				if ($file) { $this->preparedNokPhotos[$field] = $this->storeNokPhoto($file); }
				elseif (!empty($existing[$field]['foto_before'])) {
					$this->preparedNokPhotos[$field] = array_intersect_key($existing[$field], array_flip(array('foto_before', 'foto_before_sha256', 'foto_before_mime', 'foto_before_size')));
				} else { throw new RuntimeException('Foto Before wajib untuk part NOK: ' . $label . '.'); }
			} catch (Throwable $e) { $this->view->page_error[] = $e->getMessage(); $valid = false; }
		}
		return $valid;
	}

	private function cleanupNewPhotos()
	{
		foreach ($this->newPhotoPaths as $path) { if (is_file($path)) { @unlink($path); } }
		$this->newPhotoPaths = array();
	}

	private function cleanupDeletedPhotos(array $details)
	{
		foreach ($details as $detail) {
			$relative = ltrim((string)($detail['foto_before'] ?? ''), '/\\');
			$allowedPrefix = preg_quote(rtrim(UPLOAD_IMG_DIR, '/\\') . '/nok/', '#');
			if (!preg_match('#^' . $allowedPrefix . '[A-Za-z0-9/_-]+\.jpg$#', $relative)) { continue; }
			$path = ROOT . str_replace('/', DIRECTORY_SEPARATOR, $relative);
			if (is_file($path)) { @unlink($path); }
		}
	}

	/** Validasi status part dan detail abnormalitas dilakukan di server untuk semua mesin. */
	protected function hasValidPartAndNokInput(array $formdata, array $part_fields, $rec_id = null)
	{
		$valid = true;
		$detail_fields = array(
			'kendala_' => 'uraian kendala',
			'kategori_tag_' => 'kategori tag',
			'korelasi_tag_' => 'korelasi tag',
			'klasifikasi_tag_' => 'klasifikasi tag',
			'kategori_ketidaksesuaian_' => 'kategori ketidaksesuaian',
		);
		foreach ($part_fields as $field => $label) {
			$status = trim((string)($formdata[$field] ?? ''));
			if (!in_array($status, array('OK', 'NOK', 'ON_PROCESS_RED_TAG', 'N/A', 'Tidak Dilakukan'), true)) {
				$this->view->page_error[] = 'Status part ' . $label . ' tidak valid.';
				$valid = false;
				continue;
			}
			if ($status === 'ON_PROCESS_RED_TAG') {
				$mesinId = intval($formdata['mesin'] ?? 0);
				if (!$mesinId || !$this->isOnProcessEligible($mesinId, $field, $rec_id)) {
					$this->view->page_error[] = 'On Process RTWT Mesin tidak berlaku untuk part ' . $label . '.';
					$valid = false;
				}
				continue;
			}
			if ($status !== 'NOK') { continue; }
			foreach ($detail_fields as $prefix => $detail_label) {
				if (trim((string)($formdata[$prefix . $field] ?? '')) === '') {
					$this->view->page_error[] = ucfirst($detail_label) . ' wajib diisi untuk part NOK: ' . $label . '.';
					$valid = false;
				}
			}
			try { $this->nokMultiSelection($formdata, $field); }
			catch (RuntimeException $e) { $this->view->page_error[] = $e->getMessage() . ' Part: ' . $label . '.'; $valid = false; }
		}
		return $valid;
	}

	private function isOnProcessEligible($mesinId, $field, $recId = null)
	{
		if (!in_array($field, $this->part_fields(), true) || !$mesinId) { return false; }
		// Satu-satunya sumber kebenaran untuk opsi ini adalah lock Red Tag aktif
		// di RTWT. Riwayat NOK lokal tidak boleh membuat opsi On Process tetap
		// muncul setelah tiket RTWT sudah Closed atau Cancelled.
		$locks = $this->activeRtwtPartLocks((int)$mesinId);
		return in_array((string)$field, $locks['fields'] ?? array(), true);
	}

	private function activeRtwtPartLocks($mesinId)
	{
		$mesinId = intval($mesinId);
		if (!$mesinId) { return array('fields' => array(), 'tickets' => array()); }
		if (array_key_exists($mesinId, $this->rtwtActivePartFieldCache)) {
			return $this->rtwtActivePartFieldCache[$mesinId];
		}

		$this->rtwtActivePartFieldCache[$mesinId] = array('fields' => array(), 'tickets' => array());
		$baseUrl = defined('RTWT_API_URL') ? trim((string) RTWT_API_URL) : trim((string) getenv('RTWT_API_URL'));
		$token = defined('RTWT_API_TOKEN') ? trim((string) RTWT_API_TOKEN) : trim((string) getenv('RTWT_API_TOKEN'));
		if ($baseUrl === '' || $token === '') { return $this->rtwtActivePartFieldCache[$mesinId]; }

		$machine = $this->GetModel()->where('id', $mesinId)->getOne('mesin', array('nama_mesin'));
		$machineName = trim((string) ($machine['nama_mesin'] ?? ''));
		if ($machineName === '') { return $this->rtwtActivePartFieldCache[$mesinId]; }

		$endpoint = preg_replace('#/sync/?$#', '/form-am/active-parts', $baseUrl);
		if (!$endpoint || $endpoint === $baseUrl) { return $this->rtwtActivePartFieldCache[$mesinId]; }
		$url = $endpoint . '?' . http_build_query(array(
			'machine_key' => $this->machineKey,
			'machine_name' => $machineName,
		));

		list($body, $status) = $this->sendRtwtGetRequest($url, array(
			'Authorization: Bearer ' . $token,
			'X-RTWT-Token: ' . $token,
			'Accept: application/json',
		));
		if ($body === false || $status < 200 || $status >= 300) { return $this->rtwtActivePartFieldCache[$mesinId]; }

		$payload = json_decode((string) $body, true);
		$fields = is_array($payload['data']['fields'] ?? null) ? $payload['data']['fields'] : array();
		$partNames = is_array($payload['data']['part_names'] ?? null) ? $payload['data']['part_names'] : array();
		$locks = is_array($payload['data']['locks'] ?? null) ? $payload['data']['locks'] : array();
		$partNameLookup = array();
		foreach ($partNames as $partName) {
			$normalized = strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $partName)));
			if ($normalized !== '') { $partNameLookup[$normalized] = true; }
		}
		$tickets = array();
		foreach ($locks as $lock) {
			$field = trim((string)($lock['field'] ?? ''));
			$ticket = trim((string)($lock['ticket_number'] ?? ''));
			if ($field !== '' && $ticket !== '') { $tickets[$field] = $ticket; }
		}
		foreach ($this->parts as $field => $label) {
			$normalized = strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $label)));
			if ($normalized !== '' && isset($partNameLookup[$normalized])) {
				$fields[] = $field;
				if (!isset($tickets[$field])) {
					foreach ($locks as $lock) {
						$lockPart = strtolower(trim((string) preg_replace('/\s+/', ' ', (string)($lock['part_name'] ?? ''))));
						$ticket = trim((string)($lock['ticket_number'] ?? ''));
						if ($ticket !== '' && $lockPart === $normalized) { $tickets[$field] = $ticket; break; }
					}
				}
			}
		}
		$known = array_flip($this->part_fields());
		$fields = array_values(array_unique(array_filter(array_map('strval', $fields), function ($field) use ($known) {
			return isset($known[$field]);
		})));
		$this->rtwtActivePartFieldCache[$mesinId] = array('fields' => $fields, 'tickets' => $tickets);
		return $this->rtwtActivePartFieldCache[$mesinId];
	}
	function on_process_options()
	{
		$mesinId = intval($this->request->mesin ?? 0);
		$recId = intval($this->request->rec_id ?? 0);
		$shift = trim((string)($this->request->shift ?? ''));
		if (!$mesinId && $recId) {
			$db = $this->GetModel();
			$row = $db->where($this->idColumn(), $recId)->getOne($this->sqlTable(), array('mesin'));
			if ($row && !empty($row['mesin'])) {
				$mesinId = intval($row['mesin']);
			}
		}
		if (!$mesinId || !ACL::is_machine_allowed($this->machineKey, intval(get_active_user('user_role_id')), get_active_user('area'))) {
			http_response_code(403); return render_json(array('success' => false, 'fields' => array()));
		}
		$fields = array();
		foreach ($this->parts as $field => $label) { if ($this->isOnProcessEligible($mesinId, $field, $recId)) { $fields[] = $field; } }
		$rtwtLocks = $this->activeRtwtPartLocks($mesinId);
		$rtwtFields = $rtwtLocks['fields'];
		$rtwtTickets = $rtwtLocks['tickets'];
		$part_overrides = $recId ? $this->snapshotOverrides($recId) : $this->partMachineOverrides($mesinId);

		// Form add memakai request yang sama untuk memberi peringatan duplikasi
		// sebelum operator mengisi seluruh checklist. Validasi add() dan unique
		// index tetap menjadi pengaman utama terhadap submit bersamaan.
		$duplicate = null;
		if (!$recId) {
			$opDate = $this->operationalDate();
			if (in_array('shift', $this->extraFields, true)) {
				if (!in_array($shift, $this->getConfiguredShifts(), true)) {
					return render_json(array('success' => true, 'fields' => $fields, 'rtwt_fields' => $rtwtFields, 'rtwt_tickets' => $rtwtTickets, 'part_overrides' => $part_overrides, 'duplicate' => false, 'operational_date' => $opDate));
				}
			}
			// Ambil builder sesudah getConfiguredShifts(); PDODb memakai instance
			// bersama, sehingga kondisi query duplikasi tidak boleh bocor ke query
			// master_part yang dipakai untuk membaca konfigurasi shift.
			$db = $this->GetModel();
			$db->where('mesin', $mesinId)->where('operational_date', $opDate);
			if (in_array('shift', $this->extraFields, true)) { $db->where('shift', $shift); }
			$existing = $db->getOne($this->sqlTable(), array('created_at', 'user_create'));
			$duplicate = !empty($existing) ? array(
				'created_at' => (string)($existing['created_at'] ?? ''),
				'user_create' => (string)($existing['user_create'] ?? ''),
			) : false;
		}

		return render_json(array(
			'success' => true,
			'fields' => $fields,
			'rtwt_fields' => $rtwtFields,
			'rtwt_tickets' => $rtwtTickets,
			'part_overrides' => $part_overrides,
			'duplicate' => $duplicate,
			'operational_date' => $this->operationalDate(),
		));
	}

	private function nokHseCategories()
	{
		if ($this->nokHseCategoryCache === null) {
			$rows = $this->GetModel()->rawQuery('SELECT id, kategori FROM kategori WHERE korelasi_id = 2 ORDER BY id');
			$this->nokHseCategoryCache = array();
			foreach ($rows as $row) $this->nokHseCategoryCache[(int)$row['id']] = (string)$row['kategori'];
		}
		return $this->nokHseCategoryCache;
	}

	private function nokMultiSelection(array $formdata, $field): array
	{
		$correlations = json_decode((string)($formdata['korelasi_tags_' . $field] ?? ''), true);
		if (!is_array($correlations) || !$correlations) $correlations = [$formdata['korelasi_tag_' . $field] ?? null];
		$correlations = array_values(array_unique(array_map('intval', array_filter($correlations, 'is_numeric'))));
		$categories = json_decode((string)($formdata['kategori_ketidaksesuaian_ids_' . $field] ?? ''), true);
		if (!is_array($categories) || !$categories) $categories = [$formdata['kategori_ketidaksesuaian_' . $field] ?? null];
		$categories = array_values(array_unique(array_map('intval', array_filter($categories, 'is_numeric'))));
		if (!$correlations || array_diff($correlations, [1, 2, 3, 5])) throw new RuntimeException('Korelasi NOK tidak valid.');
		if (in_array(5, $correlations, true) && count($correlations) > 1) throw new RuntimeException('Korelasi lama None tidak dapat digabung dengan korelasi lain.');
		$categoryMap = [1 => [1, 2, 3, 4, 5], 2 => array_keys($this->nokHseCategories()), 3 => [8], 5 => [11]];
		if ($correlations === [3]) $categories = [8];
		elseif ($correlations === [5]) $categories = [11];
		else $categories = array_values(array_diff($categories, [8, 11]));
		$allowed = [];
		foreach ($correlations as $correlation) {
			if ($correlation === 3 || $correlation === 5) continue;
			$allowed = array_merge($allowed, $categoryMap[$correlation]);
			if (count(array_intersect($categories, $categoryMap[$correlation])) !== 1) throw new RuntimeException('Pilih tepat satu kategori ketidaksesuaian untuk setiap korelasi NOK.');
		}
		if (array_diff($categories, $allowed) && $correlations !== [3] && $correlations !== [5]) throw new RuntimeException('Kategori ketidaksesuaian tidak sesuai dengan korelasi NOK.');
		return [$correlations, $categories];
	}

	private function nokDetailData(array $formdata, $field, $rec_id, $mesin_id)
	{
		[$correlations, $categories] = $this->nokMultiSelection($formdata, $field);
		return array(
			'id_am' => $rec_id,
			'mesin' => $mesin_id,
			'nama_bagian' => $field,
			'kendala' => trim((string)$formdata['kendala_' . $field]),
			'kategori_tag' => trim((string)$formdata['kategori_tag_' . $field]),
			'korelasi_tag' => $correlations[0],
			'korelasi_tags' => json_encode($correlations),
			'klasifikasi_tag' => trim((string)$formdata['klasifikasi_tag_' . $field]),
			'kategori_ketidaksesuaian' => $categories[0] ?? null,
			'kategori_ketidaksesuaian_ids' => json_encode($categories),
			'created_at' => datetime_now(),
		) + ($this->preparedNokPhotos[$field] ?? array());
	}

	protected function isUnitDeactivated($mesin_id, $operational_date)
	{
		try {
			$db = $this->GetModel();
			$db->where('mesin_id', intval($mesin_id))->where('ended_at', null, 'IS');
			return $db->has('riwayat_status_mesin');
		} catch (Throwable $e) { error_log('Deactivation guard skipped: ' . $e->getMessage()); return false; }
	}

	function add($formdata = null)
	{
		$table = $this->machineKey; $sql = $this->sqlTable(); $idcol = $this->idColumn();
		if ($formdata) {
			$mapped_units = $this->mappedMachineUnits();
			if ($mapped_units !== null) {
				$allowed_machine_ids = array_map('intval', array_column($mapped_units, 'id'));
				if (!in_array(intval($formdata['mesin'] ?? 0), $allowed_machine_ids, true)) {
					$this->set_page_error('Unit mesin tidak valid untuk modul Form AM ini.');
					return $this->redirect($table . '/add');
				}
			}
			$deactivated_unit = isset($formdata['mesin']) && $this->isUnitDeactivated(intval($formdata['mesin']), $this->operationalDate());
			if ($deactivated_unit) { $this->set_page_error('Unit mesin sedang DEAKTIVASI. Pemeriksaan AM tidak dapat disimpan.'); return $this->redirect($table . '/add'); }
			if (isset($formdata['mesin'])) {
				$op_date = new DateTime($this->operationalDate());
				$sig = QrSignatureHelper::getSignatureForDate($this->machineKey, intval($formdata['mesin']), $op_date);
				if ($sig && (!empty($sig['operator_token']) || !empty($sig['spv_token']))) {
					$this->set_flash_msg('Form AM pada periode ini telah ditandatangani secara digital. Untuk melakukan pengisian data baru pada periode ini, batalkan TTD terlebih dahulu oleh penandatangan terkait.', 'warning');
					return $this->redirect($table . '/add');
				}
			}
			// Jalur khusus Mesin OFF oleh operator (tanpa isi checklist part)
			if (strtolower(trim((string)($formdata['machine_status'] ?? 'on'))) === 'off') {
				$mesin_id = intval($formdata['mesin'] ?? 0);
				$uses_shift = in_array('shift', $this->extraFields, true);
				$shift_val = $uses_shift ? ShiftWindow::normalize($formdata['shift'] ?? '') : '1';
				$off_reason = trim((string)($formdata['machine_off_reason'] ?? ''));
				$valid_shifts = $uses_shift ? $this->getConfiguredShifts() : array('1');
				if ($mesin_id <= 0) {
					$this->set_page_error('Pilih unit mesin dulu sebelum menyimpan status Mesin OFF.');
					return $this->redirect($table . '/add?mark_off=1');
				}
				if ($uses_shift && !in_array($shift_val, $valid_shifts, true)) {
					$this->set_page_error('Shift yang dipilih tidak valid untuk mesin ini.');
					return $this->redirect($table . '/add?mark_off=1');
				}
				if ($off_reason === '') {
					$this->set_page_error('Isi alasan singkat kenapa mesin OFF dulu ya.');
					$qs = 'mark_off=1&mesin=' . $mesin_id . ($uses_shift ? '&shift=' . rawurlencode($shift_val) : '');
					return $this->redirect($table . '/add?' . $qs);
				}
				$db = $this->GetModel();
				$now_ts = datetime_now();
				$op_today = $this->operationalDate($now_ts);
				$db->where('mesin', $mesin_id)->where('operational_date', $op_today);
				if ($uses_shift) { $db->where('shift', $shift_val); }
				if ($db->has($sql)) {
					$this->set_page_error($uses_shift ? 'Shift ini sudah ada datanya untuk hari ini.' : 'Form mesin ini sudah ada datanya untuk hari ini.');
					return $this->redirect($table . '/add');
				}
				$off_data = array(
					'mesin' => $mesin_id,
					'created_at' => $now_ts,
					'operational_date' => $op_today,
					'user_create' => USER_NAME,
					'created_by_user_id' => intval(USER_ID),
					'kendala' => ShiftWindow::composeOffRecord($off_reason),
					'approval' => 'Approved',
					'user_approve' => 'System',
					'tanggal_perubahan' => $now_ts,
				);
				if ($uses_shift) { $off_data['shift'] = $shift_val; }
				try {
					$db->startTransaction();
					$this->lockPeriodMutation($db, $mesin_id, $op_today);
					$locked_signature = QrSignatureHelper::getSignatureForDate($this->machineKey, $mesin_id, new DateTime($op_today));
					if ($locked_signature && (!empty($locked_signature['operator_token']) || !empty($locked_signature['spv_token']))) { throw new RuntimeException('Periode telah ditandatangani digital.'); }
					$rec_id = $this->rec_id = $db->insert($sql, $off_data);
					if (!$rec_id) { throw new RuntimeException('Gagal menyimpan status Mesin OFF.'); }
					if (!$db->commit()) { throw new RuntimeException('Gagal menyelesaikan transaksi status Mesin OFF.'); }
					$this->write_to_log('add', 'true');
					$shift_note = $uses_shift ? " (Shift {$shift_val})" : '';
					$this->set_flash_msg("Status Mesin OFF{$shift_note} untuk {$this->displayName} tersimpan.", 'success');
					return $this->redirect($this->fillUnitsInSequence ? $table . '/add?saved=' . intval($rec_id) : $table . '/view/' . $rec_id);
				} catch (Throwable $e) {
					$this->rollbackTransactionSafely($db, 'add off ' . $this->machineKey);
					error_log('add off ' . $this->machineKey . ' failed: ' . $e->getMessage());
					$this->set_page_error('Gagal menyimpan status Mesin OFF. Coba ulangi sebentar lagi.');
					return $this->redirect($table . '/add');
				}
			}
			$context_error = $this->addContextError($formdata);
			if ($context_error) {
				$this->view->page_error[] = $context_error;
				$this->set_page_error();
				$this->view->page_title = "Add New AM {$this->displayName}";
				return $this->render_view("$table/add.php", array('parts' => $this->partsForAdd($formdata)));
			}
			$db = $this->GetModel();
			$parts_for_add = $this->partsForAdd($formdata);
			$extra_fields_for_add = $this->extraFieldsForParts($parts_for_add);
			$fields = array_merge(array('mesin'), array_keys($parts_for_add), $extra_fields_for_add);
			$this->fields = $fields;
			$postdata = $this->format_request_data($formdata); $this->rules_array = array(); $this->sanitize_array = array();
			foreach ($fields as $field) { $this->rules_array[$field] = 'required'; $this->sanitize_array[$field] = 'sanitize_string'; }
			// extraFields (misal 'value_tekanan_angin' punya SIG) kolomnya numeric di DB --
			// tanpa validasi ini, isian kayak "5 bar" lolos ke query INSERT dan bikin
			// PDOException mentah (Error 500 generik) alih-alih pesan validasi yang jelas.
			// Koma diterima juga (kebiasaan penulisan desimal Indonesia, "1,5") lalu
			// dinormalisasi ke titik sebelum divalidasi/disimpan.
			foreach ($extra_fields_for_add as $ef) {
				if (isset($postdata[$ef]) && is_string($postdata[$ef])) { $postdata[$ef] = str_replace(',', '.', trim($postdata[$ef])); }
				$this->rules_array[$ef] = 'required|numeric';
			}
			$modeldata = $this->modeldata = $this->validate_form($postdata);
			$modeldata['created_at'] = datetime_now();
			$modeldata['operational_date'] = $this->operationalDate($modeldata['created_at']);
			$modeldata['user_create'] = USER_NAME;
			$modeldata['created_by_user_id'] = intval(USER_ID);
			// Catatan hanya berlaku untuk pengisian di luar jam shift; waktu server yang menentukan.
			if (!empty($formdata['machine_off']) && ShiftWindow::isOutside($formdata['shift'] ?? '1', $modeldata['created_at'], $modeldata['operational_date'])) {
				$modeldata['kendala'] = ShiftWindow::composeOffNote($formdata['machine_off_reason'] ?? '');
			}
			// Auto-approve kalau gak ada part yang NOK -- OK semua ATAU campuran
			// OK/"Tidak Dilakukan" (N/A) tetap auto-approve, cuma NOK yang bikin
			// masuk antrian review manual.
			$all_ok = true;
			foreach (array_keys($parts_for_add) as $pf) { if ((isset($modeldata[$pf]) ? $modeldata[$pf] : null) === 'NOK') { $all_ok = false; break; } }
			if ($all_ok) { $modeldata['approval'] = 'Approved'; $modeldata['user_approve'] = 'System'; $modeldata['tanggal_perubahan'] = datetime_now(); }
			// Mesin biasa hanya satu form per hari. Mesin shift tetap satu form per shift.
			$valid_parts = $this->hasValidPartAndNokInput($formdata, $parts_for_add);
			$valid_photos = $this->prepareNokPhotos($formdata, $parts_for_add);
			$is_duplicate = false;
			if ($this->validated() && $valid_parts && $valid_photos) {
				$db->where('mesin', $modeldata['mesin'])->where('operational_date', $modeldata['operational_date']);
				if (in_array('shift', $this->extraFields, true)) { $db->where('shift', $modeldata['shift']); }
				if ($db->has($sql)) {
					$is_duplicate = true;
					$this->view->page_error[] = in_array('shift', $this->extraFields, true) ? 'Shift ini sudah diisi untuk tanggal operasional tersebut.' : 'Form mesin ini sudah diisi untuk tanggal operasional tersebut.';
				}
			}
			if ($this->validated() && $valid_parts && $valid_photos && !$is_duplicate) {
				$snapshot_schema = $this->snapshotSchema();
				try {
					$db->startTransaction();
					$this->lockPeriodMutation($db, $modeldata['mesin'], $modeldata['operational_date']);
					$locked_signature = QrSignatureHelper::getSignatureForDate($this->machineKey, intval($modeldata['mesin']), new DateTime($modeldata['operational_date']));
					if ($locked_signature && (!empty($locked_signature['operator_token']) || !empty($locked_signature['spv_token']))) { throw new RuntimeException('Periode telah ditandatangani digital.'); }
					$rec_id = $this->rec_id = $db->insert($sql, $modeldata);
					if (!$rec_id) { throw new RuntimeException('Gagal menyimpan form AM.'); }
					foreach ($parts_for_add as $field => $label) {
						$kondisi_part = $formdata[$field] ?? ($modeldata[$field] ?? null);
						if ($kondisi_part === 'NOK') {
							if (!$db->insert($this->kendalaTable(), $this->nokDetailData($formdata, $field, $rec_id, $modeldata['mesin']))) { throw new RuntimeException('Gagal menyimpan detail kendala.'); }
						}
					}
					// PR-1: simpan snapshot metadata part saat submit -- mencegah perubahan
					// label/section/metode/standard master_part di kemudian hari mengubah
					// tampilan laporan lama. Dipanggil di dalam transaction yang sama.
					$this->savePartSnapshot($rec_id, $parts_for_add, $snapshot_schema, $modeldata['mesin'], $modeldata['shift'] ?? '1');
					if (!$db->commit()) { throw new RuntimeException('Gagal menyelesaikan transaksi form AM.'); }
					$this->write_to_log('add', 'true'); $this->set_flash_msg("Berhasil tambah AM {$this->displayName}", 'success');
					// Sync every NOK Red/White Tag to RTWT Mesin (fail-safe, non-blocking).
					$this->syncRedTagToRtwt($formdata, $parts_for_add, $modeldata, $rec_id);
					return $this->redirect($this->fillUnitsInSequence ? $table . '/add?saved=' . intval($rec_id) : $table . '/view/' . $rec_id);
				} catch (Throwable $e) {
					$this->cleanupNewPhotos();
					$this->rollbackTransactionSafely($db, 'add ' . $this->machineKey);
					error_log('add ' . $this->machineKey . ' failed: ' . $e->getMessage() . ' | SQL Error: ' . ($db->getLastError() ?: 'none'));
					$raw_err = ($db->getLastError() ?: '') . ' ' . $e->getMessage();
					if (strpos($raw_err, '23505') !== false || stripos($raw_err, 'unique') !== false || stripos($raw_err, 'duplicate') !== false) {
						$this->set_page_error(in_array('shift', $this->extraFields, true)
							? 'Shift ini sudah diisi untuk tanggal operasional tersebut.'
							: 'Form mesin ini sudah diisi untuk tanggal operasional tersebut.');
					} else {
						$this->set_page_error('Gagal menyimpan form AM. Silakan coba kembali atau hubungi administrator.');
					}
				}
			}
		}
		// Tidak ada transaksi berhasil (validasi/duplikat gagal): jangan sisakan file orphan.
		if (!empty($this->newPhotoPaths)) { $this->cleanupNewPhotos(); }
		if ($formdata) { $this->view->inspection_unit_id = intval($formdata['mesin'] ?? 0); }
		if (!$formdata) {
			if ($this->renderAddPreflightIfNeeded()) { return; }
		}
		$today = $this->operationalDate();
		$deactive_units = $this->GetModel()->rawQuery("
			SELECT r.mesin_id, m.nama_mesin, r.reason, r.started_at, r.notes, r.action_by_username
			FROM riwayat_status_mesin r
			JOIN mesin m ON m.id = r.mesin_id
			WHERE r.ended_at IS NULL AND ?::text IS NOT NULL AND ?::text IS NOT NULL
		", array($today . ' 23:59:59', $today . ' 00:00:00'));

		$deactive_map = array();
		foreach ($deactive_units as $du) {
			$deactive_map[intval($du['mesin_id'])] = array(
				'mesin_id' => intval($du['mesin_id']),
				'nama_mesin' => $du['nama_mesin'],
				'reason' => $du['reason'],
				'notes' => $du['notes'],
				'started_at' => $du['started_at'],
				'action_by_username' => $du['action_by_username']
			);
		}
		$op_date = new DateTime($today);
		$m_month = intval($op_date->format('n'));
		$m_year = intval($op_date->format('Y'));
		$m_period = intval($op_date->format('j')) <= 16 ? 1 : 2;
		$signed_units = array();
		try {
			$signed_rows = $this->GetModel()->rawQuery("
				SELECT s.mesin_id, m.nama_mesin, s.periode, s.status, s.operator_signed_at, s.spv_signed_at, s.operator_token, s.spv_token
				FROM am_period_signatures s
				JOIN mesin m ON m.id = s.mesin_id
				WHERE s.mesin_slug = ? AND s.bulan = ? AND s.tahun = ? AND s.periode IN (?, ?)
				  AND (s.operator_token IS NOT NULL OR s.spv_token IS NOT NULL)
			", array($this->machineKey, $m_month, $m_year, $m_period, CheckSheetPeriod::forDay((int)$op_date->format('j'))));
			if (!empty($signed_rows)) {
				foreach ($signed_rows as $sr) {
					$signed_units[intval($sr['mesin_id'])] = array(
						'mesin_id' => intval($sr['mesin_id']),
						'nama_mesin' => $sr['nama_mesin'],
						'status' => $sr['status'],
						'operator_signed_at' => $sr['operator_signed_at'],
						'spv_signed_at' => $sr['spv_signed_at'],
						'is_operator_signed' => !empty($sr['operator_token']),
						'is_spv_signed' => !empty($sr['spv_token']),
						'periode' => (int)$sr['periode'],
						'bulan' => $m_month,
						'tahun' => $m_year,
					);
				}
			}
		} catch (Throwable $e) {
			error_log('Error querying signed_units: ' . $e->getMessage());
		}
		$this->view->signed_units = $signed_units;
		$this->view->deactivated_units = $deactive_map;
		try {
			$calendarRow = $this->GetModel()->where('operational_date', $today)->getOne('operational_calendar');
			$flags = OperationalCalendar::flags($today, $today, $calendarRow ? array($calendarRow) : array());
			$this->view->operational_day_flag = $flags[$today] ?? null;
		} catch (Throwable $e) { $this->view->operational_day_flag = null; }
		$is_overtime_today = !empty($this->view->operational_day_flag);
		$off_shift = ShiftWindow::normalize($formdata['shift'] ?? ($this->request->shift ?? '1'));
		$this->view->off_schedule = ShiftWindow::isOutside($off_shift, datetime_now(), $today, $is_overtime_today) ? array(
			'shift' => $off_shift,
			'window' => ShiftWindow::label($off_shift, $today, $is_overtime_today),
			'overtime' => $is_overtime_today,
			'checked' => !empty($formdata['machine_off']),
			'reason' => is_string($formdata['machine_off_reason'] ?? null) ? $formdata['machine_off_reason'] : '',
		) : null;
		$this->view->operator_off_enabled = true;
		$this->view->mark_off_default = !empty($this->request->mark_off);
		$this->view->page_title = "Add New AM {$this->displayName}";
		return $this->render_view("$table/add.php", array('parts' => $this->partsForAdd(), 'deactivated_units' => $deactive_map, 'signed_units' => $signed_units));
	}

	function view($rec_id = null, $value = null)
	{
		$table = $this->machineKey; $sql = $this->sqlTable(); $idcol = $this->idColumn();
		$db = $this->GetModel(); $this->rec_id = $rec_id;
		$fields = array_merge(array("$sql.$idcol", "$sql.mesin", 'mesin.nama_mesin AS nm_mesin', "$sql.created_at", "$sql.user_create", "$sql.created_by_user_id", "$sql.user_approve", "$sql.approval", "$sql.tanggal_perubahan", "$sql.user_perubah", "$sql.updated_at", "$sql.perubahan", "$sql.kendala"), array_map(function ($p) use ($sql) { return "$sql.$p"; }, array_merge($this->historicalPartFields(), $this->extraFields)));
		try {
		if ($value) { $db->where($rec_id, urldecode($value)); } else { $db->where("$sql.$idcol", urldecode($rec_id)); }
		$record = $db->join('mesin', "$sql.mesin = mesin.id", 'LEFT')->getOne($sql, $fields);
		if ($record) {
			$details = $db->rawQuery("SELECT k.*, t1.kategori_tag AS teks_kategori, COALESCE((SELECT string_agg(c.nama, ', ' ORDER BY x.ord) FROM jsonb_array_elements_text(COALESCE(k.korelasi_tags, '[]'::jsonb)) WITH ORDINALITY AS x(id, ord) JOIN korelasi c ON c.id = x.id::integer), t2.nama) AS teks_korelasi, t3.nama AS teks_klasifikasi, COALESCE((SELECT string_agg(c.kategori, ', ' ORDER BY x.ord) FROM jsonb_array_elements_text(COALESCE(k.kategori_ketidaksesuaian_ids, '[]'::jsonb)) WITH ORDINALITY AS x(id, ord) JOIN kategori c ON c.id = x.id::integer), t4.kategori) AS teks_ketidaksesuaian FROM {$this->kendalaTable()} k LEFT JOIN tag t1 ON k.kategori_tag=t1.id LEFT JOIN korelasi t2 ON k.korelasi_tag=t2.id LEFT JOIN klasifikasi t3 ON k.klasifikasi_tag=t3.id LEFT JOIN kategori t4 ON k.kategori_ketidaksesuaian=t4.id WHERE k.id_am=?", array($record[$idcol]));
			$record['abnormalitas'] = array(); foreach ($details as $detail) { $record['abnormalitas'][$detail['nama_bagian']] = $detail; }
		} else { $this->set_page_error($db->getLastError() ?: 'No record found'); }
		if (!$record) { $record = array(); }
		$record['parts'] = !empty($record) ? $this->partsForRecord($record['operational_date'] ?? $this->operationalDate($record['created_at'] ?? null), $record['created_at'] ?? null, $record[$idcol] ?? null) : $this->parts;
		$this->view->page_title = "View AM {$this->displayName}"; $this->set_report_props("View AM {$this->displayName}");
			return $this->render_view("$table/view.php", $record);
		} catch (\PDOException $e) {
			if ($this->retryTransientSchemaRead($e, 'view ' . $this->machineKey)) { return $this->view($rec_id, $value); }
			throw $e;
		}
	}

	/** Cetak check sheet mingguan; key 1/2 tetap membaca arsip setengah bulan. */
	function period_report()
	{
		$request = $this->request;
		$year = intval($request->year ?? date('Y'));
		$month = intval($request->month ?? date('n'));
		$period = intval($request->period ?? 11);
		$mesin = intval($request->mesin ?? 0);
		if ($year < 2020 || $year > 2100 || $month < 1 || $month > 12 || !CheckSheetPeriod::isValid($period) || !$mesin) {
			$this->view->page_title = 'Cetak Check Sheet ' . $this->displayName;
			return $this->render_view('machine_period_report.php', array('selection_only' => true, 'machine_key' => $this->machineKey, 'display_name' => $this->displayName));
		}
		list($start_day, $end_day) = CheckSheetPeriod::bounds($year, $month, $period);
		$start = sprintf('%04d-%02d-%02d', $year, $month, $start_day);
		$end = sprintf('%04d-%02d-%02d', $year, $month, $end_day);
		$db = $this->GetModel(); $sql = $this->sqlTable(); $idcol = $this->idColumn();
		// Satu form dapat direvisi berkali-kali. Baca versi paling lama lebih dulu agar
		// assignment keyed di bawah selalu menyisakan kondisi terakhir sebagai current truth.
		$rows = $db->where('mesin', $mesin)->where('operational_date', $start, '>=')->where('operational_date', $end, '<=')->orderBy('operational_date', 'ASC')->orderBy('COALESCE(updated_at, created_at)', 'ASC')->get($sql);
		$machine = $db->where('id', $mesin)->getOne('mesin', array('nama_mesin'));
		$checks = array(); $all_approved = !empty($rows); $machine_off_notes = array(); $operator_off_shifts = array();
		foreach ($rows as $row) {
			$day = intval((new DateTime($row['operational_date']))->format('j'));
			$norm_shift = ShiftWindow::normalize($row['shift'] ?? '1');
			$is_pure_off = ShiftWindow::isOffRecord($row);
			if ($is_pure_off) {
				$operator_off_shifts[$day][$norm_shift] = true;
			} else {
				$off_note = ShiftWindow::offNote($row);
				if ($off_note !== '') {
					$machine_off_notes[] = array('date' => $row['operational_date'], 'shift' => $norm_shift,
						'created_at' => $row['created_at'] ?? null, 'user_create' => $row['user_create'] ?? '-', 'note' => $off_note);
				}
			}
			if (($row['approval'] ?? null) !== 'Approved') { $all_approved = false; }
			foreach ($this->partsForRecord($row['operational_date'], $row['created_at'] ?? null, $row[$idcol] ?? null) as $field => $label) {
				if (!empty($row[$field])) {
					$shift_key = trim((string)($row['shift'] ?? ''));
					$shift_key = $shift_key === '' ? '__default__' : $shift_key;
					$checks[$field][$day][$shift_key] = $row[$field];
				}
			}
		}
		$part_details = $this->partDetailsForRows($rows, $start);
		list($report_parts, $display_checks) = $this->periodReportDisplay($rows, $start, $end);

		// Ambil riwayat status deaktivasi unit ini pada rentang periode
		$deactivation_rows = $db->where('mesin_id', $mesin)
			->where('started_at', $end . ' 23:59:59', '<=')
			->where('(ended_at IS NULL OR ended_at >= ?)', array($start . ' 00:00:00'))
			->orderBy('started_at', 'ASC')
			->get('riwayat_status_mesin');

		$today_str = $this->operationalDate();
		$deactivated_days = array();
		for ($d_num = $start_day; $d_num <= $end_day; $d_num++) {
			$day_str = sprintf('%04d-%02d-%02d', $year, $month, $d_num);
			foreach ($deactivation_rows as $dr) {
				$s_date = substr($dr['started_at'], 0, 10);
				// Aturan kuning:
				// - ended_at NULL (masih deaktif): kuning hanya untuk hari yang SUDAH LEWAT
				//   atau HARI INI. Hari besok/future tetap putih karena belum pasti masih down.
				//   Besoknya, jika masih deaktif, baru otomatis kuning.
				// - ended_at ada: kuning jika deaktivasi melewati tengah malam hari itu
				//   (artinya masih down di akhir hari). Jika mulai dan selesai hari yang sama, tetap putih.
				$still_active_at_end_of_day = empty($dr['ended_at'])
					? ($day_str >= $s_date && $day_str <= $today_str) // sudah lewat/hari ini & masih aktif
					: ($day_str >= $s_date && substr($dr['ended_at'], 0, 10) > $day_str); // berakhir setelah hari ini
				if ($still_active_at_end_of_day) {
					$deactivated_days[$d_num] = $dr;
					break;
				}
			}
		}


		// Paraf pelaksana harian selalu milik pengisi Shift 1. Perubahan pada
		// Shift 2/3 maupun revisi record tidak boleh mengganti paraf tersebut.
		// Record lama tanpa nilai shift diperlakukan sebagai Shift 1.
		$daily_paraf = array();
		$daily_operators = array();
		$daily_operator_times = array();
		$operator_names = array();
		foreach ($rows as $row) {
			$day = intval((new DateTime($row['operational_date']))->format('j'));
			$shift = trim((string)($row['shift'] ?? '1')) ?: '1';
			$active_user = trim((string)($row['user_create'] ?? ''));
			if ($shift === '1' && $active_user !== '' && !isset($daily_operators[$day])) {
				$daily_operators[$day] = $active_user;
				$daily_operator_times[$day] = $row['created_at'] ?? null;
				$operator_names[] = $active_user;
			}
		}
		// Untuk hari deaktivasi Admin/SPV yang belum ada pengisi harian, pakai paraf Admin/SPV yang menonaktifkan.
		foreach ($deactivated_days as $day => $dr) {
			if (!isset($daily_operators[$day])) {
				$admin_user = trim((string)($dr['action_by_username'] ?? ''));
				if ($admin_user !== '') {
					$daily_operators[$day] = $admin_user;
					$daily_operator_times[$day] = $dr['started_at'] ?? null;
					$operator_names[] = $admin_user;
				}
			}
		}
		$holiday_days = array();
		try {
			$holiday_rows = $db->where('operational_date', $start, '>=')->where('operational_date', $end, '<=')->get('operational_calendar');
			$calendarSignature = QrSignatureHelper::getPeriodSignature($this->machineKey, $mesin, $month, $year, $period);
			foreach (OperationalCalendar::flags($start, $end, $holiday_rows ?: array(), OperationalCalendar::automaticAllowed($calendarSignature)) as $holiday) {
				$holiday_days[intval((new DateTime($holiday['operational_date']))->format('j'))] = $holiday;
			}
		} catch (Throwable $e) { $holiday_days = array(); }

		$operator_profiles = array();
		if (!empty($operator_names)) {
			$unique_ops = array_values(array_unique($operator_names));
			$placeholders = implode(',', array_fill(0, count($unique_ops), '?'));
			$user_records = $db->rawQuery("SELECT id_user, username, nama, paraf_image, user_initials FROM users WHERE username IN ($placeholders) OR nama IN ($placeholders)", array_merge($unique_ops, $unique_ops));
			foreach ($user_records as $ur) {
				$operator_profiles[$ur['username']] = $ur;
				$operator_profiles[$ur['nama']] = $ur;
			}
		}

		foreach ($daily_operators as $day => $op_identifier) {
			$prof = $operator_profiles[$op_identifier] ?? null;
			$valid_paraf = $prof && is_valid_base64_png_data_uri($prof['paraf_image'] ?? null);
			$fallback = trim((string)($prof['nama'] ?? $op_identifier));
			$full_name = trim((string)($prof['nama'] ?? $op_identifier));
			$nik = trim((string)($prof['username'] ?? $op_identifier));

			$submitted = !empty($daily_operator_times[$day]) ? new DateTime($daily_operator_times[$day], new DateTimeZone('Asia/Jakarta')) : null;
			if ($submitted) $submitted->setTimezone(new DateTimeZone('Asia/Jakarta'));
			$daily_paraf[$day] = array(
				'user_create' => $op_identifier,
				'full_name' => $full_name,
				'submitted_date' => $submitted ? $submitted->format('d/m/y') : '',
				'submitted_time' => $submitted ? $submitted->format('H:i') : '',
				'paraf_image' => $valid_paraf ? $prof['paraf_image'] : null,
				'user_initials' => $fallback,
				'tooltip' => $full_name . ' | NIK: ' . $nik
			);
		}

		// Hitung hash dokumen & ambil data tanda tangan digital periode
		$doc_hash = QrSignatureHelper::computeDocumentHash($this->machineKey, $mesin, $month, $year, $period, $checks);
		$signature = QrSignatureHelper::getPeriodSignature($this->machineKey, $mesin, $month, $year, $period);

		$operator_qr = null;
		if ($signature && !empty($signature['operator_token'])) {
			$operator_qr = QrSignatureHelper::generateQrBase64(SITE_ADDR . 'verify/signature/' . $signature['operator_token']);
		}

		$spv_qr = null;
		if ($signature && !empty($signature['spv_token'])) {
			$spv_qr = QrSignatureHelper::generateQrBase64(SITE_ADDR . 'verify/signature/' . $signature['spv_token']);
		}

		$current_user_role = intval(get_active_user('user_role_id'));
		$can_sign_operator = $current_user_role === 5; // Hanya role Operator (Role 5), Staff (Role 4) tidak bisa TTD
		$can_sign_spv = $current_user_role === 3; // Supervisor only
		$can_cancel_own_operator = !empty($signature['operator_token'])
			&& empty($signature['spv_token'])
			&& intval($signature['operator_id'] ?? 0) === intval(USER_ID);
		$can_cancel_own_spv = !empty($signature['spv_token'])
			&& intval($signature['spv_id'] ?? 0) === intval(USER_ID);

		$data = array(
			'selection_only' => false,
			'machine_key' => $this->machineKey,
			'display_name' => $this->displayName,
			'machine_name' => $machine['nama_mesin'] ?? '-',
			'mesin_id' => $mesin,
			'year' => $year,
			'month' => $month,
			'period' => $period,
			'start_day' => $start_day,
			'end_day' => $end_day,
			'parts' => $this->partsForRows($rows, $start),
			'part_details' => $part_details,
			'checks' => $checks,
			'report_parts' => $report_parts,
			'display_checks' => $display_checks,
			'deactivated_days' => $deactivated_days,
			'operator_off_shifts' => $operator_off_shifts,
			'holiday_days' => $holiday_days,
			'deactivation_records' => $deactivation_rows,
			'machine_off_notes' => $machine_off_notes,
			'is_empty' => empty($rows),
			'daily_paraf' => $daily_paraf,
			'doc_hash' => $doc_hash,
			'period_signature' => $signature,
			'operator_qr' => $operator_qr,
			'spv_qr' => $spv_qr,
			'can_sign_operator' => $can_sign_operator,
			'can_sign_spv' => $can_sign_spv,
			'can_cancel_own_operator' => $can_cancel_own_operator,
			'can_cancel_own_spv' => $can_cancel_own_spv
		);
		$data['all_approved'] = $all_approved;
		$this->view->page_title = 'Check Sheet ' . $this->displayName;
		$this->set_report_props('Check-Sheet-' . $this->machineKey . '-' . $year . '-' . $month . '-' . CheckSheetPeriod::label($year, $month, $period), 'landscape');
		$this->view->report_layout = 'check_sheet_layout.php';
		return $this->render_view('machine_period_report.php', $data);
	}

	/** Satu layar report harian yang menggabungkan semua submit shift pada operational_date yang sama. */
	function daily_report()
	{
		$mesin = intval($this->request->mesin ?? 0); $date = trim((string)($this->request->date ?? ''));
		if (!$mesin || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { return $this->redirect($this->machineKey); }
		// Hitung sebelum query laporan dibuat: PDODb memakai query builder yang
		try {
		// sama, sehingga filter mesin/tanggal tidak boleh terbawa ke master_part.
		$has_shift_history = $this->machineHasShiftHistory();
		$db = $this->GetModel(); $sql = $this->sqlTable(); $idcol = $this->idColumn();
		$db->where('mesin', $mesin)->where('operational_date', $date);
		if ($has_shift_history) {
			$db->orderBy("COALESCE(NULLIF(shift, ''), '1')", 'ASC');
		}
		$rows = $db->orderBy('created_at', 'ASC')->get($sql);
		$machine = $db->where('id', $mesin)->getOne('mesin', array('nama_mesin'));
		$this->view->page_title = 'Report Harian ' . $this->displayName;
			return $this->render_view('machine_daily_report.php', array('display_name' => $this->displayName, 'machine_key' => $this->machineKey, 'machine_name' => $machine['nama_mesin'] ?? '-', 'operational_date' => $date, 'rows' => $rows, 'parts' => $this->partsForRows($rows, $date), 'part_shift_schedules' => $this->partShiftSchedulesForRows($rows, $date), 'id_column' => $idcol));
		} catch (\PDOException $e) {
			if ($this->retryTransientSchemaRead($e, 'daily_report ' . $this->machineKey)) { return $this->daily_report(); }
			throw $e;
		}
	}

	/** Approval manual oleh Administrator, Manager, atau Supervisor sesuai URS. */
	private function updateApprovalSafely($rec_id, $approval)
	{
		if (!in_array(intval(get_active_user('user_role_id')), array(1, 2, 3), true)) {
			return array('success' => false, 'status' => 403, 'message' => 'Hanya Administrator, Manager, atau Supervisor yang dapat melakukan approval manual.');
		}
		$approval = trim((string)$approval);
		if (!in_array($approval, array('Approved', 'Not Approved'), true)) {
			return array('success' => false, 'status' => 422, 'message' => 'Status approval tidak valid.');
		}
		$db = $this->GetModel(); $sql = $this->sqlTable(); $idcol = $this->idColumn();
		try {
			$db->startTransaction();
			$current = $db->rawQueryOne("SELECT approval, user_approve, tanggal_perubahan FROM {$sql} WHERE {$idcol} = ? FOR UPDATE", array(intval($rec_id)));
			if (!$current) {
				$this->rollbackTransactionSafely($db, 'approval record missing');
				return array('success' => false, 'status' => 404, 'message' => 'Checklist tidak ditemukan atau sudah tidak tersedia.');
			}
			if (($current['approval'] ?? null) === 'Approved') {
				$this->rollbackTransactionSafely($db, 'approval already final');
				$approved_by = trim((string)($current['user_approve'] ?? '')) ?: 'Supervisor lain';
				return array('success' => false, 'status' => 409, 'message' => "Checklist sudah disetujui oleh {$approved_by}; data tidak ditimpa.");
			}
			$now = datetime_now();
			$db->where($idcol, intval($rec_id));
			if (!$db->update($sql, array('approval' => $approval, 'user_approve' => USER_NAME, 'tanggal_perubahan' => $now, 'updated_at' => $now)) || !$db->getRowCount()) {
				throw new RuntimeException($db->getLastError() ?: 'Tidak ada record approval yang diperbarui.');
			}
			if (!$db->commit()) { throw new RuntimeException('Commit approval gagal.'); }
			return array('success' => true, 'status' => 200, 'message' => 'Approval berhasil diperbarui.');
		} catch (Throwable $e) {
			$this->rollbackTransactionSafely($db, 'approval ' . $this->machineKey);
			error_log('Approval ' . $this->machineKey . ' failed: ' . $e->getMessage());
			return array('success' => false, 'status' => 500, 'message' => 'Approval gagal disimpan. Silakan muat ulang dan coba kembali.');
		}
	}

	function edit($rec_id = null, $formdata = null)
	{
		$table = $this->machineKey; $sql = $this->sqlTable(); $idcol = $this->idColumn();
		$db = $this->GetModel(); $this->rec_id = $rec_id;
		if ($formdata) {
			$this->fields = array('approval'); $postdata = $this->format_request_data($formdata);
			$this->rules_array = array('approval' => 'required'); $this->sanitize_array = array('approval' => 'sanitize_string');
			$modeldata = $this->validate_form($postdata);
			if ($this->validated()) {
				$result = $this->updateApprovalSafely($rec_id, $modeldata['approval'] ?? null);
				if ($result['success']) { $this->write_to_log('edit', 'true'); $this->set_flash_msg($result['message'], 'success'); }
				else { $this->set_flash_msg($result['message'], ($result['status'] ?? 500) === 403 ? 'danger' : 'warning'); }
				$return_target = (string)($_SESSION['am_approval_return'] ?? '');
				unset($_SESSION['am_approval_return']);
				if ($return_target !== '' && preg_match('#^approval(?:\?[A-Za-z0-9_=&%\-\.+]*)?$#', $return_target)) {
					return $this->redirect($return_target);
				}
				return $this->redirect($table);
			}
		} else {
			$req_return = trim((string)($this->request->return ?? ''));
			if ($req_return !== '' && preg_match('#^approval(?:\?[A-Za-z0-9_=&%\-\.+]*)?$#', $req_return)) {
				$_SESSION['am_approval_return'] = $req_return;
			} else {
				unset($_SESSION['am_approval_return']);
			}
		}
		$db->where("$sql.$idcol", $rec_id); $data = $db->getOne($sql, array($idcol, 'approval'));
		if (!$data) { $this->set_page_error('No record found'); }
		$this->view->page_title = "Approve AM {$this->displayName}"; return $this->render_view("$table/edit.php", $data);
	}

	/** Operator pembuat record edit ulang isian datanya sendiri (terpisah dari flow approval di edit()). */
	function edit_data($rec_id = null, $formdata = null)
	{
		$table = $this->machineKey; $sql = $this->sqlTable(); $idcol = $this->idColumn();
		$db = $this->GetModel(); $this->rec_id = $rec_id;
		$db->where($idcol, $rec_id);
		$existing_record = $db->getOne($sql);
		if (!$existing_record) {
			$this->set_page_error($db->getLastError() ?: 'Data form AM tidak ditemukan.');
			return $this->redirect($table);
		}
		$parts_for_edit = $this->editablePartsForRecord($existing_record);
		$existing_abnormalities = array();
		foreach ($db->where('id_am', $rec_id)->get($this->kendalaTable()) as $detail) {
			$existing_abnormalities[(string)$detail['nama_bagian']] = $detail;
		}

		//URS 3.1: Manager/Supervisor/Staff-Operator cuma boleh edit_data submission sendiri; Administrator bebas.
		$is_owner = intval($existing_record['created_by_user_id'] ?? 0) === intval(USER_ID);
		if (!$is_owner && intval(get_active_user('user_role_id')) !== 1) {
			http_response_code(403);
			return $this->render_view('errors/forbidden.php', null, 'info_layout.php');
		}

		$op_date = new DateTime($existing_record['operational_date']);
		$sig = QrSignatureHelper::getSignatureForDate($this->machineKey, intval($existing_record['mesin']), $op_date);
		if ($sig && (!empty($sig['operator_token']) || !empty($sig['spv_token']))) {
			$this->set_flash_msg('Form AM pada periode ini telah ditandatangani secara digital. Untuk melakukan revisi data, batalkan TTD terlebih dahulu oleh penandatangan terkait.', 'warning');
			return $this->redirect($table . '/view/' . $rec_id);
		}

		if ($formdata) {
			$formdata['mesin'] = $formdata['mesin'] ?? $existing_record['mesin'];
			$part_overrides = $this->snapshotOverrides($rec_id);
			foreach ($part_overrides as $field => $override) {
				if (isset($parts_for_edit[$field]) && empty($override['is_applicable'])) { $formdata[$field] = 'N/A'; }
			}
			$postdata = $this->format_request_data($formdata);
			$extra_fields_for_edit = $this->extraFieldsForParts($parts_for_edit);
			$this->fields = array_merge(array('perubahan'), array_keys($parts_for_edit), $extra_fields_for_edit);
			$this->rules_array = array('perubahan' => 'required');
			$this->sanitize_array = array('perubahan' => 'sanitize_string');
			foreach (array_merge(array_keys($parts_for_edit), $extra_fields_for_edit) as $field) { $this->sanitize_array[$field] = 'sanitize_string'; }
			// Edit Data tidak selalu menampilkan extra field (contohnya shift). Pertahankan nilai
			// yang tersimpan agar validasi required tidak gagal dan kolom lama tidak tertimpa.
			foreach ($extra_fields_for_edit as $ef) {
				if (!isset($postdata[$ef]) && isset($existing_record[$ef])) { $postdata[$ef] = $existing_record[$ef]; }
			}
			// Lihat catatan sama di add(): extraFields kolomnya numeric di DB, jadi
			// perlu divalidasi + koma dinormalisasi ke titik di sini juga.
			foreach ($extra_fields_for_edit as $ef) {
				if (isset($postdata[$ef]) && is_string($postdata[$ef])) { $postdata[$ef] = str_replace(',', '.', trim($postdata[$ef])); }
				$this->rules_array[$ef] = 'required|numeric';
			}
			$modeldata = $this->modeldata = $this->validate_form($postdata);
			$modeldata['updated_at'] = datetime_now(); $modeldata['user_perubah'] = USER_NAME;
			$was_off_record = ShiftWindow::isOffRecord($existing_record);
			if ($was_off_record) {
				$modeldata['kendala'] = null;
			}
			//Re-evaluate approval abis data dikoreksi -- jangan biarin status approval
			//lama nyangkut gitu aja. Gak ada part NOK lagi (OK semua atau campuran
			//OK/"Tidak Dilakukan") -> auto-approve lagi (sama persis kayak submission
			//baru). Ada yang jadi NOK -> approval di-reset ke "belum di-approve"
			//(BUKAN langsung "Not Approved"), balik masuk antrian review manual
			//supervisor/manager -- konsisten sama alur submission NOK baru.
			$all_ok = true;
			foreach ($this->part_fields() as $pf) { if ((isset($modeldata[$pf]) ? $modeldata[$pf] : null) === 'NOK') { $all_ok = false; break; } }
			if ($all_ok) {
				$modeldata['approval'] = 'Approved'; $modeldata['user_approve'] = 'System'; $modeldata['tanggal_perubahan'] = datetime_now();
			} else {
				$modeldata['approval'] = null; $modeldata['user_approve'] = null; $modeldata['tanggal_perubahan'] = null;
			}
			$valid_parts = $this->hasValidPartAndNokInput($formdata, $parts_for_edit, $rec_id);
			$valid_photos = $this->prepareNokPhotos($formdata, $parts_for_edit, $existing_abnormalities);
			if ($this->validated() && $valid_parts && $valid_photos) {
				try {
					$db->startTransaction();
					$this->lockPeriodMutation($db, $existing_record['mesin'], $existing_record['operational_date']);
					$locked_signature = QrSignatureHelper::getSignatureForDate($this->machineKey, intval($existing_record['mesin']), new DateTime($existing_record['operational_date']));
					if ($locked_signature && (!empty($locked_signature['operator_token']) || !empty($locked_signature['spv_token']))) { throw new RuntimeException('Periode telah ditandatangani digital.'); }
					$db->where($idcol, $rec_id);
					$bool = $db->update($sql, $modeldata);
					if (!$bool) { throw new RuntimeException('Gagal memperbarui form AM.'); }
					if (!empty($was_off_record)) {
						$this->savePartSnapshot($rec_id, $parts_for_edit, $this->snapshotSchema(), $existing_record['mesin'], $existing_record['shift'] ?? '1');
					}
					$db->where($idcol, $rec_id);
					$row = $db->getOne($sql, 'mesin');
					if (!$row) { throw new RuntimeException('Record AM tidak ditemukan.'); }
					$mesin_id = $row['mesin'];
					// Field mesin tidak ikut divalidasi pada form edit karena nilainya
					// berasal dari record yang sudah ada. Masukkan kembali agar sync RTWT
					// dapat me-resolve nama mesin, sama seperti jalur submit baru.
					$modeldata['mesin'] = $mesin_id;
					$db->where('id_am', $rec_id);
					$deleted = $db->delete($this->kendalaTable());
					if ($deleted === false && $db->getLastError()) {
						throw new RuntimeException('Gagal menghapus detail kendala lama: ' . $db->getLastError());
					}
					foreach ($parts_for_edit as $field => $label) {
						$kondisi_part = $formdata[$field] ?? ($modeldata[$field] ?? null);
						if ($kondisi_part === 'NOK') {
							if (!$db->insert($this->kendalaTable(), $this->nokDetailData($formdata, $field, $rec_id, $mesin_id))) { throw new RuntimeException('Gagal menyimpan detail kendala.'); }
						}
					}
					if (!$db->commit()) { throw new RuntimeException('Gagal menyelesaikan transaksi form AM.'); }
					// Rekonsiliasi part yang tidak lagi NOK, lalu kirim snapshot NOK terbaru.
                    $activeNokFields = array();
                    foreach ($parts_for_edit as $field => $label) {
                        if (($formdata[$field] ?? ($modeldata[$field] ?? null)) === 'NOK') {
                            $activeNokFields[] = $field;
                        }
                    }
                    $revisionNote = trim((string) ($formdata['perubahan'] ?? ''));
                    $cancelReason = $revisionNote !== ''
                        ? 'Part tidak lagi NOK setelah revisi Form AM. Catatan revisi: ' . $revisionNote
                        : 'Part tidak lagi NOK setelah revisi Form AM.';
                    foreach (array_keys($existing_abnormalities) as $previousNokField) {
                        if (!in_array($previousNokField, $activeNokFields, true)) {
                            $this->cancelRtwtFormAmPart($rec_id, $previousNokField, $cancelReason);
                        }
                    }
                    $this->syncRedTagToRtwt($formdata, $parts_for_edit, $modeldata, $rec_id);
					$this->write_to_log('edit_data', 'true');
					$this->set_flash_msg('Data berhasil diperbarui', 'success');
					return $this->redirect("$table/view/$rec_id");
				} catch (Throwable $e) {
					$this->cleanupNewPhotos();
					$this->rollbackTransactionSafely($db, 'edit_data ' . $this->machineKey);
					error_log('edit_data ' . $this->machineKey . ' failed: ' . $e->getMessage() . ' | SQL Error: ' . ($db->getLastError() ?: 'none'));
					$this->set_page_error('Gagal memperbarui form AM. Silakan coba kembali atau hubungi administrator.');
				}
			}
		}
		$db->where("$sql.$idcol", $rec_id);
		$record = $db->join('mesin', "$sql.mesin = mesin.id", 'LEFT')->getOne($sql, array("$sql.*", 'mesin.nama_mesin AS nm_mesin'));
		if ($record) {
			$details = $db->rawQuery("SELECT k.* FROM {$this->kendalaTable()} k WHERE k.id_am=?", array($rec_id));
			$record['abnormalitas'] = array(); foreach ($details as $detail) { $record['abnormalitas'][$detail['nama_bagian']] = $detail; }
			// Preservasi input yang baru saja diketik user bila submit/update gagal
			if (!empty($formdata) && is_array($formdata)) {
				foreach ($formdata as $k => $v) {
					if (!is_array($v) && !str_starts_with($k, 'kendala_') && !str_starts_with($k, 'kategori_') && !str_starts_with($k, 'korelasi_') && !str_starts_with($k, 'klasifikasi_')) {
						$record[$k] = $v;
					}
				}
				if (!empty($formdata['perubahan'])) {
					$record['perubahan'] = $formdata['perubahan'];
				}
				foreach ($this->parts as $field => $label) {
					if (isset($formdata[$field])) {
						$record[$field] = $formdata[$field];
					}
					if (!empty($_POST['kendala_' . $field]) || !empty($_POST['kategori_tag_' . $field])) {
						$record['abnormalitas'][$field] = array(
							'nama_bagian' => $field,
							'kendala' => $_POST['kendala_' . $field] ?? '',
							'kategori_tag' => $_POST['kategori_tag_' . $field] ?? null,
							'korelasi_tag' => $_POST['korelasi_tag_' . $field] ?? null,
							'klasifikasi_tag' => $_POST['klasifikasi_tag_' . $field] ?? null,
							'kategori_ketidaksesuaian' => $_POST['kategori_ketidaksesuaian_' . $field] ?? null,
						);
					}
				}
			}
		} else {
			$this->set_page_error('Data form AM tidak ditemukan.'); $record = array();
		}
		$record['parts'] = !empty($record) ? $this->editablePartsForRecord($record) : $this->parts;
		$record['part_details'] = !empty($record) ? array_values(array_filter($this->partDetailsForRecord($record['operational_date'] ?? $this->operationalDate($record['created_at'] ?? null), $record['created_at'] ?? null, $record[$idcol] ?? null), function ($part) use ($record) { return isset($record['parts'][$part['field_name'] ?? '']); })) : array();
		$this->view->page_title = "Edit Data AM {$this->displayName}";
		return $this->render_view("$table/edit_data.php", $record);
	}

	function editfield($rec_id = null, $formdata = null)
	{
		$this->rec_id = $rec_id;
		if ($formdata) {
			if (($formdata['name'] ?? '') !== 'approval') { http_response_code(403); return render_error('Kolom ini tidak diizinkan untuk inline editing.', 403); }
			$result = $this->updateApprovalSafely($rec_id, $formdata['value'] ?? null);
			if (!$result['success']) { http_response_code($result['status'] ?? 500); return render_error($result['message'], $result['status'] ?? 500); }
			$this->write_to_log('edit', 'true');
			return render_json(array('num_rows' => 1, 'rec_id' => $rec_id));
		}
		return null;
	}

	function delete($rec_id = null)
	{
		Csrf::cross_check();
		// Menghapus laporan adalah tindakan destruktif. Hanya Super Admin yang
		// boleh menjalankannya, termasuk bila URL delete dipanggil langsung.
		if (intval(get_active_user('user_role_id')) !== 1) {
			http_response_code(403);
			return $this->render_view('errors/forbidden.php', null, 'info_layout.php');
		}
		$table = $this->machineKey; $sql = $this->sqlTable(); $idcol = $this->idColumn();
		$db = $this->GetModel(); $this->rec_id = $rec_id;
		$ids = array_values(array_filter(array_map('intval', explode(',', (string) $rec_id))));
		if (empty($ids)) {
			$this->set_flash_msg('Tidak ada laporan yang dipilih.', 'warning');
			return $this->redirect($table);
		}
		$records = $db->where($idcol, $ids, 'in')->get($sql, null, array($idcol, 'mesin', 'operational_date'));
		if (count($records) !== count($ids)) {
			$this->set_flash_msg('Sebagian checklist tidak ditemukan.', 'warning');
			return $this->redirect($table);
		}
		foreach ($records as $record) {
			$op_date = new DateTime($record['operational_date']);
			$signature = QrSignatureHelper::getSignatureForDate($this->machineKey, intval($record['mesin']), $op_date);
			if ($signature && (!empty($signature['operator_token']) || !empty($signature['spv_token']))) {
				$this->set_flash_msg('Checklist pada periode yang sudah ditandatangani tidak dapat dihapus. Batalkan TTD terlebih dahulu oleh penandatangan terkait.', 'warning');
				return $this->redirect($table);
			}
		}
		$details_to_delete = $db->where('id_am', $ids, 'in')->get($this->kendalaTable(), null, array('id_am', 'nama_bagian', 'foto_before'));
		//Baris kendala (abnormalitas) anaknya WAJIB ikut dihapus -- gak ada FK
		//ON DELETE CASCADE di skema ini, jadi kalau cuma hapus record induk,
		//kendala-nya nyangkut jadi orphan selamanya (bikin DB numpuk & berisiko
		//nempel ke record lain kalau id sempat kepakai ulang). Dibungkus
		//transaction supaya gak bisa kejadian induk kehapus tapi anak ketinggalan.
		$db->startTransaction();
		$db->where('id_am', $ids, 'in');
		$db->delete($this->kendalaTable());
		$db->where('machine_key', $this->machineKey)->where('form_id', $ids, 'in');
		$db->delete('form_part_snapshot');
		$db->where($idcol, $ids, 'in');
		if ($db->delete($sql)) {
			$db->commit();
			$this->cleanupDeletedPhotos($details_to_delete);
            foreach ($details_to_delete as $detail) {
                $field = trim((string) ($detail['nama_bagian'] ?? ''));
                if ($field !== '') {
                    $this->cancelRtwtFormAmPart((int) ($detail['id_am'] ?? 0), $field, 'Form AM dihapus oleh Super Admin.');
                }
            }
            $this->write_to_log('delete', 'true');
			$this->set_flash_msg('Record deleted successfully', 'success');
		} else {
			$db->rollback();
			$this->set_flash_msg($db->getLastError(), 'danger');
		}
		return $this->redirect($table);
	}

	/** Bangun dataset kanonis periode untuk penandatanganan dan verifikasi ulang QR. */
	public function periodDocumentState($mesin, $month, $year, $period)
	{
		$mesin = intval($mesin);
		$month = intval($month);
		$year = intval($year);
		$period = intval($period);
		if (!$mesin || $month < 1 || $month > 12 || !CheckSheetPeriod::isValid($period)) {
			throw new InvalidArgumentException('Parameter periode dokumen tidak valid.');
		}

		list($start_day, $end_day) = CheckSheetPeriod::bounds($year, $month, $period);
		$start = sprintf('%04d-%02d-%02d', $year, $month, $start_day);
		$end = sprintf('%04d-%02d-%02d', $year, $month, $end_day);

		$db = $this->GetModel();
		$machine = $db->where('id', $mesin)->getOne('mesin', array('id'));
		if (!$machine) {
			throw new InvalidArgumentException('Mesin untuk tanda tangan tidak ditemukan.');
		}
		$sql = $this->sqlTable();
		$idcol = $this->idColumn();
		$rows = $db->where('mesin', $mesin)
			->where('operational_date', $start, '>=')
			->where('operational_date', $end, '<=')
			->orderBy('operational_date', 'ASC')
			->orderBy('COALESCE(updated_at, created_at)', 'ASC')
			->get($sql);

		$checks = array(); $document_rows = array();
		foreach ($rows as $row) {
			$day = intval((new DateTime($row['operational_date']))->format('j'));
			$form_id = intval($row[$idcol] ?? 0);
			$part_details = $this->partDetailsForRecord($row['operational_date'], $row['created_at'] ?? null, $form_id);
			$abnormalities = $db->where('id_am', $form_id)->orderBy('nama_bagian', 'ASC')->get($this->kendalaTable());
			$abnormality_map = array();
			foreach ($abnormalities as $item) {
				$field_name = (string)($item['nama_bagian'] ?? '');
				$abnormality_map[$field_name] = array(
					'kendala' => $item['kendala'] ?? null, 'kategori_tag' => $item['kategori_tag'] ?? null,
					'korelasi_tag' => $item['korelasi_tag'] ?? null, 'klasifikasi_tag' => $item['klasifikasi_tag'] ?? null,
					'kategori_ketidaksesuaian' => $item['kategori_ketidaksesuaian'] ?? null,
					'foto_before_sha256' => $item['foto_before_sha256'] ?? null,
				);
			}
			$canonical_parts = array();
			foreach ($part_details as $part) {
				$field = (string)($part['field_name'] ?? '');
				if ($field === '') { continue; }
				$canonical_part = array(
					'field_name' => $field, 'label' => $part['label'] ?? '', 'section' => $part['section'] ?? '',
					'metode' => $part['metode'] ?? '', 'alat' => $part['alat'] ?? '', 'standard' => $part['standard'] ?? '',
					'durasi' => $part['durasi'] ?? '', 'pelaksanaan' => $part['pelaksanaan'] ?? '',
					'highlight' => $part['highlight'] ?? '', 'image_path' => $part['image_path'] ?? '',
					'shift_schedule' => $part['shift_schedule'] ?? '1', 'status' => $row[$field] ?? null,
					'abnormality' => $abnormality_map[$field] ?? null,
				);
				$is_applicable = in_array($part['is_applicable'] ?? true, array(true, 1, '1', 't', 'true'), true);
				if (!$is_applicable) { $canonical_part['is_applicable'] = false; }
				$canonical_parts[] = $canonical_part;
			}
			foreach ($this->partsForRecord($row['operational_date'], $row['created_at'] ?? null, $form_id) as $field => $label) {
				if (!empty($row[$field])) {
					$shift_key = trim((string)($row['shift'] ?? ''));
					$shift_key = $shift_key === '' ? '__default__' : $shift_key;
					$checks[$field][$day][$shift_key] = $row[$field];
				}
			}
			$document_row = array(
				'form_id' => $form_id, 'operational_date' => $row['operational_date'], 'shift' => $row['shift'] ?? null,
				'created_at' => $row['created_at'] ?? null, 'user_create' => $row['user_create'] ?? null,
				'approval' => $row['approval'] ?? null, 'user_approve' => $row['user_approve'] ?? null,
				'approval_at' => $row['tanggal_perubahan'] ?? null, 'updated_at' => $row['updated_at'] ?? null,
				'user_update' => $row['user_perubah'] ?? null, 'parts' => $canonical_parts,
			);
			// Ikut diikat TTD karena tampil di report; hanya bila ada, agar hash lama tetap sah.
			$off_note = ShiftWindow::offNote($row);
			if ($off_note !== '') { $document_row['machine_off_note'] = $off_note; }
			$document_rows[] = $document_row;
		}
		$deactivations = $db->rawQuery('SELECT started_at, ended_at, reason, notes, action_by_username, reactivated_by_username FROM riwayat_status_mesin WHERE mesin_id = ? AND started_at <= ? AND (ended_at IS NULL OR ended_at >= ?) ORDER BY started_at ASC', array($mesin, $end . ' 23:59:59', $start . ' 00:00:00'));
		$document_payload = array('records' => $document_rows, 'deactivations' => $deactivations);
		// Kalender mengubah tampilan report, sehingga flag yang ada pada periode
		// harus ikut terikat ke hash TTD. Key hanya ditambahkan bila ada data agar
		// signature lama pada periode tanpa flag tetap kompatibel.
		try {
			$calendar_rows = $db->rawQuery(
				'SELECT * FROM operational_calendar WHERE operational_date >= ? AND operational_date <= ? ORDER BY operational_date ASC',
				array($start, $end)
			);
			$calendarSignature = QrSignatureHelper::getPeriodSignature($this->machineKey, $mesin, $month, $year, $period);
			$autoCalendar = OperationalCalendar::automaticAllowed($calendarSignature);
			$calendar_flags = array_values(OperationalCalendar::flags($start, $end, $calendar_rows ?: array(), $autoCalendar));
			if ($autoCalendar && $end >= OperationalCalendar::AUTO_FROM) $document_payload['calendar_policy'] = OperationalCalendar::POLICY;
			if (!empty($calendar_flags)) {
				$document_payload['operational_calendar'] = $calendar_flags;
			}
		} catch (Throwable $e) {
			// Menjaga kompatibilitas sementara update.sql belum dijalankan.
		}

		return array(
			'rows' => $rows,
			'checks' => $checks,
			'document_payload' => $document_payload,
			'document_hash' => QrSignatureHelper::computeDocumentHash($this->machineKey, $mesin, $month, $year, $period, $document_payload),
		);
	}

	/**
	 * Data tampilan check sheet periode harus berasal dari snapshot form, bukan
	 * dari Master Part yang berlaku hari ini. Satu part dapat memiliki beberapa
	 * versi deskripsi dalam satu periode; jadwal shift tidak membuat versi baru.
	 */
	protected function periodReportDisplay($rows, $start, $end)
	{
		$parts = array(); $checks = array(); $latest_version = array(); $applicable_fields = array();
		foreach ($rows as $row) {
			$day = intval((new DateTime($row['operational_date']))->format('j'));
			$shift = trim((string)($row['shift'] ?? '')) ?: '1';
			foreach ($this->partDetailsForRecord($row['operational_date'], $row['created_at'] ?? null, $row[$this->idColumn()] ?? null) as $part) {
				$field = (string)($part['field_name'] ?? '');
				if ($field === '') { continue; }
				// Shift adalah konfigurasi form, bukan bagian dari teks/deskripsi part.
				$identity = array($field, $part['label'] ?? '', $part['section'] ?? '', $part['metode'] ?? '', $part['alat'] ?? '', $part['standard'] ?? '', $part['durasi'] ?? '', $part['pelaksanaan'] ?? '', $part['highlight'] ?? '', $part['image_path'] ?? '');
				$key = $field . '-' . substr(sha1(json_encode($identity)), 0, 12);
				if (!isset($parts[$key])) {
					$part['display_id'] = $key; $part['active_days'] = array();
					$part['schedule_by_day'] = array(); $part['shifts'] = array();
					$parts[$key] = $part;
				}
				$raw_schedule = array_filter(array_map('trim', explode(',', (string)($part['shift_schedule'] ?? '1'))));
				$schedule = array_values(array_intersect($raw_schedule, array('1', '2', '3'))) ?: array('1');
				$parts[$key]['active_days'][$day] = true;
				$parts[$key]['version_shifts'][$day][$shift] = true;
				$is_applicable = !isset($part['is_applicable']) || in_array($part['is_applicable'], array(true, 1, '1', 't', 'true'), true);
				if ($is_applicable || !empty($row[$field])) { $applicable_fields[$field] = true; }
				if (empty($row[$field]) && !$is_applicable) {
					$parts[$key]['override_shifts'][$day][$shift] = true;
				}
				$parts[$key]['schedule_by_day'][$day] = $schedule;
				if (!isset($latest_version[$field]) || $day >= $latest_version[$field]['day']) {
					$latest_version[$field] = array('day' => $day, 'key' => $key);
				}
				foreach ($schedule as $scheduled_shift) { $parts[$key]['shifts'][$scheduled_shift] = true; }
				if (!empty($row[$field])) { $checks[$key][$day][$shift] = $row[$field]; }
			}
		}

		// TO adalah interval status part, berbeda dari deaktivasi unit mesin.
		try {
			$taken_out = $this->GetModel()->rawQuery('SELECT mp."field_name", h."started_at", h."ended_at" FROM "master_part_status_history" h JOIN "master_part" mp ON mp."id" = h."master_part_id" WHERE mp."machine_key" = ? AND h."status" = \'TO\' AND h."started_at" <= ? AND (h."ended_at" IS NULL OR h."ended_at" > ?) ORDER BY h."started_at" ASC', array($this->machineKey, $end . ' 23:59:59', $start . ' 00:00:00'));
		} catch (Throwable $e) {
			// Backward-compatible fallback sampai update.sql dijalankan.
			$taken_out = $this->GetModel()->where('machine_key', $this->machineKey)->where('taken_out_at', $end . ' 23:59:59', '<=')->where('taken_out_at', null, 'IS NOT')->get('master_part', null, array('field_name', 'taken_out_at'));
			foreach ($taken_out as &$legacy_row) { $legacy_row['started_at'] = $legacy_row['taken_out_at']; $legacy_row['ended_at'] = null; }
			unset($legacy_row);
		}
		if ($taken_out === false) { $taken_out = array(); }
		foreach ($taken_out as $row) {
			$field = (string)($row['field_name'] ?? '');
			$to_date = (new DateTime($row['started_at']))->format('Y-m-d');
			$to_day = $to_date <= $start ? intval((new DateTime($start))->format('j')) : intval((new DateTime($row['started_at']))->format('j'));
			$until_day = null;
			if (!empty($row['ended_at'])) {
				$until_date = (new DateTime($row['ended_at']))->format('Y-m-d');
				$until_day = $until_date <= $start ? intval((new DateTime($start))->format('j')) : intval((new DateTime($row['ended_at']))->format('j'));
			}
			$key = $latest_version[$field]['key'] ?? null;
			if ($key !== null && isset($parts[$key])) {
				$parts[$key]['taken_out_intervals'][] = array('from' => $to_day, 'until' => $until_day);
			}
		}
		// Keep versions adjacent and mark only dates/shifts with another saved version.
		$versions = array();
		foreach ($parts as $key => $part) { $versions[$part['field_name']][] = $key; }
		$ordered = array();
		foreach ($versions as $keys) {
			foreach ($keys as $index => $key) {
				if (count($keys) > 1) {
					$parts[$key]['export_label'] = $parts[$key]['label'] . ' (Versi ' . ($index + 1) . ')';
					foreach ($keys as $other) {
						if ($other === $key) { continue; }
						foreach ($parts[$other]['version_shifts'] as $day => $used_shifts) {
							foreach (array_keys($used_shifts) as $scheduled_shift) {
								if (!isset($parts[$key]['version_shifts'][$day][$scheduled_shift])) {
									$parts[$key]['other_version_shifts'][$day][$scheduled_shift] = true;
								}
							}
						}
					}
				}
				$ordered[$key] = $parts[$key];
			}
		}
		$parts = $ordered;
		foreach ($parts as &$part) { $part['shifts'] = array_keys($part['shifts']); sort($part['shifts'], SORT_NUMERIC); }
		unset($part);
		// Override sejak awal periode tidak perlu baris kosong berisi OVR saja.
		$parts = array_filter($parts, function ($part) use ($applicable_fields) {
			return !empty($applicable_fields[$part['field_name']]);
		});
		return array(array_values($parts), $checks);
	}

	/** Sign period document digitally (Operator or SPV). */
	function sign_period()
	{
		if (!is_post_request()) {
			http_response_code(405);
			render_json(array('success' => false, 'message' => 'Metode request tidak diizinkan.'));
			return;
		}

		$request = $this->post ?? new stdClass;
		$mesin = intval($request->mesin ?? 0);
		$year = intval($request->year ?? 0);
		$month = intval($request->month ?? 0);
		$period = intval($request->period ?? 0);
		$role_type = trim((string)($request->role_type ?? '')); // 'operator' or 'spv'
		$password = (string)($request->password ?? '');

		if (!$mesin || $year < 2020 || $year > 2100 || $month < 1 || $month > 12 || !CheckSheetPeriod::isValid($period) || !in_array($role_type, array('operator', 'spv'), true)) {
			http_response_code(400);
			render_json(array('success' => false, 'message' => 'Parameter tidak lengkap.'));
			return;
		}

		$current_user_role = intval(get_active_user('user_role_id'));
		$user_id = USER_ID;
		if (!ACL::is_machine_allowed($this->machineKey, $current_user_role, get_active_user('area'))) {
			http_response_code(403);
			render_json(array('success' => false, 'message' => 'Mesin ini berada di luar area penugasan Anda.'));
			return;
		}

		if ($role_type === 'operator' && $current_user_role !== 5) {
			http_response_code(403);
			render_json(array('success' => false, 'message' => 'Hanya role Operator yang dapat menandatangani sebagai Operator Produksi.'));
			return;
		}

		if ($role_type === 'spv' && $current_user_role !== 3) {
			http_response_code(403);
			render_json(array('success' => false, 'message' => 'Hanya role Supervisor yang dapat menandatangani sebagai Supervisor.'));
			return;
		}

		if ($role_type === 'spv') {
			$signature = QrSignatureHelper::getPeriodSignature($this->machineKey, $mesin, $month, $year, $period);
			if (!$signature || empty($signature['operator_token'])) {
				http_response_code(422);
				render_json(array('success' => false, 'message' => 'Operator Produksi harus menandatangani Check Sheet terlebih dahulu sebelum disetujui oleh Supervisor.'));
				return;
			}
		}

		$document_state = $this->periodDocumentState($mesin, $month, $year, $period);
		foreach ($document_state['rows'] as $row) {
			if (($row['approval'] ?? null) === null) {
				http_response_code(422);
				render_json(array(
					'success' => false,
					'message' => 'Tanda tangan digital belum dapat dilakukan: Masih ada checklist harian pada periode ini yang belum direview/diapprove oleh Supervisor.'
				));
				return;
			}
		}

		// Re-authentication dilakukan setelah semua rule role/alur terpenuhi agar
		// respons otorisasi tidak berubah dan password tidak diproses sia-sia.
		$reauth = $_SESSION[APP_ID . 'signature_reauth'] ?? array('failures' => 0, 'locked_until' => 0);
		if (($reauth['locked_until'] ?? 0) > time()) {
			http_response_code(429); render_json(array('success' => false, 'message' => 'Terlalu banyak password salah. Coba lagi dalam 5 menit.')); return;
		}
		$user = $this->GetModel()->where('id_user', (int)$user_id)->getOne('users', array('password'));
		if ($password === '' || !$user || !password_verify($password, (string)$user['password'])) {
			$failures = intval($reauth['failures'] ?? 0) + 1;
			$_SESSION[APP_ID . 'signature_reauth'] = array('failures' => $failures, 'locked_until' => $failures >= 5 ? time() + 300 : 0);
			http_response_code(401); render_json(array('success' => false, 'message' => 'Password akun tidak sesuai.')); return;
		}
		unset($_SESSION[APP_ID . 'signature_reauth']);

		$doc_hash = $document_state['document_hash'];
		$result = QrSignatureHelper::savePeriodSignature($this->machineKey, $mesin, $month, $year, $period, $user_id, $role_type, $doc_hash, $document_state['document_payload']);

		if ($result['success']) {
			$this->write_to_log('sign_period', 'true');
			$verificationUrl = SITE_ADDR . 'verify/signature/' . $result['token'];
			$qrBase64 = QrSignatureHelper::generateQrBase64($verificationUrl);
			render_json(array(
				'success' => true,
				'message' => 'Dokumen berhasil ditandatangani secara digital!',
				'token' => $result['token'],
				'qr_code' => $qrBase64,
				'verify_url' => $verificationUrl
			));
			return;
		}

		render_json(array('success' => false, 'message' => $result['error'] ?? 'Gagal menyimpan tanda tangan digital.'));
	}

	/** Batalkan tanda tangan periode untuk membuka revisi, dengan audit trail wajib. */
	function cancel_period_signature()
	{
		if (!is_post_request()) {
			http_response_code(405);
			render_json(array('success' => false, 'message' => 'Metode request tidak diizinkan.'));
			return;
		}

		$current_user_role = intval(get_active_user('user_role_id'));

		$request = $this->post ?? new stdClass;
		$mesin = intval($request->mesin ?? 0);
		$year = intval($request->year ?? 0);
		$month = intval($request->month ?? 0);
		$period = intval($request->period ?? 0);
		$role_type = trim((string)($request->role_type ?? ''));
		$reason = trim((string)($request->reason ?? ''));

		if (!$mesin || $year < 2020 || $year > 2100 || $month < 1 || $month > 12 || !CheckSheetPeriod::isValid($period) || !in_array($role_type, array('operator', 'spv'), true)) {
			http_response_code(400);
			render_json(array('success' => false, 'message' => 'Parameter pembatalan tidak valid.'));
			return;
		}
		if ($reason === '' || mb_strlen($reason) > 500) {
			http_response_code(422);
			render_json(array('success' => false, 'message' => 'Alasan pembatalan wajib diisi dan maksimal 500 karakter.'));
			return;
		}
		if (!ACL::is_machine_allowed($this->machineKey, $current_user_role, get_active_user('area'))) {
			http_response_code(403);
			render_json(array('success' => false, 'message' => 'Mesin ini berada di luar area penugasan Anda.'));
			return;
		}

		$db = $this->GetModel();
		$db->startTransaction();
		try {
			$signature = $db->rawQueryOne(
				'SELECT * FROM am_period_signatures WHERE mesin_slug = ? AND mesin_id = ? AND bulan = ? AND tahun = ? AND periode = ? FOR UPDATE',
				array($this->machineKey, $mesin, $month, $year, $period)
			);
			$token_column = $role_type . '_token';
			if (!$signature || empty($signature[$token_column])) {
				$this->rollbackTransactionSafely($db, 'cancel period signature not found');
				http_response_code(404);
				render_json(array('success' => false, 'message' => 'Tanda tangan yang akan dibatalkan tidak ditemukan.'));
				return;
			}
			if ($role_type === 'operator' && intval($signature['operator_id'] ?? 0) !== intval(USER_ID)) {
				$this->rollbackTransactionSafely($db, 'cancel operator signature owner mismatch');
				http_response_code(403);
				render_json(array('success' => false, 'message' => 'Hanya operator penandatangan dokumen ini yang berhak membatalkan tanda tangan.'));
				return;
			}
			if ($role_type === 'operator' && !empty($signature['spv_token'])) {
				$this->rollbackTransactionSafely($db, 'cancel operator signature dependency');
				http_response_code(409);
				render_json(array('success' => false, 'message' => 'Batalkan TTD SPV terlebih dahulu sebelum membatalkan TTD Operator'));
				return;
			}
			if ($role_type === 'spv' && intval($signature['spv_id'] ?? 0) !== intval(USER_ID)) {
				$this->rollbackTransactionSafely($db, 'cancel spv signature owner mismatch');
				http_response_code(403);
				render_json(array('success' => false, 'message' => 'Hanya SPV penandatangan dokumen ini yang berhak membatalkan tanda tangan.'));
				return;
			}

			$update_data = array(
				$role_type . '_id' => null,
				$role_type . '_signed_at' => null,
				$token_column => null,
				$role_type . '_name' => null,
				$role_type . '_username' => null,
				$role_type . '_role_id' => null,
				$role_type . '_signature_mac' => null,
				'updated_at' => datetime_now()
			);
			$other_token = $role_type === 'operator' ? ($signature['spv_token'] ?? null) : ($signature['operator_token'] ?? null);
			$update_data['status'] = $other_token
				? ($role_type === 'operator' ? 'approved' : 'signed_operator')
				: 'draft';

			$db->where('id', $signature['id']);
			if (!$db->update('am_period_signatures', $update_data) || !$db->getRowCount()) {
				throw new RuntimeException($db->getLastError() ?: 'Data tanda tangan tidak berubah.');
			}
			$update_query = $db->getLastQuery();

			$audit_request = array(
				'mesin' => $mesin,
				'year' => $year,
				'month' => $month,
				'period' => $period,
				'role_type' => $role_type,
				'reason' => $reason
			);
			$audit_data = array(
				'Timestamp' => datetime_now(),
				'id_log' => (string)$signature['id'],
				'Action' => 'cancel_period_signature',
				'TableName' => 'am_period_signatures',
				'UserID' => (string)USER_ID,
				'SQLQuery' => $update_query,
				'ServerIP' => get_user_ip(),
				'RequestURL' => Router::$page_url,
				'RequestData' => json_encode($audit_request, JSON_UNESCAPED_UNICODE),
				'RequestCompleted' => 'true',
				'RequestMsg' => 'TTD ' . $role_type . ' dibatalkan: ' . mb_substr($reason, 0, 200)
			);
			if (!$db->insert('audit_log', $audit_data)) {
				throw new RuntimeException($db->getLastError() ?: 'Audit pembatalan gagal disimpan.');
			}

			$db->commit();
			render_json(array('success' => true, 'message' => 'Tanda tangan berhasil dibatalkan. Dokumen dapat direvisi.'));
		} catch (Throwable $e) {
			$this->rollbackTransactionSafely($db, 'cancel period signature');
			error_log('Cancel period signature failed: ' . $e->getMessage());
			http_response_code(500);
			render_json(array('success' => false, 'message' => 'Gagal membatalkan tanda tangan digital.'));
		}
	}

	/**
	 * Sync NOK Red/White Tag findings from Form AM to RTWT Mesin (Local/API).
	 * Completely non-blocking and fail-safe with short timeout.
	 */
	protected function syncRedTagToRtwt(array $formdata, array $parts, array $modeldata, $rec_id)
	{
		try {
			$detailRows = $this->GetModel()->where('id_am', $rec_id)->get($this->kendalaTable(), null, array('nama_bagian', 'foto_before'));
			$photoByPart = array();
			foreach ($detailRows as $detailRow) {
				$photoByPart[(string)($detailRow['nama_bagian'] ?? '')] = (string)($detailRow['foto_before'] ?? '');
			}
			$machine = $this->GetModel()->where('id', intval($modeldata['mesin'] ?? 0))->getOne('mesin', array('nama_mesin'));
			$machine_name = trim((string)($machine['nama_mesin'] ?? ''));
			if ($machine_name === '') {
				throw new RuntimeException('Nama unit mesin Form AM tidak ditemukan.');
			}
			$reporter = $this->GetModel()->where('id_user', intval(USER_ID))->getOne('users', array('username', 'nama'));
			$reporter_nik = trim((string)($reporter['username'] ?? ''));
			$reporter_name = trim((string)($reporter['nama'] ?? USER_NAME));
			$compounding = array('cosmec','fbd_jaw_chuan','fbd_glatt','supermixer','storage_tank','storage_tank_tetrapak','mixing_tank','granulator');
			$kemas = array('jihcheng','jinsung_1_4','jinsung_5');
			$wrapping = array('chimei','temach','best_pack','check_weigher','conveyor_sig');
			$area_name = in_array($this->machineKey, $compounding, true) ? 'Compounding'
				: (in_array($this->machineKey, $wrapping, true) ? 'Wrapping & Pack Cartoning'
					: (in_array($this->machineKey, $kemas, true) ? 'Kemas' : 'Filling'));
			$line_name = $area_name === 'Compounding' ? 'Compounding' : 'Line A';

			foreach ($parts as $field => $label) {
				$kondisi = $formdata[$field] ?? ($modeldata[$field] ?? null);
				if ($kondisi !== 'NOK') continue;

				$tag = trim((string)($formdata['kategori_tag_' . $field] ?? ''));
				$tag_type = ($tag === '1' || stripos($tag, 'red') !== false) ? 'RED'
					: (($tag === '2' || stripos($tag, 'white') !== false) ? 'WHITE' : null);
				if ($tag_type !== null) {
					[$correlationIds, $categoryIds] = $this->nokMultiSelection($formdata, $field);
					$correlation_raw = trim((string)($formdata['korelasi_tag_' . $field] ?? ''));
					$correlation_map = array('1' => '5R', '2' => 'HSE', '3' => 'PRODUCTIVITY', '5' => 'MESIN');
					$correlation = $correlation_map[$correlation_raw] ?? strtoupper($correlation_raw);
					if (!in_array($correlation, array('MESIN', 'PRODUCTIVITY', '5R', 'HSE'), true)) {
						$correlation = 'MESIN';
					}
					$no_wr = $this->noWrForField($formdata, $field);
					$relativePhoto = ltrim((string)($photoByPart[$field] ?? ''), '/\\');
					$absolutePhoto = ROOT . str_replace('/', DIRECTORY_SEPARATOR, $relativePhoto);
					if ($relativePhoto === '' || !is_file($absolutePhoto)) {
						// Foto wajib untuk tiket Form AM yang baru. Namun untuk tiket yang
						// sudah ada, RTWT dapat mempertahankan Foto Before sebelumnya saat
						// metadata (tag, korelasi, atau deskripsi) diperbarui.
						error_log('RTWT NOK Tag Sync tanpa Foto Before untuk ' . $machine_name . '/' . $field . '; mengirim pembaruan metadata.');
						$relativePhoto = null;
						$absolutePhoto = null;
					}
					$payload = array(
						'source_system' => 'FORM_AM',
						'source_reference' => 'form_am:' . $this->machineKey . ':' . $rec_id . ':' . $field,
						'reporter_nik' => $reporter_nik,
						'reporter_name' => $reporter_name,
						'occurred_at' => datetime_now(),
						'area_name' => $area_name,
						'line_name' => $line_name,
						'machine_name' => $machine_name,
						'machine_part_name' => $label ?: $field,
						'area_id' => $area_name,
						'line_id' => $line_name,
						'mesin_id' => $machine_name,
						'bagian_mesin' => $label ?: $field,
						'no_wr' => $no_wr,
						'deskripsi_masalah' => trim((string)($formdata['kendala_' . $field] ?? ('Temuan ' . $tag_type . ' Tag dari Form AM'))),
						'tag_type' => $tag_type,
						'korelasi' => $correlation,
						'kategori_masalah' => 'Abnormalitas Mesin',
					);
					if (count($correlationIds) > 1 || count($categoryIds) > 1 || in_array(2, $correlationIds, true)) {
						$correlationNames = [1 => '5R', 2 => 'HSE', 3 => 'PRODUCTIVITY', 5 => 'MESIN'];
						$categoryNames = [1 => 'Ringkas', 2 => 'Rapih', 3 => 'Resik', 4 => 'Rawat', 5 => 'Rajin'] + $this->nokHseCategories();
						$payload['correlations'] = json_encode(array_values(array_map(static fn($id) => $correlationNames[$id], $correlationIds)));
						$payload['nonconformity_categories'] = json_encode(array_values(array_map(static fn($id) => $categoryNames[$id], array_filter($categoryIds, static fn($id) => isset($categoryNames[$id])))));
					}
					$fingerprintData = $payload;
					unset($fingerprintData['occurred_at']);
					$photoFingerprint = $absolutePhoto !== null ? hash_file('sha256', $absolutePhoto) : 'photo-unavailable';
					$payload['source_fingerprint'] = hash('sha256', json_encode($fingerprintData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ':' . $photoFingerprint);

					// Kirim multipart bila bukti foto masih tersedia. RTWT tetap mewajibkan
					// Foto Before untuk pembuatan tiket baru, tetapi mengizinkan update tiket
					// yang sudah ada tanpa mengganti bukti sebelumnya.
					$isModularRtwt = defined('RTWT_API_MODE') && RTWT_API_MODE === 'modular';
					$queuePayload = $payload;
					$this->startRtwtOutbox($queuePayload, $relativePhoto, 'SYNC');
					$headers = array();
					if ($isModularRtwt && defined('RTWT_API_TOKEN') && RTWT_API_TOKEN !== '') {
						$headers[] = 'Authorization: Bearer ' . RTWT_API_TOKEN;
						$headers[] = 'X-RTWT-Token: ' . RTWT_API_TOKEN;
					}
					list($response, $status, $transportError) = $this->sendRtwtRequest(defined('RTWT_API_URL') ? RTWT_API_URL : 'http://127.0.0.1:8081/api/v1/integrations/form-am/tickets', $queuePayload, $headers, $absolutePhoto);
					$decoded = is_string($response) ? json_decode($response, true) : null;
					$needsReview = is_array($decoded) && !empty($decoded['data']['review_required']);
					if ($response === false || $status < 200 || $status >= 300 || $needsReview) {
						$errorMessage = $needsReview ? 'Menunggu review konflik di RTWT.' : ('HTTP ' . $status . ': ' . ($response ?: $transportError));
						error_log('RTWT NOK Tag Sync ditunda untuk ' . $machine_name . '/' . $field . ': ' . $errorMessage);
						$this->queueRtwtOutbox($queuePayload, $relativePhoto, 'SYNC', $needsReview ? 'REVIEW' : 'RETRY', $errorMessage, $decoded);
					} else {
						$this->markRtwtOutboxSynced((string) $queuePayload['source_reference'], 'SYNC', $decoded);
					}
				}
			}
		} catch (Throwable $e) {
			error_log('RTWT NOK Tag Sync error: ' . $e->getMessage());
		}
	}


	/** Non-blocking cancellation for a Form AM part that is no longer NOK. */
	protected function cancelRtwtFormAmPart($rec_id, $field, $reason)
	{
		try {
			if (!defined('RTWT_API_MODE') || RTWT_API_MODE !== 'modular' || !defined('RTWT_API_TOKEN') || RTWT_API_TOKEN === '') { return; }
			$syncUrl = defined('RTWT_API_URL') ? RTWT_API_URL : '';
			$cancelUrl = preg_replace('#/sync/?$#', '/sync/cancel', $syncUrl);
			if (!$cancelUrl || $cancelUrl === $syncUrl) { return; }
			$payload = array('source_reference' => 'form_am:' . $this->machineKey . ':' . $rec_id . ':' . $field, 'reason' => (string) $reason);
			$this->startRtwtOutbox($payload, null, 'CANCEL');
			list($response, $status, $transportError) = $this->sendRtwtRequest($cancelUrl, $payload, array('Authorization: Bearer ' . RTWT_API_TOKEN, 'X-RTWT-Token: ' . RTWT_API_TOKEN));
			$decoded = is_string($response) ? json_decode($response, true) : null;
			$needsReview = is_array($decoded) && !empty($decoded['data']['review_required']);
			if ($response === false || $status < 200 || $status >= 300 || $needsReview) {
				$errorMessage = $needsReview ? 'Menunggu review pembatalan di RTWT.' : ('HTTP ' . $status . ': ' . ($response ?: $transportError));
				error_log('RTWT Form AM cancel ditunda untuk ' . $field . ': ' . $errorMessage);
				$this->queueRtwtOutbox($payload, null, 'CANCEL', $needsReview ? 'REVIEW' : 'RETRY', $errorMessage, $decoded);
			} else {
				$this->markRtwtOutboxSynced((string) $payload['source_reference'], 'CANCEL', $decoded);
			}
		} catch (Throwable $e) {
			error_log('RTWT Form AM cancel error untuk ' . $field . ': ' . $e->getMessage());
		}
	}

	/** Records every integration attempt before the direct request for auditable diagnostics. */
	private function startRtwtOutbox(array $payload, $photoPath, $operation)
	{
		try {
			$reference = trim((string) ($payload['source_reference'] ?? ''));
			if ($reference === '') return;
			$sql = "INSERT INTO rtwt_sync_outbox(source_reference,operation,payload,photo_path,status,attempts,next_attempt_at,last_error,last_response)
				VALUES(?,?,CAST(? AS jsonb),?,'PENDING',0,NOW()+INTERVAL '2 minutes',NULL,NULL)
				ON CONFLICT(source_reference,operation) DO UPDATE SET payload=EXCLUDED.payload,photo_path=EXCLUDED.photo_path,status='PENDING',attempts=0,next_attempt_at=EXCLUDED.next_attempt_at,last_error=NULL,last_response=NULL,updated_at=NOW(),synced_at=NULL";
			$this->GetModel()->rawQuery($sql, array($reference, $operation, json_encode($payload, JSON_UNESCAPED_UNICODE), $photoPath));
		} catch (Throwable $e) {
			// The Form AM transaction must remain independent if the integration table is unavailable.
			error_log('RTWT outbox tidak dapat dimulai: ' . $e->getMessage());
		}
	}

	/** SSL options for RTWT HTTPS calls (supports internal CA file or LAN self-signed via .env). */
	private function rtwtSslCurlOptions()
	{
		$verify = !defined('RTWT_SSL_VERIFY') || RTWT_SSL_VERIFY;
		$caFile = defined('RTWT_SSL_CA_FILE') ? trim((string) RTWT_SSL_CA_FILE) : '';
		if (!$verify) {
			return array(CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0);
		}
		$opts = array(CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2);
		if ($caFile !== '' && is_readable($caFile)) {
			$opts[CURLOPT_CAINFO] = $caFile;
		}
		return $opts;
	}

	private function rtwtSslStreamOptions()
	{
		$verify = !defined('RTWT_SSL_VERIFY') || RTWT_SSL_VERIFY;
		$caFile = defined('RTWT_SSL_CA_FILE') ? trim((string) RTWT_SSL_CA_FILE) : '';
		if (!$verify) {
			return array('verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true);
		}
		$opts = array('verify_peer' => true, 'verify_peer_name' => true);
		if ($caFile !== '' && is_readable($caFile)) {
			$opts['cafile'] = $caFile;
		}
		return $opts;
	}

	/** Sends a GET request to RTWT with cURL or the PHP HTTP stream fallback. */
	private function sendRtwtGetRequest($url, array $headers)
	{
		if (function_exists('curl_init')) {
			$ch = curl_init($url);
			if ($ch === false) return array(false, 0, 'cURL tidak dapat memulai koneksi.');
			curl_setopt_array($ch, array(CURLOPT_HTTPGET => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2, CURLOPT_CONNECTTIMEOUT => 1, CURLOPT_NOSIGNAL => true) + $this->rtwtSslCurlOptions());
			$response = curl_exec($ch);
			$status = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
			$error = curl_error($ch);
			curl_close($ch);
			return array($response, $status, $error);
		}

		if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
			return array(false, 0, 'PHP cURL dan HTTP stream wrapper tidak tersedia di server.');
		}
		$context = stream_context_create(array(
			'http' => array('method' => 'GET', 'header' => implode("\r\n", $headers), 'timeout' => 2, 'ignore_errors' => true),
			'ssl' => $this->rtwtSslStreamOptions(),
		));
		$response = @file_get_contents($url, false, $context);
		$status = 0;
		foreach (($http_response_header ?? array()) as $header) {
			if (preg_match('#^HTTP/\\S+\\s+(\\d{3})#', $header, $matches)) { $status = (int) $matches[1]; break; }
		}
		$error = '';
		if ($response === false) { $lastError = error_get_last(); $error = (string)($lastError['message'] ?? 'HTTP stream gagal terhubung.'); }
		return array($response, $status, $error);
	}

	/** Sends the RTWT request with cURL when available, otherwise PHP's HTTP stream wrapper. */
	private function sendRtwtRequest($url, array $payload, array $headers, $photoPath = null)
	{
		if (function_exists('curl_init') && ($photoPath === null || class_exists('CURLFile'))) {
			$body = $payload;
			if ($photoPath !== null) {
				$body['foto_before'] = new CURLFile($photoPath, mime_content_type($photoPath) ?: 'image/jpeg', basename($photoPath));
			}
			$ch = curl_init($url);
			if ($ch === false) return array(false, 0, 'cURL tidak dapat memulai koneksi.');
			curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2, CURLOPT_CONNECTTIMEOUT => 1, CURLOPT_NOSIGNAL => true) + $this->rtwtSslCurlOptions());
			$response = curl_exec($ch);
			$status = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
			$error = curl_error($ch);
			curl_close($ch);
			return array($response, $status, $error);
		}

		if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
			return array(false, 0, 'PHP cURL dan HTTP stream wrapper tidak tersedia di server.');
		}

		if ($photoPath !== null) {
			$fileContents = @file_get_contents($photoPath);
			if ($fileContents === false) return array(false, 0, 'Foto Before tidak dapat dibaca untuk dikirim ke RTWT.');
			$boundary = '----FormAmRtwt' . bin2hex(random_bytes(12));
			$body = '';
			foreach ($payload as $name => $value) {
				$body .= '--' . $boundary . "\r\n";
				$body .= 'Content-Disposition: form-data; name="' . str_replace('"', '', (string) $name) . "\"\r\n\r\n" . (string) $value . "\r\n";
			}
			$mime = mime_content_type($photoPath) ?: 'image/jpeg';
			$body .= '--' . $boundary . "\r\n";
			$body .= 'Content-Disposition: form-data; name="foto_before"; filename="' . str_replace('"', '', basename($photoPath)) . "\"\r\n";
			$body .= 'Content-Type: ' . $mime . "\r\n\r\n" . $fileContents . "\r\n--" . $boundary . "--\r\n";
			$headers[] = 'Content-Type: multipart/form-data; boundary=' . $boundary;
		} else {
			$body = http_build_query($payload, '', '&');
			$headers[] = 'Content-Type: application/x-www-form-urlencoded';
		}

		$headers[] = 'Content-Length: ' . strlen($body);
		$context = stream_context_create(array(
			'http' => array('method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 2, 'ignore_errors' => true),
			'ssl' => $this->rtwtSslStreamOptions(),
		));
		$response = @file_get_contents($url, false, $context);
		$status = 0;
		foreach (($http_response_header ?? array()) as $header) {
			if (preg_match('#^HTTP/\\S+\\s+(\\d{3})#', $header, $matches)) { $status = (int) $matches[1]; break; }
		}
		$error = '';
		if ($response === false) { $lastError = error_get_last(); $error = (string) ($lastError['message'] ?? 'HTTP stream gagal terhubung.'); }
		return array($response, $status, $error);
	}

	private function queueRtwtOutbox(array $payload, $photoPath, $operation, $status, $error, $response = null)
	{
		try {
			$reference = trim((string) ($payload['source_reference'] ?? ''));
			if ($reference === '') return;
			$sql = "INSERT INTO rtwt_sync_outbox(source_reference,operation,payload,photo_path,status,attempts,next_attempt_at,last_error,last_response)
				VALUES(?,?,CAST(? AS jsonb),?,?,1,NOW()+INTERVAL '1 minute',?,CAST(? AS jsonb))
				ON CONFLICT(source_reference,operation) DO UPDATE SET payload=EXCLUDED.payload,photo_path=EXCLUDED.photo_path,status=EXCLUDED.status,next_attempt_at=EXCLUDED.next_attempt_at,last_error=EXCLUDED.last_error,last_response=EXCLUDED.last_response,updated_at=NOW(),synced_at=NULL";
			$this->GetModel()->rawQuery($sql, array($reference, $operation, json_encode($payload, JSON_UNESCAPED_UNICODE), $photoPath, $status, substr((string) $error, 0, 2000), json_encode($response ?: array(), JSON_UNESCAPED_UNICODE)));
		} catch (Throwable $e) {
			error_log('RTWT outbox tidak dapat disimpan: ' . $e->getMessage());
		}
	}

	private function markRtwtOutboxSynced($reference, $operation, $response = null)
	{
		try {
			$this->GetModel()->rawQuery("UPDATE rtwt_sync_outbox SET status='SYNCED',last_error=NULL,last_response=CAST(? AS jsonb),synced_at=NOW(),updated_at=NOW() WHERE source_reference=? AND operation=?", array(json_encode($response ?: array(), JSON_UNESCAPED_UNICODE), $reference, $operation));
		} catch (Throwable $e) {
			// Migration outbox belum dipasang tidak boleh mengganggu alur Form AM yang sudah berjalan.
			error_log('RTWT outbox status tidak dapat diperbarui: ' . $e->getMessage());
		}
	}
}
