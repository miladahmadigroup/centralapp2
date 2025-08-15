<?php
/**
 * مدیریت اپ‌های کلاینت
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

$pageTitle = 'مدیریت اپ‌های کلاینت';

// پردازش عملیات
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $domain = trim($_POST['domain'] ?? '');
        
        if (empty($name) || empty($domain)) {
            setFlashMessage('error', 'نام و دامنه اپ الزامی است');
        } else {
            try {
                global $db;
                $apiKey = generateApiKey();
                
                $stmt = $db->prepare("INSERT INTO client_apps (name, domain, api_key) VALUES (?, ?, ?)");
                if ($stmt->execute([$name, $domain, $apiKey])) {
                    setFlashMessage('success', 'اپ کلاینت با موفقیت اضافه شد');
                } else {
                    setFlashMessage('error', 'خطا در افزودن اپ کلاینت');
                }
            } catch (Exception $e) {
                logError('Add client app error: ' . $e->getMessage());
                setFlashMessage('error', 'خطا در افزودن اپ کلاینت');
            }
        }
        redirect(BASE_URL . '/admin/client-apps');
    }
    
    if ($action === 'toggle_status') {
        $id = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] === 'active' ? 'inactive' : 'active';
        
        try {
            global $db;
            $stmt = $db->prepare("UPDATE client_apps SET status = ? WHERE id = ?");
            if ($stmt->execute([$status, $id])) {
                setFlashMessage('success', 'وضعیت اپ تغییر کرد');
            } else {
                setFlashMessage('error', 'خطا در تغییر وضعیت');
            }
        } catch (Exception $e) {
            logError('Toggle client app status error: ' . $e->getMessage());
            setFlashMessage('error', 'خطا در تغییر وضعیت');
        }
        redirect(BASE_URL . '/admin/client-apps');
    }
    
    if ($action === 'regenerate_key') {
        $id = (int)($_POST['id'] ?? 0);
        
        try {
            global $db;
            $newApiKey = generateApiKey();
            
            $stmt = $db->prepare("UPDATE client_apps SET api_key = ? WHERE id = ?");
            if ($stmt->execute([$newApiKey, $id])) {
                setFlashMessage('success', 'کلید API جدید تولید شد');
            } else {
                setFlashMessage('error', 'خطا در تولید کلید جدید');
            }
        } catch (Exception $e) {
            logError('Regenerate API key error: ' . $e->getMessage());
            setFlashMessage('error', 'خطا در تولید کلید جدید');
        }
        redirect(BASE_URL . '/admin/client-apps');
    }
    
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        
        try {
            global $db;
            $stmt = $db->prepare("DELETE FROM client_apps WHERE id = ?");
            if ($stmt->execute([$id])) {
                setFlashMessage('success', 'اپ کلاینت حذف شد');
            } else {
                setFlashMessage('error', 'خطا در حذف اپ');
            }
        } catch (Exception $e) {
            logError('Delete client app error: ' . $e->getMessage());
            setFlashMessage('error', 'خطا در حذف اپ');
        }
        redirect(BASE_URL . '/admin/client-apps');
    }
}

// دریافت لیست اپ‌ها
try {
    global $db;
    $stmt = $db->prepare("SELECT * FROM client_apps ORDER BY created_at DESC");
    $stmt->execute();
    $clientApps = $stmt->fetchAll();
} catch (Exception $e) {
    logError('Fetch client apps error: ' . $e->getMessage());
    $clientApps = [];
}

ob_start();
?>

<div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
    <h1 class="h2">مدیریت اپ‌های کلاینت</h1>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addAppModal">
        <i class="fas fa-plus me-2"></i>اضافه کردن اپ جدید
    </button>
</div>

<?php if (empty($clientApps)): ?>
    <div class="text-center py-5">
        <i class="fas fa-mobile-alt fa-4x text-muted mb-3"></i>
        <h4 class="text-muted">هیچ اپ کلاینتی وجود ندارد</h4>
        <p class="text-muted">برای شروع، اولین اپ کلاینت خود را اضافه کنید</p>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addAppModal">
            اضافه کردن اپ جدید
        </button>
    </div>
<?php else: ?>
    <div class="row">
        <?php foreach ($clientApps as $app): ?>
        <div class="col-lg-6 mb-4">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><?php echo htmlspecialchars($app['name']); ?></h5>
                    <span class="badge bg-<?php echo $app['status'] === 'active' ? 'success' : 'secondary'; ?>">
                        <?php echo $app['status'] === 'active' ? 'فعال' : 'غیرفعال'; ?>
                    </span>
                </div>
                <div class="card-body">
                    <p><strong>دامنه:</strong> <?php echo htmlspecialchars($app['domain']); ?></p>
                    <p><strong>تاریخ ایجاد:</strong> <?php echo date('Y/m/d H:i', strtotime($app['created_at'])); ?></p>
                    <?php if ($app['last_access']): ?>
                    <p><strong>آخرین دسترسی:</strong> <?php echo date('Y/m/d H:i', strtotime($app['last_access'])); ?></p>
                    <?php endif; ?>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>کلید API:</strong></label>
                        <div class="input-group">
                            <input type="text" class="form-control" value="<?php echo $app['api_key']; ?>" readonly>
                            <button class="btn btn-outline-secondary btn-copy" data-text="<?php echo $app['api_key']; ?>">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="btn-group w-100" role="group">
                        <form method="post" class="d-inline">
                            <input type="hidden" name="action" value="toggle_status">
                            <input type="hidden" name="id" value="<?php echo $app['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo $app['status']; ?>">
                            <button type="submit" class="btn btn-sm btn-<?php echo $app['status'] === 'active' ? 'warning' : 'success'; ?>">
                                <?php echo $app['status'] === 'active' ? 'غیرفعال' : 'فعال'; ?>
                            </button>
                        </form>
                        
                        <button type="button" class="btn btn-sm btn-info" onclick="regenerateKey(<?php echo $app['id']; ?>)">
                            تولید کلید جدید
                        </button>
                        
                        <button type="button" class="btn btn-sm btn-danger" onclick="deleteApp(<?php echo $app['id']; ?>, '<?php echo htmlspecialchars($app['name']); ?>')">
                            حذف
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Modal اضافه کردن اپ -->
<div class="modal fade" id="addAppModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h5 class="modal-title">اضافه کردن اپ کلاینت جدید</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    
                    <div class="mb-3">
                        <label for="appName" class="form-label">نام اپ</label>
                        <input type="text" class="form-control" id="appName" name="name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="appDomain" class="form-label">دامنه</label>
                        <input type="url" class="form-control" id="appDomain" name="domain" placeholder="https://example.com" required>
                        <div class="form-text">آدرس کامل دامنه اپ کلاینت را وارد کنید</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-primary">ایجاد اپ</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- فرم‌های مخفی برای عملیات -->
<form id="regenerateKeyForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="regenerate_key">
    <input type="hidden" name="id" id="regenerateKeyId">
</form>

<form id="deleteAppForm" method="post" style="display: none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id" id="deleteAppId">
</form>

<script>
function regenerateKey(appId) {
    if (confirm('آیا مطمئن هستید که می‌خواهید کلید API جدید تولید کنید؟\nکلید قبلی دیگر کار نخواهد کرد.')) {
        document.getElementById('regenerateKeyId').value = appId;
        document.getElementById('regenerateKeyForm').submit();
    }
}

function deleteApp(appId, appName) {
    if (confirm(`آیا مطمئن هستید که می‌خواهید اپ "${appName}" را حذف کنید؟\nاین عمل قابل برگشت نیست.`)) {
        document.getElementById('deleteAppId').value = appId;
        document.getElementById('deleteAppForm').submit();
    }
}

// نمونه کد برای اپ کلاینت
function showSampleCode(apiKey, domain) {
    const sampleCode = `
// نمونه کد استفاده در اپ کلاینت

// تنظیمات اولیه
window.CENTRAL_CONFIG = {
    apiKey: '${apiKey}',
    baseUrl: '<?php echo BASE_URL; ?>'
};

// استفاده از ویجت لاگین
getViewFromCentral('user-management', 'login-form')
    .then(html => {
        document.getElementById('login-container').innerHTML = html;
    });

// فراخوانی API
callCentralAPI('wallet', 'balance', {user_id: 123})
    .then(response => {
        console.log('موجودی:', response.data.balance);
    });
    `;
    
    // نمایش در modal یا کپی به clipboard
    if (navigator.clipboard) {
        navigator.clipboard.writeText(sampleCode);
        showAlert('success', 'نمونه کد کپی شد');
    }
}
</script>

<?php
$content = ob_get_clean();

// شامل کردن layout ادمین
include __DIR__ . '/layout.php';
?>