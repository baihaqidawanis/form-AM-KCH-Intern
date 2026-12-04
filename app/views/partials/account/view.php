<?php
$data = $this->view_data ?: array();
$model = new SharedController; $role_label = $data['user_role_id'] ?? '-';
foreach ($model->users_user_role_id_option_list() as $option) { if (($option['value'] ?? null) == ($data['user_role_id'] ?? null)) { $role_label = $option['label']; break; } }
$status = $data['account_status'] ?? '-'; $status_class = strtolower($status) === 'active' ? 'success' : (in_array(strtolower($status), array('pending','pending_activation')) ? 'warning' : 'secondary');
?>
<section class="page">
  <div class="container">
    <div class="ak-page-head mb-3">
      <h4 class="record-title m-0 font-weight-bold">My Account</h4>
      <small class="text-muted">Informasi profil, paraf digital, dan keamanan akun Anda</small>
    </div>
    <?php $this::display_page_errors(); ?>
    <div class="card">
      <div class="card-body p-3 p-md-4">
        <div class="account-profile-banner rounded d-flex flex-wrap align-items-center justify-content-between text-white px-4 py-3 mb-4" style="gap: 14px;">
          <div class="d-flex align-items-center" style="gap: 14px;">
            <div class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 52px; height: 52px; background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.35); flex: 0 0 auto;">
              <i class="fa fa-user" style="font-size: 24px;"></i>
            </div>
            <div>
              <h5 class="mb-0 font-weight-bold text-white"><?php echo htmlspecialchars($data['nama'] ?? ($data['username'] ?? '-')); ?></h5>
              <div class="small" style="opacity: 0.9;">NIK: <?php echo htmlspecialchars($data['username'] ?? '-'); ?><?php if (!empty($data['area'])) { ?> &middot; <?php echo htmlspecialchars($data['area']); ?><?php } ?></div>
            </div>
          </div>
          <div class="d-flex align-items-center" style="gap: 8px;">
            <span class="badge px-3 py-2" style="background: rgba(255,255,255,0.2); color: #FFF; border: 1px solid rgba(255,255,255,0.35);"><?php echo htmlspecialchars($role_label); ?></span>
          </div>
        </div>
        <div class="row">
          <div class="col-md-3 mb-3 mb-md-0">
            <div class="nav nav-pills flex-column">
              <a class="nav-link active" data-toggle="tab" href="#account-detail">Account Detail</a>
              <a class="nav-link" data-toggle="tab" href="#account-paraf"><i class="fa fa-pencil-square-o mr-1"></i> Paraf Digital</a>
              <a class="nav-link" data-toggle="tab" href="#account-edit">Edit Account</a>
              <a class="nav-link" data-toggle="tab" href="#account-password">Ganti Password</a>
            </div>
          </div>
          <div class="col-md-9">
            <div class="tab-content">
              <div class="tab-pane fade show active" id="account-detail">
                <table class="table table-striped">
                  <tr><th>Nama</th><td><?php echo htmlspecialchars($data['nama'] ?? '-'); ?></td></tr>
                  <tr><th>NIK</th><td><?php echo htmlspecialchars($data['username'] ?? '-'); ?></td></tr>
                  <tr><th>Area</th><td><?php echo htmlspecialchars($data['area'] ?? '-'); ?></td></tr>
                  <tr><th>Status</th><td><span class="badge badge-<?php echo $status_class; ?>"><?php echo htmlspecialchars($status); ?></span></td></tr>
                  <tr><th>Role</th><td><?php echo htmlspecialchars($role_label); ?></td></tr>
                  <tr><th>Paraf Digital</th><td><?php if (!empty($data['paraf_image'])) { ?><img src="<?php echo htmlspecialchars($data['paraf_image'], ENT_QUOTES, 'UTF-8'); ?>" class="rounded bg-white border p-1 ak-paraf-paper" style="height:36px;object-fit:contain" alt="Paraf Digital"><?php } else { ?><span class="badge badge-light border px-2 py-1"><?php echo htmlspecialchars($data['user_initials'] ?: 'Belum diatur'); ?></span><?php } ?></td></tr>
                </table>
              </div>
              <div class="tab-pane fade" id="account-paraf"><?php $this->render_page('account/paraf'); ?></div>
              <div class="tab-pane fade" id="account-edit"><?php $this->render_page('account/edit'); ?></div>
              <div class="tab-pane fade" id="account-password"><?php $this->render_page('account/change_password'); ?></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
