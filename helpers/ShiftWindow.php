<?php

/**
 * Jam shift dan catatan "Mesin OFF" untuk pengisian di luar jam shift.
 * Dipakai bersama oleh form isian, overview, report, dan export.
 */
final class ShiftWindow
{
	/** Penanda pada kolom `kendala` di tabel form; isi lama tanpa penanda ini diabaikan. */
	private const OFF_PREFIX = 'Mesin OFF';
	private const OFF_REASON_MAX = 200;

	/** @return array{0:DateTimeImmutable,1:DateTimeImmutable}|null */
	private static function bounds($shift, $operationalDate)
	{
		$tz = new DateTimeZone('Asia/Jakarta');
		$date = new DateTimeImmutable((string)$operationalDate, $tz);
		$day = $date->format('Y-m-d');
		$windows = array(
			'1' => array($day . ' 06:30:00', $day . ' 15:15:00'),
			'2' => array($day . ' 15:00:00', $day . ' 22:45:00'),
			'3' => array($day . ' 22:30:00', $date->modify('+1 day')->format('Y-m-d') . ' 06:45:00'),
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
	public static function isOutside($shift, $createdAt, $operationalDate = null)
	{
		if (empty($createdAt)) { return false; }
		try {
			$bounds = self::bounds($shift, $operationalDate ?: substr((string)$createdAt, 0, 10));
			if (!$bounds) { return false; }
			$submittedAt = new DateTimeImmutable((string)$createdAt, new DateTimeZone('Asia/Jakarta'));
			return $submittedAt < $bounds[0] || $submittedAt > $bounds[1];
		} catch (Throwable $e) { return false; }
	}

	/** Contoh: "15.00-22.45". */
	public static function label($shift, $operationalDate)
	{
		try { $bounds = self::bounds($shift, $operationalDate); } catch (Throwable $e) { $bounds = null; }
		return $bounds ? $bounds[0]->format('H.i') . '-' . $bounds[1]->format('H.i') : '';
	}

	/** Catatan yang disimpan bila pengisi menandai mesin OFF. */
	public static function composeOffNote($reason)
	{
		$reason = trim((string)preg_replace('/[[:cntrl:]\s]+/u', ' ', is_string($reason) ? $reason : ''));
		$reason = mb_substr($reason, 0, self::OFF_REASON_MAX);
		return self::OFF_PREFIX . ($reason !== '' ? ': ' . $reason : '');
	}

	/** Catatan Mesin OFF milik satu form, atau string kosong. */
	public static function offNote($row)
	{
		$note = trim((string)($row['kendala'] ?? ''));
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
