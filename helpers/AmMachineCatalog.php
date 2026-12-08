<?php
/**
 * Daftar tunggal modul mesin AM beserta area produksinya.
 * Dipakai Dashboard AM dan Leaderboard AM supaya pembagian area tidak dobel.
 * @category Helper
 */
class AmMachineCatalog
{
	public static function all()
	{
		return array(
			array('key' => 'cosmec', 'label' => 'Cosmec', 'area' => 'Compounding'),
			array('key' => 'fbd_jaw_chuan', 'label' => 'FBD Jaw Chuan', 'area' => 'Compounding'),
			array('key' => 'fbd_glatt', 'label' => 'FBD Glatt', 'area' => 'Compounding'),
			array('key' => 'supermixer', 'label' => 'Supermixer', 'area' => 'Compounding'),
			array('key' => 'granulator', 'label' => 'Granulator', 'area' => 'Compounding'),
			array('key' => 'storage_tank', 'label' => 'Storage Tank Silverson', 'area' => 'Compounding'),
			array('key' => 'storage_tank_tetrapak', 'label' => 'Storage Tank Tetrapak', 'area' => 'Compounding'),
			array('key' => 'mixing_tank', 'label' => 'Mixing Tank', 'area' => 'Compounding'),
			array('key' => 'sig', 'label' => 'SIG', 'area' => 'Filling'),
			array('key' => 'joeya', 'label' => 'JOYEA', 'area' => 'Filling'),
			array('key' => 'illapak_1_2', 'label' => 'Ilapak 1 - 2', 'area' => 'Filling'),
			array('key' => 'illapak_3_12', 'label' => 'Ilapak 3 - 12', 'area' => 'Filling'),
			array('key' => 'unifill_b', 'label' => 'Unifill', 'area' => 'Filling'),
			array('key' => 'jihcheng', 'label' => 'Jihcheng', 'area' => 'Kemas'),
			array('key' => 'jinsung_1_4', 'label' => 'Jinsung 1 - 4', 'area' => 'Kemas'),
			array('key' => 'jinsung_5', 'label' => 'Jinsung 5', 'area' => 'Kemas'),
			array('key' => 'chimei', 'label' => 'Chimei', 'area' => 'Wrapping & Pack Cartoning'),
			array('key' => 'temach', 'label' => 'Temach', 'area' => 'Wrapping & Pack Cartoning'),
			array('key' => 'best_pack', 'label' => 'Best Pack', 'area' => 'Wrapping & Pack Cartoning'),
			array('key' => 'check_weigher', 'label' => 'Check Weigher', 'area' => 'Wrapping & Pack Cartoning'),
			array('key' => 'conveyor_sig', 'label' => 'Conveyor SIG', 'area' => 'Wrapping & Pack Cartoning'),
		);
	}

	/** Nama area unik sesuai urutan katalog. */
	public static function areas()
	{
		return array_values(array_unique(array_column(self::all(), 'area')));
	}

	/** Modul pada satu area; null berarti semua area. */
	public static function byArea($area = null)
	{
		if ($area === null || $area === '') {
			return self::all();
		}
		return array_values(array_filter(self::all(), function ($machine) use ($area) {
			return $machine['area'] === $area;
		}));
	}
}
