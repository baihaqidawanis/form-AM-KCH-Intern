<?php
$page_id = null;
$comp_model = new SharedController;
$current_page = $this->set_current_page_link();

$home_areas = array(
    array(
        'label' => 'Compounding',
        'color' => '#007A33',
        'machines' => array(
            array('path' => 'cosmec', 'label' => 'Cosmec', 'count' => intval($comp_model->getcount_cosmec())),
            array('path' => 'fbd_glatt', 'label' => 'FBD Glatt', 'count' => intval($comp_model->getcount_fbd_glatt())),
            array('path' => 'fbd_jaw_chuan', 'label' => 'FBD Jaw Chuan', 'count' => intval($comp_model->getcount_fbd_jaw_chuan())),
            array('path' => 'granulator', 'label' => 'Granulator', 'count' => intval($comp_model->getcount_granulator())),
            array('path' => 'mixing_tank', 'label' => 'Mixing Tank', 'count' => intval($comp_model->getcount_mixing_tank())),
            array('path' => 'storage_tank', 'label' => 'Storage Tank Silverson', 'count' => intval($comp_model->getcount_storage_tank())),
            array('path' => 'storage_tank_tetrapak', 'label' => 'Storage Tank Tetrapak', 'count' => intval($comp_model->getcount_storage_tank_tetrapak())),
            array('path' => 'supermixer', 'label' => 'Supermixer', 'count' => intval($comp_model->getcount_supermixer())),
        ),
    ),
    array(
        'label' => 'Filling',
        'color' => '#5EA832',
        'machines' => array(
            array('path' => 'illapak_1_2', 'label' => 'Ilapak 1 - 2', 'count' => intval($comp_model->getcount_illapak_1_2())),
            array('path' => 'illapak_3_12', 'label' => 'Ilapak 3 - 12', 'count' => intval($comp_model->getcount_illapak_3_12())),
            array('path' => 'joeya', 'label' => 'JOYEA', 'count' => intval($comp_model->getcount_joeya())),
            array('path' => 'sig', 'label' => 'SIG', 'count' => intval($comp_model->getcount_sig())),
            array('path' => 'unifill_b', 'label' => 'Unifill', 'count' => intval($comp_model->getcount_unifill_b())),
        ),
    ),
    array(
        'label' => 'Kemas',
        'color' => '#475569',
        'machines' => array(
            array('path' => 'jihcheng', 'label' => 'Jihcheng', 'count' => intval($comp_model->getcount_jihcheng())),
            array('path' => 'jinsung_1_4', 'label' => 'Jinsung 1 - 4', 'count' => intval($comp_model->getcount_jinsung_1_4())),
            array('path' => 'jinsung_5', 'label' => 'Jinsung 5', 'count' => intval($comp_model->getcount_jinsung_5())),
        ),
    ),
    array(
        'label' => 'Wrapping & Pack',
        'color' => '#94A3B8',
        'machines' => array(
            array('path' => 'best_pack', 'label' => 'Best Pack', 'count' => intval($comp_model->getcount_best_pack())),
            array('path' => 'check_weigher', 'label' => 'Check Weigher', 'count' => intval($comp_model->getcount_check_weigher())),
            array('path' => 'chimei', 'label' => 'Chimei', 'count' => intval($comp_model->getcount_chimei())),
            array('path' => 'conveyor_sig', 'label' => 'Conveyor SIG', 'count' => intval($comp_model->getcount_conveyor_sig())),
            array('path' => 'temach', 'label' => 'Temach', 'count' => intval($comp_model->getcount_temach())),
        ),
    ),
);

$total_today = 0;
foreach ($home_areas as $ha) {
    foreach ($ha['machines'] as $hm) {
        $total_today += $hm['count'];
    }
}

/* Hitung jumlah unit fisik aktif & unit terisi hari ini (selaras dengan Dashboard AM). */
$active_physical_units = 0;
$filled_physical_units = 0;
try {
    $home_db = $comp_model->GetModel();
    $u_row = $home_db->rawQueryOne(
        "SELECT COUNT(DISTINCT u.mesin_id) FILTER (WHERE h.id IS NULL) AS active_units
         FROM machine_module_units u
         JOIN mesin m ON m.id = u.mesin_id
         LEFT JOIN riwayat_status_mesin h ON h.mesin_id = m.id AND h.ended_at IS NULL"
    );
    $active_physical_units = intval($u_row['active_units'] ?? 0);
    if ($total_today > 0) {
        $tz_now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        if ($tz_now->format('H:i') < '06:45') { $tz_now = $tz_now->modify('-1 day'); }
        $op_today = $tz_now->format('Y-m-d');
        $u_branches = array();
        $u_params = array();
        foreach ($home_areas as $ha) {
            foreach ($ha['machines'] as $hm) {
                if ($hm['count'] > 0 && preg_match('/^[a-z0-9_]+$/', $hm['path'])) {
                    $u_branches[] = "SELECT mesin FROM tb_mesin_{$hm['path']} WHERE COALESCE(operational_date, DATE(created_at)) = ?";
                    $u_params[] = $op_today;
                }
            }
        }
        if (!empty($u_branches)) {
            $f_row = $home_db->rawQueryOne("SELECT COUNT(DISTINCT mesin) AS filled FROM (" . implode(" UNION ALL ", $u_branches) . ") t", $u_params);
            $filled_physical_units = intval($f_row['filled'] ?? 0);
        }
    }
} catch (Throwable $e) {
    $active_physical_units = 0;
}
?>

<style>
.am-home { padding: 8px 0 32px; color: var(--ak-text, #1D1D1F); }
.am-home-head { gap: 16px; margin-bottom: 18px; }
.am-home-title { font-size: 1.52rem; font-weight: 650; letter-spacing: -.03em; margin: 0 0 4px; }
.am-home-sub { color: var(--ak-muted, #6E6E73); font-size: .86rem; margin: 0; }
.am-home-stats {
    display: flex;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
}
.am-home-kpi {
    display: inline-flex;
    align-items: baseline;
    gap: 6px;
    font-size: .84rem;
    color: var(--ak-muted, #6E6E73);
}
.am-home-kpi strong {
    font-size: 1.15rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    color: var(--ak-green, #009639);
}
.am-home-sep { width: 1px; height: 18px; background: rgba(0, 0, 0, 0.12); }

/* Clean Editorial Directory Sheet (zero nested boxes) */
.am-home-sheet {
    background: rgba(255, 255, 255, 0.92);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border: 1px solid rgba(0, 0, 0, 0.075);
    border-radius: 14px;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.025), 0 8px 24px rgba(15, 23, 42, 0.035), inset 0 1px 0 rgba(255, 255, 255, 0.92);
    padding: 22px 24px;
}
.am-home-columns {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 28px;
    align-items: start;
}
.am-home-col { min-width: 0; }
.am-home-col-head {
    display: flex;
    align-items: center;
    gap: 8px;
    padding-bottom: 10px;
    margin-bottom: 4px;
    border-bottom: 2px solid rgba(0, 0, 0, 0.08);
}
.am-home-col-dot { width: 8px; height: 8px; border-radius: 50%; flex: 0 0 auto; }
.am-home-col-title {
    font-size: .74rem;
    font-weight: 700;
    letter-spacing: .05em;
    text-transform: uppercase;
    color: #3A3A3C;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.am-home-col-sum {
    margin-left: auto;
    font-size: .74rem;
    font-weight: 650;
    font-variant-numeric: tabular-nums;
    color: var(--ak-muted, #6E6E73);
}
.am-home-col-sum--active { color: var(--ak-green, #009639); }

.am-home-list { display: flex; flex-direction: column; }
.am-home-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 10px 8px;
    margin: 0 -8px;
    border-bottom: 1px solid rgba(0, 0, 0, 0.055);
    border-radius: 8px;
    color: var(--ak-text, #1D1D1F);
    text-decoration: none !important;
    transition: background-color .14s ease, color .14s ease;
}
.am-home-row:last-child { border-bottom-color: transparent; }
.am-home-row:hover {
    background: var(--ak-mint, #F0F8EC);
    color: var(--ak-green, #009639);
}
.am-home-row-name {
    font-size: .88rem;
    font-weight: 500;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.am-home-row:hover .am-home-row-name { font-weight: 600; }
.am-home-row-right {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    flex: 0 0 auto;
}
.am-home-row-count {
    font-size: .8rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: #AEAEB2;
    min-width: 22px;
    text-align: right;
}
.am-home-row-count--active {
    background: var(--ak-green, #009639);
    color: #FFFFFF;
    font-size: .72rem;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 999px;
    text-align: center;
}
.am-home-row-arrow {
    color: #C7C7CC;
    font-size: .9rem;
    transition: transform .14s ease, color .14s ease;
}
.am-home-row:hover .am-home-row-arrow {
    color: var(--ak-green, #009639);
    transform: translateX(2px);
}

@media (max-width: 1199.98px) { .am-home-columns { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 22px; } }
@media (max-width: 575.98px) {
    .am-home-columns { grid-template-columns: 1fr; gap: 20px; }
    .am-home-sheet { padding: 16px; }
}
</style>

<section class="am-home">
    <div class="container-fluid">
        <div class="am-home-head d-flex flex-wrap align-items-end justify-content-between">
            <div>
                <h1 class="am-home-title">Daftar Mesin AM</h1>
                <p class="am-home-sub">Pilih mesin untuk mengisi atau melihat riwayat Autonomous Maintenance hari ini</p>
            </div>
            <div class="am-home-stats">
                <span class="am-home-kpi"><strong><?php echo $total_today; ?></strong> form hari ini</span>
                <?php if ($active_physical_units > 0) { ?>
                    <span class="am-home-sep" aria-hidden="true"></span>
                    <span class="am-home-kpi"><strong><?php echo $filled_physical_units; ?>/<?php echo $active_physical_units; ?></strong> unit mesin aktif</span>
                <?php } ?>
                <a class="btn btn-sm btn-outline-primary ml-1" href="<?php print_link('dashboard'); ?>">Buka Dashboard <i class="fa fa-angle-right ml-1"></i></a>
            </div>
        </div>

        <div class="am-home-sheet">
            <div class="am-home-columns">
                <?php foreach ($home_areas as $area) {
                    $area_sum = 0;
                    foreach ($area['machines'] as $m) { $area_sum += $m['count']; }
                ?>
                    <div class="am-home-col">
                        <div class="am-home-col-head">
                            <span class="am-home-col-dot" style="background: <?php echo $area['color']; ?>;"></span>
                            <span class="am-home-col-title"><?php echo htmlspecialchars($area['label']); ?></span>
                            <span class="am-home-col-sum <?php echo $area_sum > 0 ? 'am-home-col-sum--active' : ''; ?>" title="Total form hari ini"><?php echo $area_sum; ?> form</span>
                        </div>
                        <div class="am-home-list">
                            <?php foreach ($area['machines'] as $machine) { ?>
                                <a class="am-home-row" href="<?php print_link($machine['path'] . '/'); ?>">
                                    <span class="am-home-row-name"><?php echo htmlspecialchars($machine['label']); ?></span>
                                    <span class="am-home-row-right">
                                        <span class="am-home-row-count <?php echo $machine['count'] > 0 ? 'am-home-row-count--active' : ''; ?>" title="Form terisi hari ini"><?php echo $machine['count']; ?></span>
                                        <i class="fa fa-angle-right am-home-row-arrow" aria-hidden="true"></i>
                                    </span>
                                </a>
                            <?php } ?>
                        </div>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>
</section>
