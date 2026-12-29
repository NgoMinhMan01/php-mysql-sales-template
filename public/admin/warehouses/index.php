<?php
require_once '/var/www/src/helpers/wms.php';
$user = wms_require_login();
$canEdit = in_array($user['role'], ['ADMIN', 'MANAGER'], true);
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wms_require_login(['ADMIN', 'MANAGER']);
    $type = $_POST['form_type'] ?? '';
    try {
        if ($type === 'create_warehouse') {
            $name = trim($_POST['warehouse_name'] ?? '');
            $addr = trim($_POST['address'] ?? '');
            $mgr  = (int) ($_POST['manager_id'] ?? 0) ?: null;
            if ($name === '') throw new Exception('Tên kho không được để trống.');
            $stmt = $conn->prepare("INSERT INTO warehouses (warehouse_name, address, manager_id) VALUES (?, ?, ?)");
            $stmt->bind_param('ssi', $name, $addr, $mgr);
            $stmt->execute();
            wms_log($conn, 'CREATE_WAREHOUSE', 'warehouses', (int) $conn->insert_id);
            $msg = 'Đã thêm kho hàng mới.';
        } elseif ($type === 'update_warehouse') {
            $id   = (int) ($_POST['warehouse_id'] ?? 0);
            $name = trim($_POST['warehouse_name'] ?? '');
            $addr = trim($_POST['address'] ?? '');
            $mgr  = (int) ($_POST['manager_id'] ?? 0) ?: null;
            if ($id <= 0 || $name === '') throw new Exception('Tên kho không được để trống.');
            $stmt = $conn->prepare("UPDATE warehouses SET warehouse_name = ?, address = ?, manager_id = ? WHERE warehouse_id = ?");
            $stmt->bind_param('ssii', $name, $addr, $mgr, $id);
            $stmt->execute();
            wms_log($conn, 'UPDATE_WAREHOUSE', 'warehouses', $id);
            $msg = 'Đã cập nhật thông tin kho hàng #' . $id . '.';
        } elseif ($type === 'delete_warehouse') {
            $id = (int) ($_POST['warehouse_id'] ?? 0);
            $stmt = $conn->prepare("DELETE FROM warehouses WHERE warehouse_id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            wms_log($conn, 'DELETE_WAREHOUSE', 'warehouses', $id);
            $msg = 'Đã xóa kho hàng.';
        } elseif ($type === 'create_location') {
            $whId = (int) ($_POST['warehouse_id'] ?? 0);
            $code = trim($_POST['location_code'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            if ($whId <= 0 || $code === '') throw new Exception('Vui lòng chọn kho và nhập mã vị trí.');
            $stmt = $conn->prepare("INSERT INTO storage_locations (warehouse_id, location_code, description) VALUES (?, ?, ?)");
            $stmt->bind_param('iss', $whId, $code, $desc);
            $stmt->execute();
            wms_log($conn, 'CREATE_LOCATION', 'storage_locations', (int) $conn->insert_id);
            $msg = 'Đã thêm vị trí lưu trữ mới.';
        } elseif ($type === 'update_location') {
            $lid  = (int) ($_POST['location_id'] ?? 0);
            $whId = (int) ($_POST['warehouse_id'] ?? 0);
            $code = trim($_POST['location_code'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            if ($lid <= 0 || $whId <= 0 || $code === '') throw new Exception('Vui lòng chọn kho và nhập mã vị trí.');
            $stmt = $conn->prepare("UPDATE storage_locations SET warehouse_id = ?, location_code = ?, description = ? WHERE location_id = ?");
            $stmt->bind_param('issi', $whId, $code, $desc, $lid);
            $stmt->execute();
            wms_log($conn, 'UPDATE_LOCATION', 'storage_locations', $lid);
            $msg = 'Đã cập nhật vị trí lưu trữ.';
        } elseif ($type === 'delete_location') {
            $lid = (int) ($_POST['location_id'] ?? 0);
            $stmt = $conn->prepare("DELETE FROM storage_locations WHERE location_id = ?");
            $stmt->bind_param('i', $lid);
            $stmt->execute();
            wms_log($conn, 'DELETE_LOCATION', 'storage_locations', $lid);
            $msg = 'Đã xóa vị trí lưu trữ.';
        }
    } catch (mysqli_sql_exception $e) {
        if ((int) $e->getCode() === 1451) {
            $err = 'Không thể xóa kho đang có vị trí lưu trữ, tồn kho hoặc phiếu nhập/xuất liên quan.';
        } elseif ((int) $e->getCode() === 1062) {
            $err = 'Mã vị trí đã tồn tại, vui lòng nhập mã khác.';
        } else {
            $err = $e->getMessage();
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

$editWh = null;
$editLoc = null;
if ($canEdit && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isset($_GET['edit_wh'])) {
        $ewid = (int) $_GET['edit_wh'];
        $st = $conn->prepare("SELECT * FROM warehouses WHERE warehouse_id = ?");
        $st->bind_param('i', $ewid);
        $st->execute();
        $editWh = $st->get_result()->fetch_assoc();
    }
    if (isset($_GET['edit_loc'])) {
        $elid = (int) $_GET['edit_loc'];
        $st = $conn->prepare("SELECT * FROM storage_locations WHERE location_id = ?");
        $st->bind_param('i', $elid);
        $st->execute();
        $editLoc = $st->get_result()->fetch_assoc();
    }
}

$managers = $conn->query("SELECT user_id, full_name FROM users ORDER BY full_name")->fetch_all(MYSQLI_ASSOC);
$warehouses = $conn->query("
    SELECT w.*, u.full_name AS manager_name
    FROM warehouses w LEFT JOIN users u ON w.manager_id = u.user_id
    ORDER BY w.warehouse_id
")->fetch_all(MYSQLI_ASSOC);
$locations = $conn->query("
    SELECT sl.*, w.warehouse_name
    FROM storage_locations sl JOIN warehouses w ON sl.warehouse_id = w.warehouse_id
    ORDER BY w.warehouse_name, sl.location_code
");

$pageTitle = 'Kho & Vị trí lưu trữ';
require_once '/var/www/src/includes/admin/header.php';
require_once '/var/www/src/includes/admin/navbar.php';
?>
<div class="container my-4">
    <h2 class="h4 mb-3">Quản lý kho &amp; vị trí lưu trữ</h2>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Danh sách kho hàng</div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0 align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Mã</th>
                                <th>Tên kho</th>
                                <th>Địa chỉ</th>
                                <th>Người quản lý</th>
                                <?php if ($canEdit): ?><th style="width:115px">Thao tác</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($warehouses as $w): ?>
                            <tr>
                                <td><?= (int) $w['warehouse_id'] ?></td>
                                <td><?= h($w['warehouse_name']) ?></td>
                                <td><?= h($w['address']) ?></td>
                                <td><?= h($w['manager_name'] ?? '-') ?></td>
                                <?php if ($canEdit): ?>
                                <td>
                                    <div class="d-flex gap-1">
                                        <a href="?edit_wh=<?= (int) $w['warehouse_id'] ?>" class="btn btn-sm btn-warning py-0">Sửa</a>
                                        <form method="POST" action="/admin/warehouses/" onsubmit="return confirm('Xác nhận xóa kho hàng này?')">
                                            <input type="hidden" name="form_type" value="delete_warehouse">
                                            <input type="hidden" name="warehouse_id" value="<?= (int) $w['warehouse_id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger py-0">Xóa</button>
                                        </form>
                                    </div>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if ($canEdit): ?>
            <form method="POST" action="/admin/warehouses/" class="card shadow-sm p-3 <?= $editWh ? 'border-warning' : '' ?>">
                <input type="hidden" name="form_type" value="<?= $editWh ? 'update_warehouse' : 'create_warehouse' ?>">
                <?php if ($editWh): ?>
                    <input type="hidden" name="warehouse_id" value="<?= (int) $editWh['warehouse_id'] ?>">
                <?php endif; ?>
                <h6 class="mb-2"><?= $editWh ? ('Chỉnh sửa kho #' . (int) $editWh['warehouse_id']) : 'Thêm kho mới' ?></h6>
                <input name="warehouse_name" class="form-control mb-2" placeholder="Tên kho" value="<?= h($editWh['warehouse_name'] ?? '') ?>" required>
                <input name="address" class="form-control mb-2" placeholder="Địa chỉ kho" value="<?= h($editWh['address'] ?? '') ?>">
                <select name="manager_id" class="form-select mb-2">
                    <option value="">-- Người quản lý --</option>
                    <?php foreach ($managers as $m): ?>
                        <option value="<?= (int) $m['user_id'] ?>" <?= (int) ($editWh['manager_id'] ?? 0) === (int) $m['user_id'] ? 'selected' : '' ?>><?= h($m['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="d-flex gap-2">
                    <button class="btn <?= $editWh ? 'btn-warning' : 'btn-primary' ?> btn-sm flex-fill"><?= $editWh ? 'Lưu chỉnh sửa kho' : 'Lưu kho' ?></button>
                    <?php if ($editWh): ?><a href="/admin/warehouses/" class="btn btn-secondary btn-sm">Hủy</a><?php endif; ?>
                </div>
            </form>
            <?php endif; ?>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Vị trí lưu trữ</div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0 align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Kho hàng</th>
                                <th>Mã vị trí</th>
                                <th>Mô tả</th>
                                <?php if ($canEdit): ?><th style="width:115px">Thao tác</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php while ($l = $locations->fetch_assoc()): ?>
                            <tr>
                                <td><?= h($l['warehouse_name']) ?></td>
                                <td><code><?= h($l['location_code']) ?></code></td>
                                <td><?= h($l['description']) ?></td>
                                <?php if ($canEdit): ?>
                                <td>
                                    <div class="d-flex gap-1">
                                        <a href="?edit_loc=<?= (int) $l['location_id'] ?>" class="btn btn-sm btn-warning py-0">Sửa</a>
                                        <form method="POST" action="/admin/warehouses/" onsubmit="return confirm('Xác nhận xóa vị trí này?')">
                                            <input type="hidden" name="form_type" value="delete_location">
                                            <input type="hidden" name="location_id" value="<?= (int) $l['location_id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger py-0">Xóa</button>
                                        </form>
                                    </div>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if ($canEdit): ?>
            <form method="POST" action="/admin/warehouses/" class="card shadow-sm p-3 <?= $editLoc ? 'border-warning' : '' ?>">
                <input type="hidden" name="form_type" value="<?= $editLoc ? 'update_location' : 'create_location' ?>">
                <?php if ($editLoc): ?>
                    <input type="hidden" name="location_id" value="<?= (int) $editLoc['location_id'] ?>">
                <?php endif; ?>
                <h6 class="mb-2"><?= $editLoc ? ('Chỉnh sửa vị trí ' . h($editLoc['location_code'])) : 'Thêm vị trí lưu trữ' ?></h6>
                <select name="warehouse_id" class="form-select mb-2" required>
                    <option value="">-- Chọn kho --</option>
                    <?php foreach ($warehouses as $w): ?>
                        <option value="<?= (int) $w['warehouse_id'] ?>" <?= (int) ($editLoc['warehouse_id'] ?? 0) === (int) $w['warehouse_id'] ? 'selected' : '' ?>><?= h($w['warehouse_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input name="location_code" class="form-control mb-2" placeholder="Mã vị trí (Ví dụ: KHO1-C01)" value="<?= h($editLoc['location_code'] ?? '') ?>" required>
                <input name="description" class="form-control mb-2" placeholder="Mô tả vị trí" value="<?= h($editLoc['description'] ?? '') ?>">
                <div class="d-flex gap-2">
                    <button class="btn <?= $editLoc ? 'btn-warning' : 'btn-primary' ?> btn-sm flex-fill"><?= $editLoc ? 'Lưu chỉnh sửa vị trí' : 'Lưu vị trí' ?></button>
                    <?php if ($editLoc): ?><a href="/admin/warehouses/" class="btn btn-secondary btn-sm">Hủy</a><?php endif; ?>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once '/var/www/src/includes/admin/footer.php'; ?>