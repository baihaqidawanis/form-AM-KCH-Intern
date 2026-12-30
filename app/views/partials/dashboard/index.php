<?php
$data = is_array($this->view_data) ? $this->view_data : array();
$raw_days = $data['days'] ?? 7;
$is_all_period = ($raw_days === 'all');
$days = $is_all_period ? 'all' : (in_array(intval($raw_days), array(7, 30), true) ? intval($raw_days) : 7);
$period_tag_label = $is_all_period ? 'Semua waktu' : ($days . ' hari terakhir');
$period_short_label = $is_all_period ? 'semua waktu' : ($days . ' hari');
$period_micro_label = $is_all_period ? 'Total semua' : ('Total ' . $days . ' hari');
$chart_sub_prefix = $is_all_period ? 'Rekap bulanan (semua data)' : ($days . ' hari terakhir');
$chart_title_volume = $is_all_period ? 'Monthly Trend by Area' : 'Daily Trend by Area';
$chart_title_nok = $is_all_period ? 'Monthly NOK Trend by Area' : 'Daily NOK Trend by Area';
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
$format_id_date = function($raw_date){
    $ts = strtotime((string)$raw_date);
    if (!$ts) { return (string)$raw_date; }
    $months = array(1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',7=>'Jul',8=>'Agu',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Des');
    return date('d', $ts) . ' ' . ($months[intval(date('n', $ts))] ?? date('M', $ts)) . ' ' . date('Y', $ts);
};
$operational_label = $format_id_date($operational_date);
$escape = function($value){
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

$area_colors = array(
    'Compounding' => '#007A33',
    'Filling' => '#5EA832',
    'Packaging' => '#475569',
);
$area_short = array(
    'Compounding' => 'Compounding',
    'Filling' => 'Filling',
    'Packaging' => 'Packaging',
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
    background: #FFFFFF;
    border: 1px solid rgba(15, 23, 42, 0.10);
    border-radius: 10px;
    display: inline-flex;
    padding: 3px;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
}
.am-period-toggle .btn {
    border: 0 !important;
    border-radius: 7px !important;
    box-shadow: none !important;
    color: var(--ak-muted, #64748B) !important;
    font-size: .8rem;
    font-weight: 600;
    padding: 5px 15px !important;
    transform: none !important;
    background: transparent !important;
}
.am-period-toggle .btn.active {
    background: var(--ak-green, #007A33) !important;
    color: #FFFFFF !important;
    box-shadow: 0 1px 3px rgba(0, 122, 51, 0.22) !important;
}

/* Unified Clean ERP Surface (Crisp Elevated White on Cool Slate Canvas) */
.am-surface {
    background: #FFFFFF;
    border: 1px solid rgba(15, 23, 42, 0.085);
    border-radius: 12px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.055), 0 1px 2px rgba(15, 23, 42, 0.03);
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

/* Smooth Precision Capsule Bars (Apple Health / macOS Storage aesthetic) */
.am-seg-block { margin-bottom: 16px; }
.am-seg-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: .78rem;
    color: var(--ak-muted, #64748B);
    margin-bottom: 8px;
}
.am-seg-meta strong { color: var(--ak-text, #111827); font-variant-numeric: tabular-nums; }
.am-smooth-track {
    height: 7px;
    border-radius: 999px;
    background: #E8EDF2;
    box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.06);
    display: flex;
    overflow: hidden;
    gap: 2px;
}
.am-smooth-ok {
    background: linear-gradient(90deg, #007A33 0%, #2F9E44 100%);
    height: 100%;
    border-radius: 999px;
    transition: width .35s cubic-bezier(.22, 1, .36, 1);
}
.am-smooth-nok {
    background: #DC2626;
    height: 100%;
    border-radius: 999px;
    transition: width .35s cubic-bezier(.22, 1, .36, 1);
}
.am-scale-track {
    position: relative;
    height: 7px;
    border-radius: 999px;
    background: #E8EDF2;
    box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.06);
    overflow: hidden;
}
.am-scale-fill {
    position: relative;
    z-index: 1;
    height: 100%;
    border-radius: 999px;
    background: linear-gradient(90deg, #007A33 0%, #5EA832 100%);
    transition: width .35s cubic-bezier(.22, 1, .36, 1);
}
.am-scale-track::after {
    content: '';
    position: absolute;
    inset: 0;
    z-index: 2;
    pointer-events: none;
    background: linear-gradient(
        90deg,
        transparent calc(25% - 0.5px), rgba(255, 255, 255, 0.85) calc(25% - 0.5px), rgba(255, 255, 255, 0.85) calc(25% + 0.5px), transparent calc(25% + 0.5px),
        transparent calc(50% - 0.5px), rgba(255, 255, 255, 0.85) calc(50% - 0.5px), rgba(255, 255, 255, 0.85) calc(50% + 0.5px), transparent calc(50% + 0.5px),
        transparent calc(75% - 0.5px), rgba(255, 255, 255, 0.85) calc(75% - 0.5px), rgba(255, 255, 255, 0.85) calc(75% + 0.5px), transparent calc(75% + 0.5px)
    );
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
.am-info-popover-box { position: absolute; top: calc(100% + 8px); left: 0; z-index: 1050; width: 280px; max-width: calc(100vw - 48px); background: #FFFFFF !important; border: 1px solid rgba(15, 23, 42, 0.14); border-radius: 10px; box-shadow: 0 12px 30px rgba(15, 23, 42, 0.14); padding: 12px 14px; display: none; text-transform: none; letter-spacing: normal; font-weight: 400; }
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
.am-chart-switch-btn:focus { outline: none !important; }
.am-chart-switch-btn:focus-visible { box-shadow: 0 0 0 2px rgba(0, 122, 51, 0.28); }
.am-chart-switch-btn.active {
    background: #FFFFFF;
    color: var(--ak-green, #007A33);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.09);
}
.am-mini-badge {
    font-size: .74rem;
    font-weight: 700;
    padding: 0;
    background: transparent;
    font-variant-numeric: tabular-nums;
}
.am-mini-badge--ok { color: var(--ak-muted, #64748B); }
.am-mini-badge--nok { color: #B42318; }

.am-chart-wrap { height: 288px; position: relative; padding: 8px 20px 16px; }
.am-chart-callout {
    position: absolute;
    top: 10px;
    right: 22px;
    z-index: 3;
    background: transparent;
    border: 0;
    color: var(--ak-muted, #64748B);
    font-size: .77rem;
    font-weight: 500;
    line-height: 1.25;
    padding: 0;
    display: none;
    align-items: center;
    gap: 6px;
    pointer-events: none;
}
.am-chart-callout .fa {
    color: var(--ak-green, #007A33);
    font-size: .85rem;
    line-height: 1;
    margin: 0 !important;
}

.am-alert-count {
    background: transparent;
    border: 0;
    border-radius: 0;
    color: #B42318;
    display: inline-flex;
    align-items: baseline;
    font-size: .8rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    line-height: 1.2;
    padding: 0;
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

/* ZONE 3: Unified Architectural Matrix (Status Unit & Line Hari Ini) */
.am-workspace-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px 24px;
    padding: 18px 22px 0;
    border-bottom: 1px solid rgba(15, 23, 42, 0.08);
}
.am-workspace-title-wrap {
    padding-bottom: 14px;
}
.am-workspace-tabs {
    border-bottom: 0 !important;
    gap: 20px;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
}
.am-workspace-tabs .nav-link {
    font-size: .82rem;
    font-weight: 500;
    padding: 6px 2px 13px !important;
    margin-bottom: -1px;
    border-radius: 0 !important;
    color: var(--ak-muted, #64748B) !important;
    background: transparent !important;
    border: 0 !important;
    border-bottom: 2px solid transparent !important;
    box-shadow: none !important;
    display: inline-flex;
    align-items: baseline;
    gap: 6px;
    transition: color .15s ease, border-color .15s ease;
}
.am-workspace-tabs .nav-link:hover {
    color: var(--ak-text, #1D1D1F) !important;
    background: transparent !important;
    border-bottom-color: rgba(15, 23, 42, 0.16) !important;
}
.am-workspace-tabs .nav-link.active {
    background: transparent !important;
    color: var(--ak-text, #1D1D1F) !important;
    font-weight: 650;
    border-bottom-color: var(--ak-green, #007A33) !important;
    box-shadow: none !important;
}
.am-tab-count {
    font-size: .74rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: #94A3B8;
    background: transparent;
    padding: 0;
}
.am-workspace-tabs .nav-link.active .am-tab-count {
    color: var(--ak-muted, #475569);
}
.am-tab-count--active,
.am-workspace-tabs .nav-link.active .am-tab-count--active {
    color: var(--ak-green, #007A33) !important;
    font-weight: 700;
}

/* Sub-header bar shared by all tabs */
.am-matrix-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px 16px;
    padding: 10px 22px;
    font-size: .77rem;
    color: var(--ak-muted, #64748B);
    border-bottom: 1px solid rgba(15, 23, 42, 0.06);
    background: rgba(248, 250, 249, 0.55);
}
.am-legend { display: inline-flex; align-items: center; gap: 14px; }
.am-legend-item { display: inline-flex; align-items: center; gap: 6px; font-weight: 500; }
.am-matrix-meta-right {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px 16px;
}
.am-pkg-switch {
    display: inline-flex;
    align-items: center;
    background: rgba(15, 23, 42, 0.055);
    border-radius: 7px;
    padding: 2px;
    gap: 2px;
}
.am-pkg-switch-btn {
    border: 0;
    background: transparent;
    color: var(--ak-muted, #64748B);
    font-size: .73rem;
    font-weight: 600;
    padding: 3px 10px;
    border-radius: 5px;
    cursor: pointer;
    transition: background-color .14s ease, color .14s ease, box-shadow .14s ease;
}
.am-pkg-switch-btn:hover { color: var(--ak-text, #1D1D1F); }
.am-pkg-switch-btn.active {
    background: #FFFFFF;
    color: var(--ak-text, #111827);
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
}
html[data-theme="dark"] .am-pkg-switch {
    background: rgba(255, 255, 255, 0.06);
}
html[data-theme="dark"] .am-pkg-switch-btn { color: #9AA69E; }
html[data-theme="dark"] .am-pkg-switch-btn:hover { color: #E8F0EB; }
html[data-theme="dark"] .am-pkg-switch-btn.active {
    background: #1F2B24;
    color: #E8F0EB;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.28);
}
.am-dot { width: 7px; height: 7px; border-radius: 50%; display: inline-block; flex: 0 0 auto; }
.am-dot--done { background: var(--ak-green, #007A33); }
.am-dot--todo { background: #CBD5E1; }
.am-dot--off { background: transparent; border: 1.5px solid #CBD5E1; }

/* Unified 6-track Architectural Hairline Matrix (zero nested cards, zero pill soup) */
.am-matrix-grid {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 1px;
    background: rgba(15, 23, 42, 0.07);
    border-radius: 0 0 13px 13px;
    overflow: hidden;
}
.am-matrix-cell {
    background: #FFFFFF;
    padding: 15px 20px 16px;
    min-width: 0;
    display: flex;
    flex-direction: column;
    transition: background-color .15s ease;
}
.am-matrix-cell:hover {
    background: #FAFCFB;
}
.am-matrix-cell--complete {
    background: rgba(0, 122, 51, 0.025);
}
.am-matrix-cell--complete:hover {
    background: rgba(0, 122, 51, 0.045);
}
.am-span-2 { grid-column: span 2; }
.am-span-3 { grid-column: span 3; }
.am-span-4 { grid-column: span 4; }
.am-span-6 { grid-column: span 6; }

.am-cell-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.am-cell-title {
    font-size: .86rem;
    font-weight: 650;
    letter-spacing: -.01em;
    color: var(--ak-text, #1D1D1F);
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
    text-decoration: none !important;
    transition: color .14s ease;
}
.am-cell-title--link:hover {
    color: var(--ak-green, #007A33);
}
.am-cell-title-text {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.am-cell-chevron {
    font-size: .82rem;
    color: #CBD5E1;
    transition: transform .14s ease, color .14s ease;
    flex: 0 0 auto;
}
.am-cell-title--link:hover .am-cell-chevron {
    color: var(--ak-green, #007A33);
    transform: translateX(2px);
}
.am-cell-ratio {
    font-size: .76rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    color: #94A3B8;
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
.am-cell-ratio--partial {
    color: var(--ak-green, #007A33);
    font-weight: 700;
}
.am-cell-ratio--complete {
    color: #006E2A;
    background: rgba(0, 122, 51, 0.1);
    padding: 1px 7px;
    border-radius: 999px;
    font-size: .72rem;
    font-weight: 700;
}

.am-cell-bar {
    height: 2px;
    border-radius: 999px;
    background: rgba(15, 23, 42, 0.065);
    overflow: hidden;
    margin: 9px 0 11px;
}
.am-cell-bar-fill {
    height: 100%;
    border-radius: 999px;
    background: var(--ak-green, #007A33);
    transition: width .25s ease;
}

/* Clean Typographic Unit Rows (zero boxed pills) */
.am-unit-list {
    display: flex;
    flex-direction: column;
    gap: 5px;
}
.am-unit-list--grid-sm {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(112px, 1fr));
    gap: 6px 14px;
}
.am-unit-list--grid-md {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(195px, 1fr));
    gap: 6px 16px;
}
.am-unit-item {
    display: flex;
    align-items: center;
    gap: 7px;
    font-size: .775rem;
    line-height: 1.35;
    min-width: 0;
}
.am-unit-item--done {
    color: #006E2A;
    font-weight: 600;
}
.am-unit-item--todo {
    color: #475569;
    font-weight: 450;
}
.am-unit-item--off {
    color: #94A3B8;
    font-weight: 450;
}
.am-unit-item--off .am-unit-label {
    text-decoration: line-through;
}
.am-unit-label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.am-unit-off-tag {
    font-size: .68rem;
    color: #94A3B8;
    flex: 0 0 auto;
}

@media (max-width: 1199.98px) {
    .am-exec-grid { grid-template-columns: 1fr 1fr; }
    .am-exec-panel:nth-child(3) { grid-column: 1 / -1; border-left: 0; border-top: 1px solid rgba(0, 0, 0, 0.065); }
    .am-matrix-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .am-span-2, .am-span-3 { grid-column: span 1; }
    .am-span-4, .am-span-6 { grid-column: span 2; }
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
    .am-workspace-head { padding: 14px 16px 0; gap: 6px; }
    .am-workspace-title-wrap { padding-bottom: 6px; }
    .am-workspace-tabs {
        gap: 16px;
        flex-wrap: nowrap;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        width: 100%;
        scrollbar-width: none;
    }
    .am-workspace-tabs::-webkit-scrollbar { display: none; }
    .am-workspace-tabs .nav-link { white-space: nowrap; }
    .am-tick-gauge { gap: 2px; height: 12px; }
    .am-matrix-meta { padding: 10px 16px; }
    .am-matrix-grid { grid-template-columns: 1fr; }
    .am-span-2, .am-span-3, .am-span-4, .am-span-6 { grid-column: span 1; }
    .am-matrix-cell { padding: 14px 16px; }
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
                        <span class="am-exec-status am-exec-status--warn"><span class="am-exec-status-dot" aria-hidden="true"></span><?php echo $overdue_total; ?> form overdue (&gt;24h)</span>
                    <?php } elseif($urgent_total > 0){ ?>
                        <span class="am-exec-status am-exec-status--warn"><span class="am-exec-status-dot" aria-hidden="true"></span><?php echo $urgent_total; ?> form pending review</span>
                    <?php } else { ?>
                        <span class="am-exec-status"><span class="am-exec-status-dot" aria-hidden="true"></span>Semua form sudah approved</span>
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
            <div class="alert alert-warning" role="alert"><i class="fa fa-exclamation-triangle mr-2"></i>Data dashboard gagal dimuat. Coba refresh halaman atau hubungi admin.</div>
        <?php } ?>

        <!-- ZONE 1: Executive Summary Strip -->
        <div class="am-surface am-exec-grid" role="region" aria-label="Ringkasan Eksekutif AM">
            <!-- Panel 1: Ringkasan Pengisian & Kualitas -->
            <div class="am-exec-panel">
                <div>
                    <div class="am-exec-head">
                        <span class="am-eyebrow">
                            <span>Submission Overview</span>
                            <span class="am-info-popover-wrapper">
                                <button type="button" class="am-info-trigger" aria-label="Penjelasan cara hitung"><i class="fa fa-info-circle"></i></button>
                                <div class="am-info-popover-box shadow">
                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                        <span class="am-info-popover-title"><i class="fa fa-info-circle text-success mr-1"></i> Cara Perhitungan</span>
                                        <button type="button" class="am-info-close" aria-label="Tutup">&times;</button>
                                    </div>
                                    <p class="am-info-popover-text">Dihitung per shift yang diisi (Shift 1, 2, dan 3). Di Check Sheet Periode, semua shift di hari yang sama otomatis digabung jadi 1 form. Catatan Mesin OFF tidak ikut dihitung.</p>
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
                                <div class="am-approval-pct"><?php echo $approved_percent; ?>% Approved</div>
                                <div class="am-approval-cap"><?php echo $approved_total; ?> dari <?php echo $today_total; ?> form hari ini</div>
                            <?php } else { ?>
                                <div class="am-approval-pct am-approval-pct--muted">&mdash;</div>
                                <div class="am-approval-cap">Belum ada form hari ini</div>
                            <?php } ?>
                        </div>
                    </div>

                    <div class="am-seg-block">
                        <div class="am-seg-meta">
                            <span>OK Rate (<?php echo $period_short_label; ?>)</span>
                            <strong><?php echo $period_total > 0 ? ($first_pass_ok_rate . '% (' . $period_ok_sessions . ' dari ' . $period_total . ')') : 'Belum ada data'; ?></strong>
                        </div>
                        <div class="am-smooth-track" aria-hidden="true">
                            <?php if($period_total > 0){ ?>
                                <?php if($ok_bar_pct > 0){ ?><div class="am-smooth-ok" style="width: <?php echo $ok_bar_pct; ?>%;"></div><?php } ?>
                                <?php if($nok_bar_pct > 0){ ?><div class="am-smooth-nok" style="width: <?php echo $nok_bar_pct; ?>%;"></div><?php } ?>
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
                        <div class="am-micro-lbl">Pending Review</div>
                    </div>
                    <div class="am-micro-item">
                        <div class="am-micro-val <?php echo $overdue_total > 0 ? 'am-micro-val--danger' : ''; ?>"><?php echo $overdue_total; ?></div>
                        <div class="am-micro-lbl">Overdue (&gt;24h)</div>
                    </div>
                </div>
            </div>

            <!-- Panel 2: Area Breakdown (Precision SVG Donut) -->
            <div class="am-exec-panel">
                <div class="am-exec-head">
                    <span class="am-eyebrow">Area Breakdown</span>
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

            <!-- Panel 3: Shift Breakdown & Active Unit Coverage -->
            <div class="am-exec-panel">
                <div>
                    <div class="am-exec-head">
                        <span class="am-eyebrow">Shift Breakdown</span>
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
                        <span class="am-coverage-lbl">Active Unit Coverage</span>
                        <span class="am-coverage-val"><?php echo $filled_units_today; ?> dari <?php echo $active_units_total; ?> unit aktif (<?php echo $unit_coverage_pct; ?>%)</span>
                    </div>
                    <div class="am-scale-track mt-1" aria-hidden="true">
                        <div class="am-scale-fill" style="width: <?php echo $unit_coverage_pct; ?>%;"></div>
                    </div>
                    <?php if($deactivated_units_total > 0){ ?>
                        <div class="small text-muted mt-1" style="font-size: .71rem;"><?php echo $deactivated_units_total; ?> unit sedang nonaktif</div>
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
                        <p class="am-pane-note" id="amTrendSubtitle"><?php echo $chart_sub_prefix; ?> &middot; <?php echo $default_chart_mode === 'nok' ? 'jumlah part NOK' : 'jumlah form terisi'; ?></p>
                    </div>
                    <div class="am-chart-switch" role="group" aria-label="Pilih tampilan grafik">
                        <button type="button" class="am-chart-switch-btn <?php echo $default_chart_mode === 'volume' ? 'active' : ''; ?>" data-chart-mode="volume">
                            Submissions
                        </button>
                        <button type="button" class="am-chart-switch-btn <?php echo $default_chart_mode === 'nok' ? 'active' : ''; ?>" data-chart-mode="nok">
                            NOK Findings <span class="am-mini-badge <?php echo $period_nok_parts > 0 ? 'am-mini-badge--nok' : 'am-mini-badge--ok'; ?>"><?php echo $period_nok_parts; ?></span>
                        </button>
                    </div>
                </div>
                <div class="am-chart-wrap">
                    <div class="am-chart-callout" id="amNokZeroCallout"><i class="fa fa-check-circle" aria-hidden="true"></i><span><?php echo $is_all_period ? 'Belum ada part NOK' : ('Tidak ada part NOK dalam ' . $days . ' hari terakhir'); ?></span></div>
                    <canvas id="amNokTrendChart" role="img" aria-label="Grafik harian AM per area">Grafik tidak didukung oleh browser ini.</canvas>
                </div>
            </div>

            <div class="am-monitor-pane am-monitor-pane--queue">
                <div class="am-pane-head">
                    <div>
                        <h2 class="am-pane-title">Review Queue</h2>
                        <p class="am-pane-note">Form dengan part NOK yang belum di-approve</p>
                    </div>
                    <?php if($urgent_total > 0){ ?><span class="am-alert-count"><?php echo $urgent_total; ?> form</span><?php } ?>
                </div>
                <?php if(!empty($queue)){ ?>
                    <ul class="am-queue">
                        <?php foreach($queue as $item){
                            $item_date = !empty($item['operational_date']) ? substr((string)$item['operational_date'], 0, 10) : substr((string)($item['created_at'] ?? ''), 0, 10);
                            $item_date_label = $format_id_date($item_date);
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
                                        <?php if($is_overdue){ ?><span class="am-queue-sep">&middot;</span><span class="am-queue-overdue-txt" title="Menunggu approval <?php echo $pending_hours; ?> jam">Overdue (&gt;24h)</span><?php } elseif(empty($item['approval'])){ ?><span class="am-queue-sep">&middot;</span><span>Pending approval</span><?php } ?>
                                    </div>
                                </div>
                                <?php if(!empty($item['action_path'])){ ?><a class="btn btn-sm am-queue-action" href="<?php print_link($item['action_path']); ?>">Review <i class="fa fa-angle-right"></i></a><?php } ?>
                            </li>
                        <?php } ?>
                    </ul>
                <?php } elseif($load_error){ ?>
                    <div class="am-empty-state text-muted"><i class="fa fa-database"></i>Daftar belum dapat dimuat.</div>
                <?php } else { ?>
                    <div class="am-empty-state"><i class="fa fa-check-circle"></i>Semua form sudah approved, tidak ada antrean review</div>
                <?php } ?>
            </div>
        </div>

        <!-- ZONE 3: Unified Architectural Matrix (Status Unit & Line Hari Ini) -->
        <?php
        /* Helper susun cell 6-track agar setiap tab membentuk matriks simetris tanpa orphan. */
        $build_matrix_cells = function(array $items) {
            $compact = array();
            $wide = array();
            foreach ($items as $it) {
                if (count($it['units']) >= 7) {
                    $wide[] = $it;
                } else {
                    $compact[] = $it;
                }
            }
            $result = array();
            $c = count($compact);
            $w = count($wide);

            if ($w === 1 && $c % 3 === 1) {
                foreach ($compact as $it) {
                    $it['span'] = 2;
                    $result[] = $it;
                }
                $wide[0]['span'] = 4;
                $result[] = $wide[0];
                return $result;
            }

            if ($c === 1) {
                $compact[0]['span'] = 6;
                $result[] = $compact[0];
            } elseif ($c === 2) {
                foreach ($compact as $it) { $it['span'] = 3; $result[] = $it; }
            } elseif ($c > 0) {
                $rem = $c % 3;
                $tail = ($rem === 1) ? 4 : (($rem === 2) ? 2 : 0);
                $split = $c - $tail;
                foreach ($compact as $idx => $it) {
                    $it['span'] = ($idx < $split) ? 2 : 3;
                    $result[] = $it;
                }
            }

            if ($w > 0) {
                $w_rem = $w % 2;
                $w_split = $w - $w_rem;
                foreach ($wide as $idx => $it) {
                    $it['span'] = ($idx < $w_split) ? 3 : 6;
                    $result[] = $it;
                }
            }
            return $result;
        };

        $render_matrix_cell = function(array $cell) use ($escape) {
            $done_count = intval($cell['done']);
            $total_count = intval($cell['total']);
            $pct = $total_count > 0 ? round(($done_count / $total_count) * 100) : 0;
            $is_complete = $total_count > 0 && $done_count >= $total_count;
            $ratio_class = $is_complete ? 'am-cell-ratio--complete' : ($done_count > 0 ? 'am-cell-ratio--partial' : '');
            $span = intval($cell['span'] ?? 2);
            $units = $cell['units'];
            $u_count = count($units);
            $max_len = 0;
            foreach ($units as $u) {
                $l = strlen((string)$u['name']);
                if ($l > $max_len) { $max_len = $l; }
            }
            $list_class = 'am-unit-list';
            if ($u_count >= 5) {
                $list_class .= ($max_len <= 18) ? ' am-unit-list--grid-sm' : ' am-unit-list--grid-md';
            }
        ?>
            <div class="am-matrix-cell am-span-<?php echo $span; ?> <?php echo $is_complete ? 'am-matrix-cell--complete' : ''; ?>">
                <div class="am-cell-head">
                    <?php if (!empty($cell['link_path'])) { ?>
                        <a class="am-cell-title am-cell-title--link" href="<?php print_link($cell['link_path']); ?>">
                            <span class="am-cell-title-text"><?php echo $escape($cell['title']); ?></span>
                            <i class="fa fa-angle-right am-cell-chevron" aria-hidden="true"></i>
                        </a>
                    <?php } else { ?>
                        <span class="am-cell-title">
                            <span class="am-cell-title-text"><?php echo $escape($cell['title']); ?></span>
                        </span>
                    <?php } ?>
                    <span class="am-cell-ratio <?php echo $ratio_class; ?>" title="<?php echo $escape($done_count . ' dari ' . $total_count . ' unit aktif terisi'); ?>">
                        <?php if ($is_complete) { ?><i class="fa fa-check" aria-hidden="true"></i><?php } ?>
                        <span><?php echo $done_count . '/' . $total_count; ?></span>
                    </span>
                </div>
                <div class="am-cell-bar" aria-hidden="true">
                    <div class="am-cell-bar-fill" style="width: <?php echo $pct; ?>%;"></div>
                </div>
                <div class="<?php echo $list_class; ?>">
                    <?php foreach ($units as $u) {
                        $is_off = !empty($u['deactivated']);
                        $is_done = !empty($u['done']);
                        $item_class = $is_off ? 'am-unit-item--off' : ($is_done ? 'am-unit-item--done' : 'am-unit-item--todo');
                        $dot_class = $is_off ? 'am-dot--off' : ($is_done ? 'am-dot--done' : 'am-dot--todo');
                        $status_txt = $is_off ? 'Nonaktif' : ($is_done ? 'Terisi' : 'Belum terisi');
                    ?>
                        <div class="am-unit-item <?php echo $item_class; ?>" title="<?php echo $escape($u['name'] . ' — ' . $status_txt); ?>">
                            <span class="am-dot <?php echo $dot_class; ?>" aria-hidden="true"></span>
                            <span class="am-unit-label"><?php echo $escape($u['name']); ?></span>
                            <?php if ($is_off) { ?><span class="am-unit-off-tag">(Nonaktif)</span><?php } ?>
                        </div>
                    <?php } ?>
                </div>
            </div>
        <?php }; ?>

        <div class="am-surface" id="amUnitSummary">
            <div class="am-workspace-head">
                <div class="am-workspace-title-wrap">
                    <h2 class="am-pane-title">Daily Unit &amp; Line Status</h2>
                    <p class="am-pane-note">Progress <?php echo $escape($operational_label); ?></p>
                </div>
                <?php if(!empty($visible_groups)){ ?>
                    <ul class="nav nav-pills am-workspace-tabs" role="tablist">
                        <?php $area_index = 0; foreach($visible_groups as $area => $machines){
                            $area_index++;
                            $is_first_active = $area_index === 1;
                            $area_units_done = 0;
                            $area_units_active = 0;
                            foreach ($machines as $m_item) {
                                $area_units_done += intval($m_item['units_done'] ?? 0);
                                $area_units_active += intval($m_item['units_active'] ?? 0);
                            }
                        ?>
                            <li class="nav-item">
                                <a class="nav-link <?php echo $is_first_active ? 'active' : ''; ?>" id="am-area-tab-<?php echo $area_index; ?>" data-toggle="pill" href="#am-area-<?php echo $area_index; ?>" role="tab" aria-controls="am-area-<?php echo $area_index; ?>" aria-selected="<?php echo $is_first_active ? 'true' : 'false'; ?>">
                                    <span><?php echo $escape($area_short[$area] ?? $area); ?></span>
                                    <span class="am-tab-count <?php echo $area_units_done > 0 ? 'am-tab-count--active' : ''; ?>"><?php echo $area_units_done . '/' . $area_units_active; ?></span>
                                </a>
                            </li>
                        <?php } ?>
                    </ul>
                <?php } ?>
            </div>

            <?php if(!empty($visible_groups)){ ?>
                <div class="tab-content">
                    <?php $area_index = 0; foreach($visible_groups as $area => $machines){
                        $area_index++;
                        $is_first_active = $area_index === 1;
                        $area_done_sum = 0;
                        $area_active_sum = 0;
                        $area_has_off = false;
                        $area_items = array();
                        foreach ($machines as $machine) {
                            $m_units = is_array($machine['units'] ?? null) ? $machine['units'] : array();
                            foreach ($m_units as $mu) {
                                if (!empty($mu['deactivated'])) { $area_has_off = true; }
                            }
                            $m_done = intval($machine['units_done'] ?? 0);
                            $m_active = intval($machine['units_active'] ?? count($m_units));
                            $area_done_sum += $m_done;
                            $area_active_sum += $m_active;
                            $area_items[] = array(
                                'title' => $machine['label'] ?? $machine['key'] ?? '-',
                                'link_path' => ($machine['key'] ?? '') . '/',
                                'done' => $m_done,
                                'total' => $m_active,
                                'units' => $m_units,
                            );
                        }
                        $area_cells = $build_matrix_cells($area_items);
                        $show_pkg_line_toggle = ($area === 'Packaging' && $has_packaging);
                        $pkg_cells = array();
                        if ($show_pkg_line_toggle) {
                            $pkg_items = array();
                            foreach ($packaging_progress as $line => $units) {
                                $u_list = array();
                                $done_c = 0;
                                foreach ($units as $u_name => $u_done) {
                                    $is_d = !empty($u_done);
                                    if ($is_d) { $done_c++; }
                                    $u_list[] = array('name' => $u_name, 'done' => $is_d, 'deactivated' => false);
                                }
                                $pkg_items[] = array(
                                    'title' => $line,
                                    'link_path' => '',
                                    'done' => $done_c,
                                    'total' => count($u_list),
                                    'units' => $u_list,
                                );
                            }
                            $pkg_cells = $build_matrix_cells($pkg_items);
                        }
                        $machines_meta_text = count($area_cells) . ' jenis mesin · ' . $area_done_sum . ' dari ' . $area_active_sum . ' unit aktif terisi · klik nama mesin untuk membuka form';
                        $lines_meta_text = count($pkg_cells) . ' line packaging · ' . $packaging_done_total . ' dari ' . $packaging_unit_total . ' unit terisi';
                    ?>
                        <div class="tab-pane fade <?php echo $is_first_active ? 'show active' : ''; ?>" id="am-area-<?php echo $area_index; ?>" role="tabpanel" aria-labelledby="am-area-tab-<?php echo $area_index; ?>"<?php if ($show_pkg_line_toggle) { ?> data-pkg-panel="1"<?php } ?>>
                            <div class="am-matrix-meta">
                                <span<?php if ($show_pkg_line_toggle) { ?> data-pkg-meta="1" data-meta-machines="<?php echo $escape($machines_meta_text); ?>" data-meta-lines="<?php echo $escape($lines_meta_text); ?>"<?php } ?>><?php echo $escape($show_pkg_line_toggle ? $lines_meta_text : $machines_meta_text); ?></span>
                                <span class="am-matrix-meta-right">
                                    <?php if ($show_pkg_line_toggle) { ?>
                                        <span class="am-pkg-switch" role="group" aria-label="Tampilan area Packaging">
                                            <button type="button" class="am-pkg-switch-btn active" data-pkg-mode="lines">By Line</button>
                                            <button type="button" class="am-pkg-switch-btn" data-pkg-mode="machines">By Machine</button>
                                        </span>
                                    <?php } ?>
                                    <span class="am-legend">
                                        <span class="am-legend-item"><span class="am-dot am-dot--done"></span> Terisi</span>
                                        <span class="am-legend-item"><span class="am-dot am-dot--todo"></span> Belum</span>
                                        <?php if ($area_has_off) { ?><span class="am-legend-item"><span class="am-dot am-dot--off"></span> Nonaktif</span><?php } ?>
                                    </span>
                                </span>
                            </div>
                            <?php if ($show_pkg_line_toggle) { ?>
                                <div class="am-matrix-grid" data-pkg-view="lines">
                                    <?php foreach ($pkg_cells as $cell) { $render_matrix_cell($cell); } ?>
                                </div>
                                <div class="am-matrix-grid d-none" data-pkg-view="machines">
                                    <?php foreach ($area_cells as $cell) { $render_matrix_cell($cell); } ?>
                                </div>
                            <?php } else { ?>
                                <div class="am-matrix-grid">
                                    <?php foreach ($area_cells as $cell) { $render_matrix_cell($cell); } ?>
                                </div>
                            <?php } ?>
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
    var areaOrder = ['Compounding', 'Filling', 'Packaging'];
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
                            var unit = currentMode === 'nok' ? ' part NOK' : ' form terisi';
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
                    subEl.textContent = subPrefix + ' · ' + (currentMode === 'nok' ? 'jumlah part NOK' : 'jumlah form terisi');
                }
                syncCallout();
            });
        }

        /* Toggle Per Mesin / Per Line di dalam tab Packaging */
        var pkgPanel = root.querySelector('[data-pkg-panel="1"]');
        if (pkgPanel) {
            var pkgBtns = pkgPanel.querySelectorAll('.am-pkg-switch-btn');
            var pkgViews = pkgPanel.querySelectorAll('[data-pkg-view]');
            var pkgMeta = pkgPanel.querySelector('[data-pkg-meta="1"]');
            for (var p = 0; p < pkgBtns.length; p++) {
                pkgBtns[p].addEventListener('click', function(){
                    var mode = this.getAttribute('data-pkg-mode');
                    if (!mode) { return; }
                    for (var q = 0; q < pkgBtns.length; q++) {
                        pkgBtns[q].classList.toggle('active', pkgBtns[q] === this);
                    }
                    for (var v = 0; v < pkgViews.length; v++) {
                        pkgViews[v].classList.toggle('d-none', pkgViews[v].getAttribute('data-pkg-view') !== mode);
                    }
                    if (pkgMeta) {
                        var nextText = pkgMeta.getAttribute(mode === 'lines' ? 'data-meta-lines' : 'data-meta-machines');
                        if (nextText) { pkgMeta.textContent = nextText; }
                    }
                });
            }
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
