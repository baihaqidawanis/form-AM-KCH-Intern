<?php

/**
 * Jam shift dan status/catatan "Mesin OFF" untuk form AM.
 * Dipakai bersama oleh form isian, overview, report, Dashboard, Leaderboard, dan export.
 */
final class ShiftWindow
{
	/** Penanda catatan lama untuk pengisian di luar jam shift. */
	private const OFF_PREFIX = 'Mesin OFF';
	/** Penanda khusus untuk record Mesin OFF murni dari operator (tanpa checklist part). */
	private const OFF_RECORD_PREFIX = 'Mesin OFF (Tidak Beroperasi)';
	private const OFF_REASON_MAX = 180;

	/**
	 * Rentang jam shift.
	 * Hari kerja normal (8 jam): S1 06:30-15:15, S2 15:00-22:45, S3 22:30-06:45.
	 * Hari lembur / Holiday/Off (7 jam, 1 jam lebih cepat): S1 06:30-14:30, S2 14:00-22:00, S3 21:30-05:45.
	 * @return array{0:DateTimeImmutable,1:DateTimeImmutable}|null
	 */
	private static function bounds($shift, $operationalDate, $isOvertime = false)
	{
		$tz = new DateTimeZone('Asia/Jakarta');
		$date = new DateTimeImmutable((string)$operationalDate, $tz);
		$day = $date->format('Y-m-d');
		$nextDay = $date->modify('+1 day')->format('Y-m-d');
		$windows = $isOvertime
			? array(
				'1' => array($day . ' 06:30:00', $day . ' 14:30:00'),
				'2' => array($day . ' 14:00:00', $day . ' 22:00:00'),
				'3' => array($day . ' 21:30:00', $nextDay . ' 05:45:00'),
			)
			: array(
				'1' => array($day . ' 06:30:00', $day . ' 15:15:00'),
				'2' => array($day . ' 15:00:00', $day . ' 22:45:00'),
				'3' => array($day . ' 22:30:00', $nextDay . ' 06:45:00'),
			);
		$shift = self::normalize($shift);
		if (!isset($windows[$shift])) { return null; }
		return array(new DateTimeImmutable($windows[$shift][0], $tz), new DateTimeImmutable($windows[$shift][1], $tz));
	}

	public static function normalize($shift)
	{
		return preg_replace('/^shift\s*/i', '', trim((string)$shift)) ?: '1';
	}

	/** Apakah waktu pengisian berada di luar jam shift-nya? */
	public static function isOutside($shift, $createdAt, $operationalDate = null, $isOvertime = false)
	{
		if (empty($createdAt)) { return false; }
		try {
			$bounds = self::bounds($shift, $operationalDate ?: substr((string)$createdAt, 0, 10), (bool)$isOvertime);
			if (!$bounds) { return false; }
			$submittedAt = new DateTimeImmutable((string)$createdAt, new DateTimeZone('Asia/Jakarta'));
			return $submittedAt < $bounds[0] || $submittedAt > $bounds[1];
		} catch (Throwable $e) { return false; }
	}

	/** Contoh: "15.00-22.45" atau "14.00-22.00" (hari lembur). */
	public static function label($shift, $operationalDate, $isOvertime = false)
	{
		try { $bounds = self::bounds($shift, $operationalDate, (bool)$isOvertime); } catch (Throwable $e) { $bounds = null; }
		return $bounds ? $bounds[0]->format('H.i') . '-' . $bounds[1]->format('H.i') : '';
	}

	private static function cleanReason($reason)
	{
		$clean = trim((string)preg_replace('/[[:cntrl:]\s]+/u', ' ', is_string($reason) ? $reason : ''));
		return mb_substr($clean, 0, self::OFF_REASON_MAX);
	}

	/** Catatan yang disimpan bila pengisi menandai mesin OFF saat isi di luar jam shift. */
	public static function composeOffNote($reason)
	{
		$reason = self::cleanReason($reason);
		return self::OFF_PREFIX . ($reason !== '' ? ': ' . $reason : '');
	}

	/** Penanda yang disimpan untuk record Mesin OFF murni oleh operator (tanpa checklist). */
	public static function composeOffRecord($reason)
	{
		$reason = self::cleanReason($reason);
		return self::OFF_RECORD_PREFIX . ($reason !== '' ? ': ' . $reason : '');
	}

	/** True jika baris ini adalah record Mesin OFF murni (mesin tidak jalan di shift tsb). */
	public static function isOffRecord($row)
	{
		$note = trim((string)(is_array($row) ? ($row['kendala'] ?? '') : $row));
		return $note === self::OFF_RECORD_PREFIX || strpos($note, self::OFF_RECORD_PREFIX . ': ') === 0;
	}

	/** Ekstrak alasan dari record Mesin OFF murni. */
	public static function offReason($row)
	{
		$note = trim((string)(is_array($row) ? ($row['kendala'] ?? '') : $row));
		$prefix = self::OFF_RECORD_PREFIX . ': ';
		if (strpos($note, $prefix) === 0) {
			return trim(substr($note, strlen($prefix)));
		}
		return '';
	}

	/** Predikat SQL untuk mendeteksi record Mesin OFF murni (untuk Leaderboard & Dashboard). */
	public static function offRecordSqlCondition($alias = 'f')
	{
		$col = $alias !== '' ? ($alias . '.kendala') : 'kendala';
		return "COALESCE({$col}, '') LIKE '" . self::OFF_RECORD_PREFIX . "%'";
	}

	/** Catatan Mesin OFF milik satu form (baik OFF murni maupun catatan di luar jam shift). */
	public static function offNote($row)
	{
		$note = trim((string)($row['kendala'] ?? ''));
		if (self::isOffRecord($note)) {
			$reason = self::offReason($note);
			return self::OFF_PREFIX . ($reason !== '' ? ': ' . $reason : '');
		}
		return ($note === self::OFF_PREFIX || strpos($note, self::OFF_PREFIX . ': ') === 0) ? $note : '';
	}

	/** Badge HTML siap cetak (sudah di-escape). */
	public static function offBadge($row, $prefix = '')
	{
		$note = self::offNote($row);
		if ($note === '') { return ''; }
		return '<div class="small text-muted mt-1"><i class="fa fa-power-off"></i> ' . htmlspecialchars($prefix . $note, ENT_QUOTES, 'UTF-8') . '</div>';
	}
}
