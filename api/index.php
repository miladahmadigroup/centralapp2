<?php
/**
 * API اصلی سیستم
 */

// تنظیم header های CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Content-Type: application/json; charset=utf-8');

// پاسخ به درخواست OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// دریافت URI و تجزیه آن
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$basePath = parse_url(BASE_URL, PHP_URL_PATH);
if ($basePath && strpos($uri, $basePath) === 0) {
    $uri = substr($uri, strlen($basePath));
}
$uri = '/' . trim($uri, '/');

// حذف /api از شروع URI
if (strpos($uri, '/api/') === 0) {
    $uri = substr($uri, 4);
}

$method = $_SERVER['REQUEST_METHOD'];
$path = explode('/', trim($uri, '/'));

try {
    // احراز هویت API
    $auth = new Auth();
    $clientApp = $auth->requireApiAuth();
    
    // مسیریابی درخواست‌ها
    if (count($path) >= 1) {
        switch ($path[0]) {
            case 'plugins':
                handlePluginApi($path, $method, $clientApp);
                break;
                
            case 'views':
                handleViewsApi($path, $method, $clientApp);
                break;
                
            case 'system':
                handleSystemApi($path, $method, $clientApp);
                break;
                
            default:
                jsonResponse([
                    'success' => false,
                    'message' => 'endpoint یافت نشد'
                ], 404);
        }
    } else {
        // API Info
        jsonResponse([
            'success' => true,
            'message' => 'Central App API v1.0',
            'timestamp' => date('c'),
            'client_app' => $clientApp['name']
        ]);
    }
    
} catch (Exception $e) {
    logError('API Error: ' . $e->getMessage(), [
        'uri' => $uri,
        'method' => $method,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? null
    ]);
    
    jsonResponse([
        'success' => false,
        'message' => 'خطای داخلی سرور'
    ], 500);
}

/**
 * مدیریت API افزونه‌ها
 */
function handlePluginApi($path, $method, $clientApp) {
    global $pluginManager;
    
    if (count($path) < 3) {
        jsonResponse([
            'success' => false,
            'message' => 'نام افزونه و عملیات مورد نیاز است'
        ], 400);
    }
    
    $pluginName = $path[1];
    $action = $path[2];
    
    // بررسی فعال بودن افزونه
    if (!$pluginManager->isPluginActive($pluginName)) {
        jsonResponse([
            'success' => false,
            'message' => 'افزونه فعال نیست'
        ], 404);
    }
    
    // دریافت داده‌های ورودی
    $inputData = [];
    if ($method === 'POST' || $method === 'PUT') {
        $rawInput = file_get_contents('php://input');
        $inputData = json_decode($rawInput, true) ?? [];
        
        // ترکیب با POST data
        $inputData = array_merge($_POST, $inputData);
    } elseif ($method === 'GET') {
        $inputData = $_GET;
    }
    
    try {
        // فراخوانی API افزونه
        $result = $pluginManager->callPluginApi($pluginName, $action, $inputData);
        
        // اگر نتیجه JSON نیست، به JSON تبدیل کن
        $decodedResult = json_decode($result, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            echo $result;
        } else {
            jsonResponse([
                'success' => true,
                'data' => $result
            ]);
        }
        
    } catch (Exception $e) {
        jsonResponse([
            'success' => false,
            'message' => $e->getMessage()
        ], 500);
    }
}

/**
 * مدیریت API ویوها
 */
function handleViewsApi($path, $method, $clientApp) {
    global $pluginManager;
    
    if (count($path) < 3) {
        jsonResponse([
            'success' => false,
            'message' => 'نام افزونه و ویو مورد نیاز است'
        ], 400);
    }
    
    $pluginName = $path[1];
    $viewName = $path[2];
    
    // بررسی کش
    $cache = new Cache();
    $cachedView = $cache->getView($pluginName, $viewName);
    
    if ($cachedView) {
        header('X-Cache: HIT');
        echo $cachedView;
        return;
    }
    
    // بررسی فعال بودن افزونه
    if (!$pluginManager->isPluginActive($pluginName)) {
        jsonResponse([
            'success' => false,
            'message' => 'افزونه فعال نیست'
        ], 404);
    }
    
    try {
        // دریافت پارامترها
        $params = $_GET;
        unset($params['api_key']); // حذف API key از پارامترها
        
        // دریافت ویو
        $html = $pluginManager->getPluginView($pluginName, $viewName, $params);
        
        // ذخیره در کش
        $cache->setView($pluginName, $viewName, $html);
        
        header('X-Cache: MISS');
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
        
    } catch (Exception $e) {
        jsonResponse([
            'success' => false,
            'message' => $e->getMessage()
        ], 404);
    }
}

/**
 * مدیریت API سیستم
 */
function handleSystemApi($path, $method, $clientApp) {
    if (count($path) < 2) {
        jsonResponse([
            'success' => false,
            'message' => 'عملیات مورد نیاز است'
        ], 400);
    }
    
    $action = $path[1];
    
    switch ($action) {
        case 'info':
            jsonResponse([
                'success' => true,
                'data' => [
                    'app_name' => getSetting('site_title', 'اپ مرکزی'),
                    'version' => '1.0.0',
                    'client_app' => $clientApp['name'],
                    'server_time' => date('c'),
                    'plugins_count' => count(glob(__DIR__ . '/../plugins/*', GLOB_ONLYDIR))
                ]
            ]);
            break;
            
        case 'ping':
            jsonResponse([
                'success' => true,
                'message' => 'pong',
                'timestamp' => time()
            ]);
            break;
            
        case 'cache-clear':
            if ($method === 'POST') {
                $cache = new Cache();
                $cleared = $cache->clear($_POST['type'] ?? 'all');
                
                jsonResponse([
                    'success' => true,
                    'message' => "تعداد {$cleared} فایل کش پاک شد"
                ]);
            } else {
                jsonResponse([
                    'success' => false,
                    'message' => 'متد POST مورد نیاز است'
                ], 405);
            }
            break;
            
        default:
            jsonResponse([
                'success' => false,
                'message' => 'عملیات نامعتبر'
            ], 404);
    }
}
?>