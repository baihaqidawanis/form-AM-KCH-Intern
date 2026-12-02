<?php

/** Read-only hints for the add form. Only completed inspections reset the interval. */
class PeriodicInspection
{
    public static function hints($db, $module, $unitId, array $master, array $visible)
    {
        if (!$unitId || !preg_match('/^[a-z0-9_]+$/D', $module)) { return array(); }
        $columns = array();
        $periodic = array();
        foreach ($master as $part) {
            $field = $part['field_name'];
            if (!isset($visible[$field]) || !in_array($part['highlight'], array('mingguan', 'bulanan'), true)
                || !preg_match('/^[a-z_][a-z0-9_]*$/D', $field)) { continue; }
            $columns[] = "MAX(created_at) FILTER (WHERE \"$field\" IN ('OK', 'NOK')) AS \"$field\"";
            $periodic[$field] = $part;
        }
        if (!$columns) { return array(); }
        $last = $db->rawQueryOne('SELECT ' . implode(', ', $columns) . ' FROM tb_mesin_' . $module . ' WHERE mesin = ?', array($unitId));
        $hints = array();
        foreach ($periodic as $field => $part) {
            if (empty($last[$field])) {
                $hints[$field] = 'Belum ada pemeriksaan tercatat.';
                continue;
            }
            $at = new DateTimeImmutable($last[$field], new DateTimeZone('Asia/Jakarta'));
            $date = $at->format('H:i') < '06:45' ? $at->modify('-1 day') : $at;
            $range = self::nextWindow($date, (string)$part['pelaksanaan'], $part['highlight']);
            $hints[$field] = 'Terakhir diperiksa: ' . $at->format('d/m/Y H:i') . ' WIB. Saran berikutnya: ' . $range . '.';
        }
        return $hints;
    }

    public static function nextWindow(DateTimeImmutable $date, $schedule, $frequency)
    {
        $days = array('senin'=>'monday', 'selasa'=>'tuesday', 'rabu'=>'wednesday', 'kamis'=>'thursday', 'jumat'=>'friday', 'sabtu'=>'saturday', 'minggu'=>'sunday');
        $weekday = null;
        if (preg_match('/\b(senin|selasa|rabu|kamis|jumat|sabtu|minggu)\b/i', $schedule, $match)) {
            $weekday = $days[strtolower($match[1])];
        }
        $fortnight = preg_match('/\b2\s*minggu/i', $schedule);
        if ($weekday && preg_match_all('/\bW([1-5])\b/i', $schedule, $weeks)) {
            $candidate = $date->modify('next ' . $weekday);
            while (!in_array((string)ceil((int)$candidate->format('j') / 7), $weeks[1], true)) {
                $candidate = $candidate->modify('+1 week');
            }
            return $candidate->format('d/m/Y');
        }
        if ($frequency === 'bulanan' && !$fortnight) {
            $start = $date->modify('first day of next month');
            $end = $start->modify('last day of this month');
        } else {
            $start = $date->modify('monday this week')->modify($fortnight ? '+2 weeks' : '+1 week');
            $end = $start->modify('+6 days');
        }
        if ($weekday) {
            return $start->modify($start->format('l') === ucfirst($weekday) ? '+0 days' : 'next ' . $weekday)->format('d/m/Y');
        }
        return $start->format('d/m/Y') . ' – ' . $end->format('d/m/Y');
    }
}
