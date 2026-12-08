<?php
$data = is_array($this->view_data) ? $this->view_data : array();
$raw_days = $data['days'] ?? 7;
$is_all_period = ($raw_days === 'all');
$days = $is_all_period ? 'all' : (in_array(intval($raw_days), array(7, 30), true) ? intval($raw_days) : 7);
$period_tag_label = $is_all_period ? 'Semua waktu' : ($days . ' hari terakhir');
$period_short_label = $is_all_period ? 'semua waktu' : ($days . ' hari');
$period_micro_label = $is_all_period ? 'Total semua' : ('Total ' . $days . ' hari');
$chart_sub_prefix = $is_all_period ? 'Rekap per bulan (semua data)' : ($days . ' hari terakhir');
$chart_title_volume = $is_all_period ? 'Aktivitas Pengisian Bulanan per Area' : 'Aktivitas Pengisian Harian per Area';
$chart_title_nok = $is_all_period ? 'Temuan Kendala Bulanan per Area' : 'Temuan Kendala Harian per Area';
$summary = array_merge(array(
    'today_total' => 0,
    'urgent_total' => 0,
    'approved_total' => 0,
    'approved_percent' => 0,
), is_array($data['summary'] ?? null) ? $data['summary'] : array());
$analytics = array_merge(array(
    'period_total' => 0,
    'period_approved' => 0,
    'period_pending' => 0,
    'period_nok_sessions' => 0,
    'period_nok_parts' => 0,
    'first_pass_ok_rate' => 100,
    'period_approval_rate' => 0,
    'overdue_total' => 0,
    'active_modules_today' => 0,
    'total_modules' => 0,
    'filled_units_today' => 0,
    'active_units_total' => 0,
    'deactivated_units_total' => 0,
    'area_submissions' => array(),
    'area_nok_parts' => array(),
    'shift_period' => array('1' => 0, '2' => 0, '3' => 0),
    'shift_today' => array('1' => 0, '2' => 0, '3' => 0),
    'volume_trend' => array('labels' => array(), 'areas' => array()),
), is_array($data['analytics'] ?? null) ? $data['analytics'] : array());

$trend = is_array($data['trend'] ?? null) ? $data['trend'] : array('labels' => array(), 'areas' => array());
$volume_trend = is_array($analytics['volume_trend'] ?? null) ? $analytics['volume_trend'] : array('labels' => array(), 'areas' => array());
$queue = is_array($data['queue'] ?? null) ? $data['queue'] : array();
$machine_groups = is_array($data['machine_groups'] ?? null) ? $data['machine_groups'] : array();
$packaging_progress = is_array($data['packaging_progress'] ?? null) ? $data['packaging_progress'] : array();
$load_error = !empty($data['load_error']);
$operational_date = (string)($data['operational_date'] ?? date('Y-m-d'));
$operational_timestamp = strtotime($operational_date);
$operational_label = $operational_timestamp ? date('d M Y', $operational_timestamp) : $operational_date;
$escape = function($value){
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

$area_colors = array(
    'Compounding' => '#007A33',
    'Filling' => '#5EA832',
    'Kemas' => '#475569',
    'Wrapping & Pack Cartoning' => '#94A3B8',
);
$area_short = array(
    'Compounding' => 'Compounding',
    'Filling' => 'Filling',
    'Kemas' => 'Kemas',
    'Wrapping & Pack Cartoning' => 'Wrapping & Pack',
);
$visible_groups = array();
foreach ($machine_groups as $area_name => $machines_list) {
    if (is_array($machines_list) && !empty($machines_list)) {
        usort($machines_list, function($a, $b){
            return strnatcasecmp((string)($a['label'] ?? $a['key'] ?? ''), (string)($b['label'] ?? $b['key'] ?? ''));
        });
        $visible_groups[$area_name] = $machines_list;
    }
}
$has_packaging = !empty($packaging_progress);
$packaging_done_total = 0;
$packaging_unit_total = 0;
foreach ($packaging_progress as $line_units) {
    if (is_array($line_units)) {
        $packaging_done_total += count(array_filter($line_units));
        $packaging_unit_total += count($line_units);
    }
}

$today_total = intval($summary['today_total']);
$urgent_total = intval($summary['urgent_total']);
$approved_total = intval($summary['approved_total']);
$approved_percent = max(0, min(100, intval($summary['approved_percent'])));

$period_total = intval($analytics['period_total']);
$period_nok_sessions = intval($analytics['period_nok_sessions']);
$period_nok_parts = intval($analytics['period_nok_parts']);
$period_ok_sessions = max(0, $period_total - $period_nok_sessions);
$first_pass_ok_rate = max(0, min(100, intval($analytics['first_pass_ok_rate'])));
$overdue_total = intval($analytics['overdue_total']);
$filled_units_today = intval($analytics['filled_units_today']);
$active_units_total = max(0, intval($analytics['active_units_total']));
$deactivated_units_total = max(0, intval($analytics['deactivated_units_total']));
$unit_coverage_pct = $active_units_total > 0 ? round(($filled_units_today / $active_units_total) * 100) : 0;

$ok_bar_pct = $period_total > 0 ? round(($period_ok_sessions / $period_total) * 100, 1) : 0;
$nok_bar_pct = $period_total > 0 ? max(0, round(100 - $ok_bar_pct, 1)) : 0;

$area_submissions = is_array($analytics['area_submissions'] ?? null) ? $analytics['area_submissions'] : array();
$shift_period = is_array($analytics['shift_period'] ?? null) ? $analytics['shift_period'] : array('1' => 0, '2' => 0, '3' => 0);
$shift_today = is_array($analytics['shift_today'] ?? null) ? $analytics['shift_today'] : array('1' => 0, '2' => 0, '3' => 0);
$shift_max = max(1, intval($shift_period['1'] ?? 0), intval($shift_period['2'] ?? 0), intval($shift_period['3'] ?? 0));
$default_chart_mode = $period_nok_parts > 0 ? 'nok' : 'volume';

/* Precompute exact SVG donut segments (zero Chart.js aspect-ratio drift) */
$donut_radius = 46;
$donut_circumference = 2 * M_PI * $donut_radius;
$non_zero_areas = 0;
foreach ($area_colors as $area_label => $hex) {
    if (intval($area_submissions[$area_label] ?? 0) > 0) {
        $non_zero_areas++;
    }
}
$donut_segments = array();
$donut_offset = 0.0;
if ($period_total > 0) {
    foreach ($area_colors as $area_label => $hex) {
        $cnt = intval($area_submissions[$area_label] ?? 0);
        if ($cnt <= 0) {
            continue;
        }
        $seg_len = ($cnt / $period_total) * $donut_circumference;
        $draw_len = $non_zero_areas > 1 ? max(2.0, $seg_len - 2.5) : $donut_circumference;
        $donut_segments[] = array(
            'label' => $area_short[$area_label] ?? $area_label,
            'count' => $cnt,
            'pct' => round(($cnt / $period_total) * 100),
            'color' => $hex,
            'dash' => round($draw_len, 2) . ' ' . round($donut_circumference, 2),
            'offset' => round(-$donut_offset, 2),
        );
        $donut_offset += $seg_len;
    }
}
?>

<style>
.am-dashboard { color: var(--ak-text, #1D1D1F); padding: 6px 0 30px; }
.am-dashboard.is-loading .am-exec-grid,
.am-dashboard.is-loading .am-monitor-split { opacity: .52; pointer-events: none; transition: opacity .16s ease; }
.am-dashboard-header { gap: 16px; margin-bottom: 18px; }
.am-dashboard-title { font-size: 1.55rem; font-weight: 650; letter-spacing: -.03em; margin: 0 0 4px; color: var(--ak-text, #1D1D1F); }
.am-dashboard-subtitle { color: var(--ak-muted, #6E6E73); font-size: .85rem; margin: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.am-exec-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: .8rem;
    font-weight: 500;
    color: var(--ak-muted, #6E6E73);
}
.am-exec-status--warn { color: #B42318; font-weight: 600; }
.am-exec-status-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--ak-green, #009639);
    flex: 0 0 auto;
}
.am-exec-status--warn .am-exec-status-dot { background: #DC2626; }

/* Segmented period switcher */
.am-period-toggle {
    background: rgba(255, 255, 255, 0.84);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(0, 0, 0, 0.08);
    border-radius: 10px;
    display: inline-flex;
    padding: 3px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
}
.am-period-toggle .btn {
    border: 0 !important;
    border-radius: 7px !important;
    box-shadow: none !important;
    color: var(--ak-muted, #6E6E73) !important;
    font-size: .8rem;
    font-weight: 600;
    padding: 5px 15px !important;
    transform: none !important;
    background: transparent !important;
}
.am-period-toggle .btn.active {
    background: #FFFFFF !important;
    color: var(--ak-green, #009639) !important;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.09) !important;
}

/* Unified Clean Surface */
.am-surface {
    background: rgba(255, 255, 255, 0.92);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    border: 1px solid rgba(0, 0, 0, 0.075);
    border-radius: 14px;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.025), 0 8px 24px rgba(15, 23, 42, 0.035), inset 0 1px 0 rgba(255, 255, 255, 0.94);
    margin-bottom: 16px;
}

/* ZONE 1: Executive Summary Strip (BCG Consulting Clarity — zero box-in-box) */
.am-exec-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 1.15fr) minmax(0, 0.95fr);
    position: relative;
    z-index: 20;
}
.am-exec-panel {
    padding: 20px 24px;
    min-width: 0;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}
.am-exec-panel + .am-exec-panel {
    border-left: 1px solid rgba(0, 0, 0, 0.065);
}
.am-exec-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 14px;
}
.am-eyebrow {
    font-size: .73rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--ak-muted, #6E6E73);
    display: inline-flex;
    align-items: center;
    gap: 5px;
}
.am-eyebrow-tag {
    font-size: .72rem;
    font-weight: 500;
    color: var(--ak-muted, #6E6E73);
    white-space: nowrap;
}

/* Panel 1: Ringkasan Hari Ini & Kualitas */
.am-hero-pair {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.am-hero-value {
    font-size: 2.25rem;
    font-weight: 700;
    letter-spacing: -.045em;
    line-height: 1;
    font-variant-numeric: tabular-nums;
    color: var(--ak-text, #1D1D1F);
}
.am-hero-sub {
    font-size: .8rem;
    color: var(--ak-muted, #6E6E73);
    margin-top: 5px;
}
.am-approval-stat {
    text-align: right;
}
.am-approval-pct {
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--ak-green, #009639);
    font-variant-numeric: tabular-nums;
    line-height: 1.1;
}
.am-approval-pct--muted {
    color: var(--ak-muted, #6E6E73);
    font-weight: 600;
}
.am-approval-cap {
    font-size: .75rem;
    color: var(--ak-muted, #6E6E73);
    margin-top: 3px;
}

/* Segmented Quality Bar */
.am-seg-block { margin-bottom: 16px; }
.am-seg-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: .78rem;
    color: var(--ak-muted, #6E6E73);
    margin-bottom: 6px;
}
.am-seg-meta strong { color: var(--ak-text, #1D1D1F); font-variant-numeric: tabular-nums; }
.am-seg-track {
    height: 5px;
    border-radius: 999px;
    background: rgba(0, 0, 0, 0.065);
    display: flex;
    overflow: hidden;
    gap: 2px;
}
.am-seg-ok {
    background: var(--ak-green, #008736);
    height: 100%;
    border-radius: 999px;
}
.am-seg-nok {
    background: #DC2626;
    height: 100%;
    border-radius: 999px;
}

/* Borderless Editorial Footer Metrics (replaces nested mini-boxes) */
.am-micro-strip {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    padding-top: 12px;
    border-top: 1px solid rgba(0, 0, 0, 0.065);
}
.am-micro-item { padding-right: 10px; }
.am-micro-item + .am-micro-item {
    padding-left: 14px;
    border-left: 1px solid rgba(0, 0, 0, 0.065);
}
.am-micro-val {
    font-size: 1.05rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    color: var(--ak-text, #1D1D1F);
    line-height: 1.15;
}
.am-micro-val--danger { color: #C92A2A; }
.am-micro-val--ok { color: var(--ak-green, #009639); }
.am-micro-lbl {
    font-size: .73rem;
    color: var(--ak-muted, #6E6E73);
    margin-top: 3px;
}

/* Panel 2: Kontribusi per Area (Precision SVG Donut) */
.am-donut-layout {
    display: flex;
    align-items: center;
    gap: 20px;
    flex: 1;
}
.am-donut-box {
    position: relative;
    width: 116px;
    height: 116px;
    flex: 0 0 116px;
}
.am-donut-svg {
    width: 116px;
    height: 116px;
    display: block;
}
.am-donut-center {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    pointer-events: none;
    text-align: center;
    padding: 0 14px;
}
.am-donut-total {
    font-size: 1.38rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    line-height: 1.05;
    color: var(--ak-text, #1D1D1F);
}
.am-donut-cap {
    font-size: .66rem;
    font-weight: 600;
    color: var(--ak-muted, #6E6E73);
    margin-top: 2px;
}
.am-area-list {
    list-style: none;
    margin: 0;
    padding: 0;
    flex: 1;
    min-width: 0;
}
.am-area-row {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: .8rem;
    padding: 6px 0;
    border-bottom: 1px solid rgba(0, 0, 0, 0.045);
}
.am-area-row:last-child { border-bottom: 0; }
.am-area-swatch { width: 8px; height: 8px; border-radius: 50%; flex: 0 0 auto; }
.am-area-name { color: var(--ak-text, #1D1D1F); font-weight: 500; flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.am-area-num { font-weight: 700; font-variant-numeric: tabular-nums; color: var(--ak-text, #1D1D1F); }
.am-area-pct { font-size: .74rem; font-variant-numeric: tabular-nums; color: var(--ak-muted, #6E6E73); width: 34px; text-align: right; }

/* Panel 3: Pengisian per Shift & Cakupan Mesin */
.am-shift-list {
    display: flex;
    flex-direction: column;
    gap: 11px;
    margin-bottom: 14px;
}
.am-shift-row { display: flex; flex-direction: column; gap: 4px; }
.am-shift-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: .8rem;
}
.am-shift-name { font-weight: 600; color: var(--ak-text, #1D1D1F); }
.am-shift-stat { font-variant-numeric: tabular-nums; font-weight: 700; color: var(--ak-text, #1D1D1F); display: inline-flex; align-items: center; gap: 6px; }
.am-shift-today {
    font-weight: 600;
    font-size: .69rem;
    color: var(--ak-green, #009639);
    background: var(--ak-mint, #F0F8EC);
    padding: 1px 7px;
    border-radius: 999px;
}
.am-shift-track {
    height: 4px;
    border-radius: 999px;
    background: rgba(0, 0, 0, 0.065);
    overflow: hidden;
}
.am-shift-fill {
    height: 100%;
    border-radius: 999px;
    background: var(--ak-green, #007A33);
}
.am-shift-fill--2 { background: #475569; }
.am-shift-fill--3 { background: #94A3B8; }
.am-coverage-foot {
    padding-top: 12px;
    border-top: 1px solid rgba(0, 0, 0, 0.065);
}
.am-coverage-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: .78rem;
    margin-bottom: 6px;
}
.am-coverage-lbl { color: var(--ak-muted, #6E6E73); font-weight: 500; }
.am-coverage-val { font-weight: 700; font-variant-numeric: tabular-nums; color: var(--ak-green, #009639); }

/* Info Popover */
.am-info-popover-wrapper { position: relative; display: inline-flex; align-items: center; vertical-align: baseline; }
.am-info-trigger { background: transparent; border: none; color: var(--ak-muted, #6E6E73); cursor: pointer; font-size: .82rem; line-height: 1; padding: 0 3px; transition: color .15s ease; }
.am-info-trigger:hover, .am-info-trigger:focus { color: var(--ak-green, #009639); outline: none; }
.am-info-popover-box { position: absolute; top: calc(100% + 8px); left: 0; z-index: 1050; width: 280px; max-width: calc(100vw - 48px); background: #FFFFFF; border: 1px solid rgba(0,0,0,0.12); border-radius: 10px; box-shadow: 0 10px 28px rgba(0,0,0,0.12); padding: 12px 14px; display: none; text-transform: none; letter-spacing: normal; font-weight: 400; }
.am-info-popover-box::before { content: ''; position: absolute; top: -6px; left: 10px; width: 10px; height: 10px; background: #FFFFFF; border-left: 1px solid rgba(0,0,0,0.12); border-top: 1px solid rgba(0,0,0,0.12); transform: rotate(45deg); }
.am-info-popover-title { font-size: .8rem; font-weight: 700; color: #1D1D1F; }
.am-info-close { background: transparent; border: none; font-size: 1.2rem; line-height: 1; color: #8E8E93; cursor: pointer; padding: 0 4px; }
.am-info-close:hover { color: #1D1D1F; }
.am-info-popover-text { font-size: .78rem; color: #48484A; line-height: 1.5; margin: 0; }

/* ZONE 2: Unified Split Monitoring Panel (Chart + Queue) */
.am-monitor-split {
    display: grid;
    grid-template-columns: minmax(0, 1.85fr) minmax(310px, 1fr);
    overflow: hidden;
}
.am-monitor-pane { min-width: 0; display: flex; flex-direction: column; }
.am-monitor-pane--queue {
    border-left: 1px solid rgba(0, 0, 0, 0.065);
    background: rgba(249, 252, 248, 0.55);
}
.am-pane-head {
    align-items: flex-start;
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    padding: 18px 22px 10px;
}
.am-pane-title { font-size: .96rem; font-weight: 650; letter-spacing: -.015em; margin: 0; color: var(--ak-text, #1D1D1F); }
.am-pane-note { color: var(--ak-muted, #6E6E73); font-size: .78rem; margin: 3px 0 0; }

/* Chart Mode Switcher */
.am-chart-switch {
    display: inline-flex;
    background: rgba(0, 0, 0, 0.045);
    padding: 3px;
    border-radius: 8px;
    gap: 2px;
}
.am-chart-switch-btn {
    border: 0;
    background: transparent;
    color: var(--ak-muted, #6E6E73);
    font-size: .75rem;
    font-weight: 600;
    padding: 5px 11px;
    border-radius: 6px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all .15s ease;
}
.am-chart-switch-btn:hover { color: var(--ak-text, #1D1D1F); }
.am-chart-switch-btn.active {
    background: #FFFFFF;
    color: var(--ak-green, #009639);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.09);
}
.am-mini-badge {
    font-size: .68rem;
    font-weight: 700;
    padding: 1px 6px;
    border-radius: 999px;
    font-variant-numeric: tabular-nums;
}
.am-mini-badge--ok { background: var(--ak-mint, #F0F8EC); color: var(--ak-green, #009639); }
.am-mini-badge--nok { background: #FEECEB; color: #C92A2A; }

.am-chart-wrap { height: 288px; position: relative; padding: 8px 20px 16px; }
.am-chart-callout {
    position: absolute;
    top: 12px;
    right: 24px;
    z-index: 3;
    background: var(--ak-mint, #F0F8EC);
    border: 1px solid var(--ak-mint-border, #D1EBB8);
    color: var(--ak-green, #009639);
    font-size: .74rem;
    font-weight: 600;
    padding: 4px 11px;
    border-radius: 999px;
    display: none;
    pointer-events: none;
}

.am-alert-count {
    background: rgba(180, 35, 24, 0.08);
    border: 1px solid rgba(180, 35, 24, 0.18);
    border-radius: 999px;
    color: #B42318;
    display: inline-flex;
    align-items: center;
    font-size: .72rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    line-height: 1.2;
    padding: 3px 9px;
    white-space: nowrap;
}
.am-monitor-pane--queue .am-pane-head {
    border-bottom: 1px solid rgba(0, 0, 0, 0.055);
    padding-bottom: 12px;
}
.am-queue {
    list-style: none;
    margin: 0;
    padding: 4px 20px 14px;
    max-height: 292px;
    overflow-y: auto;
    scrollbar-width: thin;
    scrollbar-color: rgba(0,0,0,.16) transparent;
}
.am-queue::-webkit-scrollbar { width: 5px; }
.am-queue::-webkit-scrollbar-thumb { background-color: rgba(0,0,0,.16); border-radius: 999px; }
.am-queue-item {
    align-items: center;
    border-bottom: 1px solid rgba(0, 0, 0, 0.055);
    display: flex;
    gap: 12px;
    justify-content: space-between;
    padding: 12px 0;
}
.am-queue-item:last-child { border-bottom: 0; }
.am-queue-main { min-width: 0; flex: 1; }
.am-queue-machine { color: var(--ak-text, #1D1D1F); font-size: .86rem; font-weight: 650; margin: 0 0 3px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.am-queue-meta { color: var(--ak-muted, #6E6E73); font-size: .75rem; line-height: 1.4; }
.am-queue-signal {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin-top: 4px;
    font-size: .73rem;
    color: var(--ak-muted, #6E6E73);
}
.am-queue-nok-txt {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-weight: 650;
    color: #B42318;
}
.am-queue-nok-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #DC2626;
    flex: 0 0 auto;
}
.am-queue-sep { color: rgba(0, 0, 0, 0.22); }
.am-queue-overdue-txt { color: #9A3412; font-weight: 600; }
.am-queue-action {
    align-items: center;
    background: transparent !important;
    border: 1px solid rgba(0, 0, 0, 0.14) !important;
    border-radius: 7px !important;
    color: var(--ak-text, #1D1D1F) !important;
    display: inline-flex !important;
    flex: 0 0 auto !important;
    font-size: .74rem !important;
    font-weight: 600 !important;
    gap: 4px !important;
    padding: 5px 11px !important;
    text-decoration: none !important;
    transition: all .15s ease !important;
    white-space: nowrap !important;
    box-shadow: none !important;
}
.am-queue-action:hover {
    background: var(--ak-green, #009639) !important;
    border-color: var(--ak-green, #009639) !important;
    color: #FFFFFF !important;
    transform: translateY(-1px);
}
html[data-theme="dark"] .am-exec-status--warn,
html[data-theme="dark"] .am-queue-nok-txt { color: #FCA5A5; }
html[data-theme="dark"] .am-queue-overdue-txt { color: #FCD34D; }
html[data-theme="dark"] .am-queue-sep { color: rgba(255, 255, 255, 0.22); }
html[data-theme="dark"] .am-monitor-pane--queue .am-pane-head { border-bottom-color: var(--ak-border); }
html[data-theme="dark"] .am-queue-action {
    background: transparent !important;
    border-color: rgba(255, 255, 255, 0.18) !important;
    color: var(--ak-text) !important;
}
html[data-theme="dark"] .am-queue-action:hover {
    background: #009639 !important;
    border-color: #009639 !important;
    color: #FFFFFF !important;
}
.am-empty-state { color: var(--ak-green, #009639); padding: 48px 20px; text-align: center; font-size: .86rem; }
.am-empty-state .fa { display: block; font-size: 1.4rem; margin-bottom: 8px; opacity: .9; }

/* ZONE 3: Unified Tabbed Workspace (Status Unit & Line Hari Ini — preserved) */
.am-workspace-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    padding: 16px 22px 13px;
    border-bottom: 1px solid rgba(0, 0, 0, 0.06);
}
.am-workspace-tabs {
    border-bottom: 0 !important;
    gap: 6px;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
}
.am-workspace-tabs .nav-link {
    font-size: .79rem;
    font-weight: 600;
    padding: 6px 12px !important;
    border-radius: 999px !important;
    color: var(--ak-muted, #6E6E73) !important;
    background: rgba(0, 0, 0, 0.035) !important;
    border: 1px solid transparent !important;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all .15s ease;
}
.am-workspace-tabs .nav-link:hover {
    color: var(--ak-green, #009639) !important;
    background: var(--ak-mint, #F0F8EC) !important;
}
.am-workspace-tabs .nav-link.active {
    background: var(--ak-green, #009639) !important;
    color: #FFFFFF !important;
    border-color: var(--ak-green, #009639) !important;
    box-shadow: 0 2px 8px rgba(0, 150, 57, 0.2);
}
.am-tab-count {
    font-size: .69rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    padding: 1px 6px;
    border-radius: 999px;
    background: rgba(0, 0, 0, 0.07);
    color: inherit;
}
.am-workspace-tabs .nav-link.active .am-tab-count {
    background: rgba(255, 255, 255, 0.22);
    color: #FFFFFF;
}

/* Line Packaging Compact Progress Matrix */
.am-packaging-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    padding: 12px 22px 0;
    font-size: .78rem;
    color: var(--ak-muted, #6E6E73);
}
.am-legend { display: inline-flex; align-items: center; gap: 14px; }
.am-legend-item { display: inline-flex; align-items: center; gap: 5px; font-weight: 500; }
.am-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.am-dot--done { background: var(--ak-green, #009639); }
.am-dot--todo { background: #D2D2D7; }

.am-line-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(270px, 1fr));
    gap: 10px;
    padding: 14px 22px 22px;
}
.am-line-row {
    background: rgba(250, 251, 250, 0.85);
    border: 1px solid rgba(0, 0, 0, 0.065);
    border-radius: 10px;
    padding: 11px 13px;
    transition: border-color .15s ease, background-color .15s ease;
}
.am-line-row:hover { border-color: var(--ak-mint-border, #D1EBB8); background: #FFFFFF; }
.am-line-row--complete { background: rgba(240, 248, 236, 0.65); border-color: var(--ak-mint-border, #D1EBB8); }
.am-line-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px; }
.am-line-name { font-size: .85rem; font-weight: 650; color: var(--ak-text, #1D1D1F); }
.am-line-ratio {
    font-size: .72rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    padding: 2px 7px;
    border-radius: 999px;
    background: rgba(0, 0, 0, 0.055);
    color: var(--ak-muted, #6E6E73);
}
.am-line-ratio--partial { background: var(--ak-mint, #F0F8EC); color: var(--ak-green, #009639); border: 1px solid var(--ak-mint-border, #D1EBB8); }
.am-line-ratio--complete { background: var(--ak-green, #009639); color: #FFFFFF; }
.am-line-track { height: 3px; border-radius: 999px; background: rgba(0, 0, 0, 0.065); overflow: hidden; margin-bottom: 9px; }
.am-line-fill { height: 100%; border-radius: 999px; background: var(--ak-green, #009639); }
.am-unit-chips { display: flex; flex-wrap: wrap; gap: 5px; }
.am-unit-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: .73rem;
    line-height: 1.25;
    padding: 3px 8px;
    border-radius: 6px;
    max-width: 100%;
}
.am-unit-chip--done { background: var(--ak-mint, #F0F8EC); border: 1px solid var(--ak-mint-border, #D1EBB8); color: #006E2A; font-weight: 600; }
.am-unit-chip--todo { background: #FFFFFF; border: 1px solid rgba(0, 0, 0, 0.08); color: #6E6E73; font-weight: 500; }
.am-unit-chip .fa { font-size: .68rem; flex: 0 0 auto; }

/* Unit Mesin Grid */
.am-machine-grid {
    display: grid;
    gap: 9px;
    grid-template-columns: repeat(auto-fill, minmax(195px, 1fr));
    padding: 16px 22px 22px;
}
.am-machine-link {
    align-items: center;
    background: rgba(250, 251, 250, 0.88);
    border: 1px solid rgba(0, 0, 0, 0.065);
    border-radius: 10px;
    color: var(--ak-text, #1D1D1F);
    display: flex;
    justify-content: space-between;
    min-height: 46px;
    padding: 9px 12px;
    transition: border-color .15s ease, background-color .15s ease, transform .15s ease;
}
.am-machine-link:hover {
    background: var(--ak-mint, #F0F8EC);
    border-color: var(--ak-mint-border, #D1EBB8);
    color: var(--ak-green, #009639);
    text-decoration: none;
    transform: translateY(-1px);
}
.am-machine-name { font-size: .84rem; font-weight: 600; padding-right: 8px; }
.am-machine-count {
    background: #FFFFFF;
    border: 1px solid rgba(0, 0, 0, 0.08);
    border-radius: 999px;
    color: var(--ak-muted, #6E6E73);
    flex: 0 0 auto;
    font-size: .72rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    min-width: 26px;
    padding: 2px 7px;
    text-align: center;
}
.am-machine-count--active {
    background: var(--ak-mint, #F0F8EC);
    border-color: var(--ak-mint-border, #D1EBB8);
    color: var(--ak-green, #009639);
}

@media (max-width: 1199.98px) {
    .am-exec-grid { grid-template-columns: 1fr 1fr; }
    .am-exec-panel:nth-child(3) { grid-column: 1 / -1; border-left: 0; border-top: 1px solid rgba(0, 0, 0, 0.065); }
}
@media (max-width: 991.98px) {
    .am-monitor-split { grid-template-columns: 1fr; }
    .am-monitor-pane--queue { border-left: 0; border-top: 1px solid rgba(0, 0, 0, 0.065); }
    .am-chart-wrap { height: 255px; }
}
@media (max-width: 767.98px) {
    .am-exec-grid { grid-template-columns: 1fr; }
    .am-exec-panel + .am-exec-panel { border-left: 0; border-top: 1px solid rgba(0, 0, 0, 0.065); }
    .am-exec-panel { padding: 16px; }
    .am-dashboard-title { font-size: 1.35rem; }
    .am-dashboard-header { align-items: flex-start !important; flex-direction: column; }
    .am-period-toggle { width: 100%; }
    .am-period-toggle .btn { flex: 1; }
    .am-donut-layout { flex-direction: column; align-items: flex-start; }
    .am-area-list { width: 100%; }
    .am-chart-wrap { height: 235px; padding-left: 10px; padding-right: 10px; }
    .am-line-grid { grid-template-columns: 1fr; padding: 12px 14px 16px; }
    .am-machine-grid { grid-template-columns: 1fr; padding: 12px 14px 16px; }
}
</style>

<section class="am-dashboard" id="amDashboardRoot">
    <div class="container-fluid">
        <header class="am-dashboard-header d-flex align-items-center justify-content-between">
            <div>
                <h1 class="am-dashboard-title">Dashboard AM</h1>
                <p class="am-dashboard-subtitle">
                    <span>Tanggal operasional <?php echo $escape($operational_label); ?><?php if(!empty($data['has_restricted_scope'])){ ?> &middot; Area penugasan Anda<?php } ?></span>
                    <?php if($overdue_total > 0){ ?>
                        <span class="am-exec-status am-exec-status--warn"><span class="am-exec-status-dot" aria-hidden="true"></span><?php echo $overdue_total; ?> laporan lewat 24 jam</span>
                    <?php } elseif($urgent_total > 0){ ?>
                        <span class="am-exec-status am-exec-status--warn"><span class="am-exec-status-dot" aria-hidden="true"></span><?php echo $urgent_total; ?> laporan perlu ditinjau</span>
                    <?php } else { ?>
                        <span class="am-exec-status"><span class="am-exec-status-dot" aria-hidden="true"></span>Semua laporan sudah ditinjau</span>
                    <?php } ?>
                </p>
            </div>
            <div class="am-period-toggle" role="group" aria-label="Pilih rentang waktu analisis">
                <a data-dash-period class="btn <?php echo $days === 7 ? 'active' : ''; ?>" href="<?php print_link('dashboard?days=7'); ?>" aria-pressed="<?php echo $days === 7 ? 'true' : 'false'; ?>">7 Hari</a>
                <a data-dash-period class="btn <?php echo $days === 30 ? 'active' : ''; ?>" href="<?php print_link('dashboard?days=30'); ?>" aria-pressed="<?php echo $days === 30 ? 'true' : 'false'; ?>">30 Hari</a>
                <a data-dash-period class="btn <?php echo $is_all_period ? 'active' : ''; ?>" href="<?php print_link('dashboard?days=all'); ?>" aria-pressed="<?php echo $is_all_period ? 'true' : 'false'; ?>">Semua</a>
            </div>
        </header>

        <?php if($load_error){ ?>
            <div class="alert alert-warning" role="alert"><i class="fa fa-exclamation-triangle mr-2"></i>Data monitoring belum dapat dimuat. Silakan muat ulang halaman atau hubungi administrator.</div>
        <?php } ?>

        <!-- ZONE 1: Executive Summary Strip -->
        <div class="am-surface am-exec-grid" role="region" aria-label="Ringkasan Eksekutif AM">
            <!-- Panel 1: Ringkasan Pengisian & Kualitas -->
            <div class="am-exec-panel">
                <div>
                    <div class="am-exec-head">
                        <span class="am-eyebrow">
                            <span>Ringkasan Pengisian</span>
                            <span class="am-info-popover-wrapper">
                                <button type="button" class="am-info-trigger" aria-label="Penjelasan cara hitung"><i class="fa fa-info-circle"></i></button>
                                <div class="am-info-popover-box shadow">
                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                        <span class="am-info-popover-title"><i class="fa fa-info-circle text-success mr-1"></i> Cara Perhitungan</span>
                                        <button type="button" class="am-info-close" aria-label="Tutup">&times;</button>
                                    </div>
                                    <p class="am-info-popover-text">Dihitung berdasarkan jumlah pengisian per shift (Shift 1, 2, dan 3). Pada Check Sheet Periode, seluruh shift otomatis digabung menjadi 1 formulir utuh.</p>
                                </div>
                            </span>
                        </span>
                        <span class="am-eyebrow-tag"><?php echo $is_all_period ? 'Hari ini &amp; semua waktu' : ('Hari ini &amp; ' . $days . ' hari terakhir'); ?></span>
                    </div>

                    <div class="am-hero-pair">
                        <div>
                            <div class="am-hero-value"><?php echo $today_total; ?></div>
                            <div class="am-hero-sub">Form terisi hari ini</div>
                        </div>
                        <div class="am-approval-stat">
                            <?php if($today_total > 0){ ?>
                                <div class="am-approval-pct"><?php echo $approved_percent; ?>% Disetujui</div>
                                <div class="am-approval-cap"><?php echo $approved_total; ?> dari <?php echo $today_total; ?> form hari ini</div>
                            <?php } else { ?>
                                <div class="am-approval-pct am-approval-pct--muted">&mdash;</div>
                                <div class="am-approval-cap">Belum ada pengisian hari ini</div>
                            <?php } ?>
                        </div>
                    </div>

                    <div class="am-seg-block">
                        <div class="am-seg-meta">
                            <span>Inspeksi tanpa kendala (<?php echo $period_short_label; ?>)</span>
                            <strong><?php echo $period_total > 0 ? ($first_pass_ok_rate . '% (' . $period_ok_sessions . ' dari ' . $period_total . ')') : 'Belum ada data'; ?></strong>
                        </div>
                        <div class="am-seg-track" aria-hidden="true">
                            <?php if($period_total > 0){ ?>
                                <?php if($ok_bar_pct > 0){ ?><div class="am-seg-ok" style="width: <?php echo $ok_bar_pct; ?>%;"></div><?php } ?>
                                <?php if($nok_bar_pct > 0){ ?><div class="am-seg-nok" style="width: <?php echo $nok_bar_pct; ?>%;"></div><?php } ?>
                            <?php } ?>
                        </div>
                    </div>
                </div>

                <div class="am-micro-strip">
                    <div class="am-micro-item">
                        <div class="am-micro-val"><?php echo $period_total; ?></div>
                        <div class="am-micro-lbl"><?php echo $period_micro_label; ?></div>
                    </div>
                    <div class="am-micro-item">
                        <div class="am-micro-val <?php echo $urgent_total > 0 ? 'am-micro-val--danger' : 'am-micro-val--ok'; ?>"><?php echo $urgent_total; ?></div>
                        <div class="am-micro-lbl">Perlu ditinjau</div>
                    </div>
                    <div class="am-micro-item">
                        <div class="am-micro-val <?php echo $overdue_total > 0 ? 'am-micro-val--danger' : ''; ?>"><?php echo $overdue_total; ?></div>
                        <div class="am-micro-lbl">Lewat 24 jam</div>
                    </div>
                </div>
            </div>

            <!-- Panel 2: Proporsi per Area (Precision SVG Donut) -->
            <div class="am-exec-panel">
                <div class="am-exec-head">
                    <span class="am-eyebrow">Proporsi per Area</span>
                    <span class="am-eyebrow-tag"><?php echo $period_tag_label; ?></span>
                </div>
                <div class="am-donut-layout">
                    <div class="am-donut-box">
                        <svg class="am-donut-svg" viewBox="0 0 120 120" role="img" aria-label="Proporsi pengisian AM per area">
                            <circle cx="60" cy="60" r="<?php echo $donut_radius; ?>" fill="none" stroke="#EAEFE9" stroke-width="11"></circle>
                            <g transform="rotate(-90 60 60)">
                                <?php foreach ($donut_segments as $seg) { ?>
                                    <circle cx="60" cy="60" r="<?php echo $donut_radius; ?>" fill="none"
                                        stroke="<?php echo $seg['color']; ?>"
                                        stroke-width="11"
                                        stroke-dasharray="<?php echo $seg['dash']; ?>"
                                        stroke-dashoffset="<?php echo $seg['offset']; ?>"
                                        stroke-linecap="butt">
                                        <title><?php echo $escape($seg['label'] . ': ' . $seg['count'] . ' form (' . $seg['pct'] . '%)'); ?></title>
                                    </circle>
                                <?php } ?>
                            </g>
                        </svg>
                        <div class="am-donut-center">
                            <span class="am-donut-total"><?php echo $period_total; ?></span>
                            <span class="am-donut-cap">Total Form</span>
                        </div>
                    </div>
                    <ul class="am-area-list">
                        <?php foreach($area_colors as $area_label => $hex){
                            $cnt = intval($area_submissions[$area_label] ?? 0);
                            $pct = $period_total > 0 ? round(($cnt / $period_total) * 100) : 0;
                        ?>
                            <li class="am-area-row">
                                <span class="am-area-swatch" style="background: <?php echo $hex; ?>;"></span>
                                <span class="am-area-name"><?php echo $escape($area_short[$area_label] ?? $area_label); ?></span>
                                <span class="am-area-num"><?php echo $cnt; ?></span>
                                <span class="am-area-pct"><?php echo $pct; ?>%</span>
                            </li>
                        <?php } ?>
                    </ul>
                </div>
            </div>

            <!-- Panel 3: Pengisian per Shift & Mesin Terisi -->
            <div class="am-exec-panel">
                <div>
                    <div class="am-exec-head">
                        <span class="am-eyebrow">Pengisian per Shift</span>
                        <span class="am-eyebrow-tag"><?php echo $period_tag_label; ?></span>
                    </div>
                    <div class="am-shift-list">
                        <?php foreach(array('1', '2', '3') as $sh){
                            $s_period = intval($shift_period[$sh] ?? 0);
                            $s_today = intval($shift_today[$sh] ?? 0);
                            $s_width = $period_total > 0 ? max(($s_period > 0 ? 6 : 0), round(($s_period / $shift_max) * 100)) : 0;
                        ?>
                            <div class="am-shift-row">
                                <div class="am-shift-top">
                                    <span class="am-shift-name">Shift <?php echo $sh; ?></span>
                                    <span class="am-shift-stat">
                                        <?php if($s_today > 0){ ?><span class="am-shift-today"><?php echo $s_today; ?> hari ini</span><?php } ?>
                                        <span><?php echo $s_period; ?></span>
                                    </span>
                                </div>
                                <div class="am-shift-track" aria-hidden="true">
                                    <div class="am-shift-fill am-shift-fill--<?php echo $sh; ?>" style="width: <?php echo $s_width; ?>%;"></div>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                </div>

                <div class="am-coverage-foot">
                    <div class="am-coverage-top">
                        <span class="am-coverage-lbl">Unit mesin terisi hari ini</span>
                        <span class="am-coverage-val"><?php echo $filled_units_today; ?> dari <?php echo $active_units_total; ?> unit aktif (<?php echo $unit_coverage_pct; ?>%)</span>
                    </div>
                    <div class="am-shift-track" aria-hidden="true">
                        <div class="am-shift-fill" style="width: <?php echo $unit_coverage_pct; ?>%;"></div>
                    </div>
                    <?php if($deactivated_units_total > 0){ ?>
                        <div class="small text-muted mt-1" style="font-size: .71rem;"><?php echo $deactivated_units_total; ?> unit sedang nonaktif (deaktivasi)</div>
                    <?php } ?>
                </div>
            </div>
        </div>

        <!-- ZONE 2: Unified Monitoring Split (Trend Chart + Action Queue) -->
        <div class="am-surface am-monitor-split">
            <div class="am-monitor-pane">
                <div class="am-pane-head">
                    <div>
                        <h2 class="am-pane-title" id="amTrendTitle"><?php echo $default_chart_mode === 'nok' ? $chart_title_nok : $chart_title_volume; ?></h2>
                        <p class="am-pane-note" id="amTrendSubtitle"><?php echo $chart_sub_prefix; ?> &middot; <?php echo $default_chart_mode === 'nok' ? 'jumlah part bermasalah (NOK)' : 'jumlah form yang telah diisi'; ?></p>
                    </div>
                    <div class="am-chart-switch" role="group" aria-label="Pilih tampilan grafik">
                        <button type="button" class="am-chart-switch-btn <?php echo $default_chart_mode === 'volume' ? 'active' : ''; ?>" data-chart-mode="volume">
                            Volume Pengisian
                        </button>
                        <button type="button" class="am-chart-switch-btn <?php echo $default_chart_mode === 'nok' ? 'active' : ''; ?>" data-chart-mode="nok">
                            Temuan Kendala <span class="am-mini-badge <?php echo $period_nok_parts > 0 ? 'am-mini-badge--nok' : 'am-mini-badge--ok'; ?>"><?php echo $period_nok_parts; ?></span>
                        </button>
                    </div>
                </div>
                <div class="am-chart-wrap">
                    <div class="am-chart-callout" id="amNokZeroCallout"><i class="fa fa-check-circle mr-1"></i> Tidak ada temuan kendala pada <?php echo $period_short_label; ?></div>
                    <canvas id="amNokTrendChart" role="img" aria-label="Grafik harian AM per area">Grafik tidak didukung oleh browser ini.</canvas>
                </div>
            </div>

            <div class="am-monitor-pane am-monitor-pane--queue">
                <div class="am-pane-head">
                    <div>
                        <h2 class="am-pane-title">Perlu Ditinjau</h2>
                        <p class="am-pane-note">Form berkendala menunggu persetujuan</p>
                    </div>
                    <?php if($urgent_total > 0){ ?><span class="am-alert-count"><?php echo $urgent_total; ?></span><?php } ?>
                </div>
                <?php if(!empty($queue)){ ?>
                    <ul class="am-queue">
                        <?php foreach($queue as $item){
                            $item_date = !empty($item['operational_date']) ? substr((string)$item['operational_date'], 0, 10) : substr((string)($item['created_at'] ?? ''), 0, 10);
                            $item_timestamp = strtotime($item_date);
                            $item_date_label = $item_timestamp ? date('d M Y', $item_timestamp) : $item_date;
                            $shift = trim((string)($item['shift'] ?? ''));
                            $nok_count = intval($item['nok_count'] ?? 0);
                            $is_overdue = !empty($item['is_overdue']);
                            $pending_hours = intval($item['pending_hours'] ?? 0);
                        ?>
                            <li class="am-queue-item">
                                <div class="am-queue-main">
                                    <p class="am-queue-machine"><?php echo $escape($item['machine_name'] ?? $item['module_label'] ?? '-'); ?></p>
                                    <div class="am-queue-meta"><?php echo $escape($item_date_label); ?><?php if($shift !== ''){ ?> &middot; Shift <?php echo $escape($shift); ?><?php } ?></div>
                                    <div class="am-queue-signal">
                                        <?php if($nok_count > 0){ ?><span class="am-queue-nok-txt"><span class="am-queue-nok-dot" aria-hidden="true"></span><?php echo $nok_count; ?> Part NOK</span><?php } ?>
                                        <?php if($is_overdue){ ?><span class="am-queue-sep">&middot;</span><span class="am-queue-overdue-txt" title="Menunggu persetujuan <?php echo $pending_hours; ?> jam">Lewat 24 jam</span><?php } elseif(empty($item['approval'])){ ?><span class="am-queue-sep">&middot;</span><span>Menunggu approval</span><?php } ?>
                                    </div>
                                </div>
                                <?php if(!empty($item['action_path'])){ ?><a class="btn btn-sm am-queue-action" href="<?php print_link($item['action_path']); ?>">Tinjau <i class="fa fa-angle-right"></i></a><?php } ?>
                            </li>
                        <?php } ?>
                    </ul>
                <?php } elseif($load_error){ ?>
                    <div class="am-empty-state text-muted"><i class="fa fa-database"></i>Daftar belum dapat dimuat.</div>
                <?php } else { ?>
                    <div class="am-empty-state"><i class="fa fa-check-circle"></i>Semua laporan bersih dan sudah disetujui</div>
                <?php } ?>
            </div>
        </div>

        <!-- ZONE 3: Unified Tabbed Workspace (Status Unit & Line Hari Ini — preserved) -->
        <div class="am-surface" id="amUnitSummary">
            <div class="am-workspace-head">
                <div>
                    <h2 class="am-pane-title">Status Unit &amp; Line Hari Ini</h2>
                    <p class="am-pane-note">Progress pengisian <?php echo $escape($operational_label); ?></p>
                </div>
                <?php if($has_packaging || !empty($visible_groups)){ ?>
                    <ul class="nav nav-pills am-workspace-tabs" role="tablist">
                        <?php if($has_packaging){ ?>
                            <li class="nav-item">
                                <a class="nav-link active" id="am-packaging-tab" data-toggle="pill" href="#am-packaging-pane" role="tab" aria-controls="am-packaging-pane" aria-selected="true">
                                    Line Packaging <span class="am-tab-count"><?php echo $packaging_done_total . '/' . $packaging_unit_total; ?></span>
                                </a>
                            </li>
                        <?php } ?>
                        <?php $area_index = 0; foreach($visible_groups as $area => $machines){
                            $area_index++;
                            $is_first_active = !$has_packaging && $area_index === 1;
                            $area_today = 0;
                            foreach ($machines as $m_item) { $area_today += intval($m_item['today_count'] ?? 0); }
                        ?>
                            <li class="nav-item">
                                <a class="nav-link <?php echo $is_first_active ? 'active' : ''; ?>" id="am-area-tab-<?php echo $area_index; ?>" data-toggle="pill" href="#am-area-<?php echo $area_index; ?>" role="tab" aria-controls="am-area-<?php echo $area_index; ?>" aria-selected="<?php echo $is_first_active ? 'true' : 'false'; ?>">
                                    <?php echo $escape($area); ?>
                                    <?php if($area_today > 0){ ?><span class="am-tab-count"><?php echo $area_today; ?></span><?php } ?>
                                </a>
                            </li>
                        <?php } ?>
                    </ul>
                <?php } ?>
            </div>

            <?php if($has_packaging || !empty($visible_groups)){ ?>
                <div class="tab-content">
                    <?php if($has_packaging){ ?>
                        <div class="tab-pane fade show active" id="am-packaging-pane" role="tabpanel" aria-labelledby="am-packaging-tab">
                            <div class="am-packaging-bar">
                                <span>Unit terisi dari unit dalam akses Anda</span>
                                <span class="am-legend">
                                    <span class="am-legend-item"><span class="am-dot am-dot--done"></span> Terisi</span>
                                    <span class="am-legend-item"><span class="am-dot am-dot--todo"></span> Belum</span>
                                </span>
                            </div>
                            <div class="am-line-grid">
                                <?php foreach ($packaging_progress as $line => $units) {
                                    $done_count = count(array_filter($units));
                                    $total_count = count($units);
                                    $pct = $total_count > 0 ? round(($done_count / $total_count) * 100) : 0;
                                    $is_complete = $total_count > 0 && $done_count === $total_count;
                                    $ratio_class = $is_complete ? 'am-line-ratio--complete' : ($done_count > 0 ? 'am-line-ratio--partial' : '');
                                ?>
                                    <div class="am-line-row <?php echo $is_complete ? 'am-line-row--complete' : ''; ?>">
                                        <div class="am-line-top">
                                            <span class="am-line-name"><?php echo $escape($line); ?></span>
                                            <span class="am-line-ratio <?php echo $ratio_class; ?>"><?php echo $done_count . '/' . $total_count; ?></span>
                                        </div>
                                        <div class="am-line-track" aria-hidden="true">
                                            <div class="am-line-fill" style="width: <?php echo $pct; ?>%;"></div>
                                        </div>
                                        <div class="am-unit-chips">
                                            <?php foreach ($units as $name => $done) { ?>
                                                <span class="am-unit-chip <?php echo $done ? 'am-unit-chip--done' : 'am-unit-chip--todo'; ?>" title="<?php echo $escape($name . ' — ' . ($done ? 'Terisi' : 'Belum terisi')); ?>">
                                                    <?php if ($done) { ?><i class="fa fa-check" aria-hidden="true"></i><?php } else { ?><span class="am-dot am-dot--todo" aria-hidden="true"></span><?php } ?>
                                                    <span><?php echo $escape($name); ?></span>
                                                </span>
                                            <?php } ?>
                                        </div>
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                    <?php } ?>

                    <?php $area_index = 0; foreach($visible_groups as $area => $machines){
                        $area_index++;
                        $is_first_active = !$has_packaging && $area_index === 1;
                    ?>
                        <div class="tab-pane fade <?php echo $is_first_active ? 'show active' : ''; ?>" id="am-area-<?php echo $area_index; ?>" role="tabpanel" aria-labelledby="am-area-tab-<?php echo $area_index; ?>">
                            <div class="am-machine-grid">
                                <?php foreach($machines as $machine){
                                    $m_count = intval($machine['today_count'] ?? 0);
                                ?>
                                    <a class="am-machine-link" href="<?php print_link(($machine['key'] ?? '') . '/'); ?>">
                                        <span class="am-machine-name"><?php echo $escape($machine['label'] ?? $machine['key'] ?? '-'); ?></span>
                                        <span class="am-machine-count <?php echo $m_count > 0 ? 'am-machine-count--active' : ''; ?>" title="Form hari ini"><?php echo $m_count; ?></span>
                                    </a>
                                <?php } ?>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            <?php } elseif($load_error){ ?>
                <div class="p-4 text-muted">Ringkasan unit belum dapat dimuat.</div>
            <?php } else { ?>
                <div class="p-4 text-muted">Tidak ada unit mesin yang tersedia untuk area penugasan ini.</div>
            <?php } ?>
        </div>
    </div>
    <script type="application/json" id="amDashboardChartData"><?php echo json_encode(array(
        'colors' => $area_colors,
        'titleVolume' => $chart_title_volume,
        'titleNok' => $chart_title_nok,
        'subPrefix' => $chart_sub_prefix,
        'labels' => array_values($trend['labels'] ?? array()),
        'nokAreaData' => $trend['areas'] ?? array(),
        'volumeAreaData' => $volume_trend['areas'] ?? array(),
        'defaultMode' => $default_chart_mode,
        'periodNokParts' => intval($period_nok_parts),
        'maxRotation' => $days === 30 ? 45 : 0,
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
</section>

<?php Html::page_js('chartjs-2.9.4.min.js'); ?>
<script nonce="<?php echo SecurityHeaders::nonce(); ?>">
(function(){
    var areaOrder = ['Compounding', 'Filling', 'Kemas', 'Wrapping & Pack Cartoning'];
    var trendChart = null;
    var activeFetch = null;

    function getChartPalette(){
        var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        return {
            text: isDark ? '#9AA69E' : '#6E6E73',
            grid: isDark ? 'rgba(255,255,255,0.075)' : 'rgba(0,0,0,0.045)'
        };
    }

    function mountDashboard(){
        var root = document.getElementById('amDashboardRoot');
        if (!root) { return; }

        /* Smooth AJAX period switching (7 Hari / 30 Hari / Semua) */
        root.querySelectorAll('a[data-dash-period]').forEach(function(link){
            link.addEventListener('click', function(e){
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) { return; }
                if (typeof window.fetch !== 'function' || typeof window.DOMParser !== 'function') { return; }
                e.preventDefault();
                if (link.classList.contains('active')) { return; }
                root.querySelectorAll('a[data-dash-period]').forEach(function(a){
                    a.classList.toggle('active', a === link);
                    a.setAttribute('aria-pressed', a === link ? 'true' : 'false');
                });
                loadDashboardSoft(link.href, true);
            });
        });

        /* Daily/Monthly Trend Bar Chart with Volume / NOK Switcher */
        var dataEl = document.getElementById('amDashboardChartData');
        var canvas = document.getElementById('amNokTrendChart');
        if (trendChart) {
            try { trendChart.destroy(); } catch (e) {}
            trendChart = null;
        }
        if (!dataEl || !canvas || typeof Chart === 'undefined') { return; }
        var cfgData = {};
        try { cfgData = JSON.parse(dataEl.textContent || '{}'); } catch (e) { return; }

        var colors = cfgData.colors || {};
        var titleVolume = cfgData.titleVolume || '';
        var titleNok = cfgData.titleNok || '';
        var subPrefix = cfgData.subPrefix || '';
        var labels = cfgData.labels || [];
        var nokAreaData = cfgData.nokAreaData || {};
        var volumeAreaData = cfgData.volumeAreaData || {};
        var currentMode = cfgData.defaultMode || 'volume';
        var periodNokParts = Number(cfgData.periodNokParts || 0);
        var maxRotation = Number(cfgData.maxRotation || 0);

        function buildChartConfig(mode){
            var src = mode === 'nok' ? nokAreaData : volumeAreaData;
            var datasets = [];
            var maxVal = 0;
            areaOrder.forEach(function(area){
                if (!Object.prototype.hasOwnProperty.call(src, area)) { return; }
                var arr = Array.isArray(src[area]) ? src[area] : [];
                arr.forEach(function(val){
                    var num = Number(val) || 0;
                    if (num > maxVal) { maxVal = num; }
                });
                datasets.push({
                    label: area,
                    data: arr,
                    backgroundColor: colors[area],
                    borderColor: colors[area],
                    borderWidth: 0,
                    maxBarThickness: 28,
                    hoverBackgroundColor: colors[area]
                });
            });
            var ceiling = 1;
            if (maxVal > 0) {
                ceiling = maxVal <= 3 ? (maxVal + 1) : Math.ceil(maxVal * 1.18);
            }
            return { datasets: datasets, ceiling: ceiling };
        }

        var initial = buildChartConfig(currentMode);
        var pal = getChartPalette();
        trendChart = new Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: { labels: labels, datasets: initial.datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 280 },
                legend: { position: 'bottom', labels: { boxWidth: 10, fontColor: pal.text, fontSize: 11, padding: 14 } },
                tooltips: {
                    mode: 'index', intersect: false,
                    callbacks: {
                        label: function(item, chartData){
                            var set = chartData.datasets[item.datasetIndex];
                            var unit = currentMode === 'nok' ? ' part bermasalah (NOK)' : ' form diisi';
                            return ' ' + set.label + ': ' + item.yLabel + unit;
                        }
                    }
                },
                scales: {
                    xAxes: [{
                        stacked: false,
                        barPercentage: 0.7,
                        categoryPercentage: 0.78,
                        gridLines: { display: false },
                        ticks: {
                            fontColor: pal.text,
                            fontSize: 10,
                            maxRotation: maxRotation,
                            minRotation: 0
                        }
                    }],
                    yAxes: [{
                        ticks: {
                            beginAtZero: true,
                            stepSize: 1,
                            min: 0,
                            suggestedMax: initial.ceiling,
                            fontColor: pal.text,
                            userCallback: function(value){
                                if(Math.floor(value) === value){ return value; }
                            }
                        },
                        gridLines: { color: pal.grid, drawBorder: false }
                    }]
                }
            }
        });

        function syncCallout(){
            var el = document.getElementById('amNokZeroCallout');
            if (!el) { return; }
            el.style.display = (currentMode === 'nok' && periodNokParts === 0) ? 'inline-flex' : 'none';
        }
        syncCallout();

        var switchBtns = root.querySelectorAll('.am-chart-switch-btn');
        for (var i = 0; i < switchBtns.length; i++) {
            switchBtns[i].addEventListener('click', function(){
                var nextMode = this.getAttribute('data-chart-mode');
                if (!nextMode || nextMode === currentMode) { return; }
                currentMode = nextMode;
                for (var j = 0; j < switchBtns.length; j++) {
                    switchBtns[j].classList.toggle('active', switchBtns[j] === this);
                }
                var cfg = buildChartConfig(currentMode);
                trendChart.data.datasets = cfg.datasets;
                trendChart.options.scales.yAxes[0].ticks.suggestedMax = cfg.ceiling;
                trendChart.update();
                var titleEl = document.getElementById('amTrendTitle');
                var subEl = document.getElementById('amTrendSubtitle');
                if (titleEl) {
                    titleEl.textContent = currentMode === 'nok' ? titleNok : titleVolume;
                }
                if (subEl) {
                    subEl.textContent = subPrefix + ' · ' + (currentMode === 'nok' ? 'jumlah part bermasalah (NOK)' : 'jumlah form yang telah diisi');
                }
                syncCallout();
            });
        }
    }

    function loadDashboardSoft(url, pushHistory){
        var root = document.getElementById('amDashboardRoot');
        if (!root) { window.location.href = url; return; }
        if (activeFetch && typeof activeFetch.abort === 'function') { activeFetch.abort(); }
        activeFetch = typeof AbortController !== 'undefined' ? new AbortController() : null;
        root.classList.add('is-loading');

        fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: activeFetch ? activeFetch.signal : undefined
        })
            .then(function(resp){
                if (!resp.ok || (resp.redirected && resp.url.indexOf('dashboard') === -1)) {
                    throw new Error('Fallback');
                }
                return resp.text();
            })
            .then(function(html){
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextRoot = doc.getElementById('amDashboardRoot');
                if (!nextRoot) { window.location.href = url; return; }
                root.innerHTML = nextRoot.innerHTML;
                root.classList.remove('is-loading');
                if (pushHistory && window.history && window.history.pushState) {
                    window.history.pushState({ dashUrl: url }, '', url);
                }
                mountDashboard();
            })
            .catch(function(err){
                if (err && err.name === 'AbortError') { return; }
                window.location.href = url;
            });
    }

    mountDashboard();

    window.addEventListener('ak-theme-change', function(){
        if (!trendChart) { return; }
        var nextPal = getChartPalette();
        trendChart.options.legend.labels.fontColor = nextPal.text;
        trendChart.options.scales.xAxes[0].ticks.fontColor = nextPal.text;
        trendChart.options.scales.yAxes[0].ticks.fontColor = nextPal.text;
        trendChart.options.scales.yAxes[0].gridLines.color = nextPal.grid;
        trendChart.update(0);
    });

    window.addEventListener('popstate', function(){
        if (window.location.pathname.indexOf('dashboard') !== -1) {
            loadDashboardSoft(window.location.href, false);
        }
    });

    /* Info Popover Handlers */
    if (window.jQuery) {
        jQuery(function($){
            var hoverTimer;
            $(document).on('mouseenter', '.am-info-popover-wrapper', function(){
                clearTimeout(hoverTimer);
                var $box = $(this).find('.am-info-popover-box');
                $('.am-info-popover-box').not($box).hide();
                $box.stop(true, true).fadeIn(120);
            });
            $(document).on('mouseleave', '.am-info-popover-wrapper', function(){
                var $box = $(this).find('.am-info-popover-box');
                hoverTimer = setTimeout(function(){
                    $box.stop(true, true).fadeOut(120);
                }, 200);
            });
            $(document).on('click', '.am-info-trigger', function(e){
                e.preventDefault();
                e.stopPropagation();
                clearTimeout(hoverTimer);
                var $box = $(this).siblings('.am-info-popover-box');
                if ($box.is(':visible')) {
                    $box.stop(true, true).fadeOut(120);
                } else {
                    $('.am-info-popover-box').not($box).hide();
                    $box.stop(true, true).fadeIn(120);
                }
            });
            $(document).on('click', '.am-info-close', function(e){
                e.preventDefault();
                e.stopPropagation();
                $(this).closest('.am-info-popover-box').stop(true, true).fadeOut(120);
            });
            $(document).on('click', function(e){
                if (!$(e.target).closest('.am-info-popover-wrapper').length) {
                    $('.am-info-popover-box').stop(true, true).fadeOut(120);
                }
            });
            $(document).on('keydown', function(e){
                if (e.key === 'Escape') {
                    $('.am-info-popover-box').stop(true, true).fadeOut(120);
                }
            });
        });
    }
})();
</script>
