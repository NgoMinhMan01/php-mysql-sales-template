<?php
require_once '/var/www/src/helpers/wms.php';
$me = wms_require_login(['ADMIN']);
$msg = ''; $err = '';

$roles = [
    'STAFF'   => 'Nhân viên',
    'MANAGER' => 'Quản lý kho',
    'ADMIN'   => 'Quản trị viên',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'create';
    try {
        if ($action === 'create') {
            $u = trim($_POST['username'] ?? '');
            $p = $_POST['password'] ?? '';
            $f = trim($_POST['full_name'] ?? '');
            $e = trim($_POST['email'] ?? '');
            $r = $_POST['role'] ?? 'STAFF';
            if ($u === '' || $p === '' || $f === '') {
                throw new Exception('Vui lòng nhập đầy đủ tên đăng nhập, mật khẩu và họ tên.');
            }
            $hash = password_hash($p, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (username, password, full_name, email, role) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param('sssss', $u, $hash, $f, $e, $r);
            $stmt->execute();
            wms_log($conn, 'CREATE_USER', 'users', (int) $conn->insert_id);
            $msg = 'Đã tạo tài khoản ' . $u . '.';
        } elseif ($action === 'role') {
            $uid = (int) ($_POST['user_id'] ?? 0);
            $r   = $_POST['role'] ?? 'STAFF';
            if ($uid === (int) $me['user_id']) {
                throw new Exception('Không thể tự đổi vai trò của chính mình.');
            }
            $stmt = $conn->prepare("UPDATE users SET role = ? WHERE user_id = ?");
            $stmt->bind_param('si', $r, $uid);
            $stmt->execute();
            wms_log($conn, 'UPDATE_USER_ROLE', 'users', $uid);
            $msg = 'Đã cập nhật vai trò người dùng.';
        }
    } catch (Throwable $ex) {
        $err = $ex->getMessage();
    }
}

$users = $conn->query("SELECT user_id, username, full_name, email, role, created_at FROM users ORDER BY user_id");

$pageTitle = 'Quản lý người dùng';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Quản lý người dùng &amp; phân quyền</h2>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

    <form method="POST" autocomplete="off" class="card shadow-sm p-3 mb-4">
        <input type="hidden" name="action" value="create">
        <div class="row g-2">
            <div class="col-md-2"><input name="username" class="form-control" placeholder="Tên đăng nhập" autocomplete="off" required></div>
            <div class="col-md-2"><input type="password" name="password" class="form-control" placeholder="Mật khẩu" autocomplete="new-password" required></div>
            <div class="col-md-3"><input name="full_name" class="form-control" placeholder="Họ và tên" required></div>
            <div class="col-md-2"><input type="email" name="email" class="form-control" placeholder="Thư điện tử"></div>
            <div class="col-md-2">
                <select name="role" class="form-select">
                    <?php foreach ($roles as $val => $label): ?>
                        <option value="<?= $val ?>"><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1"><button class="btn btn-primary w-100">Thêm</button></div>
        </div>
    </form>

    <table class="table table-bordered table-striped align-middle">
        <thead class="table-dark">
            <tr><th>Mã</th><th>Tên đăng nhập</th><th>Họ và tên</th><th>Thư điện tử</th><th>Vai trò</th><th>Ngày tạo</th></tr>
        </thead>
        <tbody>
        <?php while ($u = $users->fetch_assoc()): ?>
            <tr>
                <td><?= (int) $u['user_id'] ?></td>
                <td><code><?= h($u['username']) ?></code></td>
                <td><?= h($u['full_name']) ?></td>
                <td><?= h($u['email']) ?></td>
                <td>
                    <?php if ((int) $u['user_id'] !== (int) $me['user_id']): ?>
                    <form method="POST" class="d-flex gap-1">
                        <input type="hidden" name="action" value="role">
                        <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                        <select name="role" class="form-select form-select-sm" style="width:150px">
                            <?php foreach ($roles as $val => $label): ?>
                                <option value="<?= $val ?>" <?= $u['role'] === $val ? 'selected' : '' ?>><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-sm btn-outline-primary">Lưu</button>
                    </form>
                    <?php else: ?>
                        <span class="badge bg-primary"><?= h($roles[$u['role']] ?? $u['role']) ?> (Bạn)</span>
                    <?php endif; ?>
                </td>
                <td class="small"><?= h($u['created_at']) ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>