<?php

class PackagingProgress
{
    /** A unit contributes once per operational day, regardless of shift or approval. */
    public static function forDate(array $machines, array $rows, $date)
    {
        $allowed = array_column($machines, null, 'key');
        $filled = array();
        foreach ($rows as $row) {
            if (substr((string)$row['operational_date'], 0, 10) === $date) {
                $filled[$row['machine_key']][self::unitKey($row['machine_name'])] = true;
            }
        }

        $bundles = array();
        $chimei = array(1=>'12A', 2=>'4B', 3=>'10A', 4=>'11A');
        for ($i = 1; $i <= 5; $i++) {
            $line = 'Jinsung ' . $i;
            $bundles[$line] = array(
                ($i === 5 ? 'jinsung_5' : 'jinsung_1_4') => $line,
                ($i === 5 ? 'temach' : 'chimei') => $i === 5 ? 'Temach' : "Chimei {$chimei[$i]} (JS $i)",
                'best_pack' => 'Best Pack (non Inkjet) - ' . $line,
                'check_weigher' => 'Check Weigher ' . $line,
            );
        }
        $bundles['Kemas Ilapak 1'] = array('chimei'=>'Chimei 6A (Ilapak 1)', 'best_pack'=>'Kemas Best Pack - Ilapak 1');
        $bundles['Kemas Ilapak 11'] = array('chimei'=>'Chimei 9A (Ilapak 11)', 'best_pack'=>'Best Pack (non Inkjet) - Ilapak 11');
        $bundles['Kemas Unifill B'] = array('jihcheng'=>'Jihcheng', 'chimei'=>'Chimei 5B (Unifill B)', 'best_pack'=>'Best Pack (non Inkjet) - Unifill B');
        $bundles['Kemas SIG 6'] = array('chimei'=>'Chimei 1A (SIG 6)', 'best_pack'=>'Kemas Best Pack - SIG 6', 'conveyor_sig'=>'Conveyor SIG 6');
        $bundles['Kemas SIG 5'] = array('best_pack'=>'Kemas Best Pack - SIG 5', 'conveyor_sig'=>'Conveyor SIG 5');
        $bundles['Kemas JOYEA'] = array('best_pack'=>'Kemas Best Pack - Joyea');

        $result = array();
        foreach ($bundles as $line => $members) {
            $units = array();
            foreach ($members as $module => $name) {
                if (!isset($allowed[$module])) { continue; }
                $units[$name] = isset($filled[$module][self::unitKey($name)]);
            }
            if ($units) { $result[$line] = $units; }
        }
        return $result;
    }

    private static function unitKey($name)
    {
        return preg_replace('/[^a-z0-9]/', '', str_replace('illapak', 'ilapak', strtolower($name)));
    }
}
