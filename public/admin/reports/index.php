<?php
require_once '/var/www/src/helpers/wms.php';
wms_require_login();

$fromDate = trim($_GET['from'] ?? date('Y-m-01'));
$toDate   = trim($_GET['to'] ?? date('Y-m-d'));
$whId     = (int) ($_GET['warehouse_id'] ?? 0);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) $fromDate = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) $toDate = date('Y-m-d');
$fromDt = $fromDate . ' 00:00:00';
$toDt   = $toDate . ' 23:59:59';

$warehouses = $conn->query("SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name")->fetch_all(MYSQLI_ASSOC);
$products = $conn->query("
    SELECT p.product_id, p.sku, p.product_name, p.unit, p.purchase_price, c.category_name
    FROM products p
    JOIN categories c ON p.category_id = c.category_id
    ORDER BY p.product_name
")->fetch_all(MYSQLI_ASSOC);

// 1. Tổng nhập trong kỳ
$inSql = "
    SELECT d.product_id, SUM(d.quantity) AS qty, SUM(d.subtotal) AS amt
    FROM receipt_details d
    JOIN receipts r ON d.receipt_id = r.receipt_id
    WHERE r.receipt_date BETWEEN ? AND ?
";
if ($whId > 0) $inSql .= " AND r.warehouse_id = ?";
$inSql .= " GROUP BY d.product_id";
$stIn = $conn->prepare($inSql);
if ($whId > 0) $stIn->bind_param('ssi', $fromDt, $toDt, $whId);
else $stIn->bind_param('ss', $fromDt, $toDt);
$stIn->execute();
$inMap = [];
foreach ($stIn->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
    $inMap[(int) $r['product_id']] = ['qty' => (int) $r['qty'], 'amt' => (float) $r['amt']];
}
$stIn->close();

// 2. Tổng xuất trong kỳ
$outSql = "
    SELECT d.product_id, SUM(d.quantity) AS qty, SUM(d.subtotal) AS amt
    FROM issue_details d
    JOIN issues i ON d.issue_id = i.issue_id
    WHERE i.issue_date BETWEEN ? AND ?
";
if ($whId > 0) $outSql .= " AND i.warehouse_id = ?";
$outSql .= " GROUP BY d.product_id";
$stOut = $conn->prepare($outSql);
if ($whId > 0) $stOut->bind_param('ssi', $fromDt, $toDt, $whId);
else $stOut->bind_param('ss', $fromDt, $toDt);
$stOut->execute();
$outMap = [];
foreach ($stOut->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
    $outMap[(int) $r['product_id']] = ['qty' => (int) $r['qty'], 'amt' => (float) $r['amt']];
}
$stOut->close();

// 3. Tồn kho hiện tại
$stkSql = "SELECT product_id, SUM(quantity_in_stock) AS qty FROM inventory";
if ($whId > 0) $stkSql .= " WHERE warehouse_id = ?";
$stkSql .= " GROUP BY product_id";
$stStk = $conn->prepare($stkSql);
if ($whId > 0) $stStk->bind_param('i', $whId);
$stStk->execute();
$stkMap = [];
foreach ($stStk->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
    $stkMap[(int) $r['product_id']] = (int) $r['qty'];
}
$stStk->close();

$reportRows = [];
$sumInQty = 0; $sumInAmt = 0; $sumOutQty = 0; $sumOutAmt = 0; $sumStock = 0; $sumStockVal = 0;
foreach ($products as $p) {
    $pid = (int) $p['product_id'];
    $inQ  = $inMap[$pid]['qty'] ?? 0;
    $inA  = $inMap[$pid]['amt'] ?? 0.0;
    $outQ = $outMap[$pid]['qty'] ?? 0;
    $outA = $outMap[$pid]['amt'] ?? 0.0;
    $curQ = $stkMap[$pid] ?? 0;
    $curV = $curQ * (float) $p['purchase_price'];

    $sumInQty += $inQ; $sumInAmt += $inA;
    $sumOutQty += $outQ; $sumOutAmt += $outA;
    $sumStock += $curQ; $sumStockVal += $curV;

    $reportRows[] = [
        'sku' => $p['sku'],
        'product_name' => $p['product_name'],
        'category_name' => $p['category_name'],
        'unit' => $p['unit'],
        'in_qty' => $inQ, 'in_amt' => $inA,
        'out_qty' => $outQ, 'out_amt' => $outA,
        'stock_qty' => $curQ, 'stock_val' => $curV,
    ];
}

// Xuất Excel (.csv có UTF-8 BOM để mở trực tiếp bằng Excel không lỗi tiếng Việt)
if (($_GET['export'] ?? '') === 'csv') {
    $filename = 'bao-cao-nhap-xuat-ton-' . $fromDate . '-den-' . $toDate . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Mã hàng', 'Tên sản phẩm', 'Danh mục', 'Đơn vị tính', 'SL Nhập', 'Giá trị Nhập (VNĐ)', 'SL Xuất', 'Giá trị Xuất (VNĐ)', 'Tồn hiện tại', 'Giá trị Tồn (VNĐ)']);
    foreach ($reportRows as $row) {
        fputcsv($out, [
            $row['sku'], $row['product_name'], $row['category_name'], $row['unit'],
            $row['in_qty'], $row['in_amt'], $row['out_qty'], $row['out_amt'], $row['stock_qty'], $row['stock_val']
        ]);
    }
    fputcsv($out, ['TỔNG CỘNG', '', '', '', $sumInQty, $sumInAmt, $sumOutQty, $sumOutAmt, $sumStock, $sumStockVal]);
    fclose($out);
    exit;
}

$pageTitle = 'Báo cáo nhập - xuất - tồn';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <h2 class="h4 mb-0">Báo cáo tổng hợp Nhập – Xuất – Tồn</h2>
        <div class="d-flex gap-2">
            <a href="?from=<?= h($fromDate) ?>&amp;to=<?= h($toDate) ?>&amp;warehouse_id=<?= $whId ?>&amp;export=csv" class="btn btn-sm btn-success">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i>Xuất Excel (.csv)
            </a>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.print()">
                <i class="bi bi-printer me-1"></i>In báo cáo
            </button>
        </div>
    </div>

    <form class="card p-3 mb-4 no-print">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">Từ ngày</label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= h($fromDate) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Đến ngày</label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= h($toDate) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Kho hàng</label>
                <select name="warehouse_id" class="form-select form-select-sm">
                    <option value="0">-- Tất cả kho hàng --</option>
                    <?php foreach ($warehouses as $w): ?>
                        <option value="<?= (int) $w['warehouse_id'] ?>" <?= $whId === (int) $w['warehouse_id'] ? 'selected' : '' ?>><?= h($w['warehouse_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel me-1"></i>Xem báo cáo</button>
            </div>
        </div>
    </form>

    <div class="card p-3">
        <div class="text-center mb-3">
            <h5 class="fw-bold mb-1">BÁO CÁO NHẬP – XUẤT – TỒN KHO</h5>
            <div class="small text-muted">Kỳ báo cáo: <strong><?= h($fromDate) ?></strong> đến <strong><?= h($toDate) ?></strong></div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Mã hàng</th>
                        <th>Tên sản phẩm</th>
                        <th>Danh mục</th>
                        <th>Đơn vị tính</th>
                        <th class="text-end">SL Nhập</th>
                        <th class="text-end">Giá trị Nhập</th>
                        <th class="text-end">SL Xuất</th>
                        <th class="text-end">Giá trị Xuất</th>
                        <th class="text-end">Tồn hiện tại</th>
                        <th class="text-end">Giá trị tồn</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($reportRows as $row): ?>
                    <tr>
                        <td><code><?= h($row['sku']) ?></code></td>
                        <td><?= h($row['product_name']) ?></td>
                        <td class="small"><?= h($row['category_name']) ?></td>
                        <td><?= h($row['unit']) ?></td>
                        <td class="text-end text-primary fw-semibold"><?= number_format($row['in_qty'], 0, ',', '.') ?></td>
                        <td class="text-end"><?= number_format($row['in_amt'], 0, ',', '.') ?> đ</td>
                        <td class="text-end text-warning-emphasis fw-semibold"><?= number_format($row['out_qty'], 0, ',', '.') ?></td>
                        <td class="text-end"><?= number_format($row['out_amt'], 0, ',', '.') ?> đ</td>
                        <td class="text-end fw-bold"><?= number_format($row['stock_qty'], 0, ',', '.') ?></td>
                        <td class="text-end text-success fw-semibold"><?= number_format($row['stock_val'], 0, ',', '.') ?> đ</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light fw-bold">
                    <tr>
                        <td colspan="4" class="text-end">TỔNG CỘNG:</td>
                        <td class="text-end text-primary"><?= number_format($sumInQty, 0, ',', '.') ?></td>
                        <td class="text-end"><?= number_format($sumInAmt, 0, ',', '.') ?> đ</td>
                        <td class="text-end text-warning-emphasis"><?= number_format($sumOutQty, 0, ',', '.') ?></td>
                        <td class="text-end"><?= number_format($sumOutAmt, 0, ',', '.') ?> đ</td>
                        <td class="text-end"><?= number_format($sumStock, 0, ',', '.') ?></td>
                        <td class="text-end text-success"><?= number_format($sumStockVal, 0, ',', '.') ?> đ</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>