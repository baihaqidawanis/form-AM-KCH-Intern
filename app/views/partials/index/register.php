<?php
$page_element_id = "add-page-" . random_str();
$current_page = $this->set_current_page_link();
$csrf_token = Csrf::$token;
$show_header = $this->show_header;
$view_title = $this->view_title;
$redirect_to = $this->redirect_to;
?>
<section class="page py-4" id="<?php echo $page_element_id; ?>" data-page-type="add" data-display-type="" data-page-url="<?php print_link($current_page); ?>">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6 comp-grid">
                <div class="card border-0 shadow-sm" style="border-radius: 18px;">
                    <div class="card-body p-4 p-md-5 page-content">
                        <div class="mb-4">
                            <span class="badge badge-success mb-2 px-3 py-1" style="font-size: 0.74rem;">Kalbe Consumer Health &bull; Site Pulogadung</span>
                            <h3 class="font-weight-bold mb-1" style="letter-spacing: -0.025em;">Pendaftaran Akun Baru</h3>
                            <p class="text-muted small mb-0">Lengkapi data di bawah untuk mendaftarkan akun Operator Autonomous Maintenance.</p>
                        </div>

                        <?php $this::display_page_errors(); ?>

                        <form id="users-userregister-form" role="form" novalidate enctype="multipart/form-data" class="form page-form needs-validation" action="<?php print_link("index/register?csrf_token=$csrf_token") ?>" method="post"><?php Html::csrf_token(); ?>
                            <div class="form-group mb-3">
                                <label class="small font-weight-bold mb-1" for="ctrl-nama">Nama Lengkap <span class="text-danger">*</span></label>
                                <input id="ctrl-nama" value="<?php echo $this->set_field_value('nama', ""); ?>" type="text" placeholder="Masukkan nama lengkap Anda" required="" name="nama" class="form-control" />
                            </div>

                            <div class="form-group mb-3">
                                <label class="small font-weight-bold mb-1" for="ctrl-username">NIK Karyawan <span class="text-danger">*</span></label>
                                <input id="ctrl-username" value="<?php echo $this->set_field_value('username', ""); ?>" type="text" placeholder="Contoh: K00001043 (maks 11 karakter)" pattern="[A-Za-z0-9]{1,11}" maxlength="11" required="" name="username" data-url="api/json/users_username_value_exist/" data-loading-msg="Memeriksa ketersediaan ..." data-available-msg="NIK tersedia" data-unavailable-msg="NIK sudah terdaftar" class="form-control ctrl-check-duplicate" />
                                <small class="form-text text-muted">NIK (Nomor Induk Karyawan): huruf dan/atau angka, maksimal 11 karakter.</small>
                                <div class="check-status small mt-1"></div>
                            </div>

                            <div class="form-group mb-3">
                                <label class="small font-weight-bold mb-1" for="ctrl-area">Area Kerja <span class="text-danger">*</span></label>
                                <select required id="ctrl-area" name="area" class="custom-select">
                                    <option value="" disabled selected>Pilih area penugasan ...</option>
                                    <?php foreach (array('Compounding', 'Filling', 'Kemas', 'Wrapping dan Pack Cartoning', 'Semua Area') as $area_option) {
                                        $selected = $this->set_field_selected('area', $area_option, "");
                                    ?>
                                        <option <?php echo $selected; ?> value="<?php echo $area_option; ?>"><?php echo $area_option; ?></option>
                                    <?php } ?>
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label class="small font-weight-bold mb-1" for="ctrl-password">Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input id="ctrl-password" value="<?php echo $this->set_field_value('password', ""); ?>" type="password" placeholder="Buat password" required="" minlength="8" name="password" class="form-control password password-strength" />
                                    <div class="input-group-append cursor-pointer btn-toggle-password" title="Lihat / Sembunyikan Password">
                                        <span class="input-group-text"><i class="fa fa-eye"></i></span>
                                    </div>
                                </div>
                                <div class="password-strength-msg mt-2">
                                    <small class="font-weight-bold mr-1">Syarat:</small>
                                    <small class="length chip">Min. 8 karakter</small>
                                    <small class="lower chip">Huruf kecil</small>
                                    <small class="caps chip">Huruf besar</small>
                                    <small class="number chip">Angka</small>
                                    <small class="special chip">Simbol</small>
                                </div>
                                <?php
                                $page_errors = $this->view->page_error ?? [];
                                foreach ((array)$page_errors as $err) {
                                    if (stripos($err, 'password') !== false || stripos($err, 'karakter') !== false || stripos($err, 'huruf') !== false) { ?>
                                        <div class="alert alert-danger py-1 px-2 mt-2 mb-0" style="font-size:0.84rem;">
                                            <i class="fa fa-exclamation-circle"></i> <?php echo htmlspecialchars($err); ?>
                                        </div>
                                <?php }
                                } ?>
                            </div>

                            <div class="form-group mb-4">
                                <label class="small font-weight-bold mb-1" for="ctrl-password-confirm">Konfirmasi Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input id="ctrl-password-confirm" data-match="#ctrl-password" class="form-control password-confirm" type="password" name="confirm_password" required placeholder="Ulangi password" />
                                    <div class="input-group-append cursor-pointer btn-toggle-password" title="Lihat / Sembunyikan Password">
                                        <span class="input-group-text"><i class="fa fa-eye"></i></span>
                                    </div>
                                    <div class="invalid-feedback">Konfirmasi password tidak cocok</div>
                                </div>
                            </div>

                            <!-- Role tidak dipilih atau dikirim dari browser. Backend selalu
                                 menetapkan akun registrasi sebagai Operator Produksi (role_id 5). -->
                            <div class="form-group mb-3">
                                <button class="btn btn-primary btn-block py-2 font-weight-bold" type="submit">
                                    Daftar Akun <i class="fa fa-arrow-right ml-1"></i>
                                </button>
                            </div>

                            <?php if ($show_header == true) { ?>
                                <div class="text-center pt-3 border-top small">
                                    <span class="text-muted">Sudah memiliki akun?</span>
                                    <a class="font-weight-bold ml-1" href="<?php print_link('') ?>">Masuk ke Akun <i class="fa fa-angle-right"></i></a>
                                </div>
                            <?php } ?>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
