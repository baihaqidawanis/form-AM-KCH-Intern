<?php
$data = $this->view_data;
$machine_key = $data['machine_key'];
$display_name = $data['display_name'];
$uses_shift = !empty($data['uses_shift']);
$shifts = $data['shifts'] ?? array('1');
$selected_shift = (string)($data['selected_shift'] ?? '');
$units = $data['units'] ?? array();
$selected_machine_id = intval($data['selected_machine_id'] ?? 0);
$single_unit = !empty($data['single_unit']);
$duplicate = $data['duplicate'] ?? null;
$operational_date = $data['operational_date'] ?? '';
$progress = $data['progress'] ?? null;
$saved_id = intval($data['saved_id'] ?? 0);
$mark_off = !empty($data['mark_off']);
$all_filled = $progress && empty($units) && !$mark_off;
$csrf_token = Csrf::$token;
?>
<style>
.am-status-toggle {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}
.am-status-opt {
  position: relative;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid rgba(15, 23, 42, 0.14);
  border-radius: 9px;
  cursor: pointer;
  background: #FFFFFF;
  transition: border-color .14s ease, background-color .14s ease;
  margin: 0;
}
.am-status-opt input { position: absolute; opacity: 0; pointer-events: none; }
.am-status-opt-title { font-size: .85rem; font-weight: 650; color: var(--ak-text, #1D1D1F); display: block; line-height: 1.2; }
.am-status-opt-sub { font-size: .74rem; color: var(--ak-muted, #64748B); display: block; margin-top: 2px; }
.am-status-opt.is-selected-on {
  border-color: var(--ak-green, #007A33);
  background: rgba(0, 122, 51, 0.05);
}
.am-status-opt.is-selected-off {
  border-color: #B45309;
  background: rgba(180, 83, 9, 0.06);
}
.am-off-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.am-off-chip {
  border: 1px solid rgba(15, 23, 42, 0.14);
  background: #FFFFFF;
  color: var(--ak-text, #334155);
  border-radius: 6px;
  font-size: .75rem;
  font-weight: 550;
  padding: 4px 10px;
  cursor: pointer;
  transition: background-color .14s ease, border-color .14s ease;
}
.am-off-chip:hover { background: #F1F5F9; border-color: rgba(15, 23, 42, 0.28); }
html[data-theme="dark"] .am-status-opt,
html[data-theme="dark"] .am-off-chip {
  background: #1B241F;
  border-color: rgba(255, 255, 255, 0.12);
  color: #E2ECE6;
}
html[data-theme="dark"] .am-status-opt-title { color: #E8F0EB; }
html[data-theme="dark"] .am-status-opt-sub { color: #9AA69E; }
html[data-theme="dark"] .am-status-opt.is-selected-on { border-color: #2E9E5B; background: rgba(46, 158, 91, 0.12); }
html[data-theme="dark"] .am-status-opt.is-selected-off { border-color: #D97706; background: rgba(217, 119, 6, 0.12); }
</style>
<section class="page">
  <div class="bg-light p-3 mb-3">
    <div class="container-fluid">
      <h4 class="record-title mb-1">Isi Form AM &mdash; <?php echo htmlspecialchars($display_name); ?></h4>
      <p class="text-muted mb-0"><?php echo $uses_shift ? 'Pilih shift, unit mesin, dan status operasi sebelum mulai.' : 'Pilih unit mesin dan status operasi sebelum mulai.'; ?></p>
    </div>
  </div>
  <div class="container-fluid">
    <?php $this::display_page_errors(); ?>
    <div class="row justify-content-center">
      <div class="col-lg-7 col-xl-6">
        <div class="card border-0 shadow-sm">
          <div class="card-body p-4">
            <h5 class="font-weight-bold mb-1"><?php echo $uses_shift ? 'Pilih Shift &amp; Unit Mesin' : 'Pilih Unit Mesin'; ?></h5>
            <p class="text-muted mb-4"><?php echo $uses_shift ? 'Checklist terbuka setelah shift dan unit dipastikan belum terisi hari ini.' : 'Checklist terbuka setelah unit dipastikan belum terisi hari ini.'; ?></p>

            <?php if ($duplicate) { ?>
              <div class="alert alert-warning">
                <strong><i class="fa fa-exclamation-triangle"></i> Form AM sudah terisi.</strong>
                <div class="mt-1">Unit ini sudah diisi untuk tanggal <strong><?php echo htmlspecialchars($operational_date); ?></strong><?php echo !empty($duplicate['user_create']) ? ' oleh <strong>' . htmlspecialchars($duplicate['user_create']) . '</strong>' : ''; ?><?php echo !empty($duplicate['created_at']) ? ' jam ' . htmlspecialchars($duplicate['created_at']) : ''; ?>. Pilih unit atau shift lain ya.</div>
              </div>
            <?php } ?>

            <?php if ($saved_id) { ?>
              <div class="alert alert-success">
                <strong><i class="fa fa-check-circle"></i> Form AM tersimpan.</strong>
                <a class="alert-link ml-1" href="<?php print_link($machine_key . '/view/' . $saved_id); ?>">Lihat detailnya</a>
              </div>
            <?php } ?>

            <?php if ($progress) { ?>
              <p class="mb-3"><strong><?php echo intval($progress['done']); ?> dari <?php echo intval($progress['total']); ?></strong> unit aktif sudah terisi hari ini (<?php echo htmlspecialchars(date('d/m/Y', strtotime($operational_date))); ?>).</p>
            <?php } ?>

            <?php if ($all_filled) { ?>
              <div class="alert alert-info mb-3">Semua unit aktif sudah terisi hari ini.</div>
              <a class="btn btn-primary px-4" href="<?php print_link($machine_key); ?>">Lihat Daftar <?php echo htmlspecialchars($display_name); ?></a>
            <?php } else { ?>
            <form id="am-preflight-form" method="get" action="<?php print_link($machine_key . '/add'); ?>" data-post-action="<?php print_link($machine_key . '/add?csrf_token=' . rawurlencode($csrf_token)); ?>">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>" id="preflight-csrf" disabled>
              <?php if ($uses_shift) { ?>
                <div class="form-group">
                  <label class="font-weight-bold" for="preflight-shift">Shift <span class="text-danger">*</span></label>
                  <select required id="preflight-shift" name="shift" class="custom-select">
                    <option value="">Pilih shift ...</option>
                    <?php foreach ($shifts as $shift) { ?><option value="<?php echo htmlspecialchars($shift); ?>" <?php echo $selected_shift === (string)$shift ? 'selected' : ''; ?>>Shift <?php echo htmlspecialchars($shift); ?></option><?php } ?>
                  </select>
                </div>
              <?php } else { ?>
                <input type="hidden" name="shift" value="1">
              <?php } ?>

              <?php if ($single_unit) { ?>
                <input type="hidden" name="mesin" value="<?php echo intval($units[0]['id']); ?>">
                <div class="form-group">
                  <label class="font-weight-bold">Unit Mesin</label>
                  <div class="form-control bg-light"><?php echo htmlspecialchars($units[0]['nama_mesin']); ?></div>
                </div>
              <?php } else { ?>
                <div class="form-group">
                  <label class="font-weight-bold" for="preflight-machine">Unit Mesin <?php echo $progress ? 'yang Belum Terisi ' : ''; ?><span class="text-danger">*</span></label>
                  <select required id="preflight-machine" name="mesin" class="custom-select">
                    <option value="">Pilih unit mesin ...</option>
                    <?php foreach ($units as $unit) { ?><option value="<?php echo intval($unit['id']); ?>" <?php echo $selected_machine_id === intval($unit['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($unit['nama_mesin']); ?><?php echo !empty($unit['nomor_seri']) ? ' - ' . htmlspecialchars($unit['nomor_seri']) : ''; ?></option><?php } ?>
                  </select>
                </div>
              <?php } ?>

              <div class="form-group">
                <label class="font-weight-bold d-block">Status Mesin</label>
                <div class="am-status-toggle">
                  <label class="am-status-opt" id="opt-status-on">
                    <input type="radio" name="machine_status" value="on" <?php echo !$mark_off ? 'checked' : ''; ?>>
                    <span>
                      <span class="am-status-opt-title">Beroperasi (ON)</span>
                      <span class="am-status-opt-sub">Lanjut isi checklist AM</span>
                    </span>
                  </label>
                  <label class="am-status-opt" id="opt-status-off">
                    <input type="radio" name="machine_status" value="off" <?php echo $mark_off ? 'checked' : ''; ?>>
                    <span>
                      <span class="am-status-opt-title">Mesin OFF</span>
                      <span class="am-status-opt-sub">Tidak jalan di <?php echo $uses_shift ? 'shift' : 'hari'; ?> ini</span>
                    </span>
                  </label>
                </div>
              </div>

              <div class="form-group d-none" id="preflight-off-wrap">
                <label class="font-weight-bold" for="preflight-off-reason">Alasan Mesin OFF <span class="text-danger">*</span></label>
                <input type="text" id="preflight-off-reason" name="machine_off_reason" maxlength="180" class="form-control" placeholder="Misal: tidak ada produksi, maintenance / perbaikan..." disabled>
                <div class="am-off-chips">
                  <button type="button" class="am-off-chip" data-reason="Tidak ada produksi">Tidak ada produksi</button>
                  <button type="button" class="am-off-chip" data-reason="Maintenance / perbaikan">Maintenance / Perbaikan</button>
                </div>
                <small class="form-text text-muted mt-2">
                  Status Mesin OFF tercatat resmi tanpa perlu isi checklist part<?php if ($uses_shift) { ?>. Jika Shift 1 OFF, poin harian Shift 1 otomatis lanjut ke shift berikutnya saat mesin jalan<?php } ?>.
                </small>
              </div>

              <button type="submit" id="preflight-submit-btn" class="btn btn-primary px-4">Mulai Isi Form AM</button>
            </form>
            <?php } ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
<script nonce="<?php echo SecurityHeaders::nonce(); ?>">
$(function () {
  var $form = $('#am-preflight-form');
  var $offWrap = $('#preflight-off-wrap');
  var $offReason = $('#preflight-off-reason');
  var $csrf = $('#preflight-csrf');
  var $btn = $('#preflight-submit-btn');

  function syncMode() {
    var isOff = $form.find('input[name="machine_status"]:checked').val() === 'off';
    $('#opt-status-on').toggleClass('is-selected-on', !isOff);
    $('#opt-status-off').toggleClass('is-selected-off', isOff);
    $offWrap.toggleClass('d-none', !isOff);
    $offReason.prop('disabled', !isOff).prop('required', isOff);
    $csrf.prop('disabled', !isOff);
    if (isOff) {
      $btn.text('Simpan Status Mesin OFF').removeClass('btn-primary').addClass('btn-warning text-dark font-weight-bold');
    } else {
      $btn.text('Mulai Isi Form AM').removeClass('btn-warning text-dark font-weight-bold').addClass('btn-primary');
    }
  }

  $form.on('change', 'input[name="machine_status"]', syncMode);
  $form.on('click', '.am-off-chip', function () {
    $offReason.val($(this).data('reason')).trigger('focus');
  });
  syncMode();

  $form.on('submit', function (event) {
    event.preventDefault();
    event.stopImmediatePropagation();
    if (!this.checkValidity()) {
      this.reportValidity();
      return false;
    }
    var isOff = $form.find('input[name="machine_status"]:checked').val() === 'off';
    if (isOff) {
      this.method = 'post';
      this.action = $form.data('post-action');
      this.submit();
      return false;
    }
    var qs = $form.find('[name="shift"], [name="mesin"]').serialize();
    window.location.assign($form.attr('action') + '?' + qs);
    return false;
  });
});
</script>
