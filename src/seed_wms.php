<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('db', 'root', 'root', 'ql_kho');
$conn->set_charset('utf8mb4');$conn->query("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");

$users = [
    ['admin',   password_hash('admin123', PASSWORD_DEFAULT), 'Ngô Minh Mẫn',       'admin@wms.local',   'ADMIN'],
    ['manager', password_hash('123456',   PASSWORD_DEFAULT), 'Nguyễn Quản Lý Kho', 'manager@wms.local', 'MANAGER'],
    ['staff',   password_hash('123456',   PASSWORD_DEFAULT), 'Trần Nhân Viên Kho', 'staff@wms.local',   'STAFF'],
];
$stmt =$conn->prepare("
    INSERT INTO users (username, password, full_name, email, role)
    VALUES (?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        password = VALUES(password),
        full_name = VALUES(full_name),
        email = VALUES(email),
        role = VALUES(role)
");
foreach ($users as $u) {$stmt->bind_param('sssss', $u[0],$u[1], $u[2],$u[3], $u[4]);$stmt->execute();
}
$stmt->close();

$mgrId = (int) ($conn->query("SELECT user_id FROM users WHERE username = 'manager' LIMIT 1")->fetch_row()[0] ?? 1);

$conn->query("INSERT INTO categories (category_id, category_name, description) VALUES
    (1, 'Máy tính & Laptop', 'Thiết bị tin học văn phòng'),
    (2, 'Thiết bị mạng', 'Router, Switch, dây mạng'),
    (3, 'Phụ kiện kho', 'Chuột, bàn phím, cáp kết nối')
    ON DUPLICATE KEY UPDATE category_name = VALUES(category_name), description = VALUES(description)");

$conn->query("INSERT INTO suppliers (supplier_id, supplier_name, phone, email, address) VALUES
    (1, 'Công ty Công nghệ ABC', '0901234567', 'abc@supplier.vn', 'TP. Hồ Chí Minh'),
    (2, 'Công ty Thiết bị XYZ', '0912345678', 'xyz@supplier.vn', 'Cần Thơ')
    ON DUPLICATE KEY UPDATE supplier_name = VALUES(supplier_name), phone = VALUES(phone), email = VALUES(email), address = VALUES(address)");

$conn->query("INSERT INTO customers (customer_id, customer_name, phone, email, address) VALUES
    (1, 'Cửa hàng Tin học Vĩnh Long', '0988111222', 'kh1@client.vn', 'TP. Vĩnh Long'),
    (2, 'Đại lý Điện tử Trà Vinh', '0977333444', 'kh2@client.vn', 'TP. Trà Vinh')
    ON DUPLICATE KEY UPDATE customer_name = VALUES(customer_name), phone = VALUES(phone), email = VALUES(email), address = VALUES(address)");

$conn->query("INSERT INTO warehouses (warehouse_id, warehouse_name, address, manager_id) VALUES
    (1, 'Kho Trung tâm Vĩnh Long', 'Số 10 Nguyễn Huệ, Vĩnh Long', $mgrId),
    (2, 'Kho Chi nhánh Trà Vinh', 'Số 126 Nguyễn Thiện Thành, Trà Vinh', $mgrId)
    ON DUPLICATE KEY UPDATE warehouse_name = VALUES(warehouse_name), address = VALUES(address), manager_id = VALUES(manager_id)");

$conn->query("INSERT INTO storage_locations (location_id, warehouse_id, location_code, description) VALUES
    (1, 1, 'KHO1-A01', 'Kệ A tầng 1 - Máy tính'),
    (2, 1, 'KHO1-B01', 'Kệ B tầng 1 - Thiết bị mạng'),
    (3, 2, 'KHO2-A01', 'Kệ A tầng 1 - Phụ kiện')
    ON DUPLICATE KEY UPDATE description = VALUES(description)");

$conn->query("INSERT INTO products (product_id, product_name, category_id, supplier_id, sku, unit, purchase_price, selling_price, quantity, description) VALUES
    (1, 'Laptop Dell Inspiron 15', 1, 1, 'SKU-LT001', 'Chiếc', 14500000, 17500000, 15, 'Laptop văn phòng i5/16GB/512GB'),
    (2, 'Router WiFi TP-Link AX3000', 2, 2, 'SKU-NW001', 'Cái', 950000, 1350000, 30, 'Router WiFi 6 băng tần kép'),
    (3, 'Chuột không dây Logitech M331', 3, 2, 'SKU-PK001', 'Cái', 220000, 350000, 50, 'Chuột không dây giảm tiếng ồn')
    ON DUPLICATE KEY UPDATE product_name = VALUES(product_name), unit = VALUES(unit), description = VALUES(description)");

$conn->query("INSERT IGNORE INTO inventory (warehouse_id, product_id, quantity_in_stock) VALUES
    (1, 1, 10), (2, 1, 5),
    (1, 2, 20), (2, 2, 10),
    (1, 3, 30), (2, 3, 20)");

echo "UTF-8 Seed OK!\n";