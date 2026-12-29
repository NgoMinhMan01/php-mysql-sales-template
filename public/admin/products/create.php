<?php
require_once '/var/www/src/helpers/wms.php';
wms_require_login(['ADMIN', 'MANAGER']);
$error = '';

$categories = $conn->query("SELECT category_id, category_name FROM categories ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);
$suppliers  = $conn->query("SELECT supplier_id, supplier_name FROM suppliers ORDER BY supplier_name")->fetch_all(MYSQLI_ASSOC);
$warehouses = $conn->query("SELECT warehouse_id, warehouse_name FROM warehouses ORDER BY warehouse_id")->fetch_all(MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sku    = trim($_POST['sku'] ?? '');
    $name   = trim($_POST['product_name'] ?? '');
    $catId  = (int) ($_POST['category_id'] ?? 0);
    $supId  = (int) ($_POST['supplier_id'] ?? 0);
    $unit   = trim($_POST['unit'] ?? '');
    $buy    = (float) ($_POST['purchase_price'] ?? 0);
    $sell   = (float) ($_POST['selling_price'] ?? 0);
    $qty    = filter_var($_POST['quantity'] ?? 0, FILTER_VALIDATE_INT);
    $whId   = (int) ($_POST['warehouse_id'] ?? 0);
    $desc   = trim($_POST['description'] ?? '');

    if ($sku === '' || $name === '' || $unit === '' || $catId <= 0 || $supId <= 0) {
        $error = 'Vui lòng nhập đầy đủ mã hàng, tên sản phẩm, đơn vị tính, danh mục và nhà cung cấp.';
    } elseif ($qty === false || $qty < 0) {
        $error = 'Số lượng tồn kho phải là số nguyên không âm (>= 0).';
    } elseif ($qty > 0 && $whId <= 0) {
        $error = 'Vui lòng chọn kho lưu trữ cho số lượng tồn kho ban đầu.';
    }

    $imagePath = null;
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
                INSERT INTO products (product_name, category_id, supplier_id, sku, unit, purchase_price, selling_price, quantity, description, image)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('siissddiss', $name, $catId, $supId, $sku, $unit, $buy, $sell, $qty, $desc, $imagePath);
            $stmt->execute();
            $productId = (int) $conn->insert_id;
            $stmt->close();

            if ($whId > 0) {
                $stmtInv = $conn->prepare("
                    INSERT INTO inventory (warehouse_id, product_id, quantity_in_stock)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE quantity_in_stock = VALUES(quantity_in_stock)
                ");
                $stmtInv->bind_param('iii', $whId, $productId, $qty);
                $stmtInv->execute();
                $stmtInv->close();
                wms_sync_product_total($conn, $productId);
            }

            wms_log($conn, 'CREATE_PRODUCT', 'products', $productId);
            $conn->commit(); $inTx = false;
            header('Location: /admin/products/');
            exit;
        } catch (mysqli_sql_exception $e) {
            if ($inTx) $conn->rollback();
            if ($imagePath !== null && is_file('/var/www/html' . $imagePath)) {
                @unlink('/var/www/html' . $imagePath);
            }
            $error = ((int) $e->getCode() === 1062) ? 'Mã hàng đã tồn tại, vui lòng nhập mã khác.' : $e->getMessage();
        }
    }
}

$pageTitle = 'Thêm sản phẩm';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Thêm sản phẩm mới</h2>
    <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
    <form method="POST" enctype="multipart/form-data" class="card shadow-sm p-4">
        <div class="row mb-3">
            <div class="col-md-4"><label class="form-label">Mã hàng</label><input name="sku" class="form-control" value="<?= h($_POST['sku'] ?? '') ?>" required></div>
            <div class="col-md-8"><label class="form-label">Tên sản phẩm</label><input name="product_name" class="form-control" value="<?= h($_POST['product_name'] ?? '') ?>" required></div>
        </div>
        <div class="row mb-3">
            <div class="col-md-4">
                <label class="form-label">Danh mục</label>
                <select name="category_id" class="form-select" required>
                    <option value="">-- Chọn danh mục --</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int) $c['category_id'] ?>" <?= (int) ($_POST['category_id'] ?? 0) === (int) $c['category_id'] ? 'selected' : '' ?>><?= h($c['category_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Nhà cung cấp</label>
                <select name="supplier_id" class="form-select" required>
                    <option value="">-- Chọn nhà cung cấp --</option>
                    <?php foreach ($suppliers as $s): ?>
                        <option value="<?= (int) $s['supplier_id'] ?>" <?= (int) ($_POST['supplier_id'] ?? 0) === (int) $s['supplier_id'] ? 'selected' : '' ?>><?= h($s['supplier_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4"><label class="form-label">Đơn vị tính</label><input name="unit" class="form-control" placeholder="Cái, Hộp, Bộ..." value="<?= h($_POST['unit'] ?? '') ?>" required></div>
        </div>
        <div class="row mb-3">
            <div class="col-md-3"><label class="form-label">Giá nhập (VNĐ)</label><input type="number" name="purchase_price" class="form-control" min="0" step="0.01" value="<?= h($_POST['purchase_price'] ?? 0) ?>" required></div>
            <div class="col-md-3"><label class="form-label">Giá bán (VNĐ)</label><input type="number" name="selling_price" class="form-control" min="0" step="0.01" value="<?= h($_POST['selling_price'] ?? 0) ?>" required></div>
            <div class="col-md-3"><label class="form-label">Số lượng tồn kho</label><input type="number" name="quantity" class="form-control" min="0" value="<?= h($_POST['quantity'] ?? 0) ?>" required></div>
            <div class="col-md-3">
                <label class="form-label">Kho lưu trữ</label>
                <select name="warehouse_id" class="form-select" required>
                    <?php foreach ($warehouses as $w):
                        $selectedWh = isset($_POST['warehouse_id']) ? (int) $_POST['warehouse_id'] : (int) ($warehouses[0]['warehouse_id'] ?? 0);
                    ?>
                        <option value="<?= (int) $w['warehouse_id'] ?>" <?= $selectedWh === (int) $w['warehouse_id'] ? 'selected' : '' ?>><?= h($w['warehouse_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="mb-3"><label class="form-label">Mô tả</label><textarea name="description" class="form-control" rows="3"><?= h($_POST['description'] ?? '') ?></textarea></div>
        <div class="mb-3"><label class="form-label">Hình ảnh</label><input type="file" name="image" class="form-control" accept="image/*"></div>
        <div class="d-flex justify-content-between">
            <a href="/admin/products/" class="btn btn-secondary">Quay lại</a>
            <button class="btn btn-primary">Lưu sản phẩm</button>
        </div>
    </form>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>