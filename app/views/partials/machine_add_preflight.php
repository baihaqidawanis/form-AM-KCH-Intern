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
$all_filled = $progress && empty($units);
?>
<section class="page">
  <div class="bg-light p-3 mb-3">
    <div class="container-fluid">
      <h4 class="record-title mb-1">Add Autonomous Maintenance <?php echo htmlspecialchars($display_name); ?></h4>
      <p class="text-muted mb-0"><?php echo $uses_shift ? 'Pilih shift dan unit mesin sebelum mulai mengisi form AM.' : 'Pilih unit mesin sebelum mulai mengisi form AM.'; ?></p>
    </div>
  </div>
  <div class="container-fluid">
    <?php $this::display_page_errors(); ?>
    <div class="row justify-content-center">
      <div class="col-lg-7 col-xl-6">
        <div class="card border-0 shadow-sm">
          <div class="card-body p-4">
            <h5 class="font-weight-bold mb-1"><?php echo $uses_shift ? 'Pilih Shift &amp; Unit Mesin' : 'Pilih Unit Mesin'; ?></h5>
            <p class="text-muted mb-4"><?php echo $uses_shift ? 'Form checklist dibuka setelah shift dan unit dipastikan belum terisi hari ini.' : 'Form checklist dibuka setelah unit dipastikan belum terisi hari ini.'; ?></p>

            <?php if ($duplicate) { ?>
              <div class="alert alert-warning">
                <strong><i class="fa fa-exclamation-triangle"></i> AM sudah diisi.</strong>
                <div class="mt-1">Mesin ini sudah tersimpan untuk tanggal operasional <strong><?php echo htmlspecialchars($operational_date); ?></strong><?php echo !empty($duplicate['user_create']) ? ' oleh <strong>' . htmlspecialchars($duplicate['user_create']) . '</strong>' : ''; ?><?php echo !empty($duplicate['created_at']) ? ' pada ' . htmlspecialchars($duplicate['created_at']) : ''; ?>. Pilih mesin atau shift lain.</div>
              </div>
            <?php } ?>

            <?php if ($saved_id) { ?>
              <div class="alert alert-success">
                <strong><i class="fa fa-check-circle"></i> Form AM tersimpan.</strong>
                <a class="alert-link ml-1" href="<?php print_link($machine_key . '/view/' . $saved_id); ?>">Lihat hasilnya</a>
              </div>
            <?php } ?>

            <?php if ($progress) { ?>
              <p class="mb-3"><strong><?php echo intval($progress['done']); ?> dari <?php echo intval($progress['total']); ?></strong> unit aktif sudah terisi untuk tanggal operasional <?php echo htmlspecialchars(date('d/m/Y', strtotime($operational_date))); ?>.</p>
            <?php } ?>

            <?php if ($all_filled) { ?>
              <div class="alert alert-info mb-3">Semua unit aktif sudah terisi hari ini.</div>
              <a class="btn btn-primary px-4" href="<?php print_link($machine_key); ?>">Lihat Daftar <?php echo htmlspecialchars($display_name); ?></a>
            <?php } else { ?>
            <form id="am-preflight-form" method="get" action="<?php print_link($machine_key . '/add'); ?>">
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

              <button type="submit" class="btn btn-primary px-4">Mulai Pengisian AM</button>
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
  $('#am-preflight-form').on('submit', function (event) {
    event.preventDefault();
    event.stopImmediatePropagation();
    if (!this.checkValidity()) {
      this.reportValidity();
      return false;
    }
    window.location.assign(this.action + '?' + $(this).serialize());
    return false;
  });
});
</script>
