<?php
/**
 * API برای دریافت کلید API برای کپی کردن
 */

// بارگذاری فایل‌های مورد نیاز
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../core/functions.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بارگذاری کلاس‌ها
spl_autoload_register(function ($className) {
    $file = __DIR__ . '/../core/' . $className . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// اتصال به دیتابیس
try {
    $db = Database::getInstance()->getConnection();
} catch (Exception $e) {
    jsonResponse([
        'success' => false,
        'message' => 'خطا در اتصال به دیتابیس'
    ], 500);
}

$auth = new Auth();

// بررسی لاگین ادمین
if (!isAdminLoggedIn()) {
    jsonResponse([
        'success' => false,
        'message' => 'احراز هویت مورد نیاز است'
    ], 401);
}

try {
    // دریافت اولین اپ کلاینت فعال
    $stmt = $db->prepare("SELECT api_key FROM client_apps WHERE status = 'active' LIMIT 1");
    $stmt->execute();
    $app = $stmt->fetch();
    
    if ($app) {
        jsonResponse([
            'success' => true,
            'api_key' => $app['api_key']
        ]);
    } else {
        jsonResponse([
            'success' => false,
            'message' => 'هیچ اپ کلاینت فعالی یافت نشد'
        ]);
    }
    
} catch (Exception $e) {
    logError('Get API key error: ' . $e->getMessage());
    jsonResponse([
        'success' => false,
        'message' => 'خطا در دریافت کلید API'
    ], 500);
}
?>