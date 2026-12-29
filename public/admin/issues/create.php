<?php
require_once '/var/www/src/helpers/wms.php';
$user = wms_require_login();
$error = '';

$customers  = $conn->query("SELECT customer_id, customer_name FROM customers ORDER BY customer_name")->fetch_all(MYSQLI_ASSOC);
$warehouses = $conn->query("SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name")->fetch_all(MYSQLI_ASSOC);
$products   = $conn->query("SELECT product_id, sku, product_name, unit, selling_price FROM products ORDER BY product_name")->fetch_all(MYSQLI_ASSOC);

$stockMap = [];
$invRes = $conn->query("SELECT warehouse_id, product_id, quantity_in_stock FROM inventory");
while ($row = $invRes->fetch_assoc()) {
    $stockMap[(int) $row['warehouse_id']][(int) $row['product_id']] = (int) $row['quantity_in_stock'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customerId  = (int) ($_POST['customer_id'] ?? 0);
    $warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
    $note        = trim($_POST['note'] ?? '');
    $prodIds     = $_POST['product_id'] ?? [];
    $qtys        = $_POST['quantity'] ?? [];
    $prices      = $_POST['unit_price'] ?? [];

    $items = [];
    $reqByProduct = [];
    for ($i = 0; $i < count($prodIds); $i++) {
        $pid   = (int) ($prodIds[$i] ?? 0);
        $qty   = (int) ($qtys[$i] ?? 0);
        $price = (float) ($prices[$i] ?? 0);
        if ($pid > 0 && $qty > 0 && $price >= 0) {
            $items[] = ['product_id' => $pid, 'quantity' => $qty, 'unit_price' => $price, 'subtotal' => $qty * $price];
            $reqByProduct[$pid] = ($reqByProduct[$pid] ?? 0) + $qty;
        }
    }

    if ($customerId <= 0 || $warehouseId <= 0 || empty($items)) {
        $error = 'Vui lòng chọn khách hàng, kho xuất và ít nhất 1 sản phẩm hợp lệ.';
    } else {
        $totalAmount = array_sum(array_column($items, 'subtotal'));
        $conn->begin_transaction();
        try {
            $stmtLock = $conn->prepare("
                SELECT i.quantity_in_stock, p.product_name
                FROM products p
                LEFT JOIN inventory i ON i.product_id = p.product_id AND i.warehouse_id = ?
                WHERE p.product_id = ?
                FOR UPDATE
            ");
            foreach ($reqByProduct as $pid => $needQty) {
                $stmtLock->bind_param('ii', $warehouseId, $pid);
                $stmtLock->execute();
                $row = $stmtLock->get_result()->fetch_assoc();
                $avail = (int) ($row['quantity_in_stock'] ?? 0);
                if ($avail < $needQty) {
                    throw new Exception('Không đủ tồn kho cho "' . ($row['product_name'] ?? ('#' . $pid)) . '" (khả dụng: ' . $avail . ', yêu cầu: ' . $needQty . ').');
                }
            }
            $stmtLock->close();

            $stmt = $conn->prepare("INSERT INTO issues (customer_id, warehouse_id, user_id, total_amount, note) VALUES (?, ?, ?, ?, ?)");
            $uid = (int) $user['user_id'];
            $stmt->bind_param('iiids', $customerId, $warehouseId, $uid, $totalAmount, $note);
            $stmt->execute();
            $issueId = (int) $conn->insert_id;
            $stmt->close();

            $stmtDetail = $conn->prepare("INSERT INTO issue_details (issue_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)");
            $stmtDeduct = $conn->prepare("UPDATE inventory SET quantity_in_stock = quantity_in_stock - ? WHERE warehouse_id = ? AND product_id = ?");
            foreach ($items as $it) {
                $stmtDetail->bind_param('iiidd', $issueId, $it['product_id'], $it['quantity'], $it['unit_price'], $it['subtotal']);
                $stmtDetail->execute();
                $stmtDeduct->bind_param('iii', $it['quantity'], $warehouseId, $it['product_id']);
                $stmtDeduct->execute();
                wms_sync_product_total($conn, $it['product_id']);
            }
            $stmtDetail->close();
            $stmtDeduct->close();

            wms_log($conn, 'CREATE_ISSUE', 'issues', $issueId);
            $conn->commit();
            header('Location: /admin/issues/view.php?id=' . $issueId);
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}

$pageTitle = 'Lập phiếu xuất kho';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Lập phiếu xuất kho</h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
    <div id="jsStockAlert" class="alert alert-danger d-none"></div>

    <form method="POST" id="issueForm" class="card shadow-sm p-4" onsubmit="return validateBeforeSubmit()">
        <div class="row mb-3">
            <div class="col-md-4">
                <label class="form-label">Khách hàng</label>
                <select name="customer_id" class="form-select" required>
                    <option value="">-- Chọn khách hàng --</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= (int) $c['customer_id'] ?>" <?= (int) ($_POST['customer_id'] ?? 0) === (int) $c['customer_id'] ? 'selected' : '' ?>><?= h($c['customer_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Kho xuất</label>
                <select name="warehouse_id" id="warehouseSelect" class="form-select" onchange="refreshAllStocks()" required>
                    <option value="">-- Chọn kho --</option>
                    <?php foreach ($warehouses as $w): ?>
                        <option value="<?= (int) $w['warehouse_id'] ?>" <?= (int) ($_POST['warehouse_id'] ?? 0) === (int) $w['warehouse_id'] ? 'selected' : '' ?>><?= h($w['warehouse_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4"><label class="form-label">Ghi chú</label><input type="text" name="note" class="form-control" value="<?= h($_POST['note'] ?? '') ?>"></div>
        </div>

        <h6 class="mt-2">Danh sách sản phẩm xuất</h6>
        <table class="table table-bordered align-middle" id="issueTable">
            <thead class="table-light">
                <tr>
                    <th>Sản phẩm</th>
                    <th style="width:110px" class="text-center">Tồn kho</th>
                    <th style="width:150px">Số lượng xuất</th>
                    <th style="width:160px">Đơn giá xuất</th>
                    <th style="width:160px" class="text-end">Thành tiền</th>
                    <th style="width:70px"></th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <select name="product_id[]" class="form-select prod-select" onchange="onIssueProd(this)" required>
                            <option value="" data-price="0">-- Chọn sản phẩm --</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= (int) $p['product_id'] ?>" data-price="<?= (float) $p['selling_price'] ?>"><?= h($p['sku'] . ' - ' . $p['product_name'] . ' (' . $p['unit'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td class="text-center"><span class="badge bg-secondary stock-badge">-</span></td>
                    <td>
                        <input type="number" name="quantity[]" class="form-control qty-input" min="1" value="1" oninput="onQtyChange()" required>
                        <div class="small text-danger row-err d-none mt-1"></div>
                    </td>
                    <td><input type="number" name="unit_price[]" class="form-control price-input" min="0" step="0.01" value="0" oninput="calcIssueTotal()" required></td>
                    <td class="text-end fw-semibold row-sub">0 đ</td>
                    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeIssueRow(this)">Xóa</button></td>
                </tr>
            </tbody>
            <tfoot>
                <tr><th colspan="4" class="text-end">Tổng cộng:</th><th class="text-end text-warning fs-5" id="issueGrandTotal">0 đ</th><th></th></tr>
            </tfoot>
        </table>
        <div class="mb-3"><button type="button" class="btn btn-sm btn-outline-primary" onclick="addIssueRow()">+ Thêm dòng sản phẩm</button></div>
        <div class="d-flex justify-content-between">
            <a href="/admin/issues/" class="btn btn-secondary">Quay lại</a>
            <button type="submit" id="btnSubmitIssue" class="btn btn-warning">Xác nhận xuất kho</button>
        </div>
    </form>
</div>
<script>
const stockMap = <?= json_encode($stockMap) ?>;
const fmt = n => Math.round(n).toLocaleString('vi-VN') + ' đ';

function getAvail(wh, pid) {
    if (!wh || !pid) return null;
    return (stockMap[wh] && stockMap[wh][pid] !== undefined) ? Number(stockMap[wh][pid]) : 0;
}

function validateStocks() {
    const wh = document.getElementById('warehouseSelect').value;
    const rows = document.querySelectorAll('#issueTable tbody tr');
    const totalsByProd = {};
    rows.forEach(tr => {
        const pid = tr.querySelector('.prod-select').value;
        const q = parseInt(tr.querySelector('.qty-input').value, 10) || 0;
        if (pid) totalsByProd[pid] = (totalsByProd[pid] || 0) + q;
    });

    let hasError = false;
    let firstMsg = '';

    rows.forEach(tr => {
        const pid = tr.querySelector('.prod-select').value;
        const badge = tr.querySelector('.stock-badge');
        const qtyInput = tr.querySelector('.qty-input');
        const errBox = tr.querySelector('.row-err');

        qtyInput.classList.remove('is-invalid');
        errBox.classList.add('d-none');
        errBox.textContent = '';

        if (!wh || !pid) {
            badge.textContent = '-';
            badge.className = 'badge bg-secondary stock-badge';
            qtyInput.removeAttribute('max');
            return;
        }

        const avail = getAvail(wh, pid);
        const totalReq = totalsByProd[pid] || 0;
        badge.textContent = avail;
        badge.className = 'badge stock-badge ' + (avail > 0 ? 'bg-success' : 'bg-danger');
        qtyInput.max = avail;

        if (avail <= 0) {
            hasError = true;
            const msg = 'Sản phẩm này hiện đã hết hàng tại kho đã chọn.';
            errBox.textContent = 'Hết hàng tại kho này';
            errBox.classList.remove('d-none');
            qtyInput.classList.add('is-invalid');
            if (!firstMsg) firstMsg = msg;
        } else if (totalReq > avail) {
            hasError = true;
            const msg = 'Số lượng xuất (' + totalReq + ') vượt quá tồn kho khả dụng (' + avail + ').';
            errBox.textContent = 'Vượt tồn kho (tối đa ' + avail + ')';
            errBox.classList.remove('d-none');
            qtyInput.classList.add('is-invalid');
            if (!firstMsg) firstMsg = msg;
        }
    });

    const alertBox = document.getElementById('jsStockAlert');
    const submitBtn = document.getElementById('btnSubmitIssue');
    if (hasError) {
        alertBox.textContent = firstMsg;
        alertBox.classList.remove('d-none');
        submitBtn.disabled = true;
    } else {
        alertBox.classList.add('d-none');
        submitBtn.disabled = false;
    }
    return !hasError;
}

function refreshAllStocks() {
    validateStocks();
}
function onIssueProd(sel) {
    const tr = sel.closest('tr');
    tr.querySelector('.price-input').value = sel.options[sel.selectedIndex]?.dataset?.price || 0;
    calcIssueTotal();
    validateStocks();
}
function onQtyChange() {
    calcIssueTotal();
    validateStocks();
}
function calcIssueTotal() {
    let total = 0;
    document.querySelectorAll('#issueTable tbody tr').forEach(tr => {
        const q = parseFloat(tr.querySelector('.qty-input').value) || 0;
        const p = parseFloat(tr.querySelector('.price-input').value) || 0;
        const sub = q * p;
        tr.querySelector('.row-sub').textContent = fmt(sub);
        total += sub;
    });
    document.getElementById('issueGrandTotal').textContent = fmt(total);
}
function addIssueRow() {
    const tbody = document.querySelector('#issueTable tbody');
    const clone = tbody.rows[0].cloneNode(true);
    clone.querySelector('.prod-select').selectedIndex = 0;
    clone.querySelector('.qty-input').value = 1;
    clone.querySelector('.qty-input').classList.remove('is-invalid');
    clone.querySelector('.qty-input').removeAttribute('max');
    clone.querySelector('.row-err').classList.add('d-none');
    clone.querySelector('.price-input').value = 0;
    clone.querySelector('.row-sub').textContent = '0 đ';
    clone.querySelector('.stock-badge').textContent = '-';
    clone.querySelector('.stock-badge').className = 'badge bg-secondary stock-badge';
    tbody.appendChild(clone);
    validateStocks();
}
function removeIssueRow(btn) {
    const rows = document.querySelectorAll('#issueTable tbody tr');
    if (rows.length > 1) {
        btn.closest('tr').remove();
        calcIssueTotal();
        validateStocks();
    }
}
function validateBeforeSubmit() {
    return validateStocks();
}
document.addEventListener('DOMContentLoaded', () => {
    calcIssueTotal();
    validateStocks();
});
</script>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>