<?php
require_once '/var/www/src/helpers/wms.php';
$user = wms_require_login();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $inTx = false;
    try {
        $whId   = (int) ($_POST['warehouse_id'] ?? 0);
        $pid    = (int) ($_POST['product_id'] ?? 0);
        $actual = filter_var($_POST['actual_quantity'] ?? null, FILTER_VALIDATE_INT);
        $note   = trim($_POST['note'] ?? '');
        if ($whId <= 0 || $pid <= 0 || $actual === false || $actual < 0) {
            throw new Exception('Vui lòng chọn kho, sản phẩm và nhập số lượng thực tế >= 0.');
        }

        $conn->begin_transaction(); $inTx = true;

        $stmtSys = $conn->prepare("SELECT quantity_in_stock FROM inventory WHERE warehouse_id = ? AND product_id = ? FOR UPDATE");
        $stmtSys->bind_param('ii', $whId, $pid);
        $stmtSys->execute();
        $sysRow = $stmtSys->get_result()->fetch_assoc();
        $stmtSys->close();
        $sysQty = (int) ($sysRow['quantity_in_stock'] ?? 0);
        $diff   = $actual - $sysQty;

        $uid = (int) $user['user_id'];
        $stmtSt = $conn->prepare("INSERT INTO stocktakes (warehouse_id, user_id, status, note) VALUES (?, ?, 'CONFIRMED', ?)");
        $stmtSt->bind_param('iis', $whId, $uid, $note);
        $stmtSt->execute();
        $stId = (int) $conn->insert_id;
        $stmtSt->close();

        $stmtDt = $conn->prepare("INSERT INTO stocktake_details (stocktake_id, product_id, system_quantity, actual_quantity, difference) VALUES (?, ?, ?, ?, ?)");
        $stmtDt->bind_param('iiiii', $stId, $pid, $sysQty, $actual, $diff);
        $stmtDt->execute();
        $stmtDt->close();

        $stmtUp = $conn->prepare("
            INSERT INTO inventory (warehouse_id, product_id, quantity_in_stock)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE quantity_in_stock = VALUES(quantity_in_stock)
        ");
        $stmtUp->bind_param('iii', $whId, $pid, $actual);
        $stmtUp->execute();
        $stmtUp->close();

        wms_sync_product_total($conn, $pid);
        wms_log($conn, 'CREATE_STOCKTAKE', 'stocktakes', $stId);

        $conn->commit(); $inTx = false;
        $msg = 'Đã lưu phiếu kiểm kê #KK' . $stId . ' và cập nhật tồn kho (Tồn hệ thống: ' . $sysQty . ', Thực tế: ' . $actual . ', Chênh lệch: ' . $diff . ').';
    } catch (Throwable $e) {
        if ($inTx) $conn->rollback();
        $err = $e->getMessage();
    }
}

// Tra cứu nhanh số lượng khi chọn kho + sản phẩm rồi bấm "Kiểm kê"
$checkWhId   = (int) ($_GET['warehouse_id'] ?? 0);
$checkProdId = (int) ($_GET['product_id'] ?? 0);
$checkResult = null;
if ($checkWhId > 0 && $checkProdId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $stChk = $conn->prepare("
        SELECT w.warehouse_id, w.warehouse_name, p.product_id, p.sku, p.product_name, p.unit,
               COALESCE(i.quantity_in_stock, 0) AS system_quantity, i.updated_at
        FROM warehouses w
        JOIN products p ON p.product_id = ?
        LEFT JOIN inventory i ON i.warehouse_id = w.warehouse_id AND i.product_id = p.product_id
        WHERE w.warehouse_id = ?
        LIMIT 1
    ");
    $stChk->bind_param('ii', $checkProdId, $checkWhId);
    $stChk->execute();
    $checkResult = $stChk->get_result()->fetch_assoc();
    $stChk->close();
}

$warehouses = $conn->query("SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name")->fetch_all(MYSQLI_ASSOC);
$products   = $conn->query("SELECT product_id, sku, product_name FROM products ORDER BY product_name")->fetch_all(MYSQLI_ASSOC);
$list = $conn->query("
    SELECT st.stocktake_id, st.stocktake_date, st.status, st.note, w.warehouse_name, u.full_name,
           p.sku, p.product_name, d.system_quantity, d.actual_quantity, d.difference
    FROM stocktakes st
    JOIN stocktake_details d ON st.stocktake_id = d.stocktake_id
    JOIN warehouses w ON st.warehouse_id = w.warehouse_id
    JOIN users u ON st.user_id = u.user_id
    JOIN products p ON d.product_id = p.product_id
    ORDER BY st.stocktake_id DESC
");

$pageTitle = 'Kiểm kê kho';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Kiểm kê kho</h2>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

    <!-- Bước 1: Chọn kho & sản phẩm rồi bấm Kiểm kê -->
    <form method="GET" action="/admin/stocktakes/" class="card shadow-sm p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label fw-semibold">Kho kiểm kê</label>
                <select name="warehouse_id" class="form-select" required>
                    <option value="">-- Chọn kho --</option>
                    <?php foreach ($warehouses as $w): ?>
                        <option value="<?= (int) $w['warehouse_id'] ?>" <?= $checkWhId === (int) $w['warehouse_id'] ? 'selected' : '' ?>><?= h($w['warehouse_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5">
                <label class="form-label fw-semibold">Sản phẩm</label>
                <select name="product_id" class="form-select" required>
                    <option value="">-- Chọn sản phẩm --</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['product_id'] ?>" <?= $checkProdId === (int) $p['product_id'] ? 'selected' : '' ?>><?= h($p['sku'] . ' - ' . $p['product_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-fill">
                    <i class="bi bi-clipboard-check me-1"></i>Kiểm kê
                </button>
                <?php if ($checkResult): ?>
                    <a href="/admin/stocktakes/" class="btn btn-outline-secondary">Đặt lại</a>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <!-- Bước 2: Hiển thị ngay số lượng tồn & lưu phiếu đối chiếu -->
    <?php if ($checkResult):
        $sysQty = (int) $checkResult['system_quantity'];
        $statusBadge = $sysQty <= 0
            ? '<span class="badge bg-dark">Hết hàng</span>'
            : ($sysQty <= 10 ? '<span class="badge bg-danger">Tồn thấp</span>' : '<span class="badge bg-success">Ổn định</span>');
    ?>
    <div class="card border-primary shadow-sm mb-4">
        <div class="card-header bg-primary-subtle text-primary-emphasis fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="bi bi-box-seam me-1"></i>Kết quả kiểm kê tại <?= h($checkResult['warehouse_name']) ?></span>
            <span class="small fw-normal">Cập nhật gần nhất: <?= h($checkResult['updated_at'] ?: 'Chưa có phát sinh tại kho này') ?></span>
        </div>
        <div class="card-body">
            <div class="row g-3 align-items-center mb-3 pb-3 border-bottom">
                <div class="col-md-7">
                    <div class="small text-muted">Sản phẩm đang kiểm kê</div>
                    <div class="fs-5 fw-bold">
                        <code><?= h($checkResult['sku']) ?></code> — <?= h($checkResult['product_name']) ?>
                    </div>
                </div>
                <div class="col-md-5 text-md-end">
                    <div class="small text-muted">Số lượng hiện có trên hệ thống</div>
                    <div class="d-inline-flex align-items-center gap-2 mt-1">
                        <span class="fs-3 fw-bold text-primary"><?= number_format($sysQty, 0, ',', '.') ?></span>
                        <span class="text-muted"><?= h($checkResult['unit']) ?></span>
                        <?= $statusBadge ?>
                    </div>
                </div>
            </div>

            <form method="POST" action="/admin/stocktakes/" class="row g-2 align-items-end">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="warehouse_id" value="<?= (int) $checkResult['warehouse_id'] ?>">
                <input type="hidden" name="product_id" value="<?= (int) $checkResult['product_id'] ?>">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Số lượng thực tế đếm được</label>
                    <input type="number" id="actualInput" name="actual_quantity" class="form-control" min="0" value="<?= $sysQty ?>" oninput="updateDiffPreview(<?= $sysQty ?>)" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Chênh lệch</label>
                    <div id="diffPreview" class="form-control bg-light fw-bold text-center text-success">0 (Khớp)</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Ghi chú (tùy chọn)</label>
                    <input type="text" name="note" class="form-control" placeholder="Ví dụ: Khớp sổ sách / Hàng hỏng...">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-success w-100">
                        <i class="bi bi-check2-circle me-1"></i>Lưu phiếu kiểm kê
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle">
            <thead class="table-dark">
                <tr>
                    <th>Mã phiếu</th>
                    <th>Ngày kiểm kê</th>
                    <th>Kho hàng</th>
                    <th>Sản phẩm</th>
                    <th class="text-end">Tồn hệ thống</th>
                    <th class="text-end">Thực tế</th>
                    <th class="text-end">Chênh lệch</th>
                    <th>Ghi chú</th>
                    <th>Trạng thái</th>
                </tr>
            </thead>
            <tbody>
            <?php while ($r = $list->fetch_assoc()):
                $badgeClass = match ($r['status']) {
                    'CONFIRMED' => 'bg-success',
                    'REJECTED'  => 'bg-danger',
                    default     => 'bg-secondary',
                };
            ?>
                <tr>
                    <td><strong>#KK<?= (int) $r['stocktake_id'] ?></strong></td>
                    <td class="small"><?= h($r['stocktake_date']) ?></td>
                    <td><?= h($r['warehouse_name']) ?></td>
                    <td><code><?= h($r['sku']) ?></code> <?= h($r['product_name']) ?></td>
                    <td class="text-end"><?= (int) $r['system_quantity'] ?></td>
                    <td class="text-end"><?= (int) $r['actual_quantity'] ?></td>
                    <td class="text-end fw-bold <?= (int) $r['difference'] < 0 ? 'text-danger' : ((int) $r['difference'] > 0 ? 'text-success' : '') ?>"><?= (int) $r['difference'] ?></td>
                    <td class="small"><?= h($r['note'] ?: '-') ?></td>
                    <td><span class="badge <?= $badgeClass ?>"><?= h(wms_status_label($r['status'])) ?></span></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>
<script>
function updateDiffPreview(sysQty) {
    const val = parseInt(document.getElementById('actualInput').value, 10);
    const box = document.getElementById('diffPreview');
    if (isNaN(val)) {
        box.textContent = '-';
        box.className = 'form-control bg-light fw-bold text-center text-muted';
        return;
    }
    const diff = val - sysQty;
    if (diff === 0) {
        box.textContent = '0 (Khớp)';
        box.className = 'form-control bg-light fw-bold text-center text-success';
    } else if (diff > 0) {
        box.textContent = '+' + diff + ' (Dư)';
        box.className = 'form-control bg-light fw-bold text-center text-primary';
    } else {
        box.textContent = diff + ' (Thiếu)';
        box.className = 'form-control bg-light fw-bold text-center text-danger';
    }
}
</script>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>