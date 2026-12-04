<div class="container py-5">
	<div class="row justify-content-center">
		<div class="col-md-7 col-lg-5">
			<div class="card text-center">
				<div class="card-body p-4 p-md-5">
					<span class="badge badge-danger px-3 py-2 mb-3" style="font-size: 0.85rem;">Error 404</span>
					<h3 class="font-weight-bold mb-2">Halaman Tidak Ditemukan</h3>
					<p class="text-muted small mb-4">Halaman yang Anda tuju tidak tersedia atau tautannya telah berubah.</p>
					<?php if (DEVELOPMENT_MODE && !empty($this->view_data)) { ?>
						<div class="text-muted small mb-4"><code><?php echo htmlspecialchars((string)$this->view_data, ENT_QUOTES, 'UTF-8'); ?></code></div>
					<?php } ?>
					<a href="<?php print_link(HOME_PAGE); ?>" class="btn btn-primary px-4"><i class="fa fa-home mr-1"></i> Kembali ke Beranda</a>
				</div>
			</div>
		</div>
	</div>
</div>
