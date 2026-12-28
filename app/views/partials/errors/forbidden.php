<div class="container py-5">
	<div class="row justify-content-center">
		<div class="col-md-7 col-lg-5">
			<div class="card text-center">
				<div class="card-body p-4 p-md-5">
					<span class="badge badge-danger px-3 py-2 mb-3" style="font-size: 0.85rem;">Error 403</span>
					<h3 class="font-weight-bold mb-2">Akses Ditolak</h3>
					<?php
					$forbidden_area = '';
					if (user_login_status() && in_array(intval(get_active_user('user_role_id')), array(4, 5), true)) {
						$forbidden_area = ACL::display_area(get_active_user('area'));
					}
					?>
					<?php if ($forbidden_area !== '' && strtolower($forbidden_area) !== 'semua area') { ?>
						<p class="small mb-2">Area penugasan akun Anda: <strong><?php echo htmlspecialchars($forbidden_area, ENT_QUOTES, 'UTF-8'); ?></strong>. Halaman mesin di luar area tersebut tidak dapat diakses.</p>
					<?php } ?>
					<p class="text-muted small mb-4">Anda tidak memiliki izin untuk membuka halaman ini. Hubungi Administrator sistem jika Anda memerlukan akses.</p>
					<a href="<?php print_link(HOME_PAGE); ?>" class="btn btn-primary px-4"><i class="fa fa-home mr-1"></i> Kembali ke Beranda</a>
				</div>
			</div>
		</div>
	</div>
</div>
