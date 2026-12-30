<?php
$data = is_array($this->view_data) ? $this->view_data : array();
$filters = $data['filters'];
$areas = $data['areas'] ?? array();
$rows = $data['rows'] ?? array();
$page = (int)($data['page'] ?? 1);
$totalPages = (int)($data['total_pages'] ?? 1);
$totalUsers = (int)($data['total_users'] ?? 0);
$totalPoints = (int)($data['total_points'] ?? 0);
$avgPoints = $totalUsers > 0 ? round($totalPoints / $totalUsers, 1) : 0;
$self = $data['self'] ?? null;
$selfId = (int)($data['self_id'] ?? 0);
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$isMonth = $filters['period'] === 'month';
$lbUrl = static function (array $override = array()) use ($filters, $isMonth) {
	$params = array('period' => $filters['period']);
	if ($isMonth) {
		$params['month'] = $filters['value'];
	} else {
		$params['start'] = $filters['start'];
		$params['end'] = $filters['end'];
	}
	if ($filters['area'] !== '') {
		$params['area'] = $filters['area'];
	}
	foreach ($override as $k => $v) {
		if ($v === null) { unset($params[$k]); } else { $params[$k] = $v; }
	}
	if (($params['period'] ?? '') === 'month') {
		unset($params['start'], $params['end'], $params['week']);
	} else {
		unset($params['month'], $params['week']);
	}
	return get_link('leaderboard?' . http_build_query($params));
};
$prevNavParams = $isMonth
	? array('month' => $filters['prev'], 'page' => null)
	: array('start' => $filters['prev_start'], 'end' => $filters['prev_end'], 'page' => null);
$nextNavParams = $isMonth
	? array('month' => $filters['next'], 'page' => null)
	: array('start' => $filters['next_start'], 'end' => $filters['next_end'], 'page' => null);

$tints = array(
	1 => array('gold', '#8A5A00'),
	2 => array('silver', '#475569'),
	3 => array('bronze', '#854D27'),
);
$medal = static function (int $rank, string $ink): string {
	$size = array(1 => 34, 2 => 31, 3 => 30)[$rank] ?? 30;
	return '<svg class="lb-medal" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="' . $ink . '" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-label="Peringkat ' . $rank . '">'
		. '<path d="M5.6 2.4h4.6l1.6 6.8-2.2-1.3-1.2 2.6-1.5-4.6-1.3.4z" fill="' . $ink . '"/>'
		. '<path d="M18.4 2.4h-4.6l-1.6 6.8 2.2-1.3 1.2 2.6 1.5-4.6 1.3.4z" fill="' . $ink . '"/>'
		. '<circle cx="12" cy="16.4" r="5.4"/><text x="12" y="19" font-size="8.4" font-weight="900" fill="' . $ink . '" text-anchor="middle" stroke="none" font-family="inherit">' . $rank . '</text>'
		. '</svg>';
};
$starPath = 'M12 2.5l2.9 6.1 6.6.9-4.8 4.6 1.2 6.5L12 17.6l-5.9 3 1.2-6.5L2.5 9.5l6.6-.9z';
$star = static fn(string $fill, int $size = 20): string => '<svg class="lb-star" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="' . $fill . '" aria-hidden="true"><path d="' . $starPath . '"/></svg>';
$initials = static function (string $name) use ($e): string {
	$name = preg_replace('/\s+/', ' ', trim($name));
	$parts = explode(' ', $name);
	$ini = mb_substr($parts[0] ?? '', 0, 1, 'UTF-8') . (isset($parts[1]) ? mb_substr($parts[1], 0, 1, 'UTF-8') : mb_substr($parts[0] ?? '', 1, 1, 'UTF-8'));
	return $e(mb_strtoupper($ini, 'UTF-8'));
};
$topScore = !empty($rows) ? max(1, (int)$rows[0]['points']) : 1;
?>
<style>
.am-lb { color: var(--ak-text, #1D1D1F); padding: 6px 0 30px; }
.am-lb-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 18px; }
.am-lb-title { font-size: 1.55rem; font-weight: 650; letter-spacing: -.03em; margin: 0 0 3px; color: var(--ak-text, #1D1D1F); }
.am-lb-sub { color: var(--ak-muted, #6E6E73); font-size: .85rem; margin: 0; }

/* Segmented period switcher matching Dashboard */
.lb-seg {
	background: #FFFFFF;
	border: 1px solid rgba(15, 23, 42, 0.10);
	border-radius: 10px;
	display: inline-flex;
	padding: 3px;
	box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
}
.lb-seg a {
	border-radius: 7px;
	color: var(--ak-muted, #64748B);
	font-size: .8rem;
	font-weight: 600;
	padding: 5px 15px;
	text-decoration: none;
	transition: background-color .15s ease, color .15s ease, box-shadow .15s ease;
}
.lb-seg a:hover { color: var(--ak-text, #111827); }
.lb-seg a.active {
	background: var(--ak-green, #007A33);
	color: #FFFFFF;
	box-shadow: 0 1px 3px rgba(0, 122, 51, 0.22);
}

/* Main 2-column executive workspace */
.lb-grid {
	display: grid;
	grid-template-columns: minmax(0, 1fr) 310px;
	gap: 16px;
	align-items: start;
	transition: opacity .16s ease;
}
.am-lb.is-loading .lb-grid {
	opacity: .52;
	pointer-events: none;
}

.lb-surface {
	background: #FFFFFF;
	border: 1px solid rgba(15, 23, 42, 0.085);
	border-radius: 12px;
	box-shadow: 0 1px 3px rgba(15, 23, 42, 0.055), 0 1px 2px rgba(15, 23, 42, 0.03);
	overflow: hidden;
	position: relative;
}
.lb-loading-bar {
	position: absolute;
	top: 0;
	left: 0;
	right: 0;
	height: 2.5px;
	background: linear-gradient(90deg, transparent, var(--ak-green, #009639), var(--ak-green-accent, #86BD40), transparent);
	background-size: 200% 100%;
	opacity: 0;
	transition: opacity .15s ease;
	pointer-events: none;
	z-index: 5;
}
.am-lb.is-loading .lb-loading-bar {
	opacity: 1;
	animation: lbShimmer 1s linear infinite;
}
@keyframes lbShimmer {
	0% { background-position: 200% 0; }
	100% { background-position: -200% 0; }
}

/* Unified Toolbar inside Main Surface */
.lb-toolbar {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 12px 16px;
	padding: 15px 20px;
	border-bottom: 1px solid rgba(0, 0, 0, 0.065);
	background: rgba(250, 252, 249, 0.6);
}
.lb-period-nav {
	display: inline-flex;
	align-items: center;
	gap: 10px;
	min-width: 0;
}
.lb-period-label {
	font-size: .95rem;
	font-weight: 650;
	letter-spacing: -.015em;
	color: var(--ak-text, #1D1D1F);
}
.lb-period-area-pill {
	font-size: .72rem;
	font-weight: 600;
	padding: 2px 9px;
	border-radius: 999px;
	background: var(--ak-mint, #F0F8EC);
	border: 1px solid var(--ak-mint-border, #D1EBB8);
	color: var(--ak-green, #009639);
	margin-left: 6px;
	vertical-align: middle;
}
.lb-nav-btn {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 32px;
	height: 32px;
	border-radius: 8px;
	border: 1px solid rgba(0, 0, 0, 0.1);
	background: #FFFFFF;
	color: var(--ak-text, #1D1D1F);
	font-size: 1rem;
	font-weight: 600;
	line-height: 1;
	text-decoration: none !important;
	transition: border-color .15s ease, background-color .15s ease, color .15s ease;
	flex: 0 0 auto;
}
.lb-nav-btn:hover:not(.is-disabled) {
	border-color: var(--ak-green, #009639);
	background: var(--ak-mint, #F0F8EC);
	color: var(--ak-green, #009639);
}
.lb-nav-btn.is-disabled {
	opacity: .35;
	cursor: default;
	pointer-events: none;
}

.lb-filters {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	margin: 0;
}
.lb-filter {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	margin: 0;
}
.lb-filter > span {
	font-size: .74rem;
	font-weight: 650;
	color: var(--ak-muted, #6E6E73);
	white-space: nowrap;
}
.lb-filter .custom-select,
.lb-filter .form-control {
	height: 34px !important;
	min-height: 34px !important;
	padding: 4px 10px !important;
	line-height: 1.35 !important;
	font-size: .82rem !important;
	border-radius: 8px !important;
	width: auto;
	min-width: 155px;
}
.lb-filter .custom-select {
	padding-right: 28px !important;
}

/* Main Body */
.lb-body { padding: 18px 20px 20px; }

/* Ranking Rows */
.lb-list { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.lb-item {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 11px 16px;
	border: 1px solid rgba(0, 0, 0, 0.068);
	border-radius: 12px;
	background: rgba(250, 251, 250, 0.72);
	transition: transform .14s ease, border-color .14s ease, background-color .14s ease;
}
.lb-item:not(.lb-medal-row):hover {
	background: #FFFFFF;
	border-color: var(--ak-mint-border, #D1EBB8);
	transform: translateY(-1px);
}
.lb-medal-row {
	border-width: 1px;
	box-shadow: 0 2px 10px rgba(15, 23, 42, 0.06);
	color: #1D1D1F;
}
.lb-medal-row.tint-gold {
	background: linear-gradient(135deg, #FEF3C7 0%, #FDE68A 55%, #F7D560 100%);
	border-color: rgba(217, 155, 16, 0.45);
}
.lb-medal-row.tint-silver {
	background: linear-gradient(135deg, #F1F5F9 0%, #E2E8F0 55%, #CBD5E1 100%);
	border-color: rgba(100, 116, 139, 0.34);
}
.lb-medal-row.tint-bronze {
	background: linear-gradient(135deg, #FDE8D7 0%, #F4C9A5 55%, #E7AE7E 100%);
	border-color: rgba(180, 102, 46, 0.38);
}

.lb-medal, .lb-star { flex: 0 0 auto; }
.lb-rank-slot {
	width: 34px;
	flex: 0 0 34px;
	display: inline-flex;
	align-items: center;
	justify-content: center;
}
.lb-rank { font-size: .85rem; font-weight: 750; font-variant-numeric: tabular-nums; color: var(--ak-muted, #6E6E73); }
.lb-avatar {
	display: grid;
	place-items: center;
	width: 34px;
	height: 34px;
	flex: 0 0 34px;
	border-radius: 50%;
	background: var(--ak-mint, #E5F6EB);
	border: 1px solid var(--ak-mint-border, #D1EBB8);
	color: var(--ak-green, #009639);
	font-size: .75rem;
	font-weight: 750;
}
.lb-medal-row .lb-avatar {
	background: rgba(255, 255, 255, 0.88);
	border-color: rgba(255, 255, 255, 0.9);
	color: #7A4B00;
}
.tint-silver .lb-avatar { color: #334155; }
.tint-bronze .lb-avatar { color: #7C3F17; }

.lb-who { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; }
.lb-name {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	font-weight: 650;
	font-size: .92rem;
	color: var(--ak-text, #1D1D1F);
}
.lb-medal-row .lb-name { font-weight: 750; color: #1D1D1F; }
.lb-meta { font-size: .74rem; color: var(--ak-muted, #6E6E73); margin-top: 1px; }
.lb-medal-row .lb-meta { color: rgba(29, 29, 31, 0.68); }

.lb-score-wrap {
	display: flex;
	align-items: center;
	gap: 10px;
	flex: 0 0 auto;
}
.lb-score-bar {
	width: 68px;
	height: 5px;
	border-radius: 999px;
	background: rgba(0, 0, 0, 0.08);
	overflow: hidden;
}
.lb-score-bar-fill {
	height: 100%;
	border-radius: 999px;
	background: var(--ak-green, #009639);
}
.lb-medal-row .lb-score-bar { background: rgba(0, 0, 0, 0.12); }
.lb-medal-row .lb-score-bar-fill { background: rgba(29, 29, 31, 0.55); }

.lb-score {
	display: inline-flex;
	align-items: center;
	gap: 5px;
	padding: 5px 11px;
	border-radius: 999px;
	background: rgba(255, 255, 255, 0.85);
	font-size: .79rem;
	font-weight: 750;
	font-variant-numeric: tabular-nums;
	color: #1D1D1F;
	min-width: 82px;
	justify-content: center;
}
.lb-item:not(.lb-medal-row) .lb-score {
	background: var(--ak-mint, #F0F8EC);
	border: 1px solid var(--ak-mint-border, #D1EBB8);
	color: var(--ak-green, #009639);
}
.lb-item.lb-you:not(.lb-medal-row) {
	background: rgba(240, 248, 236, 0.85);
	border-color: var(--ak-green, #009639);
}
.lb-item.lb-medal-row.lb-you {
	box-shadow: 0 0 0 2px var(--ak-green, #009639), 0 4px 12px rgba(0, 150, 57, 0.18);
}
.lb-you-tag {
	margin-left: 7px;
	font-size: .64rem;
	font-weight: 750;
	padding: 2px 7px;
	border-radius: 999px;
	background: var(--ak-green, #009639);
	color: #FFFFFF;
	vertical-align: middle;
	letter-spacing: .02em;
}

/* Empty State */
.lb-empty {
	text-align: center;
	padding: 48px 20px;
}
.lb-empty-icon {
	width: 52px;
	height: 52px;
	margin: 0 auto 14px;
	border-radius: 14px;
	background: var(--ak-mint, #F0F8EC);
	border: 1px solid var(--ak-mint-border, #D1EBB8);
	color: var(--ak-green, #009639);
	display: inline-flex;
	align-items: center;
	justify-content: center;
	font-size: 1.35rem;
}
.lb-empty-title {
	font-size: .96rem;
	font-weight: 650;
	color: var(--ak-text, #1D1D1F);
	margin: 0 0 5px;
}
.lb-empty-desc {
	font-size: .82rem;
	color: var(--ak-muted, #6E6E73);
	margin: 0 auto 18px;
	max-width: 380px;
}
.lb-empty-actions {
	display: inline-flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: 8px;
}

/* Pagination */
.lb-pagination {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 6px;
	margin-top: 16px;
	padding-top: 14px;
	border-top: 1px solid rgba(0, 0, 0, 0.06);
}
.lb-pagination a {
	min-width: 32px;
	height: 32px;
	display: inline-grid;
	place-items: center;
	padding: 0 9px;
	border-radius: 8px;
	border: 1px solid rgba(0, 0, 0, 0.09);
	background: #FFFFFF;
	text-decoration: none !important;
	color: var(--ak-text, #1D1D1F);
	font-size: .8rem;
	font-weight: 600;
	font-variant-numeric: tabular-nums;
	transition: all .15s ease;
}
.lb-pagination a:hover {
	border-color: var(--ak-mint-border, #D1EBB8);
	background: var(--ak-mint, #F0F8EC);
	color: var(--ak-green, #009639);
}
.lb-pagination a.active {
	background: var(--ak-green, #009639);
	border-color: var(--ak-green, #009639);
	color: #FFFFFF;
}
.lb-pagination .info {
	margin-left: auto;
	font-size: .76rem;
	color: var(--ak-muted, #6E6E73);
}

/* Right Sidebar Panel */
.lb-side { display: flex; flex-direction: column; gap: 14px; }
.lb-side-section { padding: 18px 20px; }
.lb-side-section + .lb-side-section { border-top: 1px solid rgba(0, 0, 0, 0.065); }
.lb-eyebrow {
	font-size: .72rem;
	font-weight: 700;
	letter-spacing: .045em;
	text-transform: uppercase;
	color: var(--ak-muted, #6E6E73);
	margin-bottom: 12px;
}
.lb-self-card {
	background: linear-gradient(135deg, rgba(240, 248, 236, 0.92), rgba(226, 243, 216, 0.65));
	border: 1px solid var(--ak-mint-border, #D1EBB8);
	border-radius: 12px;
	padding: 14px 16px;
}
.lb-self-top { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
.lb-self-rank {
	font-size: 1.9rem;
	font-weight: 750;
	letter-spacing: -.04em;
	line-height: 1;
	color: var(--ak-green, #009639);
	font-variant-numeric: tabular-nums;
}
.lb-self-pts {
	font-size: .84rem;
	font-weight: 700;
	color: var(--ak-green, #009639);
	font-variant-numeric: tabular-nums;
}
.lb-self-meta { font-size: .78rem; color: #3A5A3E; margin-top: 6px; }
.lb-self-empty {
	background: rgba(0, 0, 0, 0.025);
	border: 1px dashed rgba(0, 0, 0, 0.12);
	border-radius: 12px;
	padding: 14px 16px;
	font-size: .8rem;
	color: var(--ak-muted, #6E6E73);
}
.lb-stat-rows { display: flex; flex-direction: column; }
.lb-stat-row {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 8px 0;
	border-bottom: 1px solid rgba(0, 0, 0, 0.055);
	font-size: .82rem;
}
.lb-stat-row:last-child { border-bottom: 0; padding-bottom: 0; }
.lb-stat-row:first-child { padding-top: 0; }
.lb-stat-row span { color: var(--ak-muted, #6E6E73); }
.lb-stat-row strong { color: var(--ak-text, #1D1D1F); font-variant-numeric: tabular-nums; }
.lb-rule-note {
	font-size: .76rem;
	color: var(--ak-muted, #6E6E73);
	line-height: 1.5;
	margin: 0;
}

/* Dark Mode for Leaderboard */
html[data-theme="dark"] .lb-seg {
	background: rgba(255, 255, 255, 0.06);
	border-color: var(--ak-border);
}
html[data-theme="dark"] .lb-seg a.active {
	background: #253029;
	color: #4ADE80;
}
html[data-theme="dark"] .lb-surface {
	background: rgba(22, 28, 24, 0.92);
	border-color: var(--ak-border);
	box-shadow: 0 2px 6px rgba(0, 0, 0, 0.28), 0 10px 28px rgba(0, 0, 0, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.05);
}
html[data-theme="dark"] .lb-toolbar {
	background: rgba(30, 38, 33, 0.55);
	border-bottom-color: var(--ak-border);
}
html[data-theme="dark"] .lb-nav-btn,
html[data-theme="dark"] .lb-pagination a {
	background: #1D241F;
	border-color: rgba(255, 255, 255, 0.14);
	color: var(--ak-text);
}
html[data-theme="dark"] .lb-pagination a.active {
	background: #009639;
	border-color: #009639;
	color: #FFFFFF;
}
html[data-theme="dark"] .lb-item:not(.lb-medal-row) {
	background: rgba(30, 38, 33, 0.65);
	border-color: var(--ak-border);
}
html[data-theme="dark"] .lb-item:not(.lb-medal-row):hover {
	background: rgba(34, 197, 94, 0.1);
	border-color: var(--ak-mint-border);
}
html[data-theme="dark"] .lb-item.lb-you:not(.lb-medal-row) {
	background: rgba(34, 197, 94, 0.14);
	border-color: rgba(34, 197, 94, 0.55);
}
html[data-theme="dark"] .lb-item:not(.lb-medal-row) .lb-score {
	background: rgba(34, 197, 94, 0.16);
	border-color: rgba(34, 197, 94, 0.34);
	color: #86EFAC;
}
html[data-theme="dark"] .lb-score-bar { background: rgba(255, 255, 255, 0.1); }
html[data-theme="dark"] .lb-self-card {
	background: rgba(34, 197, 94, 0.14);
	border-color: rgba(134, 189, 64, 0.38);
}
html[data-theme="dark"] .lb-self-meta { color: #BBF7D0; }
html[data-theme="dark"] .lb-self-empty {
	background: rgba(255, 255, 255, 0.03);
	border-color: rgba(255, 255, 255, 0.12);
}
html[data-theme="dark"] .lb-side-section + .lb-side-section,
html[data-theme="dark"] .lb-stat-row,
html[data-theme="dark"] .lb-pagination {
	border-color: var(--ak-border);
}

@media (max-width: 991.98px) {
	.lb-grid { grid-template-columns: 1fr; }
}
@media (max-width: 767.98px) {
	.am-lb-head { align-items: flex-start; flex-direction: column; }
	.lb-seg { width: 100%; }
	.lb-seg a { flex: 1; text-align: center; }
	.lb-toolbar { flex-direction: column; align-items: stretch; padding: 14px 16px; }
	.lb-period-nav { justify-content: space-between; width: 100%; }
	.lb-filters { width: 100%; }
	.lb-filter { flex: 1 1 140px; flex-direction: column; align-items: stretch; gap: 3px; }
	.lb-filter .custom-select, .lb-filter .form-control { width: 100%; min-width: 0; }
	.lb-score-bar { display: none; }
	.lb-body { padding: 14px 14px 16px; }
}
</style>

<section class="am-lb" id="amLeaderboardRoot">
	<div class="container-fluid">
		<div class="am-lb-head">
			<div>
				<h1 class="am-lb-title">Leaderboard AM</h1>
				<p class="am-lb-sub">Ranking operator berdasarkan jumlah form AM yang diisi &middot; 1 form = 1 poin</p>
			</div>
			<div class="lb-seg" role="tablist" aria-label="Periode">
				<a data-lb-nav href="<?php echo $e($lbUrl(array('period' => 'range', 'start' => null, 'end' => null, 'month' => null, 'page' => null))); ?>" class="<?php echo $isMonth ? '' : 'active'; ?>">Date Range</a>
				<a data-lb-nav href="<?php echo $e($lbUrl(array('period' => 'month', 'start' => null, 'end' => null, 'month' => null, 'page' => null))); ?>" class="<?php echo $isMonth ? 'active' : ''; ?>">Monthly</a>
			</div>
		</div>

		<div class="lb-grid">
			<!-- Main Leaderboard Surface -->
			<div class="lb-surface">
				<div class="lb-loading-bar" aria-hidden="true"></div>
				<div class="lb-toolbar">
					<div class="lb-period-nav">
						<a data-lb-nav class="lb-nav-btn" href="<?php echo $e($lbUrl($prevNavParams)); ?>" aria-label="Periode sebelumnya" title="Periode sebelumnya">&lsaquo;</a>
						<span class="lb-period-label">
							<?php echo $e($filters['label']); ?>
							<?php if ($filters['area'] !== ''): ?>
								<span class="lb-period-area-pill"><?php echo $e($filters['area']); ?></span>
							<?php endif; ?>
						</span>
						<?php if ($filters['is_current']): ?>
							<span class="lb-nav-btn is-disabled" aria-hidden="true">&rsaquo;</span>
						<?php else: ?>
							<a data-lb-nav class="lb-nav-btn" href="<?php echo $e($lbUrl($nextNavParams)); ?>" aria-label="Periode berikutnya" title="Periode berikutnya">&rsaquo;</a>
						<?php endif; ?>
					</div>

					<form class="lb-filters" method="get" action="<?php echo $e(get_link('leaderboard')); ?>" aria-label="Filter leaderboard">
						<input type="hidden" name="period" value="<?php echo $e($filters['period']); ?>">
						<label class="lb-filter">
							<span>Area</span>
							<select name="area" class="custom-select custom-select-sm" data-lb-autosubmit>
								<option value="">Semua Area</option>
								<?php foreach ($areas as $area): ?>
									<option value="<?php echo $e($area); ?>"<?php echo $filters['area'] === $area ? ' selected' : ''; ?>><?php echo $e($area); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<?php if ($isMonth): ?>
							<label class="lb-filter">
								<span>Bulan</span>
								<input type="month" name="month" class="form-control form-control-sm" value="<?php echo $e($filters['value']); ?>" data-lb-autosubmit>
							</label>
						<?php else: ?>
							<label class="lb-filter">
								<span>Start</span>
								<input type="date" name="start" class="form-control form-control-sm" value="<?php echo $e($filters['start']); ?>" data-lb-autosubmit>
							</label>
							<label class="lb-filter">
								<span>End</span>
								<input type="date" name="end" class="form-control form-control-sm" value="<?php echo $e($filters['end']); ?>" data-lb-autosubmit>
							</label>
						<?php endif; ?>
						<noscript><button type="submit" class="btn btn-sm btn-primary">Terapkan</button></noscript>
					</form>
				</div>

				<div class="lb-body">
					<?php if (!empty($data['load_error'])): ?>
						<div class="alert alert-warning mb-0"><i class="fa fa-exclamation-triangle mr-2"></i>Data leaderboard gagal dimuat. Coba muat ulang halaman.</div>
					<?php elseif (empty($rows)): ?>
						<div class="lb-empty">
							<div class="lb-empty-icon"><i class="fa fa-trophy"></i></div>
							<p class="lb-empty-title">Belum ada form AM pada periode ini</p>
							<p class="lb-empty-desc">Ranking muncul otomatis begitu ada operator yang isi form AM di rentang <?php echo $e($filters['label']); ?>.</p>
							<div class="lb-empty-actions">
								<a data-lb-nav class="btn btn-sm btn-outline-secondary" href="<?php echo $e($lbUrl($prevNavParams)); ?>"><i class="fa fa-angle-left mr-1"></i> Periode Sebelumnya</a>
								<?php if (!$isMonth): ?>
									<a data-lb-nav class="btn btn-sm btn-primary" href="<?php echo $e($lbUrl(array('period' => 'month', 'start' => null, 'end' => null, 'month' => null, 'page' => null))); ?>">Lihat Rekap Bulanan</a>
								<?php endif; ?>
							</div>
						</div>
					<?php else: ?>
						<ol class="lb-list">
							<?php foreach ($rows as $row):
								$rank = (int)$row['rank'];
								$pts = (int)$row['points'];
								$barPct = max(8, round(($pts / $topScore) * 100));
								$isTop = $rank <= 3;
								$isYou = $row['user_id'] !== null && $row['user_id'] === $selfId; ?>
								<li class="lb-item<?php echo $isTop ? ' lb-medal-row tint-' . $tints[$rank][0] : ''; ?><?php echo $isYou ? ' lb-you' : ''; ?>">
									<span class="lb-rank-slot">
										<?php if ($isTop): ?>
											<?php echo $medal($rank, $tints[$rank][1]); ?>
										<?php else: ?>
											<strong class="lb-rank">#<?php echo $rank; ?></strong>
										<?php endif; ?>
									</span>
									<span class="lb-avatar"><?php echo $initials($row['nama']); ?></span>
									<span class="lb-who">
										<span class="lb-name"><?php echo $e($row['nama']); ?><?php echo $isYou ? '<span class="lb-you-tag">Anda</span>' : ''; ?></span>
										<span class="lb-meta"><?php echo $row['user_area'] !== '' ? $e($row['user_area']) . ' · ' : ''; ?><?php echo (int)$row['machines']; ?> jenis mesin</span>
									</span>
									<span class="lb-score-wrap">
										<span class="lb-score-bar" aria-hidden="true"><span class="lb-score-bar-fill" style="width: <?php echo $barPct; ?>%;"></span></span>
										<span class="lb-score"><?php echo $star($isTop ? '#B45309' : '#009639', 13); ?><?php echo $pts; ?> poin</span>
									</span>
								</li>
							<?php endforeach; ?>
						</ol>

						<?php if ($totalPages > 1): ?>
							<nav class="lb-pagination" aria-label="Halaman leaderboard">
								<?php for ($p = 1; $p <= $totalPages; $p++): ?>
									<a data-lb-nav class="<?php echo $p === $page ? 'active' : ''; ?>" href="<?php echo $e($lbUrl(array('page' => $p > 1 ? $p : null))); ?>"<?php echo $p === $page ? ' aria-current="page"' : ''; ?>><?php echo $p; ?></a>
								<?php endfor; ?>
								<span class="info">Halaman <?php echo $page; ?> dari <?php echo $totalPages; ?></span>
							</nav>
						<?php endif; ?>
					<?php endif; ?>
				</div>
			</div>

			<!-- Right Summary Panel -->
			<aside class="lb-side">
				<div class="lb-surface">
					<div class="lb-side-section">
						<div class="lb-eyebrow">Your Rank</div>
						<?php if ($self !== null): ?>
							<div class="lb-self-card">
								<div class="lb-self-top">
									<span class="lb-self-rank">#<?php echo (int)$self['rank']; ?></span>
									<span class="lb-self-pts"><?php echo (int)$self['points']; ?> poin</span>
								</div>
								<div class="lb-self-meta">
									Dari <?php echo $totalUsers; ?> operator aktif &middot; <?php echo (int)$self['machines']; ?> jenis mesin
								</div>
							</div>
						<?php else: ?>
							<div class="lb-self-empty">
								Belum ada form AM yang Anda isi pada periode ini.
								<div class="mt-2">
									<a class="small font-weight-bold" href="<?php echo $e(get_link('home')); ?>">Isi Form AM Sekarang <i class="fa fa-angle-right"></i></a>
								</div>
							</div>
						<?php endif; ?>
					</div>

					<div class="lb-side-section">
						<div class="lb-eyebrow">Period Summary</div>
						<div class="lb-stat-rows">
							<div class="lb-stat-row">
								<span>Total operator</span>
								<strong><?php echo $totalUsers; ?> orang</strong>
							</div>
							<div class="lb-stat-row">
								<span>Total form AM</span>
								<strong><?php echo $totalPoints; ?> form</strong>
							</div>
							<div class="lb-stat-row">
								<span>Rata-rata</span>
								<strong><?php echo $avgPoints; ?> form / orang</strong>
							</div>
							<div class="lb-stat-row">
								<span>Cakupan area</span>
								<strong><?php echo $filters['area'] !== '' ? $e($filters['area']) : 'Semua Area'; ?></strong>
							</div>
						</div>
					</div>

					<div class="lb-side-section">
						<div class="lb-eyebrow">Scoring Rules</div>
						<p class="lb-rule-note">
							Setiap form AM yang diisi (status beroperasi) dapat <strong>1 poin</strong>. Catatan <strong>Mesin OFF</strong> tidak dihitung poin. Kalau poin sama, ranking disamakan (1, 2, 2, 4).
						</p>
					</div>
				</div>
			</aside>
		</div>
	</div>
</section>
<script nonce="<?php echo SecurityHeaders::nonce(); ?>">
(function () {
	var activeController = null;

	function navigateSoft(url, pushHistory) {
		var root = document.getElementById('amLeaderboardRoot');
		if (!root || typeof window.fetch !== 'function' || typeof window.DOMParser !== 'function') {
			window.location.href = url;
			return;
		}
		if (activeController && typeof activeController.abort === 'function') {
			activeController.abort();
		}
		activeController = typeof AbortController !== 'undefined' ? new AbortController() : null;
		root.classList.add('is-loading');

		fetch(url, {
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest' },
			signal: activeController ? activeController.signal : undefined
		})
			.then(function (resp) {
				if (!resp.ok || resp.redirected && resp.url.indexOf('leaderboard') === -1) {
					throw new Error('Fallback to full reload');
				}
				return resp.text();
			})
			.then(function (html) {
				var doc = new DOMParser().parseFromString(html, 'text/html');
				var nextRoot = doc.getElementById('amLeaderboardRoot');
				if (!nextRoot) {
					window.location.href = url;
					return;
				}
				root.innerHTML = nextRoot.innerHTML;
				root.classList.remove('is-loading');
				if (pushHistory && window.history && window.history.pushState) {
					window.history.pushState({ lbUrl: url }, '', url);
				}
				bindEvents();
			})
			.catch(function (err) {
				if (err && err.name === 'AbortError') { return; }
				window.location.href = url;
			});
	}

	function bindEvents() {
		var root = document.getElementById('amLeaderboardRoot');
		if (!root) { return; }
		root.querySelectorAll('[data-lb-autosubmit]').forEach(function (el) {
			el.addEventListener('change', function () {
				if (!el.form) { return; }
				var params = new URLSearchParams(new FormData(el.form));
				if (params.get('area') === '') { params.delete('area'); }
				var targetUrl = el.form.getAttribute('action') + '?' + params.toString();
				navigateSoft(targetUrl, true);
			});
		});
		root.querySelectorAll('a[data-lb-nav]').forEach(function (link) {
			link.addEventListener('click', function (e) {
				if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) { return; }
				e.preventDefault();
				if (link.closest('.lb-seg')) {
					root.querySelectorAll('.lb-seg a').forEach(function (a) { a.classList.remove('active'); });
					link.classList.add('active');
				}
				navigateSoft(link.href, true);
			});
		});
	}

	bindEvents();
	window.addEventListener('popstate', function () {
		if (window.location.pathname.indexOf('leaderboard') !== -1) {
			navigateSoft(window.location.href, false);
		}
	});
})();
</script>
