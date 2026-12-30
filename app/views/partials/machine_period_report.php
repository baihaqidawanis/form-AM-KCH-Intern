<?php
$d = $this->view_data; $model = new SharedController;
$machine_options = $d['machine_options'] ?? $model->sig_Line_option_list();
$month_names = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
$hide_interactive_actions = in_array(strtolower((string)get_value('format')), array('pdf', 'print', 'excel', 'word', 'csv'), true);

// Tentukan Kategori Area berdasarkan machine_key
$machine_key = $d['machine_key'] ?? '';
$report_machine_labels = array(
    'illapak_1_2' => array('ilapak 1', 'ilapak 2'),
    'illapak_3_12' => array('ilapak 3', 'ilapak 4', 'ilapak 5', 'ilapak 6', 'ilapak 7', 'ilapak 8', 'ilapak 9', 'ilapak 10', 'ilapak 11', 'ilapak 12'),
    'sig' => array('sig 5', 'sig 6'),
    'cosmec' => array('cosmec'),
    'best_pack' => array('kemas best pack - ilapak 1', 'kemas best pack - sig 5', 'kemas best pack - sig 6', 'kemas best pack - joyea', 'best pack (non inkjet) - jinsung 1', 'best pack (non inkjet) - jinsung 2', 'best pack (non inkjet) - jinsung 3', 'best pack (non inkjet) - jinsung 4', 'best pack (non inkjet) - jinsung 5', 'best pack (non inkjet) - unifill b', 'best pack (non inkjet) - ilapak 11'),
    'chimei' => array('chimei 12a (js 1)', 'chimei 4b (js 2)', 'chimei 10a (js 3)', 'chimei 11a (js 4)', 'chimei 6a (ilapak 1)', 'chimei 9a (ilapak 11)', 'chimei 5b (unifill b)', 'chimei 1a (sig 6)'),
    'conveyor_sig' => array('conveyor sig 5', 'conveyor sig 6'),
    'fbd_glatt' => array('fbd glatt'),
    'fbd_jaw_chuan' => array('fbd jaw chuan'),
    'granulator' => array('granulator'),
    'jihcheng' => array('jihcheng'),
    'jinsung_1_4' => array('jinsung 1', 'jinsung 2', 'jinsung 3', 'jinsung 4'),
    'jinsung_5' => array('jinsung 5'),
    'joeya' => array('joeya'),
    'mixing_tank' => array('mt silverson', 'mt tetrapak 1', 'mt tetrapak 2', 'mt tetrapak 3'),
    'supermixer' => array('supermixer'),
    'temach' => array('temach'),
    'unifill_b' => array('unifill a', 'unifill b'),
    'check_weigher' => array('check weigher jinsung 1', 'check weigher jinsung 2', 'check weigher jinsung 3', 'check weigher jinsung 4', 'check weigher jinsung 5'),
    'storage_tank' => array('st liq no 1', 'st liq no 2', 'st liq no 3', 'st liq no 4', 'st liq no 5', 'st liq no 6', 'st liq no 7', 'st liq no 8', 'st liq no 9', 'st liq no 10', 'st liq no 11', 'st liq no 12', 'st liq no 13', 'st liq no 14', 'st liq no 15'),
    'storage_tank_tetrapak' => array('st liq 2 no 3', 'st liq 2 no 4', 'st liq 2 no 5', 'st liq 2 no 6', 'st liq 2 no 7', 'st liq 2 no 8', 'st liq 2 no 9', 'st liq 2 no 10', 'st liq 2 no 11', 'st liq 2 no 12', 'st liq 2 no 13', 'st liq 2 no 14', 'st liq 2 no 15', 'st liq 2 no 16', 'st liq 2 no 17'),
);
if (isset($report_machine_labels[$machine_key])) {
    $machine_options = array_values(array_filter($machine_options, function ($option) use ($report_machine_labels, $machine_key) {
        $canonical_label = str_replace('illapak', 'ilapak', strtolower(trim($option['label'])));
        $expected_labels = $report_machine_labels[$machine_key];
        if (in_array($canonical_label, $expected_labels, true)) { return true; }

        // Nama unit tunggal di server kadang memiliki suffix nomor/seri.
        // Cocokkan hanya dari awal label agar unit Best Pack yang kebetulan
        // mengandung nama mesin tidak ikut masuk.
        if (count($expected_labels) === 1) {
            return preg_match('/^' . preg_quote($expected_labels[0], '/') . '(?:\s|$)/', $canonical_label) === 1;
        }
        return false;
    }));
}

// Form JOYEA lama menyimpan unit dengan ID tetap 3. Pertahankan jalur export
// saat row option master tidak terbaca, tanpa membuka pilihan unit lain.
if ($machine_key === 'joeya' && empty($machine_options)) {
    $machine_options = array(array('value' => '3', 'label' => 'JOYEA'));
}
$single_machine_option = count($machine_options) === 1 ? $machine_options[0] : null;
$area_name = 'FILLING';
if (in_array($machine_key, array('chimei', 'temach', 'jihcheng', 'jinsung_1_4', 'jinsung_5', 'best_pack', 'check_weigher', 'conveyor_sig'), true)) {
    $area_name = 'PACKAGING 1';
} elseif (in_array($machine_key, array('cosmec', 'fbd_jaw_chuan', 'fbd_glatt', 'supermixer', 'storage_tank', 'storage_tank_tetrapak', 'mixing_tank', 'granulator'), true)) {
    $area_name = 'COMPOUNDING';
}

if (!function_exists('get_period_image_src')) {
    function get_period_image_src($rel_path) {
        $full_path = ROOT . ltrim($rel_path, '/\\');
        if (!empty($rel_path) && file_exists($full_path)) {
            $bytes = file_get_contents($full_path);
            $info = @getimagesize($full_path);
            $mime = $info['mime'] ?? 'image/png';
            // PDF renderer supports JPEG/PNG; browser-uploaded WebP needs conversion.
            if (!in_array($mime, array('image/jpeg', 'image/png', 'image/gif'), true) && function_exists('imagecreatefromstring')) {
                $image = @imagecreatefromstring($bytes);
                if ($image !== false) {
                    ob_start(); imagepng($image); $bytes = ob_get_clean();
                    imagedestroy($image); $mime = 'image/png';
                }
            }
            return 'data:' . $mime . ';base64,' . base64_encode($bytes);
        }
        return print_link($rel_path);
    }
}
?>
<section class="page"><div class="container-fluid py-3">
<?php if (!empty($d['selection_only'])) { ?>
  <div class="ak-page-head d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 12px;">
    <div>
      <h4 class="record-title m-0 font-weight-bold">Cetak Check Sheet Periode &mdash; <?php echo htmlspecialchars($d['display_name']); ?></h4>
      <small class="text-muted">Periode 1: tanggal 1&ndash;7 &middot; Periode 2: tanggal 8&ndash;14 &middot; Periode 3: tanggal 15&ndash;22 &middot; Periode 4: tanggal 23&ndash;akhir bulan</small>
    </div>
    <a class="btn btn-sm btn-outline-secondary" href="<?php print_link($d['machine_key']); ?>"><i class="fa fa-arrow-left mr-1"></i> Kembali</a>
  </div>
  <form class="filter-form" method="get" action="<?php print_link($d['machine_key'] . '/period_report'); ?>">
    <div class="form-row align-items-end">
      <div class="col-md-4 form-group mb-2"><label class="small font-weight-bold mb-1">Unit Mesin</label>
        <?php if ($single_machine_option) { ?>
          <input type="hidden" name="mesin" value="<?php echo htmlspecialchars($single_machine_option['value'], ENT_QUOTES, 'UTF-8'); ?>">
          <input class="form-control form-control-sm" value="<?php echo htmlspecialchars($single_machine_option['label'], ENT_QUOTES, 'UTF-8'); ?>" disabled readonly>
        <?php } elseif (!empty($machine_options)) { ?>
          <select required class="custom-select custom-select-sm" name="mesin"><option value="">Pilih mesin ...</option><?php foreach ($machine_options as $o) { ?><option value="<?php echo htmlspecialchars($o['value'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($o['label']); ?></option><?php } ?></select>
        <?php } else { ?>
          <div class="alert alert-danger py-1 px-2 mb-0 small">Unit mesin untuk modul ini tidak ditemukan.</div>
        <?php } ?>
      </div>
      <div class="col-md-2 form-group mb-2"><label class="small font-weight-bold mb-1">Bulan</label><select class="custom-select custom-select-sm" name="month"><?php foreach ($month_names as $n => $name) { ?><option value="<?php echo $n; ?>" <?php echo $n === intval(date('n')) ? 'selected' : ''; ?>><?php echo $name; ?></option><?php } ?></select></div>
      <div class="col-md-2 form-group mb-2"><label class="small font-weight-bold mb-1">Tahun</label><input class="form-control form-control-sm" type="number" name="year" value="<?php echo date('Y'); ?>" min="2020" max="2100"></div>
      <div class="col-md-2 form-group mb-2"><label class="small font-weight-bold mb-1">Periode</label><select class="custom-select custom-select-sm" name="period"><option value="11">1 (1&ndash;7)</option><option value="12">2 (8&ndash;14)</option><option value="13">3 (15&ndash;22)</option><option value="14">4 (23&ndash;akhir bulan)</option></select></div>
      <div class="col-md-2 form-group mb-2"><button class="btn btn-primary btn-sm btn-block ml-0" style="min-height: 34px; justify-content: center;" <?php echo empty($machine_options) ? 'disabled' : ''; ?>><i class="fa fa-file-text-o mr-1"></i> Tampilkan</button></div>
    </div>
  </form>
<?php } else { 
  $part_count = count($d['parts'] ?? array());
  $max_label_len = 0;
  foreach (($d['part_details'] ?: array()) as $p) {
      $max_label_len = max($max_label_len, mb_strlen($p['label'] ?? ''));
  }

  $num_days = max(1, ($d['end_day'] - $d['start_day'] + 1));

  // Lebar kolom dinamis mengikuti panjang teks Nama Part
  if ($max_label_len <= 28) {
      // Nama part pendek (seperti Chimei, Cosmec) - hemat kolom part, lebarkan Standar & Hari
      $col_nama_part_val = 14.0;
      $col_standar_val = 29.2;
  } elseif ($max_label_len <= 45) {
      // Skala sedang
      $col_nama_part_val = 17.0;
      $col_standar_val = 28.0;
  } else {
      // Nama part panjang (seperti Illapak)
      $col_nama_part_val = 20.0;
      $col_standar_val = 26.0;
  }
  // Redistribute width for the shorter period so full operator names remain readable.
  if ($num_days <= 9) { $col_standar_val -= 8.0; }
  $col_nama_part = $col_nama_part_val . '%';
  $col_standar = $col_standar_val . '%';
  $fixed_cols_width = 5.0 + 1.8 + $col_nama_part_val + 6.5 + 5.5 + $col_standar_val + 2.8 + 8.2;
  $rem_days_width = max(10.0, 100.0 - $fixed_cols_width);
  $col_day = round($rem_days_width / $num_days, 3) . '%';

  if ($part_count > 12) {
      // 13-16 parts (e.g. Illapak) - ultra compact to ensure strict 1-page fit
      $css_sheet_fs = '6.2px';
      $css_pad = '0.8px 1.5px';
      $css_head_fs = '8.5px';
      $css_subhead_fs = '7px';
      $css_img_h = '14px';
      $css_img_w = '32px';
      $css_sig_h = '14px';
      $css_meta_h = '13px';
      $css_section_fs = '6.5px';
      $css_section_pad = '1px';
      $css_page_margin = '3mm 6mm';
  } elseif ($part_count > 9) {
      // 10-12 parts - medium compact
      $css_sheet_fs = '6.5px';
      $css_pad = '1.5px 1.8px';
      $css_head_fs = '9px';
      $css_subhead_fs = '7.2px';
      $css_img_h = '18px';
      $css_img_w = '36px';
      $css_sig_h = '16px';
      $css_meta_h = '13px';
      $css_section_fs = '6.6px';
      $css_section_pad = '1.2px';
      $css_page_margin = '3.5mm 7mm';
  } else {
      // 1-9 parts (e.g. Chimei, Cosmec, Granulator) - spacious, restored non-gepeng height
      $css_sheet_fs = '7px';
      $css_pad = '3px 2.5px';
      $css_head_fs = '10px';
      $css_subhead_fs = '8px';
      $css_img_h = '28px';
      $css_img_w = '44px';
      $css_sig_h = '22px';
      $css_meta_h = '16px';
      $css_section_fs = '7px';
      $css_section_pad = '2px';
      $css_page_margin = '3.5mm 8mm';
  }
?>
  <?php if (!empty($d['is_empty']) && !$hide_interactive_actions) { ?>
  <div class="alert alert-info d-print-none mb-3"><i class="fa fa-info-circle"></i> Belum ada form AM yang diisi untuk <span class="font-weight-bold"><?php echo htmlspecialchars($d['machine_name']); ?></span> pada tanggal <?php echo intval($d['start_day']); ?>-<?php echo intval($d['end_day']); ?> <?php echo $month_names[$d['month']] . ' ' . intval($d['year']); ?>, sehingga checklist di bawah ini kosong. Pilih periode lain atau isi form AM terlebih dahulu.</div>
  <?php } ?>
  <div id="page-report-body" class="check-sheet">
    <style>
      @page { size: A4 landscape; margin: <?php echo $css_page_margin; ?>; }
      @media print {
        html, body { margin: 0; padding: <?php echo $css_page_margin; ?>; font-family: "DejaVu Sans", Arial, sans-serif; }
        body { padding: 0 !important; }
      }
      .check-sheet { font-family: "DejaVu Sans", Arial, sans-serif; color: #000; font-size: <?php echo $css_sheet_fs; ?>; background: #fff; }
      .check-sheet table, .check-sheet th, .check-sheet td { background-color: #fff; }
      table, .check-sheet table { width: 100%; margin: 0 auto; border-collapse: collapse; margin-bottom: 0px; box-sizing: border-box; }
      .check-sheet-grid { table-layout: fixed; width: 100%; }
      th, td, .check-sheet th, .check-sheet td { border: 1px solid #000; padding: <?php echo $css_pad; ?>; vertical-align: middle; }
      .head { font-size: <?php echo $css_head_fs; ?>; font-weight: bold; text-align: center; line-height: 1.15; }
      .subhead { font-size: <?php echo $css_subhead_fs; ?>; font-weight: bold; text-align: center; }
      .section { font-size: <?php echo $css_section_fs; ?>; font-weight: bold; text-align: center; background: #fff; padding: <?php echo $css_section_pad; ?>; }
      .meta td { height: <?php echo $css_meta_h; ?>; font-size: 7.5px; padding: 1px 3px; }
      .photo { width: 5%; text-align: center; padding: 1px; }
      .photo img { max-width: <?php echo $css_img_w; ?>; max-height: <?php echo $css_img_h; ?>; display: block; margin: 0 auto; }
      .day { width: <?php echo $col_day; ?>; text-align: center; padding: 1px 0; font-size: 7px; }
      .mark-ok { color: #000; font-weight: bold; font-size: 8.5px; }
      .mark-nok { color: #000; font-weight: bold; font-size: 8.5px; }
      .mark-process { color: #0d6efd; font-weight: bold; font-size: 9px; }
      .mark-deactive { color: #856404; font-weight: bold; font-size: 9px; }
      .mark-to { color: #495057; font-weight: bold; font-size: 7px; }
      .mark-ovr { color: #334d8f; font-weight: bold; font-size: 7px; }
      .mark-na { color: #6c757d; font-weight: bold; font-size: 8px; }
      .cell-deactive { background: #fff3cd !important; }
	  .cell-holiday { background: #e2e3e5 !important; }
      .signature { height: <?php echo $css_sig_h; ?>; }
      .daily-paraf td { min-height:58px; padding:3px 1px !important; vertical-align:middle; }
      .daily-paraf .paraf-image { width:48px; height:auto; max-height:28px; max-width:90%; display:block; margin:0 auto 3px; object-fit:contain; }
      .daily-paraf .paraf-name { font-size:5.9px; font-weight:bold; line-height:1.25; overflow-wrap:break-word; word-wrap:break-word; }
      .daily-paraf .paraf-time { font-size:5.3px; line-height:1.3; margin-top:2px; }
      @media print { .btn-cancel-signature { display:none !important; } }
    </style>

    <table style="width:100%; border-collapse:collapse; table-layout:fixed;">
      <tr>
        <td style="width:14%; text-align:center; vertical-align:middle; padding:2px;">
          <img src="<?php echo get_period_image_src('assets/images/logo.png'); ?>" style="max-height:30px; max-width:85px;" alt="Logo Bintang Toedjoe">
        </td>
        <td class="head" style="width:26%; text-align:center;">
          PT. BINTANG TOEDJOE<br>
          <span class="subhead">Total Productive Maintenance<br>Site Pulo Gadung</span>
        </td>
        <td class="head" style="width:40%; text-align:center;">
          AUTONOMOUS MAINTENANCE STANDARD<br>
          <span class="subhead">Check Sheet Kerja</span><br>
          <em style="font-size:7.5px; font-weight:normal;">Saya Pakai, Saya Rawat</em>
        </td>
        <td style="width:20%; padding:0; vertical-align:top; border:1px solid #000;">
          <?php $sig = $d['period_signature'] ?? array(); ?>
          <table style="width:100%; table-layout:fixed; border-collapse:collapse; margin:0; border:none;">
            <colgroup>
              <col style="width:50%;">
              <col style="width:50%;">
            </colgroup>
            <tr>
              <td style="border:none; border-right:1px solid #000; border-bottom:1px solid #000; width:50%; text-align:center; font-weight:bold; font-size:7px; padding:2px 1px; background:#f8f9fa;">
                Diperiksa Oleh<br><span style="font-size:6.5px; font-weight:normal;">Operator Produksi</span>
              </td>
              <td style="border:none; border-bottom:1px solid #000; width:50%; text-align:center; font-weight:bold; font-size:7px; padding:2px 1px; background:#f8f9fa;">
                Disetujui Oleh<br><span style="font-size:6.5px; font-weight:normal;">Supervisor</span>
              </td>
            </tr>
            <tr>
              <!-- Kolom QR Operator -->
              <td style="border:none; border-right:1px solid #000; width:50%; text-align:center; vertical-align:middle; padding:2px; height:50px;">
                <?php if (!empty($sig['operator_token'])) { ?>
                  <a href="<?php print_link('verify/signature/' . ($sig['operator_token'] ?? '')); ?>" target="_blank" style="text-decoration:none; color:#000; display:block;">
                    <?php if (!empty($d['operator_qr'])) { ?><img src="<?php echo $d['operator_qr']; ?>" style="max-width:44px; max-height:44px; display:block; margin:0 auto;" alt="QR Operator"><?php } ?>
                    <div style="font-size:5.8px; line-height:1.1; margin-top:1px; font-weight:bold;">
                      <?php echo htmlspecialchars($sig['operator_user']['nama'] ?? 'Operator'); ?><br>
                      <span style="font-weight:normal; color:#444;"><?php echo !empty($sig['operator_signed_at']) ? date('d/m/y H:i', strtotime($sig['operator_signed_at'])) : ''; ?></span>
                      <div style="font-weight:normal; font-size:5.2px; font-family:monospace; color:#333; line-height:1.2; margin-top:1px;">
                        ID:<?php echo htmlspecialchars($sig['operator_id'] ?? '-'); ?> &bull; Ref: <?php echo htmlspecialchars(substr($sig['operator_token'] ?? '', 0, 8)); ?>
                      </div>
                    </div>
                  </a>
                  <?php if (!$hide_interactive_actions && !empty($d['can_cancel_own_operator'])) { ?>
                    <button type="button" class="btn btn-xs btn-danger d-print-none px-1 py-0 mt-1 btn-cancel-signature" data-role="operator" style="font-size:0.41rem !important; padding:2.5px 7px !important; line-height:0.675 !important; margin:1.5px 2px !important;">
                      <i class="fa fa-times"></i> Batalkan TTD
                    </button>
                  <?php } ?>
                <?php } else { ?>
                  <?php if (!$hide_interactive_actions && !empty($d['can_sign_operator'])) { ?>
                    <button type="button" class="btn btn-xs btn-outline-primary d-print-none px-1 py-0 my-1 btn-sign-digital" data-role="operator" style="font-size:0.41rem !important; padding:2.5px 7px !important; line-height:0.675 !important; margin:1.5px 2px !important;">
                      <i class="fa fa-pencil"></i> TTD Digital
                    </button>
                    <div class="d-none d-print-block text-muted font-italic" style="font-size:6px;">(Belum TTD)</div>
                  <?php } else { ?>
                    <div class="text-muted font-italic" style="font-size:6.5px;">(Belum TTD)</div>
                  <?php } ?>
                <?php } ?>
              </td>

              <!-- Kolom QR SPV -->
              <td style="border:none; width:50%; text-align:center; vertical-align:middle; padding:2px; height:50px;">
                <?php if (!empty($sig['spv_token'])) { ?>
                  <a href="<?php print_link('verify/signature/' . ($sig['spv_token'] ?? '')); ?>" target="_blank" style="text-decoration:none; color:#000; display:block;">
                    <?php if (!empty($d['spv_qr'])) { ?><img src="<?php echo $d['spv_qr']; ?>" style="max-width:44px; max-height:44px; display:block; margin:0 auto;" alt="QR SPV"><?php } ?>
                    <div style="font-size:5.8px; line-height:1.1; margin-top:1px; font-weight:bold;">
                      <?php echo htmlspecialchars($sig['spv_user']['nama'] ?? 'Supervisor'); ?><br>
                      <span style="font-weight:normal; color:#444;"><?php echo !empty($sig['spv_signed_at']) ? date('d/m/y H:i', strtotime($sig['spv_signed_at'])) : ''; ?></span>
                      <div style="font-weight:normal; font-size:5.2px; font-family:monospace; color:#333; line-height:1.2; margin-top:1px;">
                        ID:<?php echo htmlspecialchars($sig['spv_id'] ?? '-'); ?> &bull; Ref: <?php echo htmlspecialchars(substr($sig['spv_token'] ?? '', 0, 8)); ?>
                      </div>
                    </div>
                  </a>
                  <?php if (!$hide_interactive_actions && !empty($d['can_cancel_own_spv'])) { ?>
                    <button type="button" class="btn btn-xs btn-danger d-print-none px-1 py-0 mt-1 btn-cancel-signature" data-role="spv" style="font-size:0.41rem !important; padding:2.5px 7px !important; line-height:0.675 !important; margin:1.5px 2px !important;">
                      <i class="fa fa-times"></i> Batalkan TTD
                    </button>
                  <?php } ?>
                <?php } else { ?>
                  <?php if (empty($sig['operator_token'])) { ?>
                    <div class="text-muted font-italic" style="font-size:6.2px;">(Menunggu TTD Operator)</div>
                  <?php } elseif (!$hide_interactive_actions && !empty($d['can_sign_spv'])) { ?>
                    <button type="button" class="btn btn-xs btn-outline-success d-print-none px-1 py-0 my-1 btn-sign-digital" data-role="spv" style="font-size:0.41rem !important; padding:2.5px 7px !important; line-height:0.675 !important; margin:1.5px 2px !important;">
                      <i class="fa fa-check"></i> TTD SPV
                    </button>
                    <div class="d-none d-print-block text-muted font-italic" style="font-size:6px;">(Belum TTD)</div>
                  <?php } else { ?>
                    <div class="text-muted font-italic" style="font-size:6.5px;">(Belum TTD)</div>
                  <?php } ?>
                <?php } ?>
              </td>
            </tr>
            <tr>
              <td colspan="2" style="border:none; border-top:1px solid #000; text-align:center; font-size:6.5px; padding:1px; background:#f8f9fa;">
                <strong>Bulan / Tahun:</strong> <?php echo $month_names[$d['month']] . ' ' . $d['year']; ?>
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
    <table class="meta">
      <tr>
        <td style="width:22%"><b>Area:</b> <?php echo htmlspecialchars($area_name); ?></td>
        <td style="width:43%"><b>Mesin / Line:</b> <?php echo htmlspecialchars($d['machine_name']); ?></td>
        <td style="width:35%"><b>Bulan / Tahun:</b> <?php echo $month_names[$d['month']] . ' ' . $d['year']; ?></td>
      </tr>
    </table>
    <table class="check-sheet-grid">
      <thead>
        <tr>
          <th style="width: 5.0%;">Gambar</th>
          <th style="width: 1.8%;">No</th>
          <th style="width: <?php echo $col_nama_part; ?>;">Nama Part</th>
          <th style="width: 6.5%;">Alat</th>
          <th style="width: 5.5%;">Metode</th>
          <th style="width: <?php echo $col_standar; ?>;">Standar</th>
          <th style="width: 2.8%; white-space: nowrap; text-align: center;">Durasi</th>
          <th style="width: 8.2%;">Pelaksanaan</th>
          <?php for ($day = $d['start_day']; $day <= $d['end_day']; $day++) { $holiday = $d['holiday_days'][$day] ?? null; ?>
            <th class="day<?php echo $holiday ? ' cell-holiday' : ''; ?>" style="width: <?php echo $col_day; ?>;" title="<?php echo $holiday ? htmlspecialchars($holiday['label'] ?? 'Holiday/Off') : ''; ?>"><?php echo $day; ?><?php if ($holiday) { ?><br><small>OFF</small><?php } ?></th>
          <?php } ?>
        </tr>
      </thead>
      <tbody>
      <?php
      $number = 0;
      $section = '';
      $total_cols = 8 + ($d['end_day'] - $d['start_day'] + 1);

      $report_parts = $d['report_parts'] ?? ($d['part_details'] ?: array());
      $display_checks = $d['display_checks'] ?? $d['checks'];
      foreach ($report_parts as $part) {
        if ($section !== $part['section']) {
          $section = $part['section'];
          ?>
          <tr>
            <td class="section" colspan="<?php echo $total_cols; ?>"><?php echo htmlspecialchars($section); ?>, diisi dengan memberikan tanda (√)</td>
          </tr>
          <?php
        }
        $number++;
        $field = $part['display_id'] ?? $part['field_name'];
        $shifts = $part['shifts'] ?? array('1');
        if (empty($shifts)) { $shifts = array('1'); }
        $rowspan = count($shifts);
        $photo_style = $rowspan > 1
          ? 'display:block;width:auto;height:auto;max-width:100%;max-height:' . (($rowspan * ((int)$css_img_h + 3)) - 2) . 'px;'
          : 'max-width:' . $css_img_w . ';max-height:' . $css_img_h . ';';
        foreach ($shifts as $s_idx => $curr_shift) { ?>
          <tr>
            <?php if ($s_idx === 0) { ?>
              <td class="photo" rowspan="<?php echo $rowspan; ?>" style="text-align:center; height:<?php echo $css_img_h; ?>;"><?php if (!empty($part['image_path'])) { ?><img style="<?php echo $photo_style; ?>" src="<?php echo get_period_image_src($part['image_path']); ?>" alt="<?php echo htmlspecialchars($part['label']); ?>"><?php } ?></td>
              <td rowspan="<?php echo $rowspan; ?>" style="text-align:center; font-weight:bold;"><?php echo $number; ?></td><td rowspan="<?php echo $rowspan; ?>" style="font-weight:bold;"><?php echo htmlspecialchars($part['export_label'] ?? $part['label']); ?></td><td rowspan="<?php echo $rowspan; ?>"><?php echo htmlspecialchars($part['alat']); ?></td><td rowspan="<?php echo $rowspan; ?>"><?php echo htmlspecialchars($part['metode']); ?></td><td rowspan="<?php echo $rowspan; ?>"><?php echo htmlspecialchars($part['standard']); ?></td><td rowspan="<?php echo $rowspan; ?>" style="text-align:center; white-space:nowrap;"><?php echo htmlspecialchars($part['durasi']); ?></td>
            <?php } ?>
            <td style="font-weight:bold;"><?php if (count($shifts) === 1) { echo htmlspecialchars($part['pelaksanaan']); } elseif ($s_idx === 0) { echo htmlspecialchars($part['pelaksanaan']); ?><br><small>Shift <?php echo htmlspecialchars($curr_shift); ?></small><?php } else { ?><small>Shift <?php echo htmlspecialchars($curr_shift); ?></small><?php } ?></td>
            <?php for ($day = $d['start_day']; $day <= $d['end_day']; $day++) {
              $schedule = $part['schedule_by_day'][$day] ?? null; $entries = $display_checks[$field][$day] ?? array();
              $is_to = false;
              foreach (($part['taken_out_intervals'] ?? array()) as $to_interval) {
                if ($day >= intval($to_interval['from']) && (empty($to_interval['until']) || $day < intval($to_interval['until']))) { $is_to = true; break; }
              }
              $is_deactive = isset($d['deactivated_days'][$day]); $is_holiday = isset($d['holiday_days'][$day]); $cell_val = ''; $c = ''; $cell_style = $is_holiday ? 'background:#e2e3e5 !important; text-align:center;' : '';
              if (isset($part['other_version_shifts'][$day][(string)$curr_shift])) { $cell_val = '&mdash;'; $c = 'mark-na'; }
              elseif ($is_to) { $cell_val = 'TO'; $c = 'mark-to'; $cell_style = 'background:#e9ecef !important; text-align:center;'; }
              elseif ($is_deactive) { $cell_val = 'OFF'; $c = 'mark-deactive'; $cell_style = 'background:#fff3cd !important; color:#856404; font-weight:bold; font-size:6.5px; text-align:center;'; }
              elseif (isset($part['override_shifts'][$day][(string)$curr_shift])) { $cell_val = 'OVR'; $c = 'mark-ovr'; $cell_style = 'background:#eef2ff !important; text-align:center;'; }
              elseif (is_array($schedule) && !in_array((string)$curr_shift, $schedule, true)) { $cell_val = '&mdash;'; $c = 'mark-na'; }
              elseif (!empty($d['operator_off_shifts'][$day][(string)$curr_shift])) { $cell_val = 'OFF'; $c = 'mark-na'; $cell_style = 'background:#f1f5f9 !important; color:#475569; font-weight:bold; font-size:6.5px; text-align:center;'; }
              else { $value = $entries[(string)$curr_shift] ?? ((string)$curr_shift === '1' ? ($entries['__default__'] ?? '') : ''); if ($value !== '') { if ($value === 'NOK') { $c = 'mark-nok'; $cell_val = '&times;'; } elseif ($value === 'ON_PROCESS_RED_TAG') { $c = 'mark-process'; $cell_val = '&bull;'; } elseif ($value === 'N/A') { $c = 'mark-na'; $cell_val = 'N/A'; } else { $c = 'mark-ok'; $cell_val = '&radic;'; } } }
            ?><td class="day" style="<?php echo $cell_style; ?>"><span class="<?php echo $c; ?>"><?php echo $cell_val; ?></span></td><?php } ?>
          </tr>
        <?php }
      }
      ?>
      <tr class="daily-paraf">
        <td class="signature" colspan="8" style="font-weight:bold; text-align:center;">Paraf Pelaksana<br><span style="font-weight:normal; font-size:6.5px;">Nama, tanggal &amp; waktu pengisian (WIB)</span></td>
        <?php for ($day = $d['start_day']; $day <= $d['end_day']; $day++) {
          $is_deactive = isset($d['deactivated_days'][$day]);
		  $is_holiday = isset($d['holiday_days'][$day]);
          $pinfo = $d['daily_paraf'][$day] ?? null;
          $export_paraf = $pinfo ? CheckSheetParaf::forExport($pinfo['paraf_image'] ?? null) : null;
        ?>
          <td class="day" style="<?php echo $is_deactive ? 'background:#fff3cd !important; text-align:center; vertical-align:middle; padding:0;' : ($is_holiday ? 'background:#e2e3e5 !important; text-align:center; vertical-align:middle; padding:0;' : 'text-align:center; vertical-align:middle; padding:0;'); ?>">
            <?php if ($pinfo) { ?>
              <?php if ($export_paraf) { ?>
                <img class="paraf-image" src="<?php echo htmlspecialchars($export_paraf, ENT_QUOTES, 'UTF-8'); ?>" alt="Paraf" title="<?php echo htmlspecialchars($pinfo['tooltip'] ?? $pinfo['user_create']); ?>">
              <?php } ?>
              <div class="paraf-name"><?php echo htmlspecialchars($pinfo['full_name'] ?? $pinfo['user_create']); ?></div>
              <?php if (!empty($pinfo['submitted_date']) || !empty($pinfo['submitted_time'])) { ?>
                <div class="paraf-time"><?php echo htmlspecialchars($pinfo['submitted_date'] ?? ''); ?><br><?php echo htmlspecialchars($pinfo['submitted_time'] ?? ''); ?></div>
              <?php } ?>
            <?php } elseif ($is_deactive) { ?>
              <span style="font-size:6px; color:#856404; font-weight:bold;">OFF</span>
            <?php } ?>
          </td>
        <?php } ?>
      </tr>
      </tbody>
    </table>
    <table style="width:100%; margin-top:2px; border:none;">
      <tr>
        <td style="border:none; text-align:left; font-size:6.8px; padding:0;"><strong>Keterangan:</strong> (&radic;) OK &nbsp;|&nbsp; (&times;) NOK &nbsp;|&nbsp; (&bull;) On Process RTWT Mesin &nbsp;|&nbsp; N/A: Tidak berlaku &nbsp;|&nbsp; <span style="background:#eef2ff; color:#334d8f; padding:0 3px; font-weight:bold;">OVR: Override unit</span> &nbsp;|&nbsp; <span style="background:#e9ecef; color:#495057; padding:0 3px; font-weight:bold;">TO: Part Taken Out</span> &nbsp;|&nbsp; <span style="background:#f1f5f9; color:#475569; padding:0 3px; font-weight:bold;">OFF: Mesin OFF</span> &nbsp;|&nbsp; <span style="background:#fff3cd; color:#856404; padding:0 3px; font-weight:bold;">OFF (kuning): Deaktivasi Mesin</span> &nbsp;|&nbsp; <span style="background:#e2e3e5; padding:0 3px; font-weight:bold;">Holiday/Off</span> &nbsp;|&nbsp; (&mdash;) Shift tidak dijadwalkan</td>
        <td style="border:none; text-align:right; font-size:6.8px; padding:0;">CR-PR-PR-1203.00 (26 Jan 2026)<br>Halaman : 1/1</td>
      </tr>
      <tr>
        <td colspan="2" style="border:none; text-align:left; font-size:6.8px; font-style:italic; padding:1px 0 0;">* Dokumen yang sudah terisi penuh diarsip di Produksi selama 3 tahun.<?php
          // Satu baris dengan catatan arsip supaya report 16 part tetap muat satu halaman.
          if (!empty($d['machine_off_notes'])) {
            $off_items = array();
            foreach ($d['machine_off_notes'] as $on) {
              $off_items[] = date('d/m', strtotime($on['date'])) . ' S' . htmlspecialchars($on['shift']) . ' - ' . htmlspecialchars($on['note']) . ' (' . htmlspecialchars($on['user_create']) . ')';
            }
            echo ' &nbsp;|&nbsp; <span style="font-style:normal;"><b>Catatan Mesin OFF:</b> ' . implode('; ', $off_items) . '</span>';
          } ?></td>
      </tr>
    </table>
    <?php if (!empty($d['deactivation_records'])) { ?>
    <div style="margin-top: 2px; padding: 2px 4px; background: #fff3cd; border: 1px solid #ffeeba; border-radius: 3px; font-size: 6.8px;">
      <strong style="color: #856404;"><i class="fa fa-info-circle"></i> Catatan Deaktivasi Mesin pada Periode Ini:</strong>
      <ul style="margin: 1px 0 0 12px; padding: 0;">
      <?php foreach ($d['deactivation_records'] as $dr) { ?>
        <li>
          Periode: <strong><?php echo date('d/m/Y H:i', strtotime($dr['started_at'])); ?></strong> s/d <strong><?php echo !empty($dr['ended_at']) ? date('d/m/Y H:i', strtotime($dr['ended_at'])) : 'Sekarang (Masih Deaktivasi)'; ?></strong>
          &mdash; Alasan: <strong><?php echo htmlspecialchars($dr['reason']); ?></strong>
          <?php if (!empty($dr['notes'])) { echo ' (<em>' . htmlspecialchars($dr['notes']) . '</em>)'; } ?>
          &mdash; Oleh: <strong><?php echo htmlspecialchars($dr['action_by_username']); ?></strong>
        </li>
      <?php } ?>
      </ul>
    </div>
    <?php } ?>
    <div style="text-align:center; margin-top:2px;">
      <?php if (!empty($d['all_approved'])) { ?><span style="border:1.5px solid #198754; color:#198754; font-weight:bold; font-size:8.5px; padding:0px 10px; display:inline-block; border-radius:3px; letter-spacing:1px;">APPROVED</span><?php } else { ?><span style="border:1.5px solid #d9534f; color:#d9534f; font-weight:bold; font-size:8.5px; padding:0px 10px; display:inline-block; border-radius:3px; letter-spacing:1px;">MENUNGGU APPROVAL</span><?php } ?>
    </div>
  </div>
  <?php if (!$hide_interactive_actions) { ?>
  <div class="mt-3 d-print-none">
    <a class="btn btn-secondary" href="<?php print_link($d['machine_key'] . '/period_report'); ?>"><i class="fa fa-arrow-left"></i> Ganti Periode</a>
    <a class="btn btn-danger" target="_blank" href="<?php print_link($this->set_current_page_link(array('format' => 'pdf'))); ?>"><i class="fa fa-file-pdf-o"></i> Export PDF</a>
    <a class="btn btn-success" target="_blank" href="<?php print_link($this->set_current_page_link(array('format' => 'excel'))); ?>"><i class="fa fa-file-excel-o"></i> Export Excel</a>
  </div>

  <div class="modal fade" id="signature-password-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Konfirmasi Tanda Tangan Digital</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
      <div class="modal-body">
        <p class="small text-muted">Masukkan password akun Anda. Tanda tangan akan mengikat identitas akun dan isi dokumen periode ini.</p>
        <label for="signature-account-password">Password akun</label>
        <input id="signature-account-password" type="password" class="form-control" autocomplete="current-password" maxlength="255">
        <div id="signature-password-error" class="text-danger small mt-2" style="display:none"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button><button type="button" id="signature-password-confirm" class="btn btn-primary">Tandatangani</button></div>
    </div></div>
  </div>

  <script nonce="<?php echo SecurityHeaders::nonce(); ?>">
  document.addEventListener('DOMContentLoaded', function() {
    var pendingSignButton = null;
    var pendingRoleType = null;
    var signButtons = document.querySelectorAll('.btn-sign-digital');
    signButtons.forEach(function(btn) {
      btn.addEventListener('click', function(e) {
        e.preventDefault();
        pendingSignButton = this;
        pendingRoleType = this.getAttribute('data-role');
        document.getElementById('signature-account-password').value = '';
        document.getElementById('signature-password-error').style.display = 'none';
        $('#signature-password-modal').modal('show');
        setTimeout(function(){ document.getElementById('signature-account-password').focus(); }, 300);
      });
    });

    document.getElementById('signature-password-confirm').addEventListener('click', function() {
        var btn = pendingSignButton;
        var roleType = pendingRoleType;
        var password = document.getElementById('signature-account-password').value;
        var errorBox = document.getElementById('signature-password-error');
        if (!btn || !roleType || !password) { errorBox.textContent = 'Password wajib diisi.'; errorBox.style.display = 'block'; return; }
        $('#signature-password-modal').modal('hide');
        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Memproses...';

        var formData = new FormData();
        formData.append('mesin', '<?php echo $d["mesin_id"] ?? 0; ?>');
        formData.append('year', '<?php echo $d["year"] ?? 0; ?>');
        formData.append('month', '<?php echo $d["month"] ?? 0; ?>');
        formData.append('period', '<?php echo $d["period"] ?? 0; ?>');
        formData.append('role_type', roleType);
        formData.append('password', password);
        formData.append('csrf_token', <?php echo json_encode(Csrf::$token); ?>);

        fetch('<?php print_link($d["machine_key"] . "/sign_period?csrf_token=" . urlencode(Csrf::$token)); ?>', {
          method: 'POST',
          body: formData
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
          if (data.success) {
            alert(data.message);
            window.location.reload();
          } else {
            alert('Gagal menandatangani: ' + (data.message || 'Terjadi kesalahan.'));
            btn.disabled = false;
            btn.innerHTML = (roleType === 'operator' ? '<i class="fa fa-pencil"></i> TTD Digital' : '<i class="fa fa-check"></i> TTD SPV');
          }
        })
        .catch(function(err) {
          alert('Terjadi kesalahan koneksi saat menandatangani.');
          btn.disabled = false;
          btn.innerHTML = (roleType === 'operator' ? '<i class="fa fa-pencil"></i> TTD Digital' : '<i class="fa fa-check"></i> TTD SPV');
        });
        document.getElementById('signature-account-password').value = '';
    });

    var cancelButtons = document.querySelectorAll('.btn-cancel-signature');
    cancelButtons.forEach(function(btn) {
      btn.addEventListener('click', function(e) {
        e.preventDefault();
        var roleType = this.getAttribute('data-role');
        var roleTitle = roleType === 'operator' ? 'Operator Produksi' : 'Supervisor';
        var reason = prompt('Masukkan alasan pembatalan TTD ' + roleTitle + ':');
        if (reason === null) {
          return;
        }
        reason = reason.trim();
        if (!reason) {
          alert('Alasan pembatalan wajib diisi.');
          return;
        }
        if (reason.length > 500) {
          alert('Alasan pembatalan maksimal 500 karakter.');
          return;
        }
        if (!confirm('Batalkan TTD ' + roleTitle + '? Aktivitas ini akan dicatat di audit trail.')) {
          return;
        }

        btn.disabled = true;
        var originalHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Memproses...';

        var formData = new FormData();
        formData.append('mesin', '<?php echo $d["mesin_id"] ?? 0; ?>');
        formData.append('year', '<?php echo $d["year"] ?? 0; ?>');
        formData.append('month', '<?php echo $d["month"] ?? 0; ?>');
        formData.append('period', '<?php echo $d["period"] ?? 0; ?>');
        formData.append('role_type', roleType);
        formData.append('reason', reason);
        formData.append('csrf_token', <?php echo json_encode(Csrf::$token); ?>);

        fetch('<?php print_link($d["machine_key"] . "/cancel_period_signature?csrf_token=" . urlencode(Csrf::$token)); ?>', {
          method: 'POST',
          body: formData
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
          if (data.success) {
            alert(data.message);
            window.location.reload();
            return;
          }
          throw new Error(data.message || 'Terjadi kesalahan.');
        })
        .catch(function(err) {
          alert('Gagal membatalkan TTD: ' + err.message);
          btn.disabled = false;
          btn.innerHTML = originalHtml;
        });
      });
    });
  });
  </script>
  <?php } ?>
<?php } ?></div></section>
