<?php
$data = $this->view_data;
$records = $data['records'] ?? array();
$machine_results = $data['machine_results'] ?? array();
$search = $data['search'] ?? '';
$area = $data['area'] ?? '';
$csrf_token = Csrf::$token;
$selected_machine = $this->selected_machine;
$machine_keys = Master_partController::$machine_keys;
$selected_label = isset($machine_keys[$selected_machine]) ? $machine_keys[$selected_machine] : '';
?>
<section class="page">
  <div class="container-fluid">
    <div class="ak-page-head d-flex flex-wrap align-items-center justify-content-between mb-3">
      <div>
        <h4 class="record-title m-0 font-weight-bold">Master Data Part Mesin</h4>
        <small class="text-muted">Detail per part (foto, Metode, Alat, Standard, Durasi, Pelaksanaan) yang tampil di form Add AM.</small>
      </div>
      <?php if ($selected_machine) { ?><div class="d-flex align-items-center flex-wrap" style="gap: 8px;">
        <a class="btn btn-outline-secondary btn-sm px-3" href="<?php print_link('master_part'); ?>">
          <i class="fa fa-arrow-left mr-1"></i> Daftar Mesin
        </a>
        <a class="btn btn-primary btn-sm px-3" href="<?php print_link('master_part/add/' . $selected_machine) ?>">
          <i class="fa fa-plus mr-1"></i> Tambah Part
        </a>
      </div><?php } ?>
    </div>

    <?php $this::display_page_errors(); ?>
    <?php if (!$selected_machine) { ?><div class="card mb-4 master-part-filter-card">
      <div class="card-body p-3 p-md-4">
        <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
          <div><h5 class="mb-0 font-weight-bold" style="color:#1D1D1F; font-size:0.98rem;">Pilih Mesin</h5><small class="text-muted">Klik mesin untuk mengatur daftar part, urutan, foto, dan jadwal shift.</small></div>
          <span class="badge badge-light border px-3 py-2"><?php echo count($machine_results); ?> mesin</span>
        </div>
        <?php
        $area_columns = array(
          'compounding' => array('label' => 'Compounding', 'color' => '#007A33', 'items' => array()),
          'filling' => array('label' => 'Filling', 'color' => '#5EA832', 'items' => array()),
          'kemas' => array('label' => 'Kemas', 'color' => '#475569', 'items' => array()),
          'wrapping dan pack cartoning' => array('label' => 'Wrapping & Pack', 'color' => '#94A3B8', 'items' => array()),
        );
        foreach ($machine_results as $machine) {
          $area_key = strtolower(trim((string)($machine['area'] ?? '')));
          if (!isset($area_columns[$area_key])) {
            $area_columns[$area_key] = array('label' => ucwords($area_key ?: 'Lainnya'), 'color' => '#6E6E73', 'items' => array());
          }
          $area_columns[$area_key]['items'][] = $machine;
        }
        foreach ($area_columns as &$col_ref) {
          usort($col_ref['items'], function($a, $b){
            return strnatcasecmp((string)($a['label'] ?? ''), (string)($b['label'] ?? ''));
          });
        }
        unset($col_ref);
        $non_empty_columns = array_filter($area_columns, function($col){ return !empty($col['items']); });
        $col_count = count($non_empty_columns);
        ?>
        <?php if (empty($non_empty_columns)) { ?>
          <div class="text-center py-4 text-muted border rounded">Tidak ada template mesin yang sesuai.</div>
        <?php } elseif ($col_count === 1) {
          $only_col = reset($non_empty_columns);
        ?>
          <div class="master-part-col-head mb-2">
            <span class="master-part-col-dot" style="background: <?php echo $only_col['color']; ?>;"></span>
            <span class="master-part-col-title"><?php echo htmlspecialchars($only_col['label']); ?></span>
            <span class="master-part-col-count"><?php echo count($only_col['items']); ?></span>
          </div>
          <div class="master-part-machine-grid">
            <?php foreach ($only_col['items'] as $machine) { ?>
              <a class="master-part-machine-card" href="<?php print_link('master_part/index/' . $machine['key']); ?>">
                <span class="master-part-machine-info">
                  <strong class="d-block text-truncate"><?php echo htmlspecialchars($machine['label']); ?></strong>
                </span>
                <i class="fa fa-angle-right master-part-machine-chevron" aria-hidden="true"></i>
              </a>
            <?php } ?>
          </div>
        <?php } else { ?>
          <div class="master-part-area-columns" style="--mp-cols: <?php echo min(4, $col_count); ?>;">
            <?php foreach ($non_empty_columns as $col) { ?>
              <div class="master-part-area-col">
                <div class="master-part-col-head">
                  <span class="master-part-col-dot" style="background: <?php echo $col['color']; ?>;"></span>
                  <span class="master-part-col-title"><?php echo htmlspecialchars($col['label']); ?></span>
                  <span class="master-part-col-count"><?php echo count($col['items']); ?></span>
                </div>
                <div class="master-part-col-list">
                  <?php foreach ($col['items'] as $machine) { ?>
                    <a class="master-part-machine-card" href="<?php print_link('master_part/index/' . $machine['key']); ?>">
                      <span class="master-part-machine-info">
                        <strong class="d-block text-truncate"><?php echo htmlspecialchars($machine['label']); ?></strong>
                      </span>
                      <i class="fa fa-angle-right master-part-machine-chevron" aria-hidden="true"></i>
                    </a>
                  <?php } ?>
                </div>
              </div>
            <?php } ?>
          </div>
        <?php } ?>
      </div>
    </div>
    <?php } ?>

    <?php if ($selected_machine) { ?><div class="card mb-4" style="border-radius: 14px; background: #FFFFFF;">
      <div class="card-body p-3">

        <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
          <div class="d-flex align-items-center">
            <h5 class="m-0 font-weight-bold" style="color: #1D1D1F;"><?php echo $selected_label; ?></h5>
            <small class="text-muted ml-3"><i class="fa fa-arrows text-success mr-1"></i> Tarik baris (drag) buat ubah urutan tampil di form Add AM &mdash; otomatis tersimpan.</small>
          </div>
          <span id="reorder-status" class="ml-3 small font-weight-bold"></span>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered table-sm table-hover mb-0" id="master-part-table">
            <thead class="thead-light">
              <tr>
                <th style="width:36px;" class="text-center"></th>
                <th style="width:65px;" class="text-center">Foto</th>
                <th style="width:90px;" class="text-nowrap">Mesin</th>
                <th style="min-width:180px;" class="text-nowrap">Field Name</th>
                <th style="min-width:160px;">Label</th>
                <th style="min-width:160px;">Section</th>
                <th style="width:65px;" class="text-center">Urutan</th>
                <th style="width:100px;" class="text-center">Aksi</th>
              </tr>
            </thead>
            <tbody id="master-part-rows">
              <?php if (empty($records)) { ?>
                <tr><td colspan="8" class="text-center py-4 text-muted">Belum ada data part untuk mesin ini.</td></tr>
              <?php } foreach ($records as $r) { ?>
                <tr draggable="true" class="master-part-row" data-id="<?php echo $r['id']; ?>">
                  <td class="text-center text-muted" style="cursor:grab;" title="Tarik untuk mengubah urutan"><i class="fa fa-bars"></i></td>
                  <td style="width:65px;" class="align-middle text-center">
                    <?php if (!empty($r['image_path'])) { ?>
                      <img src="<?php print_link($r['image_path']); ?>" style="max-width:50px;max-height:50px;object-fit:cover;border-radius:6px;border:1px solid #E5E5EA;" onerror="this.style.display='none';">
                    <?php } ?>
                  </td>
                  <td class="align-middle font-weight-bold text-nowrap"><?php echo isset($machine_keys[$r['machine_key']]) ? $machine_keys[$r['machine_key']] : $r['machine_key']; ?></td>
                  <td class="align-middle field-name-cell"><code><?php echo htmlspecialchars($r['field_name']); ?></code></td>
                  <td class="align-middle font-weight-500"><?php echo htmlspecialchars($r['label']); ?></td>
                  <td class="align-middle"><span class="badge badge-light border text-secondary text-nowrap"><?php echo htmlspecialchars($r['section']); ?></span></td>
                  <td class="urutan-cell"><?php echo $r['urutan']; ?></td>
                  <td class="align-middle text-center text-nowrap">
                    <a class="btn btn-sm btn-outline-primary py-1 px-2" href="<?php print_link('master_part/edit/' . $r['id']) ?>" title="Edit Part"><i class="fa fa-edit"></i></a>
  <?php if (empty($r['taken_out_at'])) { ?><a class="btn btn-sm btn-outline-warning py-1 px-2" href="<?php print_link('master_part/takeout/' . $r['id']); ?>" title="Takeout part tanpa menghapus riwayat"><i class="fa fa-sign-out"></i></a><?php } else { ?>
    <span class="badge badge-secondary" title="Di-takeout <?php echo htmlspecialchars($r['taken_out_at']); ?><?php echo !empty($r['takeout_reason']) ? ': ' . htmlspecialchars($r['takeout_reason']) : ''; ?>">Taken out</span>
    <a data-csrf-action="post" class="btn btn-sm btn-outline-success py-1 px-2"
      href="<?php print_link('master_part/reactivate/' . $r['id'] . '?csrf_token=' . Csrf::$token); ?>"
      onclick="return confirm('Aktifkan kembali part ini agar muncul di form AM baru?');"
      title="Aktifkan kembali part ke form AM">
      <i class="fa fa-undo"></i>
    </a>
  <?php } ?>
                  </td>
                </tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php } ?>
  </div>
</section>
<style>
  .master-part-filter-card { border-radius: 14px; }
  .master-part-area-columns { display: grid; grid-template-columns: repeat(var(--mp-cols, 4), minmax(0, 1fr)); gap: 28px; align-items: start; }
  .master-part-area-col { min-width: 0; }
  .master-part-col-head { display: flex; align-items: center; gap: 8px; padding: 0 2px 10px; margin-bottom: 4px; border-bottom: 2px solid rgba(0, 0, 0, 0.08); }
  .master-part-col-dot { width: 8px; height: 8px; border-radius: 50%; flex: 0 0 auto; }
  .master-part-col-title { font-size: 0.74rem; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: #3A3A3C; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .master-part-col-count { margin-left: auto; font-size: 0.72rem; font-weight: 650; font-variant-numeric: tabular-nums; color: #6E6E73; }
  .master-part-col-list { display: flex; flex-direction: column; }
  .master-part-machine-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 10px; }
  .master-part-machine-card { display: flex; align-items: center; gap: 10px; padding: 10px 8px; margin: 0 -8px; border-bottom: 1px solid rgba(0, 0, 0, 0.055); border-radius: 8px; background: transparent; color: #1D1D1F; text-decoration: none !important; transition: background-color .14s ease, color .14s ease; }
  .master-part-col-list .master-part-machine-card:last-child { border-bottom-color: transparent; }
  .master-part-machine-card:hover { background: var(--ak-mint, #F0F8EC); color: var(--ak-green, #009639); }
  .master-part-machine-info { min-width: 0; flex: 1; line-height: 1.3; }
  .master-part-machine-info strong { font-size: 0.88rem; font-weight: 500; }
  .master-part-machine-card:hover .master-part-machine-info strong { font-weight: 600; }
  .master-part-machine-chevron { color: #C7C7CC; font-size: 0.92rem; transition: transform .14s ease, color .14s ease; }
  .master-part-machine-card:hover .master-part-machine-chevron { color: var(--ak-green, #009639); transform: translateX(2px); }
  @media (max-width: 1199.98px) { .master-part-area-columns { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 22px; } }
  @media (max-width: 575.98px) { .master-part-area-columns { grid-template-columns: 1fr; gap: 20px; } }
  .master-part-row.dragging { opacity: .4; background: #F0F8EC; }
  .master-part-row.drop-target-above { box-shadow: inset 0 3px 0 0 #009639; }
  .master-part-row.drop-target-below { box-shadow: inset 0 -3px 0 0 #009639; }
  .urutan-cell { text-align: center; font-weight: bold; vertical-align: middle !important; }

  #master-part-table {
    min-width: 860px !important;
  }
  #master-part-table th, #master-part-table td {
    vertical-align: middle !important;
  }
  #master-part-table td.field-name-cell code {
    background: #F1F5F9;
    color: #0F172A;
    border: 1px solid #E2E8F0;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 0.83rem;
    font-weight: 600;
    font-family: SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
    white-space: nowrap !important;
    display: inline-block;
  }
</style>
<script nonce="<?php echo SecurityHeaders::nonce(); ?>">
(function () {
  // Drag-and-drop urutan part -- pakai HTML5 Drag & Drop API bawaan browser,
  // sengaja TANPA jQuery UI/library tambahan (project ini gak punya bundler &
  // dipakai di jaringan internal yang belum tentu bisa ambil CDN).
  var tbody = document.getElementById('master-part-rows');
  if (!tbody) { return; }
  var statusEl = document.getElementById('reorder-status');
  var dragged = null;

  function clearMarkers() {
    tbody.querySelectorAll('.master-part-row').forEach(function (row) {
      row.classList.remove('drop-target-above', 'drop-target-below');
    });
  }

  function setStatus(text, cssClass) {
    if (!statusEl) { return; }
    statusEl.className = 'ml-3 small ' + (cssClass || '');
    statusEl.textContent = text;
  }

  // Baris pertama yang titik tengahnya ADA DI BAWAH kursor -- itu jadi patokan
  // "sisipkan sebelum baris ini". Null artinya taruh paling bawah.
  function rowAfterCursor(y) {
    var rows = Array.prototype.slice.call(tbody.querySelectorAll('.master-part-row:not(.dragging)'));
    for (var i = 0; i < rows.length; i++) {
      var box = rows[i].getBoundingClientRect();
      if (y < box.top + box.height / 2) { return rows[i]; }
    }
    return null;
  }

  tbody.addEventListener('dragstart', function (e) {
    var row = e.target.closest ? e.target.closest('.master-part-row') : null;
    if (!row) { return; }
    dragged = row;
    row.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    // Firefox butuh setData supaya drag-nya kebaca sama sekali.
    try { e.dataTransfer.setData('text/plain', row.getAttribute('data-id')); } catch (err) {}
  });

  tbody.addEventListener('dragover', function (e) {
    if (!dragged) { return; }
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    clearMarkers();
    var target = rowAfterCursor(e.clientY);
    if (target) { target.classList.add('drop-target-above'); }
    else {
      var rows = tbody.querySelectorAll('.master-part-row:not(.dragging)');
      if (rows.length) { rows[rows.length - 1].classList.add('drop-target-below'); }
    }
  });

  tbody.addEventListener('drop', function (e) {
    if (!dragged) { return; }
    e.preventDefault();
    clearMarkers();
    var target = rowAfterCursor(e.clientY);
    if (target) { tbody.insertBefore(dragged, target); }
    else { tbody.appendChild(dragged); }
  });

  tbody.addEventListener('dragend', function () {
    if (!dragged) { return; }
    dragged.classList.remove('dragging');
    dragged = null;
    clearMarkers();
    saveOrder();
  });

  function saveOrder() {
    var rows = Array.prototype.slice.call(tbody.querySelectorAll('.master-part-row'));
    var ids = rows.map(function (row) { return row.getAttribute('data-id'); });
    if (!ids.length) { return; }
    // Nomor "Urutan" di layar langsung disesuaikan biar nyambung sama posisi
    // baru; angka final tetap yang dari server abis reload.
    rows.forEach(function (row, i) {
      var cell = row.querySelector('.urutan-cell');
      if (cell) { cell.textContent = i + 1; }
    });
    setStatus('Menyimpan urutan ...', 'text-muted');
    $.post('<?php print_link("master_part/reorder"); ?>', {
      ids: ids.join(','),
      csrf_token: '<?php echo $csrf_token; ?>'
    }).done(function (res) {
      if (res && res.success) { setStatus('Urutan tersimpan', 'text-success'); }
      else { setStatus((res && res.message) ? res.message : 'Gagal menyimpan urutan', 'text-danger'); }
    }).fail(function () {
      setStatus('Gagal menyimpan urutan (koneksi bermasalah)', 'text-danger');
    });
  }
})();
</script>
