<?php
require_once '/var/www/src/helpers/wms.php';
$user = wms_require_login();
$error = '';

$suppliers  = $conn->query("SELECT supplier_id, supplier_name FROM suppliers ORDER BY supplier_name")->fetch_all(MYSQLI_ASSOC);
$warehouses = $conn->query("SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name")->fetch_all(MYSQLI_ASSOC);
$products   = $conn->query("SELECT product_id, sku, product_name, unit, purchase_price FROM products ORDER BY product_name")->fetch_all(MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $supplierId  = (int) ($_POST['supplier_id'] ?? 0);
    $warehouseId = (int) ($_POST['warehouse_id'] ?? 0);
    $note        = trim($_POST['note'] ?? '');
    $prodIds     = $_POST['product_id'] ?? [];
    $qtys        = $_POST['quantity'] ?? [];
    $prices      = $_POST['unit_price'] ?? [];

    $items = [];
    for ($i = 0; $i < count($prodIds); $i++) {
        $pid   = (int) ($prodIds[$i] ?? 0);
        $qty   = (int) ($qtys[$i] ?? 0);
        $price = (float) ($prices[$i] ?? 0);
        if ($pid > 0 && $qty > 0 && $price >= 0) {
            $items[] = ['product_id' => $pid, 'quantity' => $qty, 'unit_price' => $price, 'subtotal' => $qty * $price];
        }
    }

    if ($supplierId <= 0 || $warehouseId <= 0 || empty($items)) {
        $error = 'Vui lòng chọn nhà cung cấp, kho nhận và ít nhất 1 sản phẩm hợp lệ.';
    } else {
        $totalAmount = array_sum(array_column($items, 'subtotal'));
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("INSERT INTO receipts (supplier_id, user_id, warehouse_id, total_amount, note) VALUES (?, ?, ?, ?, ?)");
            $uid = (int) $user['user_id'];
            $stmt->bind_param('iiids', $supplierId, $uid, $warehouseId, $totalAmount, $note);
            $stmt->execute();
            $receiptId = (int) $conn->insert_id;
            $stmt->close();

            $stmtDetail = $conn->prepare("INSERT INTO receipt_details (receipt_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)");
            $stmtInv = $conn->prepare("
                INSERT INTO inventory (warehouse_id, product_id, quantity_in_stock)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE quantity_in_stock = quantity_in_stock + VALUES(quantity_in_stock)
            ");
            foreach ($items as $it) {
                $stmtDetail->bind_param('iiidd', $receiptId, $it['product_id'], $it['quantity'], $it['unit_price'], $it['subtotal']);
                $stmtDetail->execute();
                $stmtInv->bind_param('iii', $warehouseId, $it['product_id'], $it['quantity']);
                $stmtInv->execute();
                wms_sync_product_total($conn, $it['product_id']);
            }
            $stmtDetail->close();
            $stmtInv->close();

            wms_log($conn, 'CREATE_RECEIPT', 'receipts', $receiptId);
            $conn->commit();
            header('Location: /admin/receipts/view.php?id=' . $receiptId);
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $error = 'Lỗi lập phiếu nhập: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Lập phiếu nhập kho';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Lập phiếu nhập kho</h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

    <form method="POST" class="card shadow-sm p-4">
        <div class="row mb-3">
            <div class="col-md-4">
                <label class="form-label">Nhà cung cấp</label>
                <select name="supplier_id" class="form-select" required>
                    <option value="">-- Chọn nhà cung cấp --</option>
                    <?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['supplier_id'] ?>"><?= h($s['supplier_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Kho tiếp nhận</label>
                <select name="warehouse_id" class="form-select" required>
                    <option value="">-- Chọn kho --</option>
                    <?php foreach ($warehouses as $w): ?><option value="<?= (int) $w['warehouse_id'] ?>"><?= h($w['warehouse_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4"><label class="form-label">Ghi chú</label><input type="text" name="note" class="form-control"></div>
        </div>

        <h6 class="mt-2">Danh sách sản phẩm nhập</h6>
        <table class="table table-bordered align-middle" id="itemsTable">
            <thead class="table-light"><tr><th>Sản phẩm</th><th style="width:120px">Số lượng</th><th style="width:170px">Đơn giá nhập</th><th style="width:170px" class="text-end">Thành tiền</th><th style="width:70px"></th></tr></thead>
            <tbody>
                <tr>
                    <td>
                        <select name="product_id[]" class="form-select prod-select" onchange="onProdChange(this)" required>
                            <option value="" data-price="0">-- Chọn sản phẩm --</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= (int) $p['product_id'] ?>" data-price="<?= (float) $p['purchase_price'] ?>"><?= h($p['sku'] . ' - ' . $p['product_name'] . ' (' . $p['unit'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td><input type="number" name="quantity[]" class="form-control qty-input" min="1" value="1" oninput="calcTotal()" required></td>
                    <td><input type="number" name="unit_price[]" class="form-control price-input" min="0" step="0.01" value="0" oninput="calcTotal()" required></td>
                    <td class="text-end fw-semibold row-sub">0 đ</td>
                    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)">Xóa</button></td>
                </tr>
            </tbody>
            <tfoot>
                <tr><th colspan="3" class="text-end">Tổng cộng:</th><th class="text-end text-primary fs-5" id="grandTotal">0 đ</th><th></th></tr>
            </tfoot>
        </table>
        <div class="mb-3"><button type="button" class="btn btn-sm btn-outline-primary" onclick="addRow()">+ Thêm dòng sản phẩm</button></div>
        <div class="d-flex justify-content-between">
            <a href="/admin/receipts/" class="btn btn-secondary">Quay lại</a>
            <button type="submit" class="btn btn-primary">Xác nhận nhập kho</button>
        </div>
    </form>
</div>
<script>
const fmt = n => Math.round(n).toLocaleString('vi-VN') + ' đ';
function onProdChange(sel) {
    const tr = sel.closest('tr');
    const p = sel.options[sel.selectedIndex]?.dataset?.price || 0;
    tr.querySelector('.price-input').value = p;
    calcTotal();
}
function calcTotal() {
    let total = 0;
    document.querySelectorAll('#itemsTable tbody tr').forEach(tr => {
        const q = parseFloat(tr.querySelector('.qty-input').value) || 0;
        const p = parseFloat(tr.querySelector('.price-input').value) || 0;
        const sub = q * p;
        tr.querySelector('.row-sub').textContent = fmt(sub);
        total += sub;
    });
    document.getElementById('grandTotal').textContent = fmt(total);
}
function addRow() {
    const tbody = document.querySelector('#itemsTable tbody');
    const clone = tbody.rows[0].cloneNode(true);
    clone.querySelector('.prod-select').selectedIndex = 0;
    clone.querySelector('.qty-input').value = 1;
    clone.querySelector('.price-input').value = 0;
    clone.querySelector('.row-sub').textContent = '0 đ';
    tbody.appendChild(clone);
}
function removeRow(btn) {
    const rows = document.querySelectorAll('#itemsTable tbody tr');
    if (rows.length > 1) { btn.closest('tr').remove(); calcTotal(); }
}
</script>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>