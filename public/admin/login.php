<?php
require_once '/var/www/src/helpers/wms.php';

if (wms_user()) {
    header('Location: /admin/');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT user_id, username, password, full_name, email, role FROM users WHERE username = ?");
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user && password_verify($password, $user['password'])) {
        unset($user['password']);
        $_SESSION['wms_user'] = $user;
        wms_log($conn, 'LOGIN', 'users', (int) $user['user_id']);
        header('Location: /admin/');
        exit;
    }
    $error = 'Sai tên đăng nhập hoặc mật khẩu.';
}

$pageTitle = 'Đăng nhập';
require_once '/var/www/src/includes/admin/header.php';
?>
<div class="min-vh-100 d-flex align-items-center justify-content-center p-3" style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);">
    <div class="card border-0 shadow-lg overflow-hidden" style="max-width: 440px; width: 100%; border-radius: 16px;">
        <div class="p-4 p-md-5 bg-white">
            <div class="text-center mb-4">
                <div class="mx-auto mb-3 d-flex align-items-center justify-content-center text-white" style="width:56px;height:56px;border-radius:14px;background:linear-gradient(135deg,#2563eb,#3b82f6);font-size:1.6rem;">
                    <i class="bi bi-box-seam-fill"></i>
                </div>
                <h1 class="h4 fw-bold mb-1">Hệ thống quản lý kho hàng</h1>
                <p class="text-muted small mb-0">Đăng nhập để tiếp tục quản lý nhập – xuất – tồn</p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger py-2 small d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill"></i><span><?= h($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Tên đăng nhập</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                        <input type="text" id="loginUser" name="username" class="form-control" placeholder="Nhập tên đăng nhập" required autofocus>
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label small fw-semibold">Mật khẩu</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                        <input type="password" id="loginPass" name="password" class="form-control" placeholder="Nhập mật khẩu" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Đăng nhập hệ thống
                </button>
            </form>

            <hr class="my-4">
            <div class="small text-muted text-center mb-2">Điền nhanh tài khoản thử nghiệm:</div>
            <div class="d-flex gap-2 justify-content-center flex-wrap">
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="fillLogin('admin','admin123')">Quản trị viên</button>
                <button type="button" class="btn btn-sm btn-outline-success" onclick="fillLogin('manager','123456')">Quản lý kho</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillLogin('staff','123456')">Nhân viên</button>
            </div>
        </div>
        <div class="bg-light text-center py-2 px-3 small text-muted border-top">
            Ngô Minh Mẫn (110123137) — Đồ án Phát triển ứng dụng Web
        </div>
    </div>
</div>
<script>
function fillLogin(u, p) {
    document.getElementById('loginUser').value = u;
    document.getElementById('loginPass').value = p;
}
</script>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>