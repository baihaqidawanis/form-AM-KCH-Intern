<?php $part = $this->view_data; ?>
<section class="page">
  <div class="container py-3" style="max-width: 720px;">
    <div class="ak-page-head mb-3">
      <h4 class="record-title m-0 font-weight-bold">Takeout Part</h4>
      <small class="text-muted">Nonaktifkan part dari form AM baru tanpa menghapus riwayat laporan sebelumnya</small>
    </div>
    <?php $this::display_page_errors(); ?>
    <div class="card">
      <div class="card-body p-4">
        <div class="alert alert-warning mb-4">
          <i class="fa fa-exclamation-triangle mr-1"></i> Part <strong><?php echo htmlspecialchars($part['label']); ?></strong> tidak akan muncul pada form baru. Report sebelum waktu takeout tetap menampilkan part dan nilainya.
        </div>
        <form method="post" action="<?php print_link('master_part/takeout/' . $part['id'] . '?csrf_token=' . Csrf::$token); ?>">
          <?php Html::csrf_token(); ?>
          <div class="form-group mb-4">
            <label class="small font-weight-bold mb-1" for="takeout_reason">Alasan Takeout <span class="text-danger">*</span></label>
            <textarea required class="form-control" rows="3" id="takeout_reason" name="takeout_reason" placeholder="Jelaskan alasan part dinonaktifkan..."></textarea>
          </div>
          <div class="d-flex flex-wrap align-items-center" style="gap: 10px;">
            <a class="btn btn-secondary" href="<?php print_link('master_part/index/' . $part['machine_key']); ?>"><i class="fa fa-arrow-left mr-1"></i> Batal</a>
            <button class="btn btn-warning font-weight-bold" type="submit"><i class="fa fa-sign-out mr-1"></i> Konfirmasi Takeout</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</section>
