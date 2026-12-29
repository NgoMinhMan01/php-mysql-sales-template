<?php
require_once '/var/www/src/helpers/wms.php';
wms_require_login();

$issues = $conn->query("
    SELECT i.*, c.customer_name, w.warehouse_name, u.full_name
    FROM issues i
    JOIN customers c ON i.customer_id = c.customer_id
    JOIN warehouses w ON i.warehouse_id = w.warehouse_id
    JOIN users u ON i.user_id = u.user_id
    ORDER BY i.issue_id DESC
");

$pageTitle = 'Phiếu xuất kho';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h4 mb-0">Quản lý phiếu xuất kho</h2>
        <a href="/admin/issues/create.php" class="btn btn-primary">+ Lập phiếu xuất</a>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle">
            <thead class="table-dark">
                <tr><th>Mã phiếu</th><th>Ngày xuất</th><th>Khách hàng</th><th>Kho xuất</th><th>Người lập</th><th class="text-end">Tổng tiền</th><th>Ghi chú</th><th>Chi tiết</th></tr>
            </thead>
            <tbody>
            <?php while ($r = $issues->fetch_assoc()): ?>
                <tr>
                    <td><strong>#PX<?= (int) $r['issue_id'] ?></strong></td>
                    <td class="small"><?= h($r['issue_date']) ?></td>
                    <td><?= h($r['customer_name']) ?></td>
                    <td><?= h($r['warehouse_name']) ?></td>
                    <td><?= h($r['full_name']) ?></td>
                    <td class="text-end fw-semibold"><?= number_format((float) $r['total_amount'], 0, ',', '.') ?> đ</td>
                    <td><?= h($r['note']) ?></td>
                    <td><a href="/admin/issues/view.php?id=<?= (int) $r['issue_id'] ?>" class="btn btn-sm btn-outline-primary">Xem / In</a></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>