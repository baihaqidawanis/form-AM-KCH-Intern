<?php $records = $this->view_data['records'] ?? array(); $csrf_token = Csrf::$token; ?>
<section class="page">
  <div class="container-fluid">
    <div class="ak-page-head mb-3">
      <h4 class="record-title m-0 font-weight-bold">Kalender Operasional</h4>
      <small class="text-muted">Sabtu&ndash;Minggu otomatis berstatus <strong>Holiday/Off</strong> (jam lembur 7 jam: S1 06.30&ndash;14.30, S2 14.00&ndash;22.00, S3 21.30&ndash;05.45). Untuk Sabtu <strong>Replacement Day</strong>, ubah jadi <strong>Hari Operasional</strong> supaya pakai jam shift normal (S1 06.30&ndash;15.15, S2 15.00&ndash;22.45, S3 22.30&ndash;06.45).</small>
    </div>
    <?php $this::display_page_errors(); ?>
    <div class="card mb-3">
      <div class="card-body p-3">
        <form method="post" action="<?php print_link("operational_calendar?csrf_token=$csrf_token") ?>" class="form-row align-items-end"><?php Html::csrf_token(); ?>
          <div class="col-md-2 form-group mb-2"><label class="small font-weight-bold mb-1">Tanggal</label><input required type="date" name="operational_date" class="form-control form-control-sm"></div>
          <div class="col-md-2 form-group mb-2"><label class="small font-weight-bold mb-1">Jenis Hari</label><select name="day_type" class="custom-select custom-select-sm"><option value="holiday">Holiday/Off (Lembur 7 jam)</option><option value="working">Hari Operasional / Replacement Day</option></select></div>
          <div class="col-md-3 form-group mb-2"><label class="small font-weight-bold mb-1">Keterangan Libur</label><input required type="text" name="label" class="form-control form-control-sm" value="Holiday/Off" maxlength="100"></div>
          <div class="col-md-3 form-group mb-2"><label class="small font-weight-bold mb-1">Catatan</label><input type="text" name="notes" class="form-control form-control-sm" placeholder="Opsional"></div>
          <div class="col-md-2 form-group mb-2"><button class="btn btn-primary btn-sm btn-block" type="submit" style="min-height: 34px;"><i class="fa fa-save mr-1"></i> Simpan</button></div>
        </form>
      </div>
    </div>
    <p class="small text-muted mb-2">Daftar menampilkan pengaturan manual serta akhir pekan otomatis bulan ini dan bulan berikutnya. Aturan otomatis tetap berlaku untuk bulan-bulan selanjutnya. Hapus pengaturan manual untuk kembali ke aturan default.</p>
    <div class="card">
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Catatan</th><th>Dibuat Oleh</th><th style="min-width:190px">Aksi</th></tr></thead>
          <tbody>
            <?php if (empty($records)) { ?><tr><td colspan="5" class="text-center py-4 text-muted">Belum ada penanda hari.</td></tr><?php } ?>
            <?php foreach ($records as $row) { $working = OperationalCalendar::isWorkingDay($row); ?>
            <tr>
              <td class="text-nowrap font-weight-bold"><?php echo htmlspecialchars(date('d/m/Y', strtotime($row['operational_date']))); ?></td>
              <td>
                <span class="badge <?php echo $working ? 'badge-success' : 'badge-warning'; ?>"><?php echo htmlspecialchars($row['label']); ?></span>
                <?php if (!empty($row['automatic'])) { ?><small class="text-muted ml-1">Otomatis</small><?php } ?>
              </td>
              <td><?php echo htmlspecialchars($row['notes'] ?? '') ?: '<span class="text-muted">-</span>'; ?></td>
              <td><?php echo htmlspecialchars($row['created_by_username'] ?? '-'); ?></td>
              <td>
                <div class="d-flex flex-wrap align-items-center" style="gap: 6px;">
                  <form method="post" action="<?php print_link('operational_calendar') ?>" class="m-0"><?php Html::csrf_token(); ?>
                    <input type="hidden" name="operational_date" value="<?php echo htmlspecialchars($row['operational_date']); ?>">
                    <input type="hidden" name="day_type" value="<?php echo $working ? 'holiday' : 'working'; ?>">
                    <input type="hidden" name="label" value="Holiday/Off">
                    <input type="hidden" name="notes" value="<?php echo htmlspecialchars(empty($row['automatic']) ? ($row['notes'] ?? '') : ''); ?>">
                    <button class="btn btn-sm <?php echo $working ? 'btn-outline-secondary' : 'btn-outline-success'; ?>" type="submit"><?php echo $working ? 'Jadikan Holiday/Off' : 'Jadikan Operasional'; ?></button>
                  </form>
                  <?php if (!empty($row['id'])) { ?><form method="post" action="<?php print_link('operational_calendar/delete/' . intval($row['id'])) ?>" class="m-0"><?php Html::csrf_token(); ?><button class="btn btn-sm btn-outline-danger" type="submit" onclick="return confirm('Hapus pengaturan manual? Tanggal ini akan kembali ke aturan default.');">Hapus</button></form><?php } ?>
                </div>
              </td>
            </tr><?php } ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>