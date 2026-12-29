<?php
require_once '/var/www/src/helpers/wms.php';
wms_require_login();

$stats = [
    'products'    => (int) $conn->query("SELECT COUNT(*) FROM products")->fetch_row()[0],
    'warehouses'  => (int) $conn->query("SELECT COUNT(*) FROM warehouses")->fetch_row()[0],
    'receipts'    => (int) $conn->query("SELECT COUNT(*) FROM receipts")->fetch_row()[0],
    'issues'      => (int) $conn->query("SELECT COUNT(*) FROM issues")->fetch_row()[0],
    'total_stock' => (int) $conn->query("SELECT COALESCE(SUM(quantity_in_stock), 0) FROM inventory")->fetch_row()[0],
    'stock_value' => (float) $conn->query("
        SELECT COALESCE(SUM(i.quantity_in_stock * p.purchase_price), 0)
        FROM inventory i JOIN products p ON i.product_id = p.product_id
    ")->fetch_row()[0],
    'in_value'    => (float) $conn->query("SELECT COALESCE(SUM(total_amount), 0) FROM receipts")->fetch_row()[0],
    'out_value'   => (float) $conn->query("SELECT COALESCE(SUM(total_amount), 0) FROM issues")->fetch_row()[0],
];

// Dữ liệu biểu đồ 1: Số lượng tồn theo từng kho
$whChartRows = $conn->query("
    SELECT w.warehouse_name, COALESCE(SUM(i.quantity_in_stock), 0) AS total_qty
    FROM warehouses w
    LEFT JOIN inventory i ON w.warehouse_id = i.warehouse_id
    GROUP BY w.warehouse_id, w.warehouse_name
    ORDER BY w.warehouse_id
")->fetch_all(MYSQLI_ASSOC);

// Dữ liệu biểu đồ 2: Tổng giá trị Nhập & Xuất theo ngày (7 ngày có phát sinh gần nhất)
$flowRes = $conn->query("
    SELECT d AS trans_date, SUM(in_amt) AS in_amt, SUM(out_amt) AS out_amt
    FROM (
        SELECT DATE(receipt_date) AS d, total_amount AS in_amt, 0 AS out_amt FROM receipts
        UNION ALL
        SELECT DATE(issue_date) AS d, 0 AS in_amt, total_amount AS out_amt FROM issues
    ) t
    GROUP BY d
    ORDER BY d DESC
    LIMIT 7
")->fetch_all(MYSQLI_ASSOC);
$flowRes = array_reverse($flowRes);

$lowStock = $conn->query("
    SELECT w.warehouse_name, p.sku, p.product_name, i.quantity_in_stock
    FROM inventory i
    JOIN warehouses w ON i.warehouse_id = w.warehouse_id
    JOIN products p ON i.product_id = p.product_id
    WHERE i.quantity_in_stock <= 10
    ORDER BY i.quantity_in_stock ASC
    LIMIT 8
");

$recentLogs = $conn->query("
    SELECT l.created_at, u.full_name, l.action, l.table_name, l.record_id
    FROM activity_logs l
    JOIN users u ON l.user_id = u.user_id
    ORDER BY l.log_id DESC
    LIMIT 8
");

$pageTitle = 'Bảng điều khiển';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <!-- 4 thẻ chỉ số chính -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small">Sản phẩm / Kho hàng</div>
                        <div class="fs-4 fw-bold text-dark mt-1"><?= $stats['products'] ?> <span class="fs-6 fw-normal text-muted">SP</span></div>
                        <div class="small text-primary"><?= $stats['warehouses'] ?> kho • <?= number_format($stats['total_stock'], 0, ',', '.') ?> đơn vị tồn</div>
                    </div>
                    <div class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-box-seam"></i></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small">Giá trị tồn kho (giá nhập)</div>
                        <div class="fs-5 fw-bold text-success mt-1"><?= number_format($stats['stock_value'], 0, ',', '.') ?> đ</div>
                        <div class="small text-muted">Tính theo tồn kho thực tế</div>
                    </div>
                    <div class="kpi-icon bg-success-subtle text-success"><i class="bi bi-cash-stack"></i></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small">Tổng nhập kho (<?= $stats['receipts'] ?> phiếu)</div>
                        <div class="fs-5 fw-bold text-info-emphasis mt-1"><?= number_format($stats['in_value'], 0, ',', '.') ?> đ</div>
                        <a href="/admin/receipts/create.php" class="small text-decoration-none">+ Lập phiếu nhập mới</a>
                    </div>
                    <div class="kpi-icon bg-info-subtle text-info-emphasis"><i class="bi bi-box-arrow-in-down"></i></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card kpi-card h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small">Tổng xuất kho (<?= $stats['issues'] ?> phiếu)</div>
                        <div class="fs-5 fw-bold text-warning-emphasis mt-1"><?= number_format($stats['out_value'], 0, ',', '.') ?> đ</div>
                        <a href="/admin/issues/create.php" class="small text-decoration-none">+ Lập phiếu xuất mới</a>
                    </div>
                    <div class="kpi-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-box-arrow-up"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Hàng biểu đồ -->
    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-semibold"><i class="bi bi-graph-up me-2 text-primary"></i>Giá trị Nhập – Xuất gần đây (VNĐ)</span>
                    <a href="/admin/reports/" class="btn btn-sm btn-outline-secondary">Xem báo cáo</a>
                </div>
                <div class="card-body">
                    <?php if (empty($flowRes)): ?>
                        <div class="text-center text-muted py-5 small">Chưa có giao dịch nhập/xuất để hiển thị biểu đồ.</div>
                    <?php else: ?>
                        <canvas id="flowChart" height="120"></canvas>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-semibold"><i class="bi bi-pie-chart me-2 text-success"></i>Phân bổ tồn kho theo kho hàng</span>
                    <a href="/admin/inventory/" class="btn btn-sm btn-outline-secondary">Chi tiết</a>
                </div>
                <div class="card-body d-flex align-items-center justify-content-center">
                    <canvas id="whChart" height="180"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Hàng cảnh báo & nhật ký -->
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-exclamation-triangle text-danger me-2"></i>Cảnh báo tồn kho thấp (&le; 10)</span>
                    <a href="/admin/inventory/" class="small text-decoration-none">Xem tất cả</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Kho hàng</th><th>Mã hàng</th><th>Tên sản phẩm</th><th class="text-end">Tồn kho</th></tr></thead>
                        <tbody>
                        <?php if ($lowStock->num_rows === 0): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3 small">Không có mặt hàng nào dưới mức tồn cảnh báo.</td></tr>
                        <?php else: while ($r = $lowStock->fetch_assoc()): ?>
                            <tr>
                                <td class="small"><?= h($r['warehouse_name']) ?></td>
                                <td><code><?= h($r['sku']) ?></code></td>
                                <td><?= h($r['product_name']) ?></td>
                                <td class="text-end"><span class="badge bg-danger-subtle text-danger border border-danger-subtle"><?= (int) $r['quantity_in_stock'] ?></span></td>
                            </tr>
                        <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-activity text-primary me-2"></i>Hoạt động gần nhất</span>
                    <?php if (in_array($_SESSION['wms_user']['role'] ?? '', ['ADMIN', 'MANAGER'], true)): ?>
                        <a href="/admin/logs/" class="small text-decoration-none">Xem nhật ký</a>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Thời gian</th><th>Người thực hiện</th><th>Hành động</th><th>Mục dữ liệu</th></tr></thead>
                        <tbody>
                        <?php while ($l = $recentLogs->fetch_assoc()): ?>
                            <tr>
                                <td class="small text-muted"><?= h($l['created_at']) ?></td>
                                <td class="small fw-medium"><?= h($l['full_name']) ?></td>
                                <td><span class="badge bg-secondary-subtle text-secondary-emphasis"><?= h(wms_action_label($l['action'])) ?></span></td>
                                <td class="small"><?= h(wms_table_label($l['table_name'])) ?> #<?= (int) $l['record_id'] ?></td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const whLabels = <?= json_encode(array_column($whChartRows, 'warehouse_name'), JSON_UNESCAPED_UNICODE) ?>;
const whValues = <?= json_encode(array_map('intval', array_column($whChartRows, 'total_qty'))) ?>;
if (document.getElementById('whChart')) {
    new Chart(document.getElementById('whChart'), {
        type: 'doughnut',
        data: {
            labels: whLabels,
            datasets: [{
                data: whValues,
                backgroundColor: ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#ef4444', '#06b6d4'],
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'bottom' } }
        }
    });
}

const flowLabels = <?= json_encode(array_column($flowRes, 'trans_date')) ?>;
const flowIn = <?= json_encode(array_map('floatval', array_column($flowRes, 'in_amt'))) ?>;
const flowOut = <?= json_encode(array_map('floatval', array_column($flowRes, 'out_amt'))) ?>;
if (document.getElementById('flowChart')) {
    new Chart(document.getElementById('flowChart'), {
        type: 'bar',
        data: {
            labels: flowLabels,
            datasets: [
                { label: 'Nhập kho', data: flowIn, backgroundColor: 'rgba(37, 99, 235, 0.8)', borderRadius: 6 },
                { label: 'Xuất kho', data: flowOut, backgroundColor: 'rgba(245, 158, 11, 0.85)', borderRadius: 6 }
            ]
        },
        options: {
            responsive: true,
            scales: { y: { beginAtZero: true } }
        }
    });
}
</script>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>