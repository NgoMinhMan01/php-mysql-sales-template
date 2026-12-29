<?php
require_once '/var/www/src/helpers/wms.php';
$user = wms_require_login();
$canEdit = in_array($user['role'], ['ADMIN', 'MANAGER'], true);
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wms_require_login(['ADMIN', 'MANAGER']);
    $action = $_POST['action'] ?? '';
    $inTx = false;

    try {
        if ($action === 'update_qty') {
            $invId  = (int) ($_POST['inventory_id'] ?? 0);
            $newQty = filter_var($_POST['quantity_in_stock'] ?? null, FILTER_VALIDATE_INT);
            if ($invId <= 0 || $newQty === false || $newQty < 0) {
                throw new Exception('Số lượng tồn kho phải là số nguyên không âm (>= 0).');
            }

            $conn->begin_transaction(); $inTx = true;
            $stFind = $conn->prepare("SELECT product_id, quantity_in_stock FROM inventory WHERE inventory_id = ? FOR UPDATE");
            $stFind->bind_param('i', $invId);
            $stFind->execute();
            $cur = $stFind->get_result()->fetch_assoc();
            $stFind->close();

            if (!$cur) {
                throw new Exception('Không tìm thấy bản ghi tồn kho.');
            }

            $stUp = $conn->prepare("UPDATE inventory SET quantity_in_stock = ? WHERE inventory_id = ?");
            $stUp->bind_param('ii', $newQty, $invId);
            $stUp->execute();
            $stUp->close();

            wms_sync_product_total($conn, (int) $cur['product_id']);
            wms_log($conn, 'ADJUST_INVENTORY (' . (int) $cur['quantity_in_stock'] . ' -> ' . $newQty . ')', 'inventory', $invId);

            $conn->commit(); $inTx = false;
            $msg = 'Đã cập nhật tồn kho từ ' . (int) $cur['quantity_in_stock'] . ' thành ' . $newQty . '.';
        } elseif ($action === 'upsert_qty') {
            $whId   = (int) ($_POST['warehouse_id'] ?? 0);
            $prodId = (int) ($_POST['product_id'] ?? 0);
            $newQty = filter_var($_POST['quantity_in_stock'] ?? null, FILTER_VALIDATE_INT);
            if ($whId <= 0 || $prodId <= 0 || $newQty === false || $newQty < 0) {
                throw new Exception('Vui lòng chọn kho, sản phẩm và nhập số lượng >= 0.');
            }

            $conn->begin_transaction(); $inTx = true;
            $stUp = $conn->prepare("
                INSERT INTO inventory (warehouse_id, product_id, quantity_in_stock)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE quantity_in_stock = VALUES(quantity_in_stock)
            ");
            $stUp->bind_param('iii', $whId, $prodId, $newQty);
            $stUp->execute();
            $stUp->close();

            $stId = $conn->prepare("SELECT inventory_id FROM inventory WHERE warehouse_id = ? AND product_id = ?");
            $stId->bind_param('ii', $whId, $prodId);
            $stId->execute();
            $invId = (int) ($stId->get_result()->fetch_row()[0] ?? 0);
            $stId->close();

            wms_sync_product_total($conn, $prodId);
            wms_log($conn, 'SET_INVENTORY (= ' . $newQty . ')', 'inventory', $invId);

            $conn->commit(); $inTx = false;
            $msg = 'Đã thiết lập số lượng tồn kho thành công.';
        }
    } catch (Throwable $e) {
        if ($inTx) { $conn->rollback(); }
        $err = $e->getMessage();
    }
}

$whFilter   = (int) ($_GET['warehouse_id'] ?? 0);
$q          = trim($_GET['q'] ?? '');
$warehouses = $conn->query("SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_name")->fetch_all(MYSQLI_ASSOC);
$products   = $conn->query("SELECT product_id, sku, product_name FROM products ORDER BY product_name")->fetch_all(MYSQLI_ASSOC);

$sql = "
    SELECT i.inventory_id, w.warehouse_name, p.sku, p.product_name, p.unit, i.quantity_in_stock, i.updated_at
    FROM inventory i
    JOIN warehouses w ON i.warehouse_id = w.warehouse_id
    JOIN products p ON i.product_id = p.product_id
    WHERE 1=1
";
$params = []; $types = '';
if ($whFilter > 0) { $sql .= " AND i.warehouse_id = ?"; $params[] = $whFilter; $types .= 'i'; }
if ($q !== '') {
    $sql .= " AND (p.sku LIKE ? OR p.product_name LIKE ?)";
    $like = '%' . $q . '%'; $params[] = $like; $params[] = $like; $types .= 'ss';
}
$sql .= " ORDER BY w.warehouse_name, p.product_name";
$stmt = $conn->prepare($sql);
if ($types !== '') $stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result();

$pageTitle = 'Tồn kho';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Theo dõi &amp; điều chỉnh tồn kho theo kho hàng</h2>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

    <?php if ($canEdit): ?>
    <form method="POST" class="card shadow-sm p-3 mb-4" onsubmit="return confirm('Xác nhận thiết lập số lượng tồn kho cho sản phẩm tại kho này?')">
        <input type="hidden" name="action" value="upsert_qty">
        <div class="fw-semibold mb-2">Thiết lập / Khởi tạo tồn kho (Admin &amp; Quản lý kho)</div>
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small mb-1">Kho hàng</label>
                <select name="warehouse_id" class="form-select form-select-sm" required>
                    <option value="">-- Chọn kho --</option>
                    <?php foreach ($warehouses as $w): ?>
                        <option value="<?= (int) $w['warehouse_id'] ?>"><?= h($w['warehouse_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Sản phẩm</label>
                <select name="product_id" class="form-select form-select-sm" required>
                    <option value="">-- Chọn sản phẩm --</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['product_id'] ?>"><?= h($p['sku'] . ' - ' . $p['product_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Số lượng tồn</label>
                <input type="number" name="quantity_in_stock" class="form-control form-control-sm" min="0" value="0" required>
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100">Lưu tồn kho</button>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <form class="row g-2 mb-3">
        <div class="col-md-4">
            <select name="warehouse_id" class="form-select">
                <option value="0">-- Tất cả kho --</option>
                <?php foreach ($warehouses as $w): ?>
                    <option value="<?= (int) $w['warehouse_id'] ?>" <?= $whFilter === (int) $w['warehouse_id'] ? 'selected' : '' ?>><?= h($w['warehouse_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-5"><input name="q" class="form-control" value="<?= h($q) ?>" placeholder="Tìm theo mã hàng hoặc tên sản phẩm..."></div>
        <div class="col-md-3"><button class="btn btn-outline-primary w-100">Lọc tồn kho</button></div>
    </form>

    <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle">
            <thead class="table-dark">
                <tr>
                    <th>Kho</th>
                    <th>Mã hàng</th>
                    <th>Tên sản phẩm</th>
                    <th>Đơn vị tính</th>
                    <th class="text-end">Số lượng tồn</th>
                    <th>Trạng thái</th>
                    <th>Cập nhật</th>
                    <?php if ($canEdit): ?><th style="width:190px">Chỉnh tồn kho</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php while ($r = $rows->fetch_assoc()): $qty = (int) $r['quantity_in_stock']; ?>
                <tr>
                    <td><?= h($r['warehouse_name']) ?></td>
                    <td><code><?= h($r['sku']) ?></code></td>
                    <td><?= h($r['product_name']) ?></td>
                    <td><?= h($r['unit']) ?></td>
                    <td class="text-end fw-bold"><?= $qty ?></td>
                    <td>
                        <?php if ($qty <= 0): ?><span class="badge bg-dark">Hết hàng</span>
                        <?php elseif ($qty <= 10): ?><span class="badge bg-danger">Tồn thấp</span>
                        <?php else: ?><span class="badge bg-success">Ổn định</span><?php endif; ?>
                    </td>
                    <td class="small"><?= h($r['updated_at']) ?></td>
                    <?php if ($canEdit): ?>
                    <td>
                        <form method="POST" class="d-flex gap-1" onsubmit="return confirm('Xác nhận đổi tồn kho của <?= h($r['sku']) ?>?')">
                            <input type="hidden" name="action" value="update_qty">
                            <input type="hidden" name="inventory_id" value="<?= (int) $r['inventory_id'] ?>">
                            <input type="number" name="quantity_in_stock" class="form-control form-control-sm text-end" min="0" value="<?= $qty ?>" required>
                            <button class="btn btn-sm btn-warning">Lưu</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>