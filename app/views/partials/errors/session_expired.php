<?php
$is_guest = !user_login_status();
$return_page = preg_match('/^[a-z0-9_]+$/', (string) Router::$page_name) ? Router::$page_name : HOME_PAGE;
?>
<div class="container py-5">
	<div class="row justify-content-center">
		<div class="col-md-7 col-lg-5">
			<div class="card text-center">
				<div class="card-body p-4 p-md-5">
					<h3 class="font-weight-bold mb-2"><?php echo $is_guest ? 'Sesi Anda Sudah Berakhir' : 'Halaman Sudah Kedaluwarsa'; ?></h3>
					<p class="text-muted small mb-4">
						Data yang baru saja dikirim <strong>belum tersimpan</strong> karena halaman terlalu lama terbuka atau sesi login berganti.
						<?php echo $is_guest ? 'Silakan masuk kembali, lalu ulangi pengisian.' : 'Buka ulang halamannya, lalu ulangi pengisian.'; ?>
					</p>
					<a href="<?php print_link($is_guest && $return_page !== 'passwordmanager' ? '' : $return_page); ?>" class="btn btn-primary px-4">
						<i class="fa fa-refresh mr-1"></i> <?php echo $is_guest && $return_page !== 'passwordmanager' ? 'Masuk Kembali' : 'Buka Ulang Halaman'; ?>
					</a>
				</div>
			</div>
		</div>
	</div>
</div>
