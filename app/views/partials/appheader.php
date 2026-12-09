<?php
$header_avatar = null;
$header_pict = get_active_user('pict');
if (!empty($header_pict)) {
    $header_pict = ltrim(str_replace('\\', '/', $header_pict), '/');
    if (preg_match('#^uploads/(files|photos)/[^/]+\.(jpe?g|png|webp)$#i', $header_pict)) {
        $header_file = realpath(ROOT . $header_pict); $header_root = realpath(ROOT . 'uploads');
        if ($header_file && $header_root && strpos($header_file, $header_root . DIRECTORY_SEPARATOR) === 0 && is_file($header_file)) { $header_avatar = get_link($header_pict); }
    }
}
?>
<div id="topbar" class="navbar navbar-expand-md fixed-top navbar-dark bg-primary">
    <div class="container-fluid">
        <?php 
        if(user_login_status() == true ){ 
        ?>
        <button type="button" id="sidebarCollapse" class="btn btn-kalbe-hamburger mr-2" title="Buka / Tutup Menu Samping" aria-label="Buka atau tutup menu samping">
            <svg class="ak-sidebar-toggle-ico" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="4" width="18" height="16" rx="2.5"></rect>
                <line x1="9" y1="4" x2="9" y2="20"></line>
            </svg>
        </button>
        <?php 
        } 
        ?>
        <?php
        $brand_main = SITE_NAME;
        $brand_sub = '';
        if (stripos(SITE_NAME, ' Site ') !== false) {
            $brand_parts = explode(' Site ', SITE_NAME, 2);
            $brand_main = trim($brand_parts[0]);
            $brand_sub = 'Site ' . trim($brand_parts[1]);
        }
        ?>
        <a class="navbar-brand" href="<?php print_link(HOME_PAGE) ?>" title="<?php echo htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8'); ?>">
            <?php $logo_ver = @filemtime(ROOT . SITE_LOGO) ?: '1'; ?>
            <img class="img-responsive" src="<?php print_link(SITE_LOGO . '?v=' . $logo_ver); ?>" alt="Kalbe" />
            <span class="ak-brand-stack">
                <span class="ak-brand-name"><?php echo htmlspecialchars($brand_main, ENT_QUOTES, 'UTF-8'); ?></span>
                <?php if ($brand_sub !== '') { ?><span class="ak-brand-sub"><?php echo htmlspecialchars($brand_sub, ENT_QUOTES, 'UTF-8'); ?></span><?php } ?>
            </span>
        </a>
        <div class="d-flex align-items-center ml-auto" style="gap: 8px;">
            <button type="button" id="akThemeToggle" class="ak-theme-toggle" title="Ubah ke Mode Gelap" aria-label="Ubah tema tampilan" aria-pressed="false">
                <i class="fa fa-moon-o" aria-hidden="true"></i>
            </button>
            <?php 
            if(user_login_status() == true ){ 
            ?>
            <button type="button" class="navbar-toggler" data-toggle="collapse" data-target=".navbar-responsive-collapse">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="navbar-collapse collapse navbar-responsive-collapse flex-grow-0">
                <ul class="navbar-nav ml-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" data-toggle="dropdown">
                            <span class="avatar-icon"><?php if ($header_avatar) { ?><img src="<?php echo htmlspecialchars($header_avatar, ENT_QUOTES, 'UTF-8'); ?>" alt="" style="width:24px;height:24px;border-radius:50%;object-fit:cover"><?php } else { ?><i class="fa fa-user"></i><?php } ?></span>
                            <span><?php echo ucwords(get_active_user('nama', USER_NAME)); ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-right">
                            <a class="dropdown-item" href="<?php print_link('account') ?>"><i class="fa fa-user"></i> My Account</a>
                            <a data-csrf-action="post" class="dropdown-item" href="<?php print_link('index/logout?csrf_token=' . Csrf::$token) ?>"><i class="fa fa-sign-out"></i> Logout</a>
                        </ul>
                    </li>
                </ul>
            </div>
            <?php 
            } 
            ?>
        </div>
    </div>
</div>
<?php 
if(user_login_status() == true ){ 
?>
<nav id="sidebar">
    <div class="sidebar-menu-wrapper pt-3">
        <?php Html :: render_menu(Menu :: $navbarsideleft  , "nav navbar-nav w-100 flex-column align-self-start"  , "collapse"); ?>
    </div>
</nav>
<?php 
} 
?>
