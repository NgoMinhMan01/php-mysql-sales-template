<?php
require_once '/var/www/src/helpers/wms.php';
$user = wms_require_login();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    wms_require_login(['ADMIN', 'MANAGER']);
    $id = (int) ($_POST['product_id'] ?? 0);
    try {
        $stmt = $conn->prepare("DELETE FROM products WHERE product_id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        wms_log($conn, 'DELETE_PRODUCT', 'products', $id);
        $msg = 'Đã xóa sản phẩm.';
    } catch (mysqli_sql_exception $e) {
        $err = ((int) $e->getCode() === 1451) ? 'Không thể xóa sản phẩm đã có tồn kho hoặc phát sinh phiếu nhập/xuất.' : $e->getMessage();
    }
}

$q = trim($_GET['q'] ?? '');
$catFilter = (int) ($_GET['category_id'] ?? 0);
$categories = $conn->query("SELECT category_id, category_name FROM categories ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);

$sql = "
    SELECT p.*, c.category_name, s.supplier_name
    FROM products p
    JOIN categories c ON p.category_id = c.category_id
    JOIN suppliers s ON p.supplier_id = s.supplier_id
    WHERE 1=1
";
$params = []; $types = '';
if ($q !== '') {
    $sql .= " AND (p.sku LIKE ? OR p.product_name LIKE ?)";
    $like = '%' . $q . '%'; $params[] = $like; $params[] = $like; $types .= 'ss';
}
if ($catFilter > 0) {
    $sql .= " AND p.category_id = ?";
    $params[] = $catFilter; $types .= 'i';
}
$sql .= " ORDER BY p.product_id DESC";
$stmt = $conn->prepare($sql);
if ($types !== '') $stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$pageTitle = 'Quản lý sản phẩm';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h4 mb-0">Quản lý sản phẩm</h2>
        <?php if (in_array($user['role'], ['ADMIN', 'MANAGER'], true)): ?>
            <a href="/admin/products/create.php" class="btn btn-primary">+ Thêm sản phẩm</a>
        <?php endif; ?>
    </div>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

    <form class="row g-2 mb-3">
        <div class="col-md-5"><input name="q" value="<?= h($q) ?>" class="form-control" placeholder="Tìm theo mã hàng hoặc tên sản phẩm..."></div>
        <div class="col-md-4">
            <select name="category_id" class="form-select">
                <option value="0">-- Tất cả danh mục --</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int) $c['category_id'] ?>" <?= $catFilter === (int) $c['category_id'] ? 'selected' : '' ?>><?= h($c['category_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3"><button class="btn btn-outline-primary w-100">Tìm kiếm &amp; Lọc</button></div>
    </form>

    <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle">
            <thead class="table-dark">
                <tr><th>Ảnh</th><th>Mã hàng</th><th>Tên sản phẩm</th><th>Danh mục</th><th>Nhà cung cấp</th><th>Đơn vị tính</th><th class="text-end">Giá nhập</th><th class="text-end">Giá bán</th><th class="text-end">Tổng tồn</th><th style="width:130px">Thao tác</th></tr>
            </thead>
            <tbody>
            <?php while ($p = $result->fetch_assoc()): ?>
                <tr>
                    <td>
                        <?php if (!empty($p['image'])): ?>
                            <img src="<?= h($p['image']) ?>" width="56" class="img-thumbnail">
                        <?php else: ?>
                            <span class="badge bg-light text-dark border">Chưa có ảnh</span>
                        <?php endif; ?>
                    </td>
                    <td><code><?= h($p['sku']) ?></code></td>
                    <td><?= h($p['product_name']) ?></td>
                    <td><?= h($p['category_name']) ?></td>
                    <td><?= h($p['supplier_name']) ?></td>
                    <td><?= h($p['unit']) ?></td>
                    <td class="text-end"><?= number_format((float) $p['purchase_price'], 0, ',', '.') ?> đ</td>
                    <td class="text-end"><?= number_format((float) $p['selling_price'], 0, ',', '.') ?> đ</td>
                    <td class="text-end fw-bold"><?= (int) $p['quantity'] ?></td>
                    <td>
                        <?php if (in_array($user['role'], ['ADMIN', 'MANAGER'], true)): ?>
                        <a href="/admin/products/edit.php?id=<?= (int) $p['product_id'] ?>" class="btn btn-sm btn-warning">Sửa</a>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Xác nhận xóa sản phẩm này?')">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="product_id" value="<?= (int) $p['product_id'] ?>">
                            <button class="btn btn-sm btn-danger">Xóa</button>
                        </form>
                        <?php else: ?>-<?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>