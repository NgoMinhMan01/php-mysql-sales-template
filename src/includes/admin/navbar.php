<?php
$wmsHasShell = true;
$role = $_SESSION['wms_user']['role'] ?? '';
$fullName = $_SESSION['wms_user']['full_name'] ?? 'Người dùng';
$roleText = function_exists('wms_role_label') ? wms_role_label($role) : $role;
$uri  = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$isDash = ($uri === '/admin' || $uri === '/admin/' || $uri === '/admin/index.php');
$navActive = fn(string $prefix) => str_starts_with($uri, $prefix) ? ' active' : '';
?>
<div class="wms-shell">
    <div class="wms-backdrop" id="wmsBackdrop" onclick="toggleWmsSidebar()"></div>
    <aside class="wms-sidebar" id="wmsSidebar">
        <a href="/admin/" class="wms-brand">
            <div class="wms-brand-icon"><i class="bi bi-box-seam-fill"></i></div>
            <div>
                <div class="fw-bold lh-sm">Quản lý kho hàng</div>
                <small style="font-size:0.72rem;color:#94a3b8;">Hệ thống điều phối kho</small>
            </div>
        </a>

        <div class="pb-4">
            <div class="wms-nav-group">Tổng quan</div>
            <a class="wms-nav-link<?= $isDash ? ' active' : '' ?>" href="/admin/">
                <i class="bi bi-speedometer2"></i><span>Bảng điều khiển</span>
            </a>
            <a class="wms-nav-link<?= $navActive('/admin/reports') ?>" href="/admin/reports/">
                <i class="bi bi-bar-chart-line"></i><span>Báo cáo nhập - xuất - tồn</span>
            </a>

            <div class="wms-nav-group">Hàng hóa &amp; Đối tác</div>
            <a class="wms-nav-link<?= $navActive('/admin/products') ?>" href="/admin/products/">
                <i class="bi bi-box"></i><span>Sản phẩm</span>
            </a>
            <a class="wms-nav-link<?= $navActive('/admin/categories') ?>" href="/admin/categories/">
                <i class="bi bi-tags"></i><span>Danh mục</span>
            </a>
            <a class="wms-nav-link<?= $navActive('/admin/suppliers') ?>" href="/admin/suppliers/">
                <i class="bi bi-truck"></i><span>Nhà cung cấp</span>
            </a>
            <a class="wms-nav-link<?= $navActive('/admin/customers') ?>" href="/admin/customers/">
                <i class="bi bi-people"></i><span>Khách hàng</span>
            </a>

            <div class="wms-nav-group">Nghiệp vụ kho</div>
            <a class="wms-nav-link<?= $navActive('/admin/warehouses') ?>" href="/admin/warehouses/">
                <i class="bi bi-building"></i><span>Kho &amp; Vị trí lưu trữ</span>
            </a>
            <a class="wms-nav-link<?= $navActive('/admin/receipts') ?>" href="/admin/receipts/">
                <i class="bi bi-box-arrow-in-down"></i><span>Phiếu nhập kho</span>
            </a>
            <a class="wms-nav-link<?= $navActive('/admin/issues') ?>" href="/admin/issues/">
                <i class="bi bi-box-arrow-up"></i><span>Phiếu xuất kho</span>
            </a>
            <a class="wms-nav-link<?= $navActive('/admin/inventory') ?>" href="/admin/inventory/">
                <i class="bi bi-clipboard-data"></i><span>Theo dõi tồn kho</span>
            </a>
            <a class="wms-nav-link<?= $navActive('/admin/stocktakes') ?>" href="/admin/stocktakes/">
                <i class="bi bi-clipboard-check"></i><span>Kiểm kê kho</span>
            </a>

            <?php if (in_array($role, ['ADMIN', 'MANAGER'], true)): ?>
            <div class="wms-nav-group">Quản trị hệ thống</div>
            <a class="wms-nav-link<?= $navActive('/admin/logs') ?>" href="/admin/logs/">
                <i class="bi bi-clock-history"></i><span>Nhật ký hoạt động</span>
            </a>
            <?php endif; ?>
            <?php if ($role === 'ADMIN'): ?>
            <a class="wms-nav-link<?= $navActive('/admin/users') ?>" href="/admin/users/">
                <i class="bi bi-shield-lock"></i><span>Người dùng &amp; Phân quyền</span>
            </a>
            <?php endif; ?>
        </div>
    </aside>

    <div class="wms-wrapper">
        <header class="wms-topbar">
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-light btn-sm d-lg-none" onclick="toggleWmsSidebar()" aria-label="Mở trình đơn">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <div class="fw-semibold text-dark"><?= htmlspecialchars($pageTitle ?? 'Quản lý kho hàng', ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="small text-muted d-none d-sm-block" style="font-size:0.75rem;">Đồ án Phát triển ứng dụng Web với mã nguồn mở</div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                <a href="/admin/receipts/create.php" class="btn btn-sm btn-outline-primary d-none d-md-inline-flex align-items-center gap-1">
                    <i class="bi bi-plus-circle"></i><span>Nhập kho</span>
                </a>
                <a href="/admin/issues/create.php" class="btn btn-sm btn-outline-warning text-dark d-none d-md-inline-flex align-items-center gap-1">
                    <i class="bi bi-dash-circle"></i><span>Xuất kho</span>
                </a>
                <div class="vr d-none d-md-block mx-1"></div>
                <div class="text-end lh-sm">
                    <div class="small fw-semibold text-dark"><?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?></div>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size:0.7rem;"><?= htmlspecialchars($roleText, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <a href="/admin/logout.php" class="btn btn-sm btn-outline-danger ms-1" title="Đăng xuất">
                    <i class="bi bi-box-arrow-right"></i><span class="d-none d-sm-inline ms-1">Thoát</span>
                </a>
            </div>
        </header>
        <main class="wms-main">