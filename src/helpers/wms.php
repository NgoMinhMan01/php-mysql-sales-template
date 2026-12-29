<?php
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Content-Type: text/html; charset=UTF-8');
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once '/var/www/src/config/database.php';
try {
    $conn->select_db('ql_kho');
} catch (Throwable $e) {
    $conn = new mysqli('db', 'root', 'root', 'ql_kho');
}
$conn->set_charset('utf8mb4');
$conn->query("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");

function h($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function wms_role_label(?string $role): string {
    return match ($role) {
        'ADMIN'   => 'Quản trị viên',
        'MANAGER' => 'Quản lý kho',
        'STAFF'   => 'Nhân viên',
        default   => (string) ($role ?? ''),
    };
}

function wms_status_label(?string $status): string {
    return match ($status) {
        'DRAFT'     => 'Chờ duyệt',
        'CONFIRMED' => 'Đã duyệt',
        'REJECTED'  => 'Từ chối',
        default     => (string) ($status ?? ''),
    };
}

function wms_table_label(?string $table): string {
    return match ($table) {
        'users'             => 'Người dùng',
        'categories'        => 'Danh mục',
        'suppliers'         => 'Nhà cung cấp',
        'customers'         => 'Khách hàng',
        'products'          => 'Sản phẩm',
        'warehouses'        => 'Kho hàng',
        'storage_locations' => 'Vị trí lưu trữ',
        'receipts'          => 'Phiếu nhập kho',
        'issues'            => 'Phiếu xuất kho',
        'inventory'         => 'Tồn kho',
        'stocktakes'        => 'Kiểm kê kho',
        default             => (string) ($table ?? ''),
    };
}

function wms_action_label(?string $action): string {
    $action = (string) ($action ?? '');
    $map = [
        'LOGIN'             => 'Đăng nhập',
        'LOGOUT'            => 'Đăng xuất',
        'CREATE_USER'       => 'Thêm người dùng',
        'UPDATE_USER_ROLE'  => 'Đổi vai trò người dùng',
        'CREATE_CATEGORY'   => 'Thêm danh mục',
        'UPDATE_CATEGORY'   => 'Cập nhật danh mục',
        'DELETE_CATEGORY'   => 'Xóa danh mục',
        'CREATE_SUPPLIER'   => 'Thêm nhà cung cấp',
        'UPDATE_SUPPLIER'   => 'Cập nhật nhà cung cấp',
        'DELETE_SUPPLIER'   => 'Xóa nhà cung cấp',
        'CREATE_CUSTOMER'   => 'Thêm khách hàng',
        'UPDATE_CUSTOMER'   => 'Cập nhật khách hàng',
        'DELETE_CUSTOMER'   => 'Xóa khách hàng',
        'CREATE_PRODUCT'    => 'Thêm sản phẩm',
        'UPDATE_PRODUCT'    => 'Cập nhật sản phẩm',
        'DELETE_PRODUCT'    => 'Xóa sản phẩm',
        'CREATE_WAREHOUSE'  => 'Thêm kho hàng',
        'UPDATE_WAREHOUSE'  => 'Cập nhật kho hàng',
        'DELETE_WAREHOUSE'  => 'Xóa kho hàng',
        'CREATE_LOCATION'   => 'Thêm vị trí lưu trữ',
        'UPDATE_LOCATION'   => 'Cập nhật vị trí lưu trữ',
        'DELETE_LOCATION'   => 'Xóa vị trí lưu trữ',
        'CREATE_RECEIPT'    => 'Lập phiếu nhập kho',
        'CREATE_ISSUE'      => 'Lập phiếu xuất kho',
        'CREATE_STOCKTAKE'  => 'Lập phiếu kiểm kê',
        'UPDATE_STOCKTAKE'  => 'Chỉnh sửa phiếu kiểm kê',
        'CONFIRM_STOCKTAKE' => 'Duyệt điều chỉnh kiểm kê',
        'REJECT_STOCKTAKE'  => 'Từ chối phiếu kiểm kê',
    ];
    if (isset($map[$action])) {
        return $map[$action];
    }
    if (str_starts_with($action, 'ADJUST_INVENTORY')) {
        return str_replace('ADJUST_INVENTORY', 'Điều chỉnh tồn kho', $action);
    }
    if (str_starts_with($action, 'SET_INVENTORY')) {
        return str_replace('SET_INVENTORY', 'Thiết lập tồn kho', $action);
    }
    return $action;
}

function wms_user(): ?array {
    return $_SESSION['wms_user'] ?? null;
}

function wms_require_login(array $allowedRoles = []): array {
    $user = wms_user();
    if (!$user) {
        header('Location: /admin/login.php');
        exit;
    }
    if (!empty($allowedRoles) && !in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        echo '<div style="font-family:sans-serif;padding:24px;"><h3>403 - Không có quyền truy cập</h3><p>Vai trò hiện tại (<b>' . h(wms_role_label($user['role'])) . '</b>) không được phép sử dụng chức năng này.</p><a href="/admin/">Quay lại trang tổng quan</a></div>';
        exit;
    }
    return $user;
}

function wms_log(mysqli $conn, string $action, string $tableName, int $recordId): void {
    $user = wms_user();
    $userId = (int) ($user['user_id'] ?? 1);
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, action, table_name, record_id) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('issi', $userId, $action, $tableName, $recordId);
    $stmt->execute();
    $stmt->close();
}

function wms_sync_product_total(mysqli $conn, int $productId): void {
    $stmt = $conn->prepare("
        UPDATE products p
        SET p.quantity = COALESCE((SELECT SUM(i.quantity_in_stock) FROM inventory i WHERE i.product_id = p.product_id), 0)
        WHERE p.product_id = ?
    ");
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $stmt->close();
}