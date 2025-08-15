<?php
/**
 * صفحه اصلی داشبورد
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
    die('خطا در اتصال به دیتابیس: ' . $e->getMessage());
}

$auth = new Auth();
$auth->requireAdminLogin();

$pageTitle = 'داشبورد مدیریت';

// دریافت آمار
$stats = [];

try {
    global $db;
    
    // تعداد اپ‌های کلاینت
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM client_apps");
    $stmt->execute();
    $stats['client_apps'] = $stmt->fetch()['count'];
    
    // تعداد اپ‌های فعال
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM client_apps WHERE status = 'active'");
    $stmt->execute();
    $stats['active_apps'] = $stmt->fetch()['count'];
    
    // تعداد افزونه‌های نصب شده
    $stats['plugins'] = count(glob(__DIR__ . '/../plugins/*', GLOB_ONLYDIR));
    
    // تعداد افزونه‌های فعال
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM plugins WHERE status = 'active'");
    $stmt->execute();
    $stats['active_plugins'] = $stmt->fetch()['count'];
    
    // آمار API (24 ساعت گذشته)
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM api_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    $stmt->execute();
    $stats['api_calls_24h'] = $stmt->fetch()['count'];
    
    // آخرین فعالیت‌ها
    $stmt = $db->prepare("SELECT 
                            al.endpoint, 
                            al.method, 
                            al.created_at,
                            ca.name as app_name
                         FROM api_logs al 
                         LEFT JOIN client_apps ca ON al.client_app_id = ca.id 
                         ORDER BY al.created_at DESC 
                         LIMIT 10");
    $stmt->execute();
    $recent_activities = $stmt->fetchAll();
    
} catch (Exception $e) {
    logError('Dashboard stats error: ' . $e->getMessage());
    $stats = [
        'client_apps' => 0,
        'active_apps' => 0,
        'plugins' => 0,
        'active_plugins' => 0,
        'api_calls_24h' => 0
    ];
    $recent_activities = [];
}

// دریافت آمار کش
$cache = new Cache();
$cacheStats = $cache->getStats();

ob_start();
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2">داشبورد مدیریت</h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <div class="btn-group me-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearCache()">
                پاک کردن کش
            </button>
        </div>
    </div>
</div>

<!-- کارت‌های آمار -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-primary shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                            اپ‌های کلاینت
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?php echo $stats['client_apps']; ?>
                        </div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-mobile-alt fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-success shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                            اپ‌های فعال
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?php echo $stats['active_apps']; ?>
                        </div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-info shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                            افزونه‌ها
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?php echo $stats['active_plugins']; ?> / <?php echo $stats['plugins']; ?>
                        </div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-puzzle-piece fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-warning shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                            فراخوانی API (24 ساعت)
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?php echo number_format($stats['api_calls_24h']); ?>
                        </div>
                    </div>
                    <div class="col-auto">
                        <i class="fas fa-code fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- آخرین فعالیت‌ها -->
    <div class="col-lg-8 mb-4">
        <div class="card shadow">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">آخرین فعالیت‌های API</h6>
            </div>
            <div class="card-body">
                <?php if (empty($recent_activities)): ?>
                    <p class="text-muted text-center">هیچ فعالیتی یافت نشد</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>اپ</th>
                                    <th>endpoint</th>
                                    <th>متد</th>
                                    <th>زمان</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_activities as $activity): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($activity['app_name'] ?? 'نامشخص'); ?></td>
                                    <td><code><?php echo htmlspecialchars($activity['endpoint']); ?></code></td>
                                    <td>
                                        <span class="badge bg-<?php 
                                            echo $activity['method'] === 'GET' ? 'primary' : 
                                                ($activity['method'] === 'POST' ? 'success' : 'warning'); 
                                        ?>">
                                            <?php echo $activity['method']; ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('H:i:s', strtotime($activity['created_at'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- آمار سیستم -->
    <div class="col-lg-4 mb-4">
        <div class="card shadow">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">آمار سیستم</h6>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <small class="text-muted">کش ویوها</small>
                    <div class="d-flex justify-content-between">
                        <span><?php echo $cacheStats['views']['count']; ?> فایل</span>
                        <span><?php echo Helper::formatFileSize($cacheStats['views']['size']); ?></span>
                    </div>
                </div>
                
                <div class="mb-3">
                    <small class="text-muted">کش API</small>
                    <div class="d-flex justify-content-between">
                        <span><?php echo $cacheStats['api']['count']; ?> فایل</span>
                        <span><?php echo Helper::formatFileSize($cacheStats['api']['size']); ?></span>
                    </div>
                </div>
                
                <div class="mb-3">
                    <small class="text-muted">کل اندازه کش</small>
                    <div class="d-flex justify-content-between">
                        <strong><?php echo Helper::formatFileSize($cacheStats['total_size']); ?></strong>
                    </div>
                </div>
                
                <hr>
                
                <div class="mb-2">
                    <small class="text-muted">نسخه PHP</small>
                    <div><?php echo PHP_VERSION; ?></div>
                </div>
                
                <div class="mb-2">
                    <small class="text-muted">حافظه مصرفی</small>
                    <div><?php echo Helper::formatFileSize(memory_get_usage(true)); ?></div>
                </div>
                
                <div class="mb-2">
                    <small class="text-muted">زمان اجرا</small>
                    <div><?php echo round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, 2); ?> ms</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- لینک‌های سریع -->
<div class="row">
    <div class="col-12">
        <div class="card shadow">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">لینک‌های سریع</h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <a href="<?php echo BASE_URL; ?>/admin/client-apps" class="btn btn-outline-primary w-100">
                            <i class="fas fa-mobile-alt me-2"></i>
                            مدیریت اپ‌های کلاینت
                        </a>
                    </div>
                    <div class="col-md-3 mb-3">
                        <a href="<?php echo BASE_URL; ?>/admin/plugins" class="btn btn-outline-success w-100">
                            <i class="fas fa-puzzle-piece me-2"></i>
                            مدیریت افزونه‌ها
                        </a>
                    </div>
                    <div class="col-md-3 mb-3">
                        <a href="<?php echo BASE_URL; ?>/admin/settings" class="btn btn-outline-info w-100">
                            <i class="fas fa-cog me-2"></i>
                            تنظیمات سیستم
                        </a>
                    </div>
                    <div class="col-md-3 mb-3">
                        <a href="<?php echo BASE_URL; ?>/admin/guide" class="btn btn-outline-warning w-100">
                            <i class="fas fa-book me-2"></i>
                            راهنمای توسعه
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function clearCache() {
    if (confirm('آیا مطمئن هستید که می‌خواهید کش را پاک کنید؟')) {
        fetch('<?php echo BASE_URL; ?>/api/system/cache-clear', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer admin-token', // TODO: باید از JWT استفاده کرد
                'Content-Type': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showAlert('success', data.message);
                setTimeout(() => window.location.reload(), 1000);
            } else {
                showAlert('error', data.message);
            }
        })
        .catch(error => {
            showAlert('error', 'خطا در پاک کردن کش');
        });
    }
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>