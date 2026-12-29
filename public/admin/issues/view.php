<?php
require_once '/var/www/src/helpers/wms.php';
wms_require_login();
$id = (int) ($_GET['id'] ?? 0);

$stmt = $conn->prepare("
    SELECT i.*, c.customer_name, c.phone AS customer_phone, w.warehouse_name, u.full_name
    FROM issues i
    JOIN customers c ON i.customer_id = c.customer_id
    JOIN warehouses w ON i.warehouse_id = w.warehouse_id
    JOIN users u ON i.user_id = u.user_id
    WHERE i.issue_id = ?
");
$stmt->bind_param('i', $id); $stmt->execute();
$issue = $stmt->get_result()->fetch_assoc();
if (!$issue) { header('Location: /admin/issues/'); exit; }

$stmtD = $conn->prepare("
    SELECT d.*, p.sku, p.product_name, p.unit
    FROM issue_details d
    JOIN products p ON d.product_id = p.product_id
    WHERE d.issue_id = ?
");
$stmtD->bind_param('i', $id); $stmtD->execute();
$details = $stmtD->get_result();

$pageTitle = 'Chi tiết phiếu xuất #PX' . $id;
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <a href="/admin/issues/" class="btn btn-secondary">&larr; Danh sách phiếu xuất</a>
        <button class="btn btn-outline-primary" onclick="window.print()">In phiếu xuất</button>
    </div>
    <div class="card shadow-sm p-4">
        <div class="text-center mb-4">
            <h3 class="mb-1">PHIẾU XUẤT KHO</h3>
            <div class="text-muted">Mã phiếu: <strong>#PX<?= (int) $issue['issue_id'] ?></strong> — Ngày: <?= h($issue['issue_date']) ?></div>
        </div>
        <div class="row mb-3 small">
            <div class="col-md-6"><strong>Khách hàng:</strong> <?= h($issue['customer_name']) ?> (<?= h($issue['customer_phone']) ?>)</div>
            <div class="col-md-6"><strong>Kho xuất hàng:</strong> <?= h($issue['warehouse_name']) ?></div>
            <div class="col-md-6"><strong>Người lập phiếu:</strong> <?= h($issue['full_name']) ?></div>
            <div class="col-md-6"><strong>Ghi chú:</strong> <?= h($issue['note'] ?: '-') ?></div>
        </div>
        <table class="table table-bordered align-middle">
            <thead class="table-light"><tr><th>STT</th><th>Mã hàng</th><th>Tên sản phẩm</th><th>Đơn vị tính</th><th class="text-end">SL</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
            <tbody>
            <?php $stt = 1; while ($d = $details->fetch_assoc()): ?>
                <tr>
                    <td><?= $stt++ ?></td>
                    <td><code><?= h($d['sku']) ?></code></td>
                    <td><?= h($d['product_name']) ?></td>
                    <td><?= h($d['unit']) ?></td>
                    <td class="text-end"><?= (int) $d['quantity'] ?></td>
                    <td class="text-end"><?= number_format((float) $d['unit_price'], 0, ',', '.') ?> đ</td>
                    <td class="text-end"><?= number_format((float) $d['subtotal'], 0, ',', '.') ?> đ</td>
                </tr>
            <?php endwhile; ?>
            </tbody>
            <tfoot>
                <tr><th colspan="6" class="text-end">Tổng giá trị phiếu xuất:</th><th class="text-end fs-5 text-warning"><?= number_format((float) $issue['total_amount'], 0, ',', '.') ?> đ</th></tr>
            </tfoot>
        </table>
    </div>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>