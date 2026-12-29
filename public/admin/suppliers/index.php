<?php
require_once '/var/www/src/helpers/wms.php';
$user = wms_require_login();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wms_require_login(['ADMIN', 'MANAGER']);
    $action = $_POST['action'] ?? 'create';
    try {
        if ($action === 'delete') {
            $id = (int) ($_POST['supplier_id'] ?? 0);
            $stmt = $conn->prepare("DELETE FROM suppliers WHERE supplier_id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            wms_log($conn, 'DELETE_SUPPLIER', 'suppliers', $id);
            $msg = 'Đã xóa nhà cung cấp.';
        } else {
            $name  = trim($_POST['supplier_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $addr  = trim($_POST['address'] ?? '');
            if ($name === '') throw new Exception('Tên nhà cung cấp không được để trống.');
            if ($action === 'update') {
                $id = (int) ($_POST['supplier_id'] ?? 0);
                $stmt = $conn->prepare("UPDATE suppliers SET supplier_name=?, phone=?, email=?, address=? WHERE supplier_id=?");
                $stmt->bind_param('ssssi', $name, $phone, $email, $addr, $id);
                $stmt->execute();
                wms_log($conn, 'UPDATE_SUPPLIER', 'suppliers', $id);
                $msg = 'Đã cập nhật nhà cung cấp.';
            } else {
                $stmt = $conn->prepare("INSERT INTO suppliers (supplier_name, phone, email, address) VALUES (?, ?, ?, ?)");
                $stmt->bind_param('ssss', $name, $phone, $email, $addr);
                $stmt->execute();
                wms_log($conn, 'CREATE_SUPPLIER', 'suppliers', (int) $conn->insert_id);
                $msg = 'Đã thêm nhà cung cấp mới.';
            }
        }
    } catch (mysqli_sql_exception $e) {
        $err = ((int) $e->getCode() === 1451) ? 'Không thể xóa nhà cung cấp đã phát sinh sản phẩm/phiếu nhập.' : (((int) $e->getCode() === 1062) ? 'Tên nhà cung cấp đã tồn tại.' : $e->getMessage());
    } catch (Throwable $e) { $err = $e->getMessage(); }
}

$editRow = null;
if (isset($_GET['edit'])) {
    $eid = (int) $_GET['edit'];
    $st = $conn->prepare("SELECT * FROM suppliers WHERE supplier_id = ?");
    $st->bind_param('i', $eid); $st->execute();
    $editRow = $st->get_result()->fetch_assoc();
}
$rows = $conn->query("SELECT * FROM suppliers ORDER BY supplier_id DESC");

$pageTitle = 'Nhà cung cấp';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Quản lý nhà cung cấp</h2>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

    <?php if (in_array($user['role'], ['ADMIN', 'MANAGER'], true)): ?>
    <form method="POST" class="card shadow-sm p-3 mb-4">
        <input type="hidden" name="action" value="<?= $editRow ? 'update' : 'create' ?>">
        <?php if ($editRow): ?><input type="hidden" name="supplier_id" value="<?= (int) $editRow['supplier_id'] ?>"><?php endif; ?>
        <div class="row g-2">
            <div class="col-md-3"><input name="supplier_name" class="form-control" placeholder="Tên nhà cung cấp" value="<?= h($editRow['supplier_name'] ?? '') ?>" required></div>
            <div class="col-md-2"><input name="phone" class="form-control" placeholder="Số điện thoại" value="<?= h($editRow['phone'] ?? '') ?>"></div>
            <div class="col-md-3"><input name="email" type="email" class="form-control" placeholder="Thư điện tử" value="<?= h($editRow['email'] ?? '') ?>"></div>
            <div class="col-md-2"><input name="address" class="form-control" placeholder="Địa chỉ" value="<?= h($editRow['address'] ?? '') ?>"></div>
            <div class="col-md-2 d-flex gap-1">
                <button class="btn btn-primary w-100"><?= $editRow ? 'Lưu sửa' : 'Thêm' ?></button>
                <?php if ($editRow): ?><a href="/admin/suppliers/" class="btn btn-secondary">Hủy</a><?php endif; ?>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <table class="table table-bordered table-striped align-middle">
        <thead class="table-dark"><tr><th>Mã</th><th>Tên nhà cung cấp</th><th>Điện thoại</th><th>Thư điện tử</th><th>Địa chỉ</th><th style="width:140px">Thao tác</th></tr></thead>
        <tbody>
        <?php while ($r = $rows->fetch_assoc()): ?>
            <tr>
                <td><?= (int) $r['supplier_id'] ?></td>
                <td><?= h($r['supplier_name']) ?></td>
                <td><?= h($r['phone']) ?></td>
                <td><?= h($r['email']) ?></td>
                <td><?= h($r['address']) ?></td>
                <td>
                    <?php if (in_array($user['role'], ['ADMIN', 'MANAGER'], true)): ?>
                    <a href="?edit=<?= (int) $r['supplier_id'] ?>" class="btn btn-sm btn-warning">Sửa</a>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Xóa nhà cung cấp này?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="supplier_id" value="<?= (int) $r['supplier_id'] ?>">
                        <button class="btn btn-sm btn-danger">Xóa</button>
                    </form>
                    <?php else: ?>-<?php endif; ?>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>