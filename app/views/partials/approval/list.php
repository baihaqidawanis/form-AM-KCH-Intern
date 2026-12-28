<?php
$d = is_array($this->view_data) ? $this->view_data : array();
$rows = $d['rows'] ?? array();
$totalRecords = intval($d['total_records'] ?? 0);
$page = max(1, intval($d['page'] ?? 1));
$limit = max(1, intval($d['limit'] ?? 15));
$totalPages = max(1, intval($d['total_pages'] ?? 1));
$filters = $d['filters'] ?? array(
    'tab' => 'pending', 'area' => '', 'machine' => '', 'condition' => '',
    'date_from' => '', 'date_to' => '', 'search' => '', 'sort' => 'newest', 'limit' => 15,
);
$summary = $d['summary'] ?? array(
    'pending_total' => 0, 'overdue_total' => 0, 'approved_total' => 0, 'all_total' => 0,
    'area_pending' => array(), 'machine_pending' => array(),
);
$areas = $d['areas'] ?? array();
$machines = $d['machines'] ?? array();
$canApprove = !empty($d['can_approve']);
$loadError = $d['load_error'] ?? null;

$e = static function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};

$apQuery = static function (array $override = array()) use ($filters, $page) {
    $params = array(
        'tab' => $filters['tab'],
        'area' => $filters['area'],
        'machine' => $filters['machine'],
        'condition' => $filters['condition'],
        'date_from' => $filters['date_from'],
        'date_to' => $filters['date_to'],
        'search' => $filters['search'],
        'sort' => $filters['sort'],
        'limit' => $filters['limit'],
        'page' => $page,
    );
    foreach ($override as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    if (($params['tab'] ?? 'pending') === 'pending') { unset($params['tab']); }
    if (($params['sort'] ?? 'newest') === 'newest') { unset($params['sort']); }
    if (intval($params['limit'] ?? 15) === 15) { unset($params['limit']); }
    if (intval($params['page'] ?? 1) <= 1) { unset($params['page']); }
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null) { unset($params[$k]); }
    }
    $qs = http_build_query($params);
    return 'approval' . ($qs !== '' ? ('?' . $qs) : '');
};

$currentReturnPath = $apQuery();

$hasActiveFilters = ($filters['area'] !== '' || $filters['machine'] !== '' || $filters['condition'] !== ''
    || $filters['date_from'] !== '' || $filters['date_to'] !== '' || $filters['search'] !== '' || $filters['sort'] !== 'newest');

$visibleMachineOptions = array_values(array_filter($machines, function ($m) use ($filters) {
    return $filters['area'] === '' || $m['area'] === $filters['area'];
}));
usort($visibleMachineOptions, function ($a, $b) {
    return strnatcasecmp((string)$a['label'], (string)$b['label']);
});

$formatWait = static function ($hours) {
    $h = intval($hours);
    if ($h >= 48) {
        return intval(floor($h / 24)) . ' hari menunggu';
    }
    if ($h >= 24) {
        return 'Lewat 24 jam';
    }
    if ($h >= 1) {
        return $h . ' jam lalu';
    }
    return 'Baru saja';
};

$startRow = $totalRecords > 0 ? (($page - 1) * $limit) + 1 : 0;
$endRow = min($totalRecords, $page * $limit);
?>
<style>
.am-ap { color: var(--ak-text, #1D1D1F); padding: 6px 0 32px; }
.am-ap-head {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: flex-end;
    gap: 14px;
    margin-bottom: 16px;
}
.am-ap-title {
    font-size: 1.5rem;
    font-weight: 650;
    letter-spacing: -.03em;
    margin: 0 0 4px;
    color: var(--ak-text, #1D1D1F);
}
.am-ap-sub {
    margin: 0;
    font-size: .84rem;
    color: var(--ak-muted, #6E6E73);
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 7px;
}
.am-ap-sub-overdue { color: #B91C1C; font-weight: 600; }
.am-ap-sub-ok { color: var(--ak-green, #007A33); font-weight: 600; }
.am-ap-sub-sep { color: rgba(15, 23, 42, 0.25); }

/* Segmented Status Switcher (matching Dashboard & Leaderboard) */
.ap-seg {
    background: #FFFFFF;
    border: 1px solid rgba(15, 23, 42, 0.10);
    border-radius: 9px;
    display: inline-flex;
    padding: 3px;
}
.ap-seg a {
    border-radius: 6px;
    color: var(--ak-muted, #64748B);
    font-size: .8rem;
    font-weight: 600;
    padding: 5px 13px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: background-color .14s ease, color .14s ease;
    white-space: nowrap;
}
.ap-seg a:hover { color: var(--ak-text, #111827); text-decoration: none; }
.ap-seg a.active {
    background: var(--ak-green, #007A33);
    color: #FFFFFF;
}
.ap-seg-count {
    font-size: .74rem;
    font-weight: 650;
    font-variant-numeric: tabular-nums;
    opacity: .78;
}
.ap-seg a.active .ap-seg-count { opacity: .95; }

/* Single Crisp Architectural Sheet (no nested cards) */
.ap-surface {
    background: #FFFFFF;
    border: 1px solid rgba(15, 23, 42, 0.09);
    border-radius: 10px;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    overflow: hidden;
    position: relative;
    transition: opacity .15s ease;
}
.am-ap.is-loading .ap-surface { opacity: .6; pointer-events: none; }
.ap-loading-bar {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 2px;
    background: linear-gradient(90deg, transparent, var(--ak-green, #007A33), #5EA832, transparent);
    background-size: 200% 100%;
    opacity: 0;
    pointer-events: none;
    z-index: 4;
    transition: opacity .15s ease;
}
.am-ap.is-loading .ap-loading-bar { opacity: 1; animation: apLoadSlide 1s linear infinite; }
@keyframes apLoadSlide { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }

/* Top Bar: ERP-style Underline Area Tabs + Inline Search */
.ap-topbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 0 18px;
    border-bottom: 1px solid rgba(15, 23, 42, 0.08);
}
.ap-area-tabs {
    display: flex;
    align-items: center;
    gap: 20px;
    overflow-x: auto;
    scrollbar-width: none;
}
.ap-area-tabs::-webkit-scrollbar { display: none; }
.ap-area-tab {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 13px 0;
    font-size: .82rem;
    font-weight: 550;
    color: var(--ak-muted, #64748B);
    text-decoration: none;
    white-space: nowrap;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
    transition: color .14s ease, border-color .14s ease;
}
.ap-area-tab:hover { color: var(--ak-text, #111827); text-decoration: none; }
.ap-area-tab.active {
    color: var(--ak-text, #111827);
    font-weight: 650;
    border-bottom-color: var(--ak-green, #007A33);
}
.ap-area-num {
    font-size: .74rem;
    font-weight: 650;
    font-variant-numeric: tabular-nums;
    color: var(--ak-muted, #94A3B8);
}
.ap-area-tab.active .ap-area-num { color: var(--ak-green, #007A33); }
.ap-area-num--pending { color: #B91C1C; }
.ap-area-tab.active .ap-area-num--pending { color: #B91C1C; }

.ap-search-box {
    position: relative;
    width: 240px;
    max-width: 100%;
    padding: 7px 0;
}
.ap-search-box i {
    position: absolute;
    left: 10px;
    top: 50%;
    transform: translateY(-50%);
    font-size: .78rem;
    color: #94A3B8;
    pointer-events: none;
}
.ap-search-box input {
    width: 100%;
    height: 32px;
    padding: 4px 10px 4px 30px;
    font-size: .81rem;
    border: 1px solid rgba(15, 23, 42, 0.12);
    border-radius: 7px;
    background: #F8FAFC;
    color: var(--ak-text, #1D1D1F);
    transition: background-color .14s ease, border-color .14s ease;
}
.ap-search-box input:focus {
    outline: none;
    background: #FFFFFF;
    border-color: var(--ak-green, #007A33);
    box-shadow: 0 0 0 2px rgba(0, 122, 51, 0.10);
}

/* Slim Secondary Filter Row */
.ap-filter-row {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 10px;
    padding: 11px 18px;
    border-bottom: 1px solid rgba(15, 23, 42, 0.07);
    background: #FAFBFA;
}
.ap-field {
    flex: 1 1 148px;
    min-width: 140px;
}
.ap-field--date {
    flex: 0 1 156px;
    min-width: 146px;
}
.ap-field label {
    display: block;
    font-size: .69rem;
    font-weight: 650;
    letter-spacing: .02em;
    color: var(--ak-muted, #64748B);
    margin: 0 0 4px;
}
.ap-field .form-control,
.ap-field .custom-select {
    height: 32px;
    font-size: .81rem;
    border-radius: 7px;
    border-color: rgba(15, 23, 42, 0.12);
    background-color: #FFFFFF;
}
.ap-filter-actions {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-left: auto;
    padding-bottom: 1px;
}
.ap-btn-apply {
    height: 32px;
    padding: 0 13px;
    border-radius: 7px;
    font-size: .79rem;
    font-weight: 600;
    border: 1px solid rgba(15, 23, 42, 0.14);
    background: #FFFFFF;
    color: var(--ak-text, #1F2937);
    cursor: pointer;
    transition: background-color .14s ease, border-color .14s ease;
}
.ap-btn-apply:hover {
    background: #F1F5F9;
    border-color: rgba(15, 23, 42, 0.24);
}
.ap-reset-link {
    font-size: .78rem;
    font-weight: 550;
    color: var(--ak-muted, #64748B);
    text-decoration: none;
    padding: 4px 6px;
}
.ap-reset-link:hover { color: #B91C1C; text-decoration: none; }

/* Hairline Data Table */
.ap-table-wrap { width: 100%; overflow-x: auto; }
.ap-table {
    width: 100%;
    border-collapse: collapse;
    margin: 0;
    font-size: .84rem;
}
.ap-table thead th {
    font-size: .69rem;
    font-weight: 650;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--ak-muted, #64748B);
    background: #FFFFFF;
    padding: 10px 16px;
    border-bottom: 1px solid rgba(15, 23, 42, 0.09);
    white-space: nowrap;
}
.ap-table tbody td {
    padding: 12px 16px;
    border-bottom: 1px solid rgba(15, 23, 42, 0.055);
    vertical-align: middle;
}
.ap-table tbody tr:last-child td { border-bottom: none; }
.ap-table tbody tr:hover { background: rgba(15, 23, 42, 0.02); }
.ap-table tbody tr.is-overdue td:first-child {
    box-shadow: inset 3px 0 0 #DC2626;
}

.ap-row-num {
    color: #94A3B8;
    font-variant-numeric: tabular-nums;
    font-size: .78rem;
    width: 44px;
}
.ap-date-main {
    font-weight: 550;
    color: var(--ak-text, #1D1D1F);
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}
.ap-wait-txt {
    font-size: .73rem;
    color: var(--ak-muted, #64748B);
    margin-top: 2px;
    white-space: nowrap;
}
.ap-wait-txt--overdue { color: #B91C1C; font-weight: 600; }

.ap-machine-name {
    font-weight: 600;
    color: var(--ak-text, #111827);
    line-height: 1.25;
}
.ap-machine-sub {
    font-size: .74rem;
    color: var(--ak-muted, #64748B);
    margin-top: 2px;
}

.ap-nok-txt {
    color: #B91C1C;
    font-weight: 600;
    font-size: .81rem;
    white-space: nowrap;
}
.ap-ok-txt {
    color: #15803D;
    font-weight: 550;
    font-size: .81rem;
    white-space: nowrap;
}

.ap-status-pending {
    font-size: .8rem;
    font-weight: 600;
    color: #9A3412;
    white-space: nowrap;
}
.ap-status-approved {
    font-size: .8rem;
    font-weight: 600;
    color: var(--ak-green, #007A33);
    white-space: nowrap;
}
.ap-status-meta {
    font-size: .73rem;
    color: var(--ak-muted, #64748B);
    margin-top: 2px;
}

.ap-actions {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
}
table.ap-table td a.ap-btn-review {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 5px 11px;
    border-radius: 6px;
    font-size: .78rem;
    font-weight: 600 !important;
    border: 1px solid rgba(15, 23, 42, 0.14) !important;
    background: #FFFFFF !important;
    color: var(--ak-text, #1F2937) !important;
    box-shadow: none !important;
    text-decoration: none;
    transition: background-color .14s ease, border-color .14s ease, color .14s ease;
}
table.ap-table td a.ap-btn-review:hover {
    background: #F8FAFC !important;
    border-color: rgba(15, 23, 42, 0.26) !important;
    color: #111827 !important;
    transform: none !important;
    box-shadow: none !important;
    text-decoration: none;
}
table.ap-table td a.ap-btn-approve {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 12px;
    border-radius: 6px;
    font-size: .78rem;
    font-weight: 600 !important;
    border: 1px solid var(--ak-green, #007A33) !important;
    background: var(--ak-green, #007A33) !important;
    color: #FFFFFF !important;
    box-shadow: none !important;
    text-decoration: none;
    transition: background-color .14s ease, border-color .14s ease;
}
table.ap-table td a.ap-btn-approve:hover {
    background: #006229 !important;
    border-color: #006229 !important;
    color: #FFFFFF !important;
    transform: none !important;
    box-shadow: none !important;
    text-decoration: none;
}

/* Empty State */
.ap-empty {
    padding: 46px 20px;
    text-align: center;
    color: var(--ak-muted, #64748B);
}
.ap-empty i {
    font-size: 1.65rem;
    color: var(--ak-green, #007A33);
    opacity: .8;
    margin-bottom: 10px;
    display: block;
}
.ap-empty-title {
    font-size: .94rem;
    font-weight: 600;
    color: var(--ak-text, #1D1D1F);
    margin-bottom: 4px;
}
.ap-empty-sub { font-size: .82rem; margin: 0; }

/* Pagination Footer */
.ap-foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 11px 18px;
    border-top: 1px solid rgba(15, 23, 42, 0.08);
    background: #FAFBFA;
    font-size: .8rem;
    color: var(--ak-muted, #64748B);
}
.ap-foot-left {
    display: inline-flex;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
}
.ap-limit-select {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.ap-limit-select select {
    height: 29px;
    font-size: .78rem;
    padding: 2px 24px 2px 8px;
    border-radius: 6px;
    width: auto;
}
.ap-pager {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin: 0;
    padding: 0;
    list-style: none;
}
.ap-pager a,
.ap-pager span {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 30px;
    height: 30px;
    padding: 0 9px;
    border-radius: 6px;
    font-size: .79rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    text-decoration: none;
    border: 1px solid rgba(15, 23, 42, 0.11);
    background: #FFFFFF;
    color: var(--ak-text, #1F2937);
    transition: background-color .14s ease, border-color .14s ease;
}
.ap-pager a:hover {
    background: #F1F5F9;
    border-color: rgba(15, 23, 42, 0.22);
    text-decoration: none;
}
.ap-pager .is-active span {
    background: var(--ak-green, #007A33);
    border-color: var(--ak-green, #007A33);
    color: #FFFFFF;
}
.ap-pager .is-disabled span { opacity: .4; cursor: default; }
.ap-pager .is-gap span { border-color: transparent; background: transparent; min-width: 18px; }

/* Dark Mode (Matte Emerald — Non-Neon) */
html[data-theme="dark"] .am-ap-title,
html[data-theme="dark"] .ap-date-main,
html[data-theme="dark"] .ap-machine-name,
html[data-theme="dark"] .ap-empty-title,
html[data-theme="dark"] .ap-area-tab.active { color: #E8F0EB; }
html[data-theme="dark"] .am-ap-sub,
html[data-theme="dark"] .ap-machine-sub,
html[data-theme="dark"] .ap-wait-txt,
html[data-theme="dark"] .ap-status-meta,
html[data-theme="dark"] .ap-foot,
html[data-theme="dark"] .ap-area-tab,
html[data-theme="dark"] .ap-field label,
html[data-theme="dark"] .ap-reset-link { color: #9AA69E; }
html[data-theme="dark"] .am-ap-sub-sep { color: rgba(255, 255, 255, 0.2); }
html[data-theme="dark"] .am-ap-sub-overdue,
html[data-theme="dark"] .ap-wait-txt--overdue,
html[data-theme="dark"] .ap-nok-txt,
html[data-theme="dark"] .ap-area-num--pending,
html[data-theme="dark"] .ap-area-tab.active .ap-area-num--pending { color: #F87171; }
html[data-theme="dark"] .am-ap-sub-ok,
html[data-theme="dark"] .ap-ok-txt,
html[data-theme="dark"] .ap-status-approved,
html[data-theme="dark"] .ap-empty i,
html[data-theme="dark"] .ap-area-tab.active .ap-area-num { color: #52B778; }
html[data-theme="dark"] .ap-status-pending { color: #FBBF24; }

html[data-theme="dark"] .ap-seg {
    background: rgba(255, 255, 255, 0.05);
    border-color: rgba(255, 255, 255, 0.09);
}
html[data-theme="dark"] .ap-seg a { color: #9AA69E; }
html[data-theme="dark"] .ap-seg a:hover { color: #E8F0EB; }
html[data-theme="dark"] .ap-seg a.active { background: #2E9E5B; color: #FFFFFF; }

html[data-theme="dark"] .ap-surface {
    background: #141B17;
    border-color: rgba(255, 255, 255, 0.085);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.24);
}
html[data-theme="dark"] .ap-topbar,
html[data-theme="dark"] .ap-table thead th {
    background: #141B17;
    border-color: rgba(255, 255, 255, 0.08);
}
html[data-theme="dark"] .ap-filter-row,
html[data-theme="dark"] .ap-foot {
    background: rgba(255, 255, 255, 0.022);
    border-color: rgba(255, 255, 255, 0.075);
}
html[data-theme="dark"] .ap-area-tab:hover { color: #E8F0EB; }
html[data-theme="dark"] .ap-area-tab.active { border-bottom-color: #2E9E5B; }
html[data-theme="dark"] .ap-search-box input,
html[data-theme="dark"] .ap-field .form-control,
html[data-theme="dark"] .ap-field .custom-select {
    background-color: #1B241F;
    border-color: rgba(255, 255, 255, 0.11);
    color: #E8F0EB;
}
html[data-theme="dark"] .ap-search-box input:focus {
    border-color: #2E9E5B;
    box-shadow: 0 0 0 2px rgba(46, 158, 91, 0.18);
}
html[data-theme="dark"] .ap-table tbody td { border-color: rgba(255, 255, 255, 0.06); }
html[data-theme="dark"] .ap-table tbody tr:hover { background: rgba(255, 255, 255, 0.028); }
html[data-theme="dark"] .ap-table tbody tr.is-overdue td:first-child { box-shadow: inset 3px 0 0 #EF4444; }
html[data-theme="dark"] .ap-btn-apply,
html[data-theme="dark"] table.ap-table td a.ap-btn-review,
html[data-theme="dark"] .ap-pager a,
html[data-theme="dark"] .ap-pager span {
    background: #1B241F !important;
    border-color: rgba(255, 255, 255, 0.12) !important;
    color: #E2ECE6 !important;
}
html[data-theme="dark"] .ap-btn-apply:hover,
html[data-theme="dark"] table.ap-table td a.ap-btn-review:hover,
html[data-theme="dark"] .ap-pager a:hover {
    background: #233029 !important;
    border-color: rgba(255, 255, 255, 0.22) !important;
    color: #FFFFFF !important;
}
html[data-theme="dark"] table.ap-table td a.ap-btn-approve,
html[data-theme="dark"] .ap-pager .is-active span {
    background: #2E9E5B !important;
    border-color: #2E9E5B !important;
    color: #FFFFFF !important;
}
html[data-theme="dark"] table.ap-table td a.ap-btn-approve:hover { background: #26864C !important; border-color: #26864C !important; }

@media (max-width: 767.98px) {
    .ap-seg { width: 100%; justify-content: space-between; }
    .ap-seg a { flex: 1 1 0; justify-content: center; padding: 6px 8px; font-size: .76rem; }
    .ap-search-box { width: 100%; padding-top: 2px; padding-bottom: 10px; }
}
</style>

<section class="page am-ap" id="amApprovalRoot">
    <div class="container-fluid">
        <div class="am-ap-head">
            <div>
                <h1 class="am-ap-title">Approval AM</h1>
                <p class="am-ap-sub">
                    <span>Antrean persetujuan laporan Autonomous Maintenance</span>
                    <?php if (intval($summary['pending_total']) > 0) { ?>
                        <span class="am-ap-sub-sep">&middot;</span>
                        <span><strong><?php echo intval($summary['pending_total']); ?></strong> menunggu approval</span>
                        <?php if (intval($summary['overdue_total']) > 0) { ?>
                            <span class="am-ap-sub-sep">&middot;</span>
                            <span class="am-ap-sub-overdue"><?php echo intval($summary['overdue_total']); ?> lewat 24 jam</span>
                        <?php } ?>
                    <?php } else { ?>
                        <span class="am-ap-sub-sep">&middot;</span>
                        <span class="am-ap-sub-ok">Semua laporan sudah disetujui</span>
                    <?php } ?>
                </p>
            </div>
            <div class="ap-seg" role="tablist" aria-label="Status approval">
                <a href="<?php print_link($apQuery(array('tab' => 'pending', 'page' => 1))); ?>"
                   class="<?php echo $filters['tab'] === 'pending' ? 'active' : ''; ?>"
                   data-ap-nav="1">
                    Menunggu <span class="ap-seg-count"><?php echo intval($summary['pending_total']); ?></span>
                </a>
                <a href="<?php print_link($apQuery(array('tab' => 'approved', 'condition' => ($filters['condition'] === 'overdue' ? '' : $filters['condition']), 'page' => 1))); ?>"
                   class="<?php echo $filters['tab'] === 'approved' ? 'active' : ''; ?>"
                   data-ap-nav="1">
                    Disetujui <span class="ap-seg-count"><?php echo intval($summary['approved_total']); ?></span>
                </a>
                <a href="<?php print_link($apQuery(array('tab' => 'all', 'page' => 1))); ?>"
                   class="<?php echo $filters['tab'] === 'all' ? 'active' : ''; ?>"
                   data-ap-nav="1">
                    Semua <span class="ap-seg-count"><?php echo intval($summary['all_total']); ?></span>
                </a>
            </div>
        </div>

        <?php $this::display_page_errors(); ?>

        <div class="ap-surface">
            <div class="ap-loading-bar" aria-hidden="true"></div>

            <form method="get" action="<?php print_link('approval'); ?>" data-ap-form="1">
                <?php if ($filters['tab'] !== 'pending') { ?>
                    <input type="hidden" name="tab" value="<?php echo $e($filters['tab']); ?>">
                <?php } ?>
                <?php if ($filters['area'] !== '') { ?>
                    <input type="hidden" name="area" value="<?php echo $e($filters['area']); ?>">
                <?php } ?>
                <?php if ($limit !== 15) { ?>
                    <input type="hidden" name="limit" value="<?php echo $limit; ?>">
                <?php } ?>

                <!-- Top Bar: Underline Area Tabs + Inline Search -->
                <div class="ap-topbar">
                    <div class="ap-area-tabs" role="navigation" aria-label="Filter area produksi">
                        <a href="<?php print_link($apQuery(array('area' => '', 'machine' => '', 'page' => 1))); ?>"
                           class="ap-area-tab <?php echo $filters['area'] === '' ? 'active' : ''; ?>"
                           data-ap-nav="1">
                            Semua Area
                            <?php if (intval($summary['pending_total']) > 0) { ?>
                                <span class="ap-area-num ap-area-num--pending"><?php echo intval($summary['pending_total']); ?></span>
                            <?php } ?>
                        </a>
                        <?php foreach ($areas as $areaName) {
                            $areaPending = intval($summary['area_pending'][$areaName] ?? 0);
                        ?>
                            <a href="<?php print_link($apQuery(array('area' => $areaName, 'machine' => '', 'page' => 1))); ?>"
                               class="ap-area-tab <?php echo $filters['area'] === $areaName ? 'active' : ''; ?>"
                               data-ap-nav="1">
                                <?php echo $e($areaName); ?>
                                <?php if ($areaPending > 0) { ?>
                                    <span class="ap-area-num ap-area-num--pending"><?php echo $areaPending; ?></span>
                                <?php } ?>
                            </a>
                        <?php } ?>
                    </div>

                    <div class="ap-search-box">
                        <i class="fa fa-search" aria-hidden="true"></i>
                        <input id="ap-search" type="search" name="search" value="<?php echo $e($filters['search']); ?>"
                               placeholder="Cari mesin, pembuat, approver..." aria-label="Cari laporan approval">
                    </div>
                </div>

                <!-- Slim Secondary Filter Row -->
                <div class="ap-filter-row">
                    <div class="ap-field">
                        <label for="ap-machine">Mesin</label>
                        <select id="ap-machine" name="machine" class="custom-select custom-select-sm" data-ap-autosubmit="1">
                            <option value="">Semua Mesin</option>
                            <?php foreach ($visibleMachineOptions as $mOpt) {
                                $mp = intval($summary['machine_pending'][$mOpt['key']] ?? 0);
                            ?>
                                <option value="<?php echo $e($mOpt['key']); ?>" <?php echo $filters['machine'] === $mOpt['key'] ? 'selected' : ''; ?>>
                                    <?php echo $e($mOpt['label'] . ($mp > 0 ? " ({$mp})" : '')); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="ap-field">
                        <label for="ap-condition">Kondisi</label>
                        <select id="ap-condition" name="condition" class="custom-select custom-select-sm" data-ap-autosubmit="1">
                            <option value="">Semua Kondisi</option>
                            <option value="nok" <?php echo $filters['condition'] === 'nok' ? 'selected' : ''; ?>>Ada NOK</option>
                            <?php if ($filters['tab'] !== 'approved') { ?>
                                <option value="overdue" <?php echo $filters['condition'] === 'overdue' ? 'selected' : ''; ?>>Lewat 24 Jam</option>
                            <?php } ?>
                            <option value="ok" <?php echo $filters['condition'] === 'ok' ? 'selected' : ''; ?>>Tanpa NOK (OK)</option>
                        </select>
                    </div>
                    <div class="ap-field ap-field--date">
                        <label for="ap-date-from">Dari Tanggal</label>
                        <input id="ap-date-from" type="date" name="date_from" value="<?php echo $e($filters['date_from']); ?>" class="form-control form-control-sm">
                    </div>
                    <div class="ap-field ap-field--date">
                        <label for="ap-date-to">Sampai Tanggal</label>
                        <input id="ap-date-to" type="date" name="date_to" value="<?php echo $e($filters['date_to']); ?>" class="form-control form-control-sm">
                    </div>
                    <div class="ap-field">
                        <label for="ap-sort">Urutan</label>
                        <select id="ap-sort" name="sort" class="custom-select custom-select-sm" data-ap-autosubmit="1">
                            <option value="newest" <?php echo $filters['sort'] === 'newest' ? 'selected' : ''; ?>>Terbaru</option>
                            <option value="oldest" <?php echo $filters['sort'] === 'oldest' ? 'selected' : ''; ?>>Terlama Menunggu</option>
                            <option value="nok" <?php echo $filters['sort'] === 'nok' ? 'selected' : ''; ?>>Part NOK Terbanyak</option>
                        </select>
                    </div>
                    <div class="ap-filter-actions">
                        <button type="submit" class="ap-btn-apply">Terapkan</button>
                        <?php if ($hasActiveFilters) { ?>
                            <a href="<?php print_link($apQuery(array('area' => '', 'machine' => '', 'condition' => '', 'date_from' => '', 'date_to' => '', 'search' => '', 'sort' => 'newest', 'page' => 1))); ?>"
                               class="ap-reset-link" data-ap-nav="1">Reset</a>
                        <?php } ?>
                    </div>
                </div>
            </form>

            <!-- Data Table -->
            <?php if ($loadError) { ?>
                <div class="ap-empty">
                    <i class="fa fa-exclamation-circle text-danger"></i>
                    <p class="ap-empty-title"><?php echo $e($loadError); ?></p>
                </div>
            <?php } elseif (empty($rows)) { ?>
                <div class="ap-empty">
                    <i class="fa fa-check-circle"></i>
                    <p class="ap-empty-title">
                        <?php echo $filters['tab'] === 'pending' && !$hasActiveFilters
                            ? 'Tidak ada laporan yang menunggu approval'
                            : 'Tidak ada laporan yang sesuai dengan filter'; ?>
                    </p>
                    <p class="ap-empty-sub">
                        <?php echo $filters['tab'] === 'pending' && !$hasActiveFilters
                            ? 'Seluruh laporan Autonomous Maintenance sudah ditinjau dan disetujui.'
                            : 'Coba ubah filter area, mesin, kondisi, atau rentang tanggal.'; ?>
                    </p>
                </div>
            <?php } else { ?>
                <div class="ap-table-wrap">
                    <table class="ap-table">
                        <thead>
                            <tr>
                                <th class="ap-row-num">#</th>
                                <th>Tanggal</th>
                                <th>Mesin</th>
                                <th>Shift</th>
                                <th>Pembuat</th>
                                <th>Temuan</th>
                                <th>Status</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $idx => $row) {
                                $rowNo = $startRow + $idx;
                                $mKey = (string)$row['machine_key'];
                                $fId = rawurlencode((string)$row['form_id']);
                                $isPending = !empty($row['is_pending']);
                                $isOverdue = !empty($row['is_overdue']);
                                $nokCount = intval($row['nok_count'] ?? 0);
                                $viewHref = $mKey . '/view/' . $fId;
                                $approveHref = $mKey . '/edit/' . $fId . '?return=' . rawurlencode($currentReturnPath);
                            ?>
                                <tr class="<?php echo $isOverdue ? 'is-overdue' : ''; ?>">
                                    <td class="ap-row-num"><?php echo $rowNo; ?></td>
                                    <td>
                                        <div class="ap-date-main"><?php echo format_am_date($row['created_at']); ?></div>
                                        <?php if ($isPending) { ?>
                                            <div class="ap-wait-txt <?php echo $isOverdue ? 'ap-wait-txt--overdue' : ''; ?>">
                                                <?php echo $e($formatWait($row['pending_hours'] ?? 0)); ?>
                                            </div>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <div class="ap-machine-name"><?php echo $e($row['machine_name']); ?></div>
                                        <div class="ap-machine-sub">
                                            <?php echo $e($row['area']); ?><?php if (strcasecmp((string)$row['machine_name'], (string)$row['module_label']) !== 0) { ?> &middot; <?php echo $e($row['module_label']); ?><?php } ?>
                                        </div>
                                    </td>
                                    <td class="text-nowrap">Shift <?php echo $e($row['shift']); ?></td>
                                    <td><?php echo $e($row['user_create'] ?: '-'); ?></td>
                                    <td>
                                        <?php if ($nokCount > 0) { ?>
                                            <span class="ap-nok-txt"><?php echo $nokCount; ?> Part NOK</span>
                                        <?php } else { ?>
                                            <span class="ap-ok-txt">OK</span>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <?php if ($isPending) { ?>
                                            <div class="ap-status-pending">Menunggu Approval</div>
                                        <?php } else { ?>
                                            <div class="ap-status-approved"><?php echo $e($row['approval']); ?></div>
                                            <div class="ap-status-meta">
                                                <?php echo $e($row['user_approve'] ?: '-'); ?>
                                                <?php if (!empty($row['tanggal_perubahan'])) { ?>
                                                    &middot; <?php echo format_am_date($row['tanggal_perubahan']); ?>
                                                <?php } ?>
                                            </div>
                                        <?php } ?>
                                    </td>
                                    <td class="text-right">
                                        <div class="ap-actions">
                                            <a class="ap-btn-review" href="<?php print_link($viewHref); ?>">
                                                Review <i class="fa fa-angle-right" aria-hidden="true"></i>
                                            </a>
                                            <?php if ($canApprove && $isPending) { ?>
                                                <a class="ap-btn-approve" href="<?php print_link($approveHref); ?>">
                                                    Approve
                                                </a>
                                            <?php } ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div class="ap-foot">
                    <div class="ap-foot-left">
                        <span>Menampilkan <strong><?php echo $startRow; ?>&ndash;<?php echo $endRow; ?></strong> dari <strong><?php echo $totalRecords; ?></strong> laporan</span>
                        <label class="ap-limit-select mb-0">
                            <span>Per halaman</span>
                            <select class="custom-select custom-select-sm" data-ap-limit="1" aria-label="Jumlah baris per halaman">
                                <?php foreach (array(10, 15, 25, 50) as $optLimit) { ?>
                                    <option value="<?php print_link($apQuery(array('limit' => $optLimit, 'page' => 1))); ?>" <?php echo $limit === $optLimit ? 'selected' : ''; ?>>
                                        <?php echo $optLimit; ?>
                                    </option>
                                <?php } ?>
                            </select>
                        </label>
                    </div>

                    <?php if ($totalPages > 1) {
                        $windowStart = max(1, $page - 2);
                        $windowEnd = min($totalPages, $page + 2);
                    ?>
                        <ul class="ap-pager" aria-label="Navigasi halaman approval">
                            <?php if ($page > 1) { ?>
                                <li><a href="<?php print_link($apQuery(array('page' => $page - 1))); ?>" data-ap-nav="1" aria-label="Halaman sebelumnya">&lsaquo;</a></li>
                            <?php } else { ?>
                                <li class="is-disabled"><span aria-hidden="true">&lsaquo;</span></li>
                            <?php } ?>

                            <?php if ($windowStart > 1) { ?>
                                <li><a href="<?php print_link($apQuery(array('page' => 1))); ?>" data-ap-nav="1">1</a></li>
                                <?php if ($windowStart > 2) { ?><li class="is-gap"><span>&hellip;</span></li><?php } ?>
                            <?php } ?>

                            <?php for ($p = $windowStart; $p <= $windowEnd; $p++) { ?>
                                <?php if ($p === $page) { ?>
                                    <li class="is-active"><span><?php echo $p; ?></span></li>
                                <?php } else { ?>
                                    <li><a href="<?php print_link($apQuery(array('page' => $p))); ?>" data-ap-nav="1"><?php echo $p; ?></a></li>
                                <?php } ?>
                            <?php } ?>

                            <?php if ($windowEnd < $totalPages) { ?>
                                <?php if ($windowEnd < $totalPages - 1) { ?><li class="is-gap"><span>&hellip;</span></li><?php } ?>
                                <li><a href="<?php print_link($apQuery(array('page' => $totalPages))); ?>" data-ap-nav="1"><?php echo $totalPages; ?></a></li>
                            <?php } ?>

                            <?php if ($page < $totalPages) { ?>
                                <li><a href="<?php print_link($apQuery(array('page' => $page + 1))); ?>" data-ap-nav="1" aria-label="Halaman berikutnya">&rsaquo;</a></li>
                            <?php } else { ?>
                                <li class="is-disabled"><span aria-hidden="true">&rsaquo;</span></li>
                            <?php } ?>
                        </ul>
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
    </div>
</section>

<script nonce="<?php echo SecurityHeaders::nonce(); ?>">
(function(){
    var activeFetch = null;

    function loadApprovalSoft(url, pushHistory){
        var root = document.getElementById('amApprovalRoot');
        if (!root || typeof window.fetch !== 'function' || typeof window.DOMParser !== 'function') {
            window.location.href = url;
            return;
        }
        if (activeFetch && typeof activeFetch.abort === 'function') {
            activeFetch.abort();
        }
        activeFetch = typeof window.AbortController === 'function' ? new AbortController() : null;
        root.classList.add('is-loading');

        window.fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: activeFetch ? activeFetch.signal : undefined
        }).then(function(res){
            if (!res.ok) { throw new Error('HTTP ' + res.status); }
            return res.text();
        }).then(function(html){
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var nextRoot = doc.getElementById('amApprovalRoot');
            if (!nextRoot) {
                window.location.href = url;
                return;
            }
            root.innerHTML = nextRoot.innerHTML;
            root.classList.remove('is-loading');
            if (pushHistory && window.history && typeof window.history.pushState === 'function') {
                window.history.pushState({ amApproval: true }, '', url);
            }
            bindApprovalEvents();
        }).catch(function(err){
            if (err && err.name === 'AbortError') { return; }
            root.classList.remove('is-loading');
            window.location.href = url;
        });
    }

    function submitFilterForm(form){
        var params = new URLSearchParams(new FormData(form));
        var clean = new URLSearchParams();
        params.forEach(function(v, k){
            if (v !== '' && !(k === 'sort' && v === 'newest') && !(k === 'tab' && v === 'pending') && !(k === 'limit' && v === '15')) {
                clean.set(k, v);
            }
        });
        var qs = clean.toString();
        var url = form.action + (qs ? ('?' + qs) : '');
        loadApprovalSoft(url, true);
    }

    function bindApprovalEvents(){
        var root = document.getElementById('amApprovalRoot');
        if (!root) { return; }
        root.querySelectorAll('a[data-ap-nav]').forEach(function(link){
            link.addEventListener('click', function(e){
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) { return; }
                e.preventDefault();
                loadApprovalSoft(link.href, true);
            });
        });
        root.querySelectorAll('form[data-ap-form]').forEach(function(form){
            form.addEventListener('submit', function(e){
                e.preventDefault();
                submitFilterForm(form);
            });
            form.querySelectorAll('select[data-ap-autosubmit]').forEach(function(sel){
                sel.addEventListener('change', function(){ submitFilterForm(form); });
            });
        });
        root.querySelectorAll('select[data-ap-limit]').forEach(function(sel){
            sel.addEventListener('change', function(){
                if (sel.value) { loadApprovalSoft(sel.value, true); }
            });
        });
    }

    window.addEventListener('popstate', function(){
        if (document.getElementById('amApprovalRoot')) {
            loadApprovalSoft(window.location.href, false);
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindApprovalEvents);
    } else {
        bindApprovalEvents();
    }
})();
</script>
