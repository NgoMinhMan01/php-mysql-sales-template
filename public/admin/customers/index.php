<?php
require_once '/var/www/src/helpers/wms.php';
$user = wms_require_login();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wms_require_login(['ADMIN', 'MANAGER']);
    $action = $_POST['action'] ?? 'create';
    try {
        if ($action === 'delete') {
            $id = (int) ($_POST['customer_id'] ?? 0);
            $stmt = $conn->prepare("DELETE FROM customers WHERE customer_id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            wms_log($conn, 'DELETE_CUSTOMER', 'customers', $id);
            $msg = 'Đã xóa khách hàng.';
        } else {
            $name  = trim($_POST['customer_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $addr  = trim($_POST['address'] ?? '');
            if ($name === '') throw new Exception('Tên khách hàng không được để trống.');
            if ($action === 'update') {
                $id = (int) ($_POST['customer_id'] ?? 0);
                $stmt = $conn->prepare("UPDATE customers SET customer_name=?, phone=?, email=?, address=? WHERE customer_id=?");
                $stmt->bind_param('ssssi', $name, $phone, $email, $addr, $id);
                $stmt->execute();
                wms_log($conn, 'UPDATE_CUSTOMER', 'customers', $id);
                $msg = 'Đã cập nhật khách hàng.';
            } else {
                $stmt = $conn->prepare("INSERT INTO customers (customer_name, phone, email, address) VALUES (?, ?, ?, ?)");
                $stmt->bind_param('ssss', $name, $phone, $email, $addr);
                $stmt->execute();
                wms_log($conn, 'CREATE_CUSTOMER', 'customers', (int) $conn->insert_id);
                $msg = 'Đã thêm khách hàng mới.';
            }
        }
    } catch (mysqli_sql_exception $e) {
        $err = ((int) $e->getCode() === 1451) ? 'Không thể xóa khách hàng đã có phiếu xuất kho.' : $e->getMessage();
    } catch (Throwable $e) { $err = $e->getMessage(); }
}

$editRow = null;
if (isset($_GET['edit'])) {
    $eid = (int) $_GET['edit'];
    $st = $conn->prepare("SELECT * FROM customers WHERE customer_id = ?");
    $st->bind_param('i', $eid); $st->execute();
    $editRow = $st->get_result()->fetch_assoc();
}
$rows = $conn->query("SELECT * FROM customers ORDER BY customer_id DESC");

$pageTitle = 'Khách hàng';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Quản lý khách hàng</h2>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

    <?php if (in_array($user['role'], ['ADMIN', 'MANAGER'], true)): ?>
    <form method="POST" class="card shadow-sm p-3 mb-4">
        <input type="hidden" name="action" value="<?= $editRow ? 'update' : 'create' ?>">
        <?php if ($editRow): ?><input type="hidden" name="customer_id" value="<?= (int) $editRow['customer_id'] ?>"><?php endif; ?>
        <div class="row g-2">
            <div class="col-md-3"><input name="customer_name" class="form-control" placeholder="Tên khách hàng" value="<?= h($editRow['customer_name'] ?? '') ?>" required></div>
            <div class="col-md-2"><input name="phone" class="form-control" placeholder="Số điện thoại" value="<?= h($editRow['phone'] ?? '') ?>"></div>
            <div class="col-md-3"><input name="email" type="email" class="form-control" placeholder="Thư điện tử" value="<?= h($editRow['email'] ?? '') ?>"></div>
            <div class="col-md-2"><input name="address" class="form-control" placeholder="Địa chỉ" value="<?= h($editRow['address'] ?? '') ?>"></div>
            <div class="col-md-2 d-flex gap-1">
                <button class="btn btn-primary w-100"><?= $editRow ? 'Lưu sửa' : 'Thêm' ?></button>
                <?php if ($editRow): ?><a href="/admin/customers/" class="btn btn-secondary">Hủy</a><?php endif; ?>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <table class="table table-bordered table-striped align-middle">
        <thead class="table-dark"><tr><th>Mã</th><th>Tên khách hàng</th><th>Điện thoại</th><th>Thư điện tử</th><th>Địa chỉ</th><th style="width:140px">Thao tác</th></tr></thead>
        <tbody>
        <?php while ($r = $rows->fetch_assoc()): ?>
            <tr>
                <td><?= (int) $r['customer_id'] ?></td>
                <td><?= h($r['customer_name']) ?></td>
                <td><?= h($r['phone']) ?></td>
                <td><?= h($r['email']) ?></td>
                <td><?= h($r['address']) ?></td>
                <td>
                    <?php if (in_array($user['role'], ['ADMIN', 'MANAGER'], true)): ?>
                    <a href="?edit=<?= (int) $r['customer_id'] ?>" class="btn btn-sm btn-warning">Sửa</a>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Xóa khách hàng này?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="customer_id" value="<?= (int) $r['customer_id'] ?>">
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