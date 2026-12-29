<?php
require_once '/var/www/src/helpers/wms.php';
if (wms_user()) {
    wms_log($conn, 'LOGOUT', 'users', (int) wms_user()['user_id']);
}
session_destroy();
header('Location: /admin/login.php');
exit;