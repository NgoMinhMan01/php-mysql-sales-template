<?php
require_once '/var/www/src/helpers/wms.php';
wms_require_login(['ADMIN', 'MANAGER']);

$id = (int) ($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM products WHERE product_id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
if (!$product) { header('Location: /admin/products/'); exit; }

$error = '';
$categories = $conn->query("SELECT category_id, category_name FROM categories ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);
$suppliers  = $conn->query("SELECT supplier_id, supplier_name FROM suppliers ORDER BY supplier_name")->fetch_all(MYSQLI_ASSOC);

$stmtWh = $conn->prepare("
    SELECT w.warehouse_id, w.warehouse_name, COALESCE(i.quantity_in_stock, 0) AS qty, i.inventory_id
    FROM warehouses w
    LEFT JOIN inventory i ON i.warehouse_id = w.warehouse_id AND i.product_id = ?
    ORDER BY w.warehouse_id
");
$stmtWh->bind_param('i', $id);
$stmtWh->execute();
$whStocks = $stmtWh->get_result()->fetch_all(MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sku    = trim($_POST['sku'] ?? '');
    $name   = trim($_POST['product_name'] ?? '');
    $catId  = (int) ($_POST['category_id'] ?? 0);
    $supId  = (int) ($_POST['supplier_id'] ?? 0);
    $unit   = trim($_POST['unit'] ?? '');
    $buy    = (float) ($_POST['purchase_price'] ?? 0);
    $sell   = (float) ($_POST['selling_price'] ?? 0);
    $desc   = trim($_POST['description'] ?? '');
    $whQtys = $_POST['wh_qty'] ?? [];
    $imagePath = $product['image'];

    if ($sku === '' || $name === '' || $unit === '' || $catId <= 0 || $supId <= 0) {
        $error = 'Vui lòng nhập đầy đủ thông tin bắt buộc.';
    }

    if ($error === '' && isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Tải ảnh lên thất bại.';
        } else {
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['image']['tmp_name']);
            if (!isset($allowed[$mime]) || $_FILES['image']['size'] > 2 * 1024 * 1024) {
                $error = 'Chỉ chấp nhận tệp ảnh dung lượng tối đa 2MB.';
            } else {
                $dir = '/var/www/html/uploads/products/';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $fname = uniqid('prod_', true) . '.' . $allowed[$mime];
                if (move_uploaded_file($_FILES['image']['tmp_name'], $dir . $fname)) {
                    $imagePath = '/uploads/products/' . $fname;
                }
            }
        }
    }

    if ($error === '') {
        $inTx = false;
        try {
            $conn->begin_transaction(); $inTx = true;
            $stmt = $conn->prepare("
                UPDATE products
                SET product_name=?, category_id=?, supplier_id=?, sku=?, unit=?, purchase_price=?, selling_price=?, description=?, image=?
                WHERE product_id=?
            ");
            $stmt->bind_param('siissddssi', $name, $catId, $supId, $sku, $unit, $buy, $sell, $desc, $imagePath, $id);
            $stmt->execute();
            $stmt->close();

            $stmtInv = $conn->prepare("
                INSERT INTO inventory (warehouse_id, product_id, quantity_in_stock)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE quantity_in_stock = VALUES(quantity_in_stock)
            ");
            foreach ($whStocks as $w) {
                $wid = (int) $w['warehouse_id'];
                if (!isset($whQtys[$wid])) continue;
                $newQty = max(0, (int) $whQtys[$wid]);
                if ($newQty > 0 || $w['inventory_id'] !== null) {
                    $stmtInv->bind_param('iii', $wid, $id, $newQty);
                    $stmtInv->execute();
                }
            }
            $stmtInv->close();

            wms_sync_product_total($conn, $id);
            wms_log($conn, 'UPDATE_PRODUCT', 'products', $id);
            $conn->commit(); $inTx = false;
            header('Location: /admin/products/');
            exit;
        } catch (mysqli_sql_exception $e) {
            if ($inTx) $conn->rollback();
            $error = ((int) $e->getCode() === 1062) ? 'Mã hàng đã tồn tại.' : $e->getMessage();
        }
    }
}

$pageTitle = 'Cập nhật sản phẩm';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Cập nhật sản phẩm #<?= (int) $product['product_id'] ?></h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
    <form method="POST" enctype="multipart/form-data" class="card shadow-sm p-4">
        <div class="row mb-3">
            <div class="col-md-4"><label class="form-label">Mã hàng</label><input name="sku" class="form-control" value="<?= h($product['sku']) ?>" required></div>
            <div class="col-md-8"><label class="form-label">Tên sản phẩm</label><input name="product_name" class="form-control" value="<?= h($product['product_name']) ?>" required></div>
        </div>
        <div class="row mb-3">
            <div class="col-md-4">
                <label class="form-label">Danh mục</label>
                <select name="category_id" class="form-select" required>
                    <?php foreach ($categories as $c): ?><option value="<?= (int) $c['category_id'] ?>" <?= (int) $product['category_id'] === (int) $c['category_id'] ? 'selected' : '' ?>><?= h($c['category_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Nhà cung cấp</label>
                <select name="supplier_id" class="form-select" required>
                    <?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['supplier_id'] ?>" <?= (int) $product['supplier_id'] === (int) $s['supplier_id'] ? 'selected' : '' ?>><?= h($s['supplier_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4"><label class="form-label">Đơn vị tính</label><input name="unit" class="form-control" value="<?= h($product['unit']) ?>" required></div>
        </div>
        <div class="row mb-3">
            <div class="col-md-6"><label class="form-label">Giá nhập (VNĐ)</label><input type="number" name="purchase_price" class="form-control" min="0" step="0.01" value="<?= h($product['purchase_price']) ?>" required></div>
            <div class="col-md-6"><label class="form-label">Giá bán (VNĐ)</label><input type="number" name="selling_price" class="form-control" min="0" step="0.01" value="<?= h($product['selling_price']) ?>" required></div>
        </div>
        <div class="mb-3">
            <label class="form-label fw-semibold">Số lượng tồn kho theo từng kho</label>
            <div class="row g-2">
                <?php foreach ($whStocks as $w): ?>
                    <div class="col-md-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text"><?= h($w['warehouse_name']) ?></span>
                            <input type="number" name="wh_qty[<?= (int) $w['warehouse_id'] ?>]" class="form-control text-end" min="0" value="<?= (int) $w['qty'] ?>" required>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="mb-3"><label class="form-label">Mô tả</label><textarea name="description" class="form-control" rows="3"><?= h($product['description']) ?></textarea></div>
        <div class="mb-3">
            <label class="form-label">Đổi hình ảnh (để trống nếu giữ ảnh cũ)</label>
            <?php if (!empty($product['image'])): ?><div class="mb-2"><img src="<?= h($product['image']) ?>" width="80" class="img-thumbnail"></div><?php endif; ?>
            <input type="file" name="image" class="form-control" accept="image/*">
        </div>
        <div class="d-flex justify-content-between">
            <a href="/admin/products/" class="btn btn-secondary">Quay lại</a>
            <button class="btn btn-primary">Lưu thay đổi</button>
        </div>
    </form>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>