<?php
/**
 * مدیریت افزونه‌ها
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

$pageTitle = 'مدیریت افزونه‌ها';

// استفاده از global pluginManager
global $pluginManager;
if (!$pluginManager) {
    $pluginManager = new PluginManager();
}

// پردازش عملیات
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'install') {
        $pluginName = $_POST['plugin_name'] ?? '';
        
        if (empty($pluginName)) {
            setFlashMessage('error', 'نام افزونه مشخص نشده');
        } else {
            try {
                if ($pluginManager->installPlugin($pluginName)) {
                    setFlashMessage('success', 'افزونه با موفقیت نصب شد');
                } else {
                    setFlashMessage('error', 'خطا در نصب افزونه');
                }
            } catch (Exception $e) {
                setFlashMessage('error', $e->getMessage());
            }
        }
        redirect(BASE_URL . '/admin/plugins');
    }
    
    if ($action === 'activate') {
        $pluginName = $_POST['plugin_name'] ?? '';
        
        try {
            if ($pluginManager->activatePlugin($pluginName)) {
                setFlashMessage('success', 'افزونه فعال شد');
            } else {
                setFlashMessage('error', 'خطا در فعال‌سازی افزونه');
            }
        } catch (Exception $e) {
            setFlashMessage('error', $e->getMessage());
        }
        redirect(BASE_URL . '/admin/plugins');
    }
    
    if ($action === 'deactivate') {
        $pluginName = $_POST['plugin_name'] ?? '';
        
        try {
            if ($pluginManager->deactivatePlugin($pluginName)) {
                setFlashMessage('success', 'افزونه غیرفعال شد');
            } else {
                setFlashMessage('error', 'خطا در غیرفعال‌سازی افزونه');
            }
        } catch (Exception $e) {
            setFlashMessage('error', $e->getMessage());
        }
        redirect(BASE_URL . '/admin/plugins');
    }
    
    if ($action === 'uninstall') {
        $pluginName = $_POST['plugin_name'] ?? '';
        
        try {
            if ($pluginManager->uninstallPlugin($pluginName)) {
                setFlashMessage('success', 'افزونه حذف شد');
            } else {
                setFlashMessage('error', 'خطا در حذف افزونه');
            }
        } catch (Exception $e) {
            setFlashMessage('error', $e->getMessage());
        }
        redirect(BASE_URL . '/admin/plugins');
    }
    
    if ($action === 'delete') {
        $pluginName = $_POST['plugin_name'] ?? '';
        
        try {
            $pluginPath = __DIR__ . '/../plugins/' . $pluginName;
            if (is_dir($pluginPath)) {
                deleteDirectory($pluginPath);
                setFlashMessage('success', 'فایل‌های افزونه حذف شد');
            } else {
                setFlashMessage('error', 'پوشه افزونه یافت نشد');
            }
        } catch (Exception $e) {
            logError('Delete plugin files error: ' . $e->getMessage());
            setFlashMessage('error', 'خطا در حذف فایل‌های افزونه');
        }
        redirect(BASE_URL . '/admin/plugins');
    }
    
    if ($action === 'upload') {
        if (isset($_FILES['plugin_file']) && $_FILES['plugin_file']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/../uploads/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            $fileName = $_FILES['plugin_file']['name'];
            $tmpName = $_FILES['plugin_file']['tmp_name'];
            
            $fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);
            if ($fileExtension !== 'zip') {
                setFlashMessage('error', 'فقط فایل‌های ZIP پذیرفته می‌شود');
            } else {
                $uploadPath = $uploadDir . $fileName;
                
                if (move_uploaded_file($tmpName, $uploadPath)) {
                    try {
                        if (extractAndInstallPlugin($uploadPath)) {
                            setFlashMessage('success', 'افزونه با موفقیت آپلود و نصب شد');
                            unlink($uploadPath);
                        } else {
                            setFlashMessage('error', 'خطا در استخراج افزونه');
                        }
                    } catch (Exception $e) {
                        setFlashMessage('error', $e->getMessage());
                    }
                } else {
                    setFlashMessage('error', 'خطا در آپلود فایل');
                }
            }
        } else {
            setFlashMessage('error', 'فایل انتخاب نشده یا خطا در آپلود');
        }
        redirect(BASE_URL . '/admin/plugins');
    }
}

// دریافت لیست افزونه‌ها
$allPlugins = $pluginManager->getAllPlugins();

// تابع استخراج و نصب افزونه
function extractAndInstallPlugin($zipPath) {
    if (!class_exists('ZipArchive')) {
        throw new Exception('ZipArchive در PHP فعال نیست. لطفاً php_zip extension را فعال کنید.');
    }
    
    $zip = new ZipArchive();
    $pluginsDir = __DIR__ . '/../plugins/';
    
    if ($zip->open($zipPath) === TRUE) {
        $configContent = '';
        $pluginName = '';
        $hasRootFolder = false;
        
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);
            $parts = explode('/', $filename);
            
            if (basename($filename) === 'plugin.json') {
                $configContent = $zip->getFromIndex($i);
                
                if (count($parts) === 1) {
                    $hasRootFolder = false;
                } else {
                    $hasRootFolder = true;
                    $pluginName = $parts[0];
                }
                break;
            }
        }
        
        if (empty($configContent)) {
            $zip->close();
            throw new Exception('فایل plugin.json یافت نشد');
        }
        
        $config = json_decode($configContent, true);
        if (!$config || empty($config['name'])) {
            $zip->close();
            throw new Exception('فایل plugin.json معتبر نیست');
        }
        
        if (empty($pluginName)) {
            $pluginName = $config['name'];
        }
        
        $extractPath = $pluginsDir . $pluginName;
        
        if (is_dir($extractPath)) {
            deleteDirectory($extractPath);
        }
        
        if (!is_dir($extractPath)) {
            mkdir($extractPath, 0755, true);
        }
        
        if ($hasRootFolder) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $filename = $zip->getNameIndex($i);
                $parts = explode('/', $filename);
                
                if (count($parts) > 1 && $parts[0] === $pluginName) {
                    $relativePath = implode('/', array_slice($parts, 1));
                    
                    if (!empty($relativePath) && substr($relativePath, -1) !== '/') {
                        $targetPath = $extractPath . '/' . $relativePath;
                        $targetDir = dirname($targetPath);
                        
                        if (!is_dir($targetDir)) {
                            mkdir($targetDir, 0755, true);
                        }
                        
                        $fileContent = $zip->getFromIndex($i);
                        file_put_contents($targetPath, $fileContent);
                    } elseif (!empty($relativePath)) {
                        $targetPath = $extractPath . '/' . rtrim($relativePath, '/');
                        if (!is_dir($targetPath)) {
                            mkdir($targetPath, 0755, true);
                        }
                    }
                }
            }
        } else {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $filename = $zip->getNameIndex($i);
                
                if (substr($filename, -1) !== '/') {
                    $targetPath = $extractPath . '/' . $filename;
                    $targetDir = dirname($targetPath);
                    
                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0755, true);
                    }
                    
                    $fileContent = $zip->getFromIndex($i);
                    file_put_contents($targetPath, $fileContent);
                } else {
                    $targetPath = $extractPath . '/' . rtrim($filename, '/');
                    if (!is_dir($targetPath)) {
                        mkdir($targetPath, 0755, true);
                    }
                }
            }
        }
        
        $zip->close();
        
        if (!file_exists($extractPath . '/plugin.json')) {
            deleteDirectory($extractPath);
            throw new Exception('فایل plugin.json در افزونه استخراج شده یافت نشد');
        }
        
        if (!file_exists($extractPath . '/docs.json')) {
            deleteDirectory($extractPath);
            throw new Exception('فایل docs.json الزامی در افزونه یافت نشد');
        }
        
        if (!file_exists($extractPath . '/main.php')) {
            deleteDirectory($extractPath);
            throw new Exception('فایل main.php در افزونه یافت نشد');
        }
        
        return true;
    }
    
    throw new Exception('نمی‌توان فایل ZIP را باز کرد');
}

function deleteDirectory($dir) {
    if (!is_dir($dir)) return;
    
    $files = array_diff(scandir($dir), array('.', '..'));
    foreach ($files as $file) {
        $path = $dir . '/' . $file;
        is_dir($path) ? deleteDirectory($path) : unlink($path);
    }
    rmdir($dir);
}

ob_start();
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2">
        <i class="fas fa-puzzle-piece me-2"></i>
        مدیریت افزونه‌ها
    </h1>
    <div class="btn-toolbar mb-2 mb-md-0">
        <div class="btn-group me-2">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#uploadPluginModal">
                <i class="fas fa-upload me-2"></i>آپلود افزونه
            </button>
            <a href="<?php echo BASE_URL; ?>/admin/guide" class="btn btn-outline-info">
                <i class="fas fa-book me-2"></i>راهنمای توسعه
            </a>
        </div>
        <button class="btn btn-outline-secondary" onclick="clearCache()">
            <i class="fas fa-sync me-2"></i>پاک کردن کش
        </button>
    </div>
</div>

<?php if (empty($allPlugins)): ?>
    <div class="text-center py-5">
        <div class="mb-4">
            <i class="fas fa-puzzle-piece fa-4x text-muted mb-3"></i>
            <h4 class="text-muted">هیچ افزونه‌ای یافت نشد</h4>
            <p class="text-muted">برای شروع، اولین افزونه خود را اضافه کنید</p>
        </div>
        
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">چطور شروع کنم؟</h5>
                        <div class="d-grid gap-2">
                            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#uploadPluginModal">
                                <i class="fas fa-upload me-2"></i>آپلود افزونه
                            </button>
                            <a href="<?php echo BASE_URL; ?>/admin/guide" class="btn btn-outline-info">
                                <i class="fas fa-book me-2"></i>مطالعه راهنمای توسعه
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <!-- آمار افزونه‌ها -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card text-center border-primary">
                <div class="card-body">
                    <h3 class="card-title text-primary"><?php echo count($allPlugins); ?></h3>
                    <p class="card-text">کل افزونه‌ها</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center border-success">
                <div class="card-body">
                    <h3 class="card-title text-success">
                        <?php echo count(array_filter($allPlugins, function($p) { return $p['status'] === 'active'; })); ?>
                    </h3>
                    <p class="card-text">فعال</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center border-warning">
                <div class="card-body">
                    <h3 class="card-title text-warning">
                        <?php echo count(array_filter($allPlugins, function($p) { return $p['status'] === 'inactive'; })); ?>
                    </h3>
                    <p class="card-text">غیرفعال</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center border-secondary">
                <div class="card-body">
                    <h3 class="card-title text-secondary">
                        <?php echo count(array_filter($allPlugins, function($p) { return $p['status'] === 'not_installed'; })); ?>
                    </h3>
                    <p class="card-text">نصب نشده</p>
                </div>
            </div>
        </div>
    </div>

    <!-- لیست افزونه‌ها -->
    <div class="row">
        <?php foreach ($allPlugins as $plugin): ?>
        <div class="col-lg-6 mb-4">
            <div class="card h-100 <?php 
                echo $plugin['status'] === 'active' ? 'border-success shadow-sm' : 
                     ($plugin['status'] === 'inactive' ? 'border-warning' : 'border-secondary'); 
            ?>">
                <!-- Header -->
                <div class="card-header d-flex justify-content-between align-items-center bg-light">
                    <div>
                        <h5 class="mb-1"><?php echo htmlspecialchars($plugin['description'] ?? $plugin['name']); ?></h5>
                        <div class="d-flex align-items-center">
                            <small class="text-muted me-3">نسخه <?php echo htmlspecialchars($plugin['version'] ?? '1.0.0'); ?></small>
                            <?php if (!empty($plugin['author'])): ?>
                            <small class="text-muted">توسط <?php echo htmlspecialchars($plugin['author']); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="d-flex flex-column align-items-end">
                        <span class="badge bg-<?php 
                            echo $plugin['status'] === 'active' ? 'success' : 
                                 ($plugin['status'] === 'inactive' ? 'warning' : 'secondary'); 
                        ?> mb-1">
                            <?php 
                            echo $plugin['status'] === 'active' ? 'فعال' : 
                                 ($plugin['status'] === 'inactive' ? 'غیرفعال' : 'نصب نشده'); 
                            ?>
                        </span>
                        <?php if (!$plugin['is_valid']): ?>
                        <span class="badge bg-danger" title="ساختار افزونه معتبر نیست">
                            <i class="fas fa-exclamation-triangle"></i> نامعتبر
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Body -->
                <div class="card-body">
                    <p class="card-text">
                        <strong>شناسه:</strong> <code><?php echo htmlspecialchars($plugin['name']); ?></code>
                    </p>
                    
                    <!-- خطاهای اعتبارسنجی -->
                    <?php if (!empty($plugin['validation_errors'])): ?>
                    <div class="alert alert-warning alert-sm py-2">
                        <strong><i class="fas fa-exclamation-triangle me-1"></i>مشکلات:</strong>
                        <ul class="mb-0 mt-1 small">
                            <?php foreach ($plugin['validation_errors'] as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>
                    
                    <!-- وابستگی‌ها -->
                    <?php if (!empty($plugin['dependencies'])): ?>
                    <div class="mb-2">
                        <strong>وابستگی‌ها:</strong>
                        <div class="mt-1">
                            <?php foreach ($plugin['dependencies'] as $dependency): ?>
                                <span class="badge bg-light text-dark border me-1"><?php echo htmlspecialchars($dependency); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- فایل‌های موجود -->
                    <div class="mb-2">
                        <strong>فایل‌های اصلی:</strong>
                        <div class="mt-1">
                            <span class="badge bg-success me-1" title="فایل تنظیمات">plugin.json ✓</span>
                            <span class="badge bg-success me-1" title="فایل اصلی">main.php ✓</span>
                            <span class="badge bg-<?php echo $plugin['has_docs'] ? 'success' : 'danger'; ?> me-1" title="فایل مستندات">
                                docs.json <?php echo $plugin['has_docs'] ? '✓' : '✗'; ?>
                            </span>
                            <?php if (file_exists($plugin['path'] . '/api.php')): ?>
                            <span class="badge bg-info me-1" title="API موجود">API ✓</span>
                            <?php endif; ?>
                            <?php if (is_dir($plugin['path'] . '/views')): ?>
                            <span class="badge bg-secondary me-1" title="ویوها موجود">Views ✓</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- API Endpoints -->
                    <?php if (!empty($plugin['api_endpoints'])): ?>
                    <div class="mb-2">
                        <strong>API Endpoints (<?php echo count($plugin['api_endpoints']); ?>):</strong>
                        <div class="mt-1">
                            <?php foreach (array_slice($plugin['api_endpoints'], 0, 3) as $endpoint): ?>
                                <span class="badge bg-info me-1"><?php echo htmlspecialchars($endpoint); ?></span>
                            <?php endforeach; ?>
                            <?php if (count($plugin['api_endpoints']) > 3): ?>
                                <span class="badge bg-light text-dark">+<?php echo count($plugin['api_endpoints']) - 3; ?> بیشتر</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Views -->
                    <?php if (!empty($plugin['views'])): ?>
                    <div class="mb-2">
                        <strong>Views (<?php echo count($plugin['views']); ?>):</strong>
                        <div class="mt-1">
                            <?php foreach (array_slice($plugin['views'], 0, 3) as $view): ?>
                                <span class="badge bg-secondary me-1"><?php echo htmlspecialchars($view); ?></span>
                            <?php endforeach; ?>
                            <?php if (count($plugin['views']) > 3): ?>
                                <span class="badge bg-light text-dark">+<?php echo count($plugin['views']) - 3; ?> بیشتر</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- تاریخ نصب -->
                    <?php if ($plugin['installed']): ?>
                    <p class="card-text">
                        <small class="text-muted">
                            <i class="fas fa-calendar me-1"></i>
                            نصب شده: <?php echo date('Y/m/d H:i', filemtime($plugin['path'])); ?>
                        </small>
                    </p>
                    <?php endif; ?>
                </div>
                
                <!-- Footer -->
                <div class="card-footer bg-light">
                    <div class="row">
                        <!-- دکمه‌های اصلی -->
                        <div class="col-md-7">
                            <?php if ($plugin['status'] === 'not_installed'): ?>
                                <?php if ($plugin['is_valid']): ?>
                                <button type="button" class="btn btn-primary btn-sm me-1" onclick="installPlugin('<?php echo $plugin['name']; ?>')">
                                    <i class="fas fa-download me-1"></i>نصب
                                </button>
                                <?php else: ?>
                                <button type="button" class="btn btn-primary btn-sm me-1" disabled title="ساختار افزونه معتبر نیست">
                                    <i class="fas fa-times me-1"></i>غیرقابل نصب
                                </button>
                                <?php endif; ?>
                                <button type="button" class="btn btn-outline-danger btn-sm" onclick="deletePlugin('<?php echo $plugin['name']; ?>')">
                                    <i class="fas fa-trash me-1"></i>حذف
                                </button>
                            <?php elseif ($plugin['status'] === 'inactive'): ?>
                                <?php if ($plugin['is_valid']): ?>
                                <button type="button" class="btn btn-success btn-sm me-1" onclick="activatePlugin('<?php echo $plugin['name']; ?>')">
                                    <i class="fas fa-play me-1"></i>فعال‌سازی
                                </button>
                                <?php else: ?>
                                <button type="button" class="btn btn-success btn-sm me-1" disabled title="ساختار افزونه معتبر نیست">
                                    <i class="fas fa-times me-1"></i>غیرقابل فعال‌سازی
                                </button>
                                <?php endif; ?>
                                <button type="button" class="btn btn-danger btn-sm" onclick="uninstallPlugin('<?php echo $plugin['name']; ?>')">
                                    <i class="fas fa-minus-circle me-1"></i>حذف
                                </button>
                            <?php else: // active ?>
                                <button type="button" class="btn btn-warning btn-sm me-1" onclick="deactivatePlugin('<?php echo $plugin['name']; ?>')">
                                    <i class="fas fa-pause me-1"></i>غیرفعال‌سازی
                                </button>
                            <?php endif; ?>
                        </div>
                        
                        <!-- دکمه‌های مستندات -->
                        <div class="col-md-5 text-end">
                            <?php if ($plugin['has_docs']): ?>
                            <div class="btn-group">
                                <button type="button" class="btn btn-outline-info btn-sm" onclick="showPluginDocs('<?php echo $plugin['name']; ?>')" title="مشاهده در مودال">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <a href="<?php echo BASE_URL; ?>/docs.php?plugin=<?php echo urlencode($plugin['name']); ?>" 
                                   class="btn btn-outline-info btn-sm" 
                                   target="_blank" 
                                   title="صفحه کامل مستندات">
                                    <i class="fas fa-external-link-alt"></i>
                                </a>
                            </div>
                            <?php else: ?>
                            <button type="button" class="btn btn-outline-secondary btn-sm" disabled title="مستندات موجود نیست">
                                <i class="fas fa-file-times"></i> بدون مستندات
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Modal آپلود افزونه -->
<div class="modal fade" id="uploadPluginModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-upload me-2"></i>آپلود افزونه جدید
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="upload">
                    
                    <div class="mb-3">
                        <label for="pluginFile" class="form-label">فایل افزونه (ZIP)</label>
                        <input type="file" class="form-control" id="pluginFile" name="plugin_file" accept=".zip" required>
                        <div class="form-text">
                            فایل ZIP حاوی افزونه را انتخاب کنید. باید شامل فایل‌های plugin.json، main.php و docs.json باشد.
                        </div>
                    </div>
                    
                    <div class="alert alert-info">
                        <h6><i class="fas fa-info-circle me-2"></i>الزامات افزونه:</h6>
                        <ul class="mb-2">
                            <li><strong>plugin.json</strong> - تنظیمات افزونه</li>
                            <li><strong>main.php</strong> - فایل اصلی افزونه</li>
                            <li><strong>docs.json</strong> - مستندات کامل (الزامی)</li>
                        </ul>
                        
                        <div class="mt-3">
                            <a href="<?php echo BASE_URL; ?>/admin/guide" class="btn btn-sm btn-outline-primary" target="_blank">
                                <i class="fas fa-book me-1"></i>راهنمای توسعه افزونه
                            </a>
                        </div>
                    </div>
                    
                    <?php if (!class_exists('ZipArchive')): ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>هشدار:</strong> ZipArchive فعال نیست. فقط نصب دستی افزونه‌ها امکان‌پذیر است.
                    </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-upload me-1"></i>آپلود و نصب
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal مستندات افزونه -->
<div class="modal fade" id="pluginDocsModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="pluginDocsTitle">مستندات افزونه</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="pluginDocsContent">
                    <!-- محتوای مستندات اینجا لود می‌شود -->
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" onclick="copyApiKey()">
                    <i class="fas fa-copy me-2"></i>کپی API Key
                </button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بستن</button>
            </div>
        </div>
    </div>
</div>

<!-- فرم‌های مخفی برای عملیات -->
<form id="installForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="install">
    <input type="hidden" name="plugin_name" id="installPluginName">
</form>

<form id="activateForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="activate">
    <input type="hidden" name="plugin_name" id="activatePluginName">
</form>

<form id="deactivateForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="deactivate">
    <input type="hidden" name="plugin_name" id="deactivatePluginName">
</form>

<form id="uninstallForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="uninstall">
    <input type="hidden" name="plugin_name" id="uninstallPluginName">
</form>

<form id="deleteForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="plugin_name" id="deletePluginName">
</form>

<script>
// توابع مدیریت افزونه‌ها
function installPlugin(pluginName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید افزونه "${pluginName}" را نصب کنید؟`)) {
        document.getElementById('installPluginName').value = pluginName;
        document.getElementById('installForm').submit();
    }
}

function activatePlugin(pluginName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید افزونه "${pluginName}" را فعال کنید؟`)) {
        document.getElementById('activatePluginName').value = pluginName;
        document.getElementById('activateForm').submit();
    }
}

function deactivatePlugin(pluginName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید افزونه "${pluginName}" را غیرفعال کنید؟`)) {
        document.getElementById('deactivatePluginName').value = pluginName;
        document.getElementById('deactivateForm').submit();
    }
}

function uninstallPlugin(pluginName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید افزونه "${pluginName}" را حذف کنید؟\n\n⚠️ هشدار: این عمل قابل برگشت نیست و تمام داده‌های مربوطه پاک خواهد شد.`)) {
        document.getElementById('uninstallPluginName').value = pluginName;
        document.getElementById('uninstallForm').submit();
    }
}

function deletePlugin(pluginName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید فایل‌های افزونه "${pluginName}" را حذف کنید؟\n\n⚠️ این عمل قابل برگشت نیست.`)) {
        document.getElementById('deletePluginName').value = pluginName;
        document.getElementById('deleteForm').submit();
    }
}

function clearCache() {
    if (confirm('آیا مطمئن هستید که می‌خواهید کش افزونه‌ها را پاک کنید؟')) {
        fetch('<?php echo BASE_URL; ?>/api/system/cache-clear', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({type: 'plugins'})
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showAlert('success', 'کش افزونه‌ها پاک شد');
            } else {
                showAlert('error', 'خطا در پاک کردن کش');
            }
        })
        .catch(() => {
            showAlert('success', 'کش پاک شد'); // Fallback
        });
    }
}

// مدیریت مستندات
function showPluginDocs(pluginName) {
    const modal = new bootstrap.Modal(document.getElementById('pluginDocsModal'));
    const titleEl = document.getElementById('pluginDocsTitle');
    const contentEl = document.getElementById('pluginDocsContent');
    
    titleEl.textContent = `مستندات افزونه: ${pluginName}`;
    contentEl.innerHTML = '<div class="text-center py-4"><div class="spinner-border" role="status"><span class="visually-hidden">در حال بارگذاری...</span></div></div>';
    
    modal.show();
    
    generatePluginDocs(pluginName);
}

function generatePluginDocs(pluginName) {
    const contentEl = document.getElementById('pluginDocsContent');
    
    fetch(`<?php echo BASE_URL; ?>/admin/plugins-docs.php?plugin=${pluginName}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                renderPluginDocsFromAPI(data.plugin);
            } else {
                contentEl.innerHTML = '<div class="alert alert-danger">خطا در بارگذاری مستندات: ' + data.message + '</div>';
            }
        })
        .catch(error => {
            console.error('Error loading docs:', error);
            contentEl.innerHTML = '<div class="alert alert-warning">خطا در بارگذاری مستندات از سرور</div>';
        });
}

function renderPluginDocsFromAPI(pluginData) {
    const contentEl = document.getElementById('pluginDocsContent');
    
    let docsHtml = `
        <div class="plugin-docs">
            <div class="plugin-info mb-4 p-3 bg-light rounded">
                <h4>${pluginData.plugin ? pluginData.plugin.display_name : 'نامشخص'}</h4>
                <p class="text-muted">${pluginData.plugin ? pluginData.plugin.description : ''}</p>
                <div class="row">
                    <div class="col-md-6">
                        <strong>نسخه:</strong> ${pluginData.plugin ? pluginData.plugin.version : '1.0.0'}<br>
                        <strong>توسعه‌دهنده:</strong> ${pluginData.plugin ? pluginData.plugin.author : 'نامشخص'}
                    </div>
                    <div class="col-md-6">
                        <strong>API Base:</strong><br>
                        <code class="small">${pluginData.plugin ? pluginData.plugin.base_api_url : ''}</code>
                    </div>
                </div>
                <div class="mt-2">
                    <a href="${window.BASE_URL}/docs.php?plugin=${pluginData.plugin.name}" target="_blank" class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-external-link-alt me-1"></i>مشاهده صفحه کامل
                    </a>
                </div>
            </div>
            
            <nav>
                <div class="nav nav-tabs" id="nav-tab" role="tablist">
                    <button class="nav-link active" id="nav-api-tab" data-bs-toggle="tab" data-bs-target="#nav-api" role="tab">
                        API (${pluginData.api_endpoints ? pluginData.api_endpoints.length : 0})
                    </button>
                    <button class="nav-link" id="nav-views-tab" data-bs-toggle="tab" data-bs-target="#nav-views" role="tab">
                        Views (${pluginData.views ? pluginData.views.length : 0})
                    </button>
                    <button class="nav-link" id="nav-setup-tab" data-bs-toggle="tab" data-bs-target="#nav-setup" role="tab">
                        راه‌اندازی
                    </button>
                </div>
            </nav>
            
            <div class="tab-content" id="nav-tabContent">
                <div class="tab-pane fade show active" id="nav-api" role="tabpanel">
                    <div class="mt-3">
                        ${renderApiEndpoints(pluginData.api_endpoints || [])}
                    </div>
                </div>
                
                <div class="tab-pane fade" id="nav-views" role="tabpanel">
                    <div class="mt-3">
                        ${renderViews(pluginData.views || [])}
                    </div>
                </div>
                
                <div class="tab-pane fade" id="nav-setup" role="tabpanel">
                    <div class="mt-3">
                        ${renderSetup(pluginData.setup || {})}
                    </div>
                </div>
            </div>
        </div>
    `;
    
    contentEl.innerHTML = docsHtml;
}

function renderApiEndpoints(endpoints) {
    if (!endpoints || endpoints.length === 0) {
        return '<div class="alert alert-info">هیچ API endpoint تعریف نشده</div>';
    }
    
    let html = '<h5>API Endpoints</h5>';
    
    endpoints.forEach(endpoint => {
        const methodBadge = getMethodBadge(endpoint.method || 'POST');
        
        html += `
            <div class="border rounded p-3 mb-3">
                <h6>${methodBadge} ${endpoint.path || endpoint.name || endpoint}</h6>
                <p class="small text-muted">${endpoint.description || 'عملیات ' + (endpoint.name || endpoint)}</p>
                
                ${endpoint.example_request ? 
                    '<strong>نمونه استفاده:</strong><br><code class="small">' + endpoint.example_request + '</code>' : ''}
            </div>
        `;
    });
    
    return html;
}

function renderViews(views) {
    if (!views || views.length === 0) {
        return '<div class="alert alert-info">هیچ View تعریف نشده</div>';
    }
    
    let html = '<h5>Views قابل استفاده</h5>';
    
    views.forEach(view => {
        const viewName = typeof view === 'string' ? view : view.name;
        const viewDesc = typeof view === 'string' ? ('ویو ' + view) : view.description;
        
        html += `
            <div class="border rounded p-3 mb-3">
                <h6>${viewName}</h6>
                <p class="small text-muted">${viewDesc}</p>
                
                ${view.usage_example ? 
                    '<strong>نمونه استفاده:</strong><br><code class="small">' + view.usage_example + '</code>' : ''}
            </div>
        `;
    });
    
    return html;
}

function renderSetup(setup) {
    let html = '<h5>راه‌اندازی سریع</h5>';
    
    if (setup.installation) {
        html += '<h6>مراحل نصب:</h6><ol class="small">';
        setup.installation.slice(0, 3).forEach(step => {
            html += `<li>${step}</li>`;
        });
        html += '</ol>';
    }
    
    if (setup.client_configuration && setup.client_configuration.step1) {
        html += '<h6>تنظیم در اپ کلاینت:</h6>';
        html += `<pre class="small"><code>${setup.client_configuration.step1.code}</code></pre>`;
    }
    
    return html;
}

function getMethodBadge(method) {
    const badges = {
        'GET': '<span class="badge bg-primary">GET</span>',
        'POST': '<span class="badge bg-success">POST</span>',
        'PUT': '<span class="badge bg-warning">PUT</span>',
        'DELETE': '<span class="badge bg-danger">DELETE</span>'
    };
    return badges[method] || '<span class="badge bg-secondary">' + method + '</span>';
}

function copyApiKey() {
    fetch(`<?php echo BASE_URL; ?>/admin/get-api-key.php`)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.api_key) {
                copyToClipboard(data.api_key);
                showAlert('success', 'API Key کپی شد');
            } else {
                showAlert('error', 'خطا در دریافت API Key');
            }
        })
        .catch(error => {
            showAlert('error', 'خطا در دریافت API Key');
        });
}

// Drag and drop برای آپلود
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('uploadPluginModal');
    const fileInput = document.getElementById('pluginFile');
    
    if (modal && fileInput) {
        modal.addEventListener('dragover', function(e) {
            e.preventDefault();
            e.stopPropagation();
            modal.classList.add('dragover');
        });
        
        modal.addEventListener('dragleave', function(e) {
            e.preventDefault();
            e.stopPropagation();
            modal.classList.remove('dragover');
        });
        
        modal.addEventListener('drop', function(e) {
            e.preventDefault();
            e.stopPropagation();
            modal.classList.remove('dragover');
            
            const files = e.dataTransfer.files;
            if (files.length > 0 && files[0].name.endsWith('.zip')) {
                fileInput.files = files;
            }
        });
    }
});
</script>

<?php
$content = ob_get_clean();

// شامل کردن layout ادمین  
include __DIR__ . '/layout.php';
?>