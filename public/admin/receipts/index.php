<?php
require_once '/var/www/src/helpers/wms.php';
wms_require_login();

$receipts = $conn->query("
    SELECT r.*, s.supplier_name, w.warehouse_name, u.full_name
    FROM receipts r
    JOIN suppliers s ON r.supplier_id = s.supplier_id
    JOIN warehouses w ON r.warehouse_id = w.warehouse_id
    JOIN users u ON r.user_id = u.user_id
    ORDER BY r.receipt_id DESC
");

$pageTitle = 'Phiếu nhập kho';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h4 mb-0">Quản lý phiếu nhập kho</h2>
        <a href="/admin/receipts/create.php" class="btn btn-primary">+ Lập phiếu nhập</a>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle">
            <thead class="table-dark">
                <tr><th>Mã phiếu</th><th>Ngày nhập</th><th>Nhà cung cấp</th><th>Kho nhận</th><th>Người lập</th><th class="text-end">Tổng tiền</th><th>Ghi chú</th><th>Chi tiết</th></tr>
            </thead>
            <tbody>
            <?php while ($r = $receipts->fetch_assoc()): ?>
                <tr>
                    <td><strong>#PN<?= (int) $r['receipt_id'] ?></strong></td>
                    <td class="small"><?= h($r['receipt_date']) ?></td>
                    <td><?= h($r['supplier_name']) ?></td>
                    <td><?= h($r['warehouse_name']) ?></td>
                    <td><?= h($r['full_name']) ?></td>
                    <td class="text-end fw-semibold"><?= number_format((float) $r['total_amount'], 0, ',', '.') ?> đ</td>
                    <td><?= h($r['note']) ?></td>
                    <td><a href="/admin/receipts/view.php?id=<?= (int) $r['receipt_id'] ?>" class="btn btn-sm btn-outline-primary">Xem / In</a></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>