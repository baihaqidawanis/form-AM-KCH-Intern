<?php
$model = new SharedController;
$machine_options = $model->sig_Line_option_list();
$tag_options = $model->sig_kategori_tag_option_list();
$korelasi_options = $model->sig_korelasi_tag_option_list();
$klasifikasi_options = $model->sig_klasifikasi_tag_option_list();
$parts = $this->view_data['parts'];

// Detail part (foto, Metode, Alat, Standard, Durasi, Pelaksanaan) sekarang
// master data di tabel master_part (CRUD-able admin lewat menu Master Data
// Part), bukan hardcoded array lagi -- lihat Master_partController.
$master_db = new SharedController;
$part_rows = $master_db->GetModel()->where('machine_key', 'sig')->where('taken_out_at', null, 'IS')->orderBy('urutan', 'ASC')->get('master_part');
$inspection_hints = PeriodicInspection::hints($master_db->GetModel(), 'sig', $this->preselected_machine_id ?? $this->inspection_unit_id ?? 0, $part_rows, $parts);
$part_details = array();
$sections = array();
foreach ($part_rows as $row) {
  $field = $row['field_name'];
  $part_details[$field] = $row;
  $section_title = !empty($row['section']) ? $row['section'] : 'LAINNYA';
  if (!isset($sections[$section_title])) { $sections[$section_title] = array(); }
  $sections[$section_title][] = $field;
}
$csrf_token = Csrf::$token;
$page_element_id = 'sig-add-' . random_str();
?>
<section class="page" id="<?php echo $page_element_id; ?>">
  <div class="bg-light p-3 mb-3">
    <div class="container-fluid">
      <h4 class="record-title">Add Autonomous Maintenance SIG</h4>
      <div>No: CR-PR-PR-1203.00 (25 Okt 2021)</div>
    </div>
  </div>
  <div class="container-fluid">
    <div class="row">
      <!-- Sticky Keterangan Pelaksanaan (Legend) Box -->
      <div class="col-md-3 pt-3 d-none d-md-block">
        <div style="position: sticky; top: 80px; z-index: 100;" class="p-3 bg-white border rounded shadow-sm">
          <h6 class="font-weight-bold text-center border-bottom pb-2 mb-3">Keterangan Pelaksanaan</h6>
          <table class="table table-borderless table-sm mb-0">
            <tbody>
              <tr>
                <td style="background-color: rgba(255, 255, 0, 0.4); border: 1px solid #ccc; width: 35px; border-radius: 4px;"></td>
                <td class="align-middle" style="font-size: 14px; padding-left: 10px;">Mingguan</td>
              </tr>
              <tr><td colspan="2" style="height: 5px; padding: 0;"></td></tr>
              <tr>
                <td style="background-color: rgba(0, 204, 255, 0.4); border: 1px solid #ccc; width: 35px; border-radius: 4px;"></td>
                <td class="align-middle" style="font-size: 14px; padding-left: 10px;">Bulanan / 2 Mingguan</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Main Form Area -->
      <div class="col-md-9">
        <div class="bg-light p-3 animated fadeIn page-content">
          <?php $this::display_page_errors(); ?>
          <?php $is_shift_form = !empty($this->uses_shift); $selected_shift = $this->selected_shift ?? ''; ?>
          <?php if ($is_shift_form && !$selected_shift) { ?>
            <div class="card mb-3 shadow-sm border-0">
              <div class="card-body p-4">
                <h5 class="font-weight-bold mb-1">Pilih Shift Pemeriksaan</h5>
                <p class="text-muted mb-3">Checklist akan disusun sesuai part yang berlaku pada shift tersebut.</p>
                <form method="get" action="<?php print_link('sig/add'); ?>">
                  <div class="form-group mb-3">
                    <label class="font-weight-bold mb-1" for="ctrl-shift-selector">Shift <span class="text-danger">*</span></label>
                    <select required id="ctrl-shift-selector" name="shift" class="custom-select d-block" style="max-width: 360px;">
                      <option value="" selected>Pilih shift ...</option>
                      <?php foreach (($this->configured_shifts ?? array('1')) as $shift_option) { ?><option value="<?php echo $shift_option; ?>">Shift <?php echo $shift_option; ?></option><?php } ?>
                    </select>
                  </div>
                  <button class="btn btn-primary px-4" type="submit">Tampilkan Checklist</button>
                </form>
              </div>
            </div>
          <?php } else { ?>
          <?php if ($is_shift_form) { ?>
            <div class="alert alert-info d-flex justify-content-between align-items-center">
              <span><strong>Shift <?php echo htmlspecialchars($selected_shift); ?></strong> &mdash; hanya part yang berlaku pada shift ini yang ditampilkan.</span>
              <a class="btn btn-sm btn-outline-primary" href="<?php print_link('sig/add'); ?>">Ganti shift</a>
            </div>
          <?php } ?>
          <form id="sig-add-form" class="form page-form needs-validation" novalidate
            action="<?php print_link("sig/add?csrf_token=$csrf_token") ?>" method="post" enctype="multipart/form-data"><?php Html::csrf_token(); ?><?php if (!empty($is_shift_form) && !empty($selected_shift)) { ?><input type="hidden" name="shift" value="<?php echo htmlspecialchars($selected_shift); ?>"><?php } ?>
            <div class="form-group"><label for="ctrl-mesin">Mesin <span class="text-danger">*</span></label><select
                required id="ctrl-mesin" name="mesin" class="custom-select">
                <option value="" disabled selected>Pilih nama mesin ...</option>
                <?php foreach ($machine_options as $option) {
                  if (in_array(strtolower($option['label']), array('sig 5', 'sig 6'))) { ?>
                    <option value="<?php echo $option['value']; ?>"><?php echo $option['label']; ?></option><?php }
                } ?>
              </select></div>

            <?php foreach ($sections as $section_title => $section_fields) {
  $visible_fields = array_filter($section_fields, function($f) use ($parts) { return isset($parts[$f]); });
  if (empty($visible_fields)) { continue; } ?>
              <div class="section-block mb-4">
                <div class="d-flex justify-content-between align-items-center mt-4 mb-3 border-bottom pb-2">
                  <h4 class="text-primary m-0"><?php echo $section_title; ?></h4>
                </div>

                <?php foreach ($section_fields as $field) {
                  if (!isset($parts[$field])) continue;
                  $label = $parts[$field];
                  $info = isset($part_details[$field]) ? $part_details[$field] : array('metode'=>'', 'alat'=>'', 'standard'=>'', 'durasi'=>'', 'pelaksanaan'=>'', 'image_path'=>'', 'highlight'=>'');
                  $image_path = !empty($info['image_path']) ? $info['image_path'] : '';
                  $kondisi_options = ($field === 'antistatic') ? Menu::$antistatic : Menu::kondisi_options($info['highlight']);

                  // Warna highlight baris sekarang eksplisit dari kolom master_part.highlight
                  // (diisi admin lewat dropdown), bukan nebak dari teks Pelaksanaan lagi.
                  $pelaksanaan_bg = '';
                  if ($info['highlight'] === 'mingguan') {
                    $pelaksanaan_bg = 'background-color: rgba(255, 255, 0, 0.4);';
                  } elseif ($info['highlight'] === 'bulanan') {
                    $pelaksanaan_bg = 'background-color: rgba(0, 204, 255, 0.4);';
                  }
                ?>
                  <div class="card mb-3 part-card" data-part="<?php echo $field; ?>">
                    <div class="card-body">
                      <h5><?php echo htmlspecialchars($label); ?></h5>
                      <div class="row">
                        <div class="col-md-3">
                          <div class="border text-center p-2 text-muted"><a href="<?php print_link($image_path); ?>" class="part-image-link"><img class="img-fluid" src="<?php print_link($image_path); ?>"
                                alt="<?php echo htmlspecialchars($label); ?>"
                                onerror="this.style.display='none';this.parentNode.nextElementSibling.style.display='block';"></a><span
                              style="display:none">Gambar belum diunggah</span></div>
                        </div>
                        <div class="col-md-5">
                          <table class="table table-bordered table-sm mb-0">
                            <tr>
                              <th>Metode</th>
                              <td><?php echo nl2br(htmlspecialchars($info['metode'])); ?></td>
                            </tr>
                            <tr>
                              <th>Alat</th>
                              <td><?php echo nl2br(htmlspecialchars($info['alat'])); ?></td>
                            </tr>
                            <tr>
                              <th>Standard</th>
                              <td><?php echo nl2br(htmlspecialchars($info['standard'])); ?></td>
                            </tr>
                            <tr>
                              <th>Durasi</th>
                              <td><?php echo htmlspecialchars($info['durasi']); ?></td>
                            </tr>
                            <tr style="<?php echo $pelaksanaan_bg; ?>">
                              <th>Pelaksanaan</th>
                              <td><?php echo htmlspecialchars($info['pelaksanaan']); ?><?php if (isset($inspection_hints[$field])) { ?><small class="d-block mt-1"><?php echo htmlspecialchars($inspection_hints[$field]); ?></small><?php } ?></td>
                            </tr>
                          </table>
                        </div>
                        <div class="col-md-4"><label class="d-block">Kondisi <span
                              class="text-danger">*</span></label><?php foreach ($kondisi_options as $option) { ?>
                            <div class="custom-control custom-radio"><input required class="custom-control-input part-kondisi"
                                type="radio" id="<?php echo $field . '-' . $option['value']; ?>" name="<?php echo $field; ?>"
                                value="<?php echo $option['value']; ?>"><label class="custom-control-label"
                                for="<?php echo $field . '-' . $option['value']; ?>"><?php echo $option['label']; ?></label></div>
                          <?php } ?>
                          <?php if ($field === 'tekanan_angin_suplai') { ?>
                            <div class="form-group mt-2">
                              <div class="input-group">
                                <input type="text" inputmode="decimal" placeholder="Angka saja, cth: 1.2" required name="value_tekanan_angin" class="form-control" />
                                <div class="input-group-append"><span class="input-group-text">BAR</span></div>
                              </div>
                            </div>
                          <?php } ?>
                        </div>
                      </div>
                      <div class="kendala-box border-top mt-3 pt-3" style="display:none">
                        <h6>Kendala selama AM</h6><textarea name="kendala_<?php echo $field; ?>" class="form-control mb-2"
                          placeholder="Jelaskan kendala"></textarea>
                        <div class="row">
                          <div class="col-md-3"><label>Kategori Tag</label><select name="kategori_tag_<?php echo $field; ?>"
                              class="custom-select">
                              <option value="">Pilih ...</option><?php foreach ($tag_options as $o) { ?>
                                <option value="<?php echo $o['value']; ?>"><?php echo $o['label']; ?></option><?php } ?>
                            </select></div>
                          <div class="col-md-3"><label>Korelasi Tag</label><select name="korelasi_tag_<?php echo $field; ?>"
                              id="korelasi-<?php echo $field; ?>" data-load-select-options="ketidaksesuaian-<?php echo $field; ?>"
                              class="custom-select">
                              <option value="">Pilih ...</option><?php foreach ($korelasi_options as $o) { ?>
                                <option value="<?php echo $o['value']; ?>"><?php echo $o['label']; ?></option><?php } ?>
                            </select></div>
                          <div class="col-md-3"><label>Klasifikasi Tag</label><select name="klasifikasi_tag_<?php echo $field; ?>"
                              class="custom-select">
                              <option value="">Pilih ...</option><?php foreach ($klasifikasi_options as $o) { ?>
                                <option value="<?php echo $o['value']; ?>"><?php echo $o['label']; ?></option><?php } ?>
                            </select></div>
                          <div class="col-md-3"><label>Kategori Ketidaksesuaian</label><select
                              name="kategori_ketidaksesuaian_<?php echo $field; ?>" id="ctrl-ketidaksesuaian-<?php echo $field; ?>"
                              data-load-path="<?php print_link('api/json/sig_kategori_ketidaksesuaian_option_list') ?>"
                              class="custom-select">
                              <option value="">Pilih ...</option>
                            </select></div>
                        </div>
                      <?php include dirname(__DIR__) . '/machine_nok_evidence_field.php'; ?>
                    </div>
                    </div>
                  </div>
                <?php } ?>
              </div>
            <?php } ?>

            <div class="text-center mt-4 mb-4 pt-2 pb-2"><a class="btn btn-secondary mr-3" href="<?php print_link('sig') ?>">Batal</a><button
                class="btn btn-primary" type="submit">Simpan AM <i class="fa fa-send"></i></button></div>
          </form>
          <?php } ?>
        </div>
      </div>
    </div>
  </div>
</section>
<script nonce="<?php echo SecurityHeaders::nonce(); ?>">
$(function () {
  $('.part-kondisi').on('change', function () {
    var card = $(this).closest('.part-card'),
        box = card.find('.kendala-box'),
        isNokChecked = card.find('.part-kondisi[value="NOK"]').is(':checked');
    box.toggle(isNokChecked);
    box.find('textarea,select').prop('required', isNokChecked);
    if (!isNokChecked) {
      box.find('textarea, input[type="text"]').val('');
      box.find('select').val('');
    }
  });

  $('.btn-check-section-ok').on('click', function () {
    var sectionBlock = $(this).closest('.section-block');
    var okRadios = sectionBlock.find('.part-kondisi[value="OK"]');
    var allChecked = okRadios.filter(':checked').length === okRadios.length;

    if (allChecked) {
      // Klik kedua: Reset/Undo (kosongkan semua centang di section ini)
      sectionBlock.find('.part-kondisi').prop('checked', false).trigger('change');
    } else {
      // Klik pertama: Centang semua OK di section ini
      okRadios.prop('checked', true).trigger('change');
    }
  });

  // Auto-select 'None' & kunci tampilan (hapus panah dropdown) jika opsi hanya 'None'
  $(document).ajaxComplete(function (event, xhr, settings) {
    if (settings.url && settings.url.indexOf('sig_kategori_ketidaksesuaian_option_list') !== -1) {
      $('[id^="ctrl-ketidaksesuaian-"]').each(function () {
        var $select = $(this);
        var $validOptions = $select.find('option').filter(function () {
          return $(this).val() !== '';
        });

        if ($validOptions.length === 1 && $validOptions.text().trim().toLowerCase() === 'none') {
          $select.val($validOptions.val());
          $select.css({
            'pointer-events': 'none',
            'background-color': '#e9ecef',
            'background-image': 'none',
            '-webkit-appearance': 'none',
            '-moz-appearance': 'none',
            'appearance': 'none'
          }).attr('tabindex', '-1');
        } else if ($validOptions.length > 0) {
          $select.css({
            'pointer-events': 'auto',
            'background-color': '#ffffff',
            'background-image': '',
            '-webkit-appearance': '',
            '-moz-appearance': '',
            'appearance': ''
          }).removeAttr('tabindex');
        }
      });
    }
  });
});
</script>
