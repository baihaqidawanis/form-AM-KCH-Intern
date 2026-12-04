<div class="container py-5">
	<div class="row justify-content-center">
		<div class="col-md-7 col-lg-5">
			<div class="card shadow-sm border-0" style="border-radius: 18px;">
				<div class="card-body p-4 p-md-5">
					<div class="mb-4">
						<span class="badge badge-success mb-2 px-3 py-1" style="font-size: 0.74rem;"><i class="fa fa-key mr-1"></i> Pemulihan Akses</span>
						<h3 class="font-weight-bold mb-1" style="letter-spacing: -0.025em;">Lupa Password</h3>
						<p class="text-muted small mb-0">
							Masukkan NIK dan password baru Anda. Setelah disimpan, hubungi Administrator untuk mengaktifkan kembali akun.
						</p>
					</div>
					<?php $this::display_page_errors(); ?>
					<form method="post" action="<?php print_link("passwordmanager/postresetlink?csrf_token=" . Csrf::$token); ?>"><?php Html::csrf_token(); ?>
						<input type="hidden" name="csrf_token" value="<?php echo Csrf::$token; ?>" />
						<div class="form-group mb-3">
							<label class="small font-weight-bold mb-1" for="ctrl-nik">NIK Karyawan <span class="text-danger">*</span></label>
							<div class="input-group">
								<div class="input-group-prepend">
									<span class="input-group-text"><i class="fa fa-user"></i></span>
								</div>
								<input value="<?php echo htmlspecialchars(get_form_field_value('nik')); ?>" placeholder="Contoh: K00001043" required id="ctrl-nik" class="form-control" name="nik" type="text" />
							</div>
						</div>
						<div class="form-group mb-3">
							<label class="small font-weight-bold mb-1" for="reset-password">Password Baru <span class="text-danger">*</span></label>
							<div class="input-group">
								<input id="reset-password" name="password" type="password" class="form-control" placeholder="Minimal 8 karakter" required minlength="8" autocomplete="new-password">
								<div class="input-group-append cursor-pointer btn-toggle-password" title="Lihat / Sembunyikan Password">
									<span class="input-group-text"><i class="fa fa-eye"></i></span>
								</div>
							</div>
						</div>
						<div class="form-group mb-4">
							<label class="small font-weight-bold mb-1" for="reset-confirmation">Konfirmasi Password Baru <span class="text-danger">*</span></label>
							<div class="input-group">
								<input id="reset-confirmation" name="confirm_password" type="password" class="form-control" placeholder="Ulangi password baru" required minlength="8" autocomplete="new-password">
								<div class="input-group-append cursor-pointer btn-toggle-password" title="Lihat / Sembunyikan Password">
									<span class="input-group-text"><i class="fa fa-eye"></i></span>
								</div>
							</div>
						</div>
						<div class="mb-3">
							<button class="btn btn-primary btn-block py-2 font-weight-bold" type="submit">
								Simpan Password Baru <i class="fa fa-arrow-right ml-1"></i>
							</button>
						</div>
					</form>
					<div class="alert alert-info mt-3 mb-0 text-left py-2 px-3" style="font-size: 0.82rem;">
						<i class="fa fa-info-circle mr-1"></i> <strong>Catatan:</strong> Setelah password baru disimpan, akun akan masuk antrean aktivasi oleh Administrator untuk diverifikasi.
					</div>
					<div class="text-center mt-3 pt-2 border-top">
						<a href="<?php print_link('index'); ?>" class="small font-weight-bold"><i class="fa fa-arrow-left mr-1"></i> Kembali ke Halaman Login</a>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
