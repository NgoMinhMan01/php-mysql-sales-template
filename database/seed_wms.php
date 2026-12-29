<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('db', 'root', 'root', 'ql_kho');
$conn->set_charset('utf8mb4');

$users = [
    ['admin', password_hash('admin123', PASSWORD_DEFAULT), 'Ngô Minh Mẫn', 'admin@wms.local', 'ADMIN'],
    ['manager', password_hash('123456', PASSWORD_DEFAULT), 'Nguyễn Quản Lý Kho', 'manager@wms.local', 'MANAGER'],
    ['staff', password_hash('123456', PASSWORD_DEFAULT), 'Trần Nhân Viên Kho', 'staff@wms.local', 'STAFF'],
];
$stmt = $conn->prepare("
    INSERT INTO users (username, password, full_name, email, role)
    VALUES (?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE password = VALUES(password), full_name = VALUES(full_name), role = VALUES(role)
");
foreach ($users as $u) {
    $stmt->bind_param('sssss', $u[0], $u[1], $u[2], $u[3], $u[4]);
    $stmt->execute();
}

$mgrId = (int) ($conn->query("SELECT user_id FROM users WHERE username = 'manager' LIMIT 1")->fetch_row()[0] ?? 1);

$conn->query("INSERT IGNORE INTO categories (category_id, category_name, description) VALUES
    (1, 'Máy tính & Laptop', 'Thiết bị tin học văn phòng'),
    (2, 'Thiết bị mạng', 'Router, Switch, dây mạng'),
    (3, 'Phụ kiện kho', 'Chuột, bàn phím, cáp kết nối')");

$conn->query("INSERT IGNORE INTO suppliers (supplier_id, supplier_name, phone, email, address) VALUES
    (1, 'Công ty Công nghệ ABC', '0901234567', 'abc@supplier.vn', 'TP. Hồ Chí Minh'),
    (2, 'Công ty Thiết bị XYZ', '0912345678', 'xyz@supplier.vn', 'Cần Thơ')");

$conn->query("INSERT IGNORE INTO customers (customer_id, customer_name, phone, email, address) VALUES
    (1, 'Cửa hàng Tin học Vĩnh Long', '0988111222', 'kh1@client.vn', 'TP. Vĩnh Long'),
    (2, 'Đại lý Điện tử Trà Vinh', '0977333444', 'kh2@client.vn', 'TP. Trà Vinh')");

$conn->query("INSERT IGNORE INTO warehouses (warehouse_id, warehouse_name, address, manager_id) VALUES
    (1, 'Kho Trung tâm Vĩnh Long', 'Số 10 Nguyễn Huệ, Vĩnh Long', $mgrId),
    (2, 'Kho Chi nhánh Trà Vinh', 'Số 126 Nguyễn Thiện Thành, Trà Vinh', $mgrId)");

$conn->query("INSERT IGNORE INTO storage_locations (location_id, warehouse_id, location_code, description) VALUES
    (1, 1, 'KHO1-A01', 'Kệ A tầng 1 - Máy tính'),
    (2, 1, 'KHO1-B01', 'Kệ B tầng 1 - Thiết bị mạng'),
    (3, 2, 'KHO2-A01', 'Kệ A tầng 1 - Phụ kiện')");

$conn->query("INSERT IGNORE INTO products (product_id, product_name, category_id, supplier_id, sku, unit, purchase_price, selling_price, quantity, description) VALUES
    (1, 'Laptop Dell Inspiron 15', 1, 1, 'SKU-LT001', 'Chiếc', 14500000, 17500000, 15, 'Laptop văn phòng i5/16GB/512GB'),
    (2, 'Router WiFi TP-Link AX3000', 2, 2, 'SKU-NW001', 'Cái', 950000, 1350000, 30, 'Router WiFi 6 băng tần kép'),
    (3, 'Chuột không dây Logitech M331', 3, 2, 'SKU-PK001', 'Cái', 220000, 350000, 50, 'Chuột không dây giảm tiếng ồn')");

$conn->query("INSERT IGNORE INTO inventory (warehouse_id, product_id, quantity_in_stock) VALUES
    (1, 1, 10), (2, 1, 5),
    (1, 2, 20), (2, 2, 10),
    (1, 3, 30), (2, 3, 20)");

echo "Seed ql_kho OK\n";