<?php
require_once '/var/www/src/helpers/wms.php';
$user = wms_require_login();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wms_require_login(['ADMIN', 'MANAGER']);
    $action = $_POST['action'] ?? 'create';
    try {
        if ($action === 'delete') {
            $id = (int) ($_POST['category_id'] ?? 0);
            $stmt = $conn->prepare("DELETE FROM categories WHERE category_id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            wms_log($conn, 'DELETE_CATEGORY', 'categories', $id);
            $msg = 'Đã xóa danh mục.';
        } else {
            $name = trim($_POST['category_name'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            if ($name === '') throw new Exception('Tên danh mục không được để trống.');
            if ($action === 'update') {
                $id = (int) ($_POST['category_id'] ?? 0);
                $stmt = $conn->prepare("UPDATE categories SET category_name=?, description=? WHERE category_id=?");
                $stmt->bind_param('ssi', $name, $desc, $id);
                $stmt->execute();
                wms_log($conn, 'UPDATE_CATEGORY', 'categories', $id);
                $msg = 'Đã cập nhật danh mục.';
            } else {
                $stmt = $conn->prepare("INSERT INTO categories (category_name, description) VALUES (?, ?)");
                $stmt->bind_param('ss', $name, $desc);
                $stmt->execute();
                wms_log($conn, 'CREATE_CATEGORY', 'categories', (int) $conn->insert_id);
                $msg = 'Đã thêm danh mục.';
            }
        }
    } catch (mysqli_sql_exception $e) {
        $err = ((int) $e->getCode() === 1451) ? 'Không thể xóa danh mục đang có sản phẩm.' : (((int) $e->getCode() === 1062) ? 'Tên danh mục đã tồn tại.' : $e->getMessage());
    } catch (Throwable $e) { $err = $e->getMessage(); }
}

$editRow = null;
if (isset($_GET['edit'])) {
    $eid = (int) $_GET['edit'];
    $st = $conn->prepare("SELECT * FROM categories WHERE category_id = ?");
    $st->bind_param('i', $eid); $st->execute();
    $editRow = $st->get_result()->fetch_assoc();
}
$rows = $conn->query("SELECT * FROM categories ORDER BY category_id DESC");

$pageTitle = 'Danh mục';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Quản lý danh mục sản phẩm</h2>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

    <?php if (in_array($user['role'], ['ADMIN', 'MANAGER'], true)): ?>
    <form method="POST" class="row g-2 mb-3">
        <input type="hidden" name="action" value="<?= $editRow ? 'update' : 'create' ?>">
        <?php if ($editRow): ?><input type="hidden" name="category_id" value="<?= (int) $editRow['category_id'] ?>"><?php endif; ?>
        <div class="col-md-4"><input name="category_name" class="form-control" placeholder="Tên danh mục" value="<?= h($editRow['category_name'] ?? '') ?>" required></div>
        <div class="col-md-6"><input name="description" class="form-control" placeholder="Mô tả" value="<?= h($editRow['description'] ?? '') ?>"></div>
        <div class="col-md-2 d-flex gap-1">
            <button class="btn btn-primary w-100"><?= $editRow ? 'Lưu sửa' : 'Thêm' ?></button>
            <?php if ($editRow): ?><a href="/admin/categories/" class="btn btn-secondary">Hủy</a><?php endif; ?>
        </div>
    </form>
    <?php endif; ?>

    <table class="table table-bordered table-striped align-middle">
        <thead class="table-dark"><tr><th>Mã</th><th>Tên danh mục</th><th>Mô tả</th><th>Ngày tạo</th><th style="width:140px">Thao tác</th></tr></thead>
        <tbody>
        <?php while ($r = $rows->fetch_assoc()): ?>
            <tr>
                <td><?= (int) $r['category_id'] ?></td>
                <td><?= h($r['category_name']) ?></td>
                <td><?= h($r['description']) ?></td>
                <td class="small"><?= h($r['created_at']) ?></td>
                <td>
                    <?php if (in_array($user['role'], ['ADMIN', 'MANAGER'], true)): ?>
                    <a href="?edit=<?= (int) $r['category_id'] ?>" class="btn btn-sm btn-warning">Sửa</a>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Xóa danh mục này?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="category_id" value="<?= (int) $r['category_id'] ?>">
                        <button class="btn btn-sm btn-danger">Xóa</button>
                    </form>
                    <?php else: ?>-<?php endif; ?>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>