<?php
/**
 * کلاس مدیریت افزونه‌ها
 */
class PluginManager {
    private $db;
    private $pluginsDir;
    private $activePlugins = [];
    private $hooks = [];
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        $this->pluginsDir = __DIR__ . '/../plugins/';
        $this->loadActivePlugins();
    }
    
    /**
     * بارگذاری افزونه‌های فعال
     */
    private function loadActivePlugins() {
        try {
            $stmt = $this->db->prepare("SELECT * FROM plugins WHERE status = 'active'");
            $stmt->execute();
            $plugins = $stmt->fetchAll();
            
            foreach ($plugins as $plugin) {
                $this->activePlugins[$plugin['name']] = $plugin;
                $this->loadPlugin($plugin['name']);
            }
        } catch (Exception $e) {
            logError('Failed to load active plugins: ' . $e->getMessage());
        }
    }
    
    /**
     * بارگذاری یک افزونه
     */
    public function loadPlugin($pluginName) {
        $pluginPath = $this->pluginsDir . $pluginName . '/';
        $mainFile = $pluginPath . 'main.php';
        
        if (!file_exists($mainFile)) {
            return false;
        }
        
        try {
            require_once $mainFile;
            
            // فراخوانی کلاس اصلی افزونه
            $className = $this->getPluginClassName($pluginName);
            if (class_exists($className)) {
                new $className();
            }
            
            return true;
        } catch (Exception $e) {
            logError("Failed to load plugin {$pluginName}: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * اعتبارسنجی ساختار افزونه
     */
    public function validatePluginStructure($pluginPath) {
        $requiredFiles = [
            'plugin.json',
            'main.php',
            'docs.json'  // الزامی شد
        ];
        
        $errors = [];
        
        foreach ($requiredFiles as $file) {
            if (!file_exists($pluginPath . '/' . $file)) {
                $errors[] = "فایل $file یافت نشد";
            }
        }
        
        // بررسی صحت فایل plugin.json
        if (file_exists($pluginPath . '/plugin.json')) {
            $pluginConfig = json_decode(file_get_contents($pluginPath . '/plugin.json'), true);
            if (!$pluginConfig) {
                $errors[] = 'فایل plugin.json معتبر نیست';
            } elseif (empty($pluginConfig['name'])) {
                $errors[] = 'نام افزونه در plugin.json مشخص نشده';
            }
        }
        
        // بررسی صحت فایل docs.json
        if (file_exists($pluginPath . '/docs.json')) {
            $docsConfig = json_decode(file_get_contents($pluginPath . '/docs.json'), true);
            if (!$docsConfig) {
                $errors[] = 'فایل docs.json معتبر نیست';
            } elseif (empty($docsConfig['plugin'])) {
                $errors[] = 'بخش plugin در docs.json یافت نشد';
            }
        }
        
        return $errors;
    }
    
    /**
     * دریافت لیست تمام افزونه‌ها
     */
    public function getAllPlugins() {
        $plugins = [];
        
        if (!is_dir($this->pluginsDir)) {
            return $plugins;
        }
        
        $dirs = glob($this->pluginsDir . '*', GLOB_ONLYDIR);
        
        foreach ($dirs as $dir) {
            $pluginName = basename($dir);
            $configFile = $dir . '/plugin.json';
            $docsFile = $dir . '/docs.json';
            
            if (file_exists($configFile)) {
                $configContent = file_get_contents($configFile);
                $config = json_decode($configContent, true);
                
                if ($config) {
                    $config['name'] = $pluginName;
                    $config['path'] = $dir;
                    $config['status'] = $this->getPluginStatus($pluginName);
                    $config['installed'] = $this->isPluginInstalled($pluginName);
                    $config['has_docs'] = file_exists($docsFile);
                    
                    // بررسی صحت ساختار افزونه
                    $validationErrors = $this->validatePluginStructure($dir);
                    $config['validation_errors'] = $validationErrors;
                    $config['is_valid'] = empty($validationErrors);
                    
                    // دریافت اطلاعات نصب
                    if ($config['installed']) {
                        try {
                            $stmt = $this->db->prepare("SELECT * FROM plugins WHERE name = ?");
                            $stmt->execute([$pluginName]);
                            $dbPlugin = $stmt->fetch();
                            if ($dbPlugin) {
                                $config['install_date'] = $dbPlugin['install_date'];
                                $config['update_date'] = $dbPlugin['update_date'];
                            }
                        } catch (Exception $e) {
                            // خطا در دریافت اطلاعات از دیتابیس
                        }
                    }
                    
                    $plugins[] = $config;
                }
            }
        }
        
        return $plugins;
    }
    
    /**
     * نصب افزونه
     */
    public function installPlugin($pluginName) {
        $pluginPath = $this->pluginsDir . $pluginName . '/';
        $configFile = $pluginPath . 'plugin.json';
        $installFile = $pluginPath . 'install.sql';
        $docsFile = $pluginPath . 'docs.json';
        
        if (!file_exists($configFile)) {
            throw new Exception('فایل تنظیمات افزونه یافت نشد');
        }
        
        if (!file_exists($docsFile)) {
            throw new Exception('فایل مستندات (docs.json) یافت نشد - این فایل الزامی است');
        }
        
        // اعتبارسنجی ساختار افزونه
        $validationErrors = $this->validatePluginStructure($pluginPath);
        if (!empty($validationErrors)) {
            throw new Exception('ساختار افزونه معتبر نیست: ' . implode(', ', $validationErrors));
        }
        
        $config = json_decode(file_get_contents($configFile), true);
        if (!$config) {
            throw new Exception('فایل تنظیمات افزونه معتبر نیست');
        }
        
        // بررسی اینکه افزونه قبلاً نصب نشده باشد
        if ($this->isPluginInstalled($pluginName)) {
            throw new Exception('افزونه قبلاً نصب شده است');
        }
        
        // بررسی وابستگی‌ها
        if (!empty($config['dependencies'])) {
            foreach ($config['dependencies'] as $dependency) {
                if (!$this->isPluginActive($dependency)) {
                    throw new Exception("افزونه وابسته {$dependency} فعال نیست");
                }
            }
        }
        
        try {
            // اجرای فایل نصب SQL
            if (file_exists($installFile)) {
                $sql = file_get_contents($installFile);
                if (!empty(trim($sql))) {
                    $this->db->exec($sql);
                }
            }
            
            // ثبت افزونه در دیتابیس
            $stmt = $this->db->prepare("INSERT INTO plugins (name, version, status) VALUES (?, ?, 'inactive')");
            $result = $stmt->execute([$pluginName, $config['version'] ?? '1.0.0']);
            
            if (!$result) {
                throw new Exception('خطا در ثبت افزونه در دیتابیس');
            }
            
            return true;
        } catch (Exception $e) {
            throw new Exception('خطا در نصب افزونه: ' . $e->getMessage());
        }
    }
    
    /**
     * فعال‌سازی افزونه
     */
    public function activatePlugin($pluginName) {
        if (!$this->isPluginInstalled($pluginName)) {
            throw new Exception('افزونه نصب نشده است');
        }
        
        if ($this->isPluginActive($pluginName)) {
            throw new Exception('افزونه قبلاً فعال است');
        }
        
        $pluginPath = $this->pluginsDir . $pluginName . '/';
        $configFile = $pluginPath . 'plugin.json';
        
        // اعتبارسنجی مجدد ساختار افزونه
        $validationErrors = $this->validatePluginStructure($pluginPath);
        if (!empty($validationErrors)) {
            throw new Exception('ساختار افزونه معتبر نیست: ' . implode(', ', $validationErrors));
        }
        
        $config = json_decode(file_get_contents($configFile), true);
        
        // بررسی وابستگی‌ها
        if (!empty($config['dependencies'])) {
            foreach ($config['dependencies'] as $dependency) {
                if (!$this->isPluginActive($dependency)) {
                    throw new Exception("افزونه وابسته {$dependency} فعال نیست");
                }
            }
        }
        
        try {
            $stmt = $this->db->prepare("UPDATE plugins SET status = 'active' WHERE name = ?");
            $result = $stmt->execute([$pluginName]);
            
            if (!$result) {
                throw new Exception('خطا در بروزرسانی وضعیت افزونه');
            }
            
            // بارگذاری افزونه
            $this->loadPlugin($pluginName);
            $this->activePlugins[$pluginName] = [
                'name' => $pluginName,
                'version' => $config['version'] ?? '1.0.0',
                'status' => 'active'
            ];
            
            return true;
        } catch (Exception $e) {
            throw new Exception('خطا در فعال‌سازی افزونه: ' . $e->getMessage());
        }
    }
    
    /**
     * غیرفعال‌سازی افزونه
     */
    public function deactivatePlugin($pluginName) {
        if (!$this->isPluginActive($pluginName)) {
            return true; // اگر قبلاً غیرفعال است، موفقیت برگردان
        }
        
        try {
            $stmt = $this->db->prepare("UPDATE plugins SET status = 'inactive' WHERE name = ?");
            $result = $stmt->execute([$pluginName]);
            
            if (!$result) {
                throw new Exception('خطا در بروزرسانی وضعیت افزونه');
            }
            
            unset($this->activePlugins[$pluginName]);
            
            return true;
        } catch (Exception $e) {
            throw new Exception('خطا در غیرفعال‌سازی افزونه: ' . $e->getMessage());
        }
    }
    
    /**
     * حذف افزونه
     */
    public function uninstallPlugin($pluginName) {
        // ابتدا غیرفعال کردن اگر فعال است
        if ($this->isPluginActive($pluginName)) {
            $this->deactivatePlugin($pluginName);
        }
        
        $pluginPath = $this->pluginsDir . $pluginName . '/';
        
        try {
            // اجرای uninstall افزونه اگر وجود دارد و نصب شده است
            if ($this->isPluginInstalled($pluginName)) {
                $mainFile = $pluginPath . 'main.php';
                
                if (file_exists($mainFile)) {
                    require_once $mainFile;
                    $className = $this->getPluginClassName($pluginName);
                    if (class_exists($className)) {
                        $instance = new $className();
                        if (method_exists($instance, 'uninstall')) {
                            $instance->uninstall();
                        }
                    }
                }
                
                // حذف از دیتابیس
                $stmt = $this->db->prepare("DELETE FROM plugins WHERE name = ?");
                $stmt->execute([$pluginName]);
            }
            
            // حذف فایل‌های افزونه (حتی اگر نصب نشده باشد)
            if (is_dir($pluginPath)) {
                $this->deleteDirectory($pluginPath);
            }
            
            return true;
        } catch (Exception $e) {
            throw new Exception('خطا در حذف افزونه: ' . $e->getMessage());
        }
    }
    
    /**
     * حذف دایرکتوری به صورت بازگشتی
     */
    private function deleteDirectory($dir) {
        if (!is_dir($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), array('.', '..'));
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
    
    /**
     * بررسی نصب بودن افزونه
     */
    public function isPluginInstalled($pluginName) {
        try {
            $stmt = $this->db->prepare("SELECT id FROM plugins WHERE name = ?");
            $stmt->execute([$pluginName]);
            return $stmt->fetch() !== false;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * بررسی فعال بودن افزونه
     */
    public function isPluginActive($pluginName) {
        return isset($this->activePlugins[$pluginName]);
    }
    
    /**
     * دریافت وضعیت افزونه
     */
    public function getPluginStatus($pluginName) {
        try {
            $stmt = $this->db->prepare("SELECT status FROM plugins WHERE name = ?");
            $stmt->execute([$pluginName]);
            $result = $stmt->fetch();
            return $result ? $result['status'] : 'not_installed';
        } catch (Exception $e) {
            return 'not_installed';
        }
    }
    
    /**
     * دریافت نام کلاس افزونه
     */
    private function getPluginClassName($pluginName) {
        $parts = explode('-', $pluginName);
        $className = '';
        foreach ($parts as $part) {
            $className .= ucfirst($part);
        }
        return $className . 'Plugin';
    }
    
    /**
     * ثبت Hook
     */
    public function addAction($hook, $callback, $priority = 10) {
        if (!isset($this->hooks[$hook])) {
            $this->hooks[$hook] = [];
        }
        
        $this->hooks[$hook][] = [
            'callback' => $callback,
            'priority' => $priority
        ];
        
        // مرتب‌سازی بر اساس اولویت
        usort($this->hooks[$hook], function($a, $b) {
            return $a['priority'] - $b['priority'];
        });
    }
    
    /**
     * اجرای Hook
     */
    public function doAction($hook, ...$args) {
        if (isset($this->hooks[$hook])) {
            foreach ($this->hooks[$hook] as $action) {
                if (is_callable($action['callback'])) {
                    call_user_func_array($action['callback'], $args);
                }
            }
        }
    }
    
    /**
     * دریافت API endpoints افزونه
     */
    public function getPluginApiEndpoints($pluginName) {
        $pluginPath = $this->pluginsDir . $pluginName . '/';
        $configFile = $pluginPath . 'plugin.json';
        
        if (!file_exists($configFile)) {
            return [];
        }
        
        $config = json_decode(file_get_contents($configFile), true);
        return $config['api_endpoints'] ?? [];
    }
    
    /**
     * دریافت ویوهای افزونه
     */
    public function getPluginViews($pluginName) {
        $pluginPath = $this->pluginsDir . $pluginName . '/';
        $configFile = $pluginPath . 'plugin.json';
        
        if (!file_exists($configFile)) {
            return [];
        }
        
        $config = json_decode(file_get_contents($configFile), true);
        return $config['views'] ?? [];
    }
    
    /**
     * فراخوانی API افزونه
     */
    public function callPluginApi($pluginName, $action, $data = []) {
        if (!$this->isPluginActive($pluginName)) {
            throw new Exception('افزونه فعال نیست');
        }
        
        $pluginPath = $this->pluginsDir . $pluginName . '/';
        $apiFile = $pluginPath . 'api.php';
        
        if (!file_exists($apiFile)) {
            throw new Exception('API افزونه یافت نشد');
        }
        
        // تنظیم متغیرهای global برای API
        $GLOBALS['plugin_action'] = $action;
        $GLOBALS['plugin_data'] = $data;
        
        ob_start();
        include $apiFile;
        $output = ob_get_clean();
        
        return $output;
    }
    
    /**
     * دریافت ویو افزونه
     */
    public function getPluginView($pluginName, $viewName, $params = []) {
        if (!$this->isPluginActive($pluginName)) {
            throw new Exception('افزونه فعال نیست');
        }
        
        $pluginPath = $this->pluginsDir . $pluginName . '/';
        $viewFile = $pluginPath . 'views/' . $viewName . '.php';
        
        if (!file_exists($viewFile)) {
            throw new Exception('ویو یافت نشد');
        }
        
        // استخراج پارامترها
        extract($params);
        
        ob_start();
        include $viewFile;
        return ob_get_clean();
    }
}

// توابع Helper برای افزونه‌ها (سازگاری با قدیمی)
if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10) {
        return HookSystem::getInstance()->addAction($hook, $callback, $priority);
    }
}

if (!function_exists('do_action')) {
    function do_action($hook, ...$args) {
        return HookSystem::getInstance()->doAction($hook, ...$args);
    }
}

if (!function_exists('add_filter')) {
    function add_filter($hook, $callback, $priority = 10) {
        return HookSystem::getInstance()->addFilter($hook, $callback, $priority);
    }
}

if (!function_exists('apply_filters')) {
    function apply_filters($hook, $value, ...$args) {
        return HookSystem::getInstance()->applyFilters($hook, $value, ...$args);
    }
}