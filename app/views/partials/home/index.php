<?php
$page_id = null;
$comp_model = new SharedController;
$current_page = $this->set_current_page_link();

$home_areas = array(
    array(
        'label' => 'Compounding',
        'color' => '#007A33',
        'machines' => array(
            array('path' => 'cosmec', 'label' => 'Cosmec'),
            array('path' => 'fbd_glatt', 'label' => 'FBD Glatt'),
            array('path' => 'fbd_jaw_chuan', 'label' => 'FBD Jaw Chuan'),
            array('path' => 'granulator', 'label' => 'Granulator'),
            array('path' => 'mixing_tank', 'label' => 'Mixing Tank'),
            array('path' => 'storage_tank', 'label' => 'Storage Tank Silverson'),
            array('path' => 'storage_tank_tetrapak', 'label' => 'Storage Tank Tetrapak'),
            array('path' => 'supermixer', 'label' => 'Supermixer'),
        ),
    ),
    array(
        'label' => 'Filling',
        'color' => '#5EA832',
        'machines' => array(
            array('path' => 'illapak_1_2', 'label' => 'Ilapak 1 - 2'),
            array('path' => 'illapak_3_12', 'label' => 'Ilapak 3 - 12'),
            array('path' => 'joeya', 'label' => 'JOYEA'),
            array('path' => 'sig', 'label' => 'SIG'),
            array('path' => 'unifill_b', 'label' => 'Unifill'),
        ),
    ),
    array(
        'label' => 'Kemas',
        'color' => '#475569',
        'machines' => array(
            array('path' => 'jihcheng', 'label' => 'Jihcheng'),
            array('path' => 'jinsung_1_4', 'label' => 'Jinsung 1 - 4'),
            array('path' => 'jinsung_5', 'label' => 'Jinsung 5'),
        ),
    ),
    array(
        'label' => 'Wrapping & Pack',
        'color' => '#94A3B8',
        'machines' => array(
            array('path' => 'best_pack', 'label' => 'Best Pack'),
            array('path' => 'check_weigher', 'label' => 'Check Weigher'),
            array('path' => 'chimei', 'label' => 'Chimei'),
            array('path' => 'conveyor_sig', 'label' => 'Conveyor SIG'),
            array('path' => 'temach', 'label' => 'Temach'),
        ),
    ),
);

/*
 * Staff/Operator (role 4/5) hanya melihat mesin di area penugasannya, sama
 * seperti sidebar dan Dashboard AM. Filter dijalankan sebelum getcount_*()
 * supaya mesin yang tidak diizinkan tidak ikut di-query.
 */
$home_role = intval(get_active_user('user_role_id'));
$home_user_area = trim((string) get_active_user('area'));
$home_restricted = in_array($home_role, array(4, 5), true)
    && strtolower(preg_replace('/\s+/', ' ', $home_user_area)) !== 'semua area';

$allowed_machine_keys = array();
foreach ($home_areas as $area_index => $ha) {
    $visible = array();
    foreach ($ha['machines'] as $hm) {
        if (!preg_match('/^[a-z0-9_]+$/', $hm['path']) || !ACL::is_machine_allowed($hm['path'])) {
            continue;
        }
        $count_method = 'getcount_' . $hm['path'];
        $hm['count'] = intval($comp_model->$count_method());
        $visible[] = $hm;
        $allowed_machine_keys[] = $hm['path'];
    }
    if (empty($visible)) {
        unset($home_areas[$area_index]);
        continue;
    }
    $home_areas[$area_index]['machines'] = $visible;
}
$home_areas = array_values($home_areas);
$home_area_count = count($home_areas);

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
    if (empty($allowed_machine_keys)) {
        throw new RuntimeException('Tidak ada modul mesin yang diizinkan untuk akun ini.');
    }
    $home_db = $comp_model->GetModel();
    $key_placeholders = implode(', ', array_fill(0, count($allowed_machine_keys), '?'));
    $u_row = $home_db->rawQueryOne(
        "SELECT COUNT(DISTINCT u.mesin_id) FILTER (WHERE h.id IS NULL) AS active_units
         FROM machine_module_units u
         JOIN mesin m ON m.id = u.mesin_id
         LEFT JOIN riwayat_status_mesin h ON h.mesin_id = m.id AND h.ended_at IS NULL
         WHERE u.machine_key IN ({$key_placeholders})",
        $allowed_machine_keys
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

/* Area yang tampil < 4 (Staff/Operator per area): kolom ikut jumlah area, lembar tidak melebar kosong. */
.am-home-sheet--areas-1 { max-width: 460px; }
.am-home-sheet--areas-2 { max-width: 880px; }
.am-home-sheet--areas-3 { max-width: 1240px; }
.am-home-columns--areas-1 { grid-template-columns: minmax(0, 1fr); }
.am-home-columns--areas-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.am-home-columns--areas-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.am-home-empty { color: var(--ak-muted, #6E6E73); font-size: .9rem; margin: 0; text-align: center; padding: 18px 0; }

@media (max-width: 1199.98px) {
    .am-home-columns, .am-home-columns--areas-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 22px; }
    .am-home-columns--areas-1 { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 575.98px) {
    .am-home-columns, .am-home-columns--areas-2, .am-home-columns--areas-3 { grid-template-columns: 1fr; gap: 20px; }
    .am-home-sheet { padding: 16px; }
}
</style>

<section class="am-home">
    <div class="container-fluid">
        <div class="am-home-head d-flex flex-wrap align-items-end justify-content-between">
            <div>
                <h1 class="am-home-title">Daftar Mesin AM</h1>
                <p class="am-home-sub">Pilih mesin untuk mengisi atau melihat riwayat Autonomous Maintenance hari ini<?php if ($home_restricted) { ?> &middot; Area penugasan Anda: <strong><?php echo htmlspecialchars($home_user_area !== '' ? $home_user_area : '-'); ?></strong><?php } ?></p>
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

        <?php $home_layout_suffix = ($home_area_count > 0 && $home_area_count < 4) ? ' am-home-sheet--areas-' . $home_area_count : ''; ?>
        <div class="am-home-sheet<?php echo $home_layout_suffix; ?>">
            <?php if ($home_area_count === 0) { ?>
                <p class="am-home-empty">Belum ada mesin yang terhubung dengan area penugasan akun Anda. Hubungi administrator untuk memperbarui area akun.</p>
            <?php } ?>
            <div class="am-home-columns<?php echo str_replace('am-home-sheet--', 'am-home-columns--', $home_layout_suffix); ?>">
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
