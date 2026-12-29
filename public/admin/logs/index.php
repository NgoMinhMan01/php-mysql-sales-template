<?php
require_once '/var/www/src/helpers/wms.php';
wms_require_login(['ADMIN', 'MANAGER']);

$tbl = trim($_GET['table_name'] ?? '');
$sql = "SELECT l.*, u.username, u.full_name, u.role FROM activity_logs l JOIN users u ON l.user_id = u.user_id";
if ($tbl !== '') $sql .= " WHERE l.table_name = ?";
$sql .= " ORDER BY l.log_id DESC LIMIT 150";
$stmt = $conn->prepare($sql);
if ($tbl !== '') $stmt->bind_param('s', $tbl);
$stmt->execute();
$logs = $stmt->get_result();

$tableOptions = [
    'users'             => 'Người dùng',
    'products'          => 'Sản phẩm',
    'categories'        => 'Danh mục',
    'suppliers'         => 'Nhà cung cấp',
    'customers'         => 'Khách hàng',
    'warehouses'        => 'Kho hàng',
    'storage_locations' => 'Vị trí lưu trữ',
    'receipts'          => 'Phiếu nhập kho',
    'issues'            => 'Phiếu xuất kho',
    'inventory'         => 'Tồn kho',
    'stocktakes'        => 'Kiểm kê kho',
];

$pageTitle = 'Nhật ký hoạt động';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h4 mb-0">Nhật ký hoạt động hệ thống</h2>
        <form class="d-flex gap-2">
            <select name="table_name" class="form-select form-select-sm">
                <option value="">-- Tất cả mục dữ liệu --</option>
                <?php foreach ($tableOptions as $key => $label): ?>
                    <option value="<?= h($key) ?>" <?= $tbl === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-primary">Lọc</button>
        </form>
    </div>
    <table class="table table-bordered table-striped table-sm align-middle">
        <thead class="table-dark">
            <tr><th>Mã</th><th>Thời gian</th><th>Người thực hiện</th><th>Vai trò</th><th>Hành động</th><th>Mục dữ liệu</th><th>Mã bản ghi</th></tr>
        </thead>
        <tbody>
        <?php while ($l = $logs->fetch_assoc()): ?>
            <tr>
                <td><?= (int) $l['log_id'] ?></td>
                <td><?= h($l['created_at']) ?></td>
                <td><?= h($l['full_name']) ?></td>
                <td><span class="badge bg-info text-dark"><?= h(wms_role_label($l['role'])) ?></span></td>
                <td><span class="badge bg-secondary"><?= h(wms_action_label($l['action'])) ?></span></td>
                <td><?= h(wms_table_label($l['table_name'])) ?></td>
                <td>#<?= (int) $l['record_id'] ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>