<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . ' - Hệ thống quản lý kho' : 'Hệ thống quản lý kho hàng' ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --wms-sidebar-w: 256px;
            --wms-sidebar-bg: #0f172a;
            --wms-sidebar-hover: #1e293b;
            --wms-accent: #2563eb;
            --wms-bg: #f1f5f9;
        }
        body {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: var(--wms-bg);
            color: #1e293b;
            min-height: 100vh;
        }
        /* Khung Sidebar & Nội dung */
        .wms-shell {
            display: flex;
            min-height: 100vh;
        }
        .wms-sidebar {
            width: var(--wms-sidebar-w);
            background: var(--wms-sidebar-bg);
            color: #cbd5e1;
            flex-shrink: 0;
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            z-index: 1040;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            transition: transform 0.2s ease;
        }
        .wms-brand {
            padding: 1.1rem 1.25rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: #fff;
            text-decoration: none;
        }
        .wms-brand-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: linear-gradient(135deg, #2563eb, #3b82f6);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: #fff;
            flex-shrink: 0;
        }
        .wms-nav-group {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #64748b;
            font-weight: 700;
            padding: 1rem 1.25rem 0.35rem;
        }
        .wms-nav-link {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.55rem 1.25rem;
            color: #cbd5e1;
            text-decoration: none;
            font-size: 0.9rem;
            border-left: 3px solid transparent;
            transition: all 0.15s ease;
        }
        .wms-nav-link:hover {
            background: var(--wms-sidebar-hover);
            color: #fff;
        }
        .wms-nav-link.active {
            background: rgba(37, 99, 235, 0.18);
            color: #fff;
            border-left-color: #3b82f6;
            font-weight: 600;
        }
        .wms-nav-link i {
            font-size: 1rem;
            width: 1.2rem;
            text-align: center;
            opacity: 0.9;
        }
        .wms-wrapper {
            margin-left: var(--wms-sidebar-w);
            flex: 1;
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .wms-topbar {
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.75rem 1.5rem;
            position: sticky;
            top: 0;
            z-index: 1020;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .wms-main {
            flex: 1;
            padding: 1.25rem 1.5rem 2rem;
        }
        /* Tinh chỉnh đồng bộ cho tất cả trang con đang dùng .container */
        .wms-main > .container {
            max-width: 100%;
            padding-left: 0;
            padding-right: 0;
            margin-top: 0 !important;
            margin-bottom: 0 !important;
        }
        .card {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
        }
        .card-header {
            border-bottom: 1px solid #e2e8f0;
            padding: 0.85rem 1.15rem;
            border-radius: 12px 12px 0 0 !important;
        }
        .table {
            background: #fff;
            border-color: #e2e8f0;
            font-size: 0.9rem;
        }
        .table thead.table-dark th {
            background-color: #1e293b;
            border-color: #334155;
            font-weight: 600;
            font-size: 0.82rem;
            white-space: nowrap;
        }
        .btn {
            border-radius: 8px;
            font-weight: 500;
        }
        .form-control, .form-select {
            border-radius: 8px;
            border-color: #cbd5e1;
        }
        .form-control:focus, .form-select:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 0.2rem rgba(59, 130, 246, 0.15);
        }
        .kpi-card {
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.08) !important;
        }
        .kpi-icon {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            flex-shrink: 0;
        }
        .wms-footer {
            background: #fff;
            border-top: 1px solid #e2e8f0;
            color: #64748b;
            font-size: 0.82rem;
            padding: 0.85rem 1.5rem;
        }
        @media (max-width: 991.98px) {
            .wms-sidebar { transform: translateX(-100%); }
            .wms-sidebar.open { transform: translateX(0); }
            .wms-wrapper { margin-left: 0; }
            .wms-backdrop {
                display: none;
                position: fixed;
                inset: 0;
                background: rgba(15, 23, 42, 0.45);
                z-index: 1035;
            }
            .wms-backdrop.open { display: block; }
        }
        @media print {
            .no-print, .wms-sidebar, .wms-topbar, .wms-footer, .wms-backdrop { display: none !important; }
            .wms-wrapper { margin-left: 0 !important; }
            .wms-main { padding: 0 !important; }
            body { background: #fff !important; }
        }
    </style>
</head>
<body>