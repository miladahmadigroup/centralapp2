<?php
/**
 * Layout مدیریت ادمین
 */

// بارگذاری menu items از افزونه‌های فعال
$adminMenuItems = [];

// دریافت منوهای اضافه شده توسط افزونه‌ها
global $pluginManager;
if (isset($pluginManager) && function_exists('apply_filters')) {
    $adminMenuItems = apply_filters('admin_menu_items', $adminMenuItems);
}

// شامل کردن header اصلی
include __DIR__ . '/../themes/default/header.php';
?>

<style>
.admin-layout {
    min-height: 100vh;
    display: flex;
}

.admin-sidebar {
    background-color: #1b1b1b !important;
    box-shadow: -2px 0 10px rgba(0,0,0,0.1);
    width: 250px;
    position: fixed;
    height: 100vh;
    right: 0;
    top: 0;
    z-index: 10000;
    overflow-y: auto;
    padding-top: 20px;
}

.admin-content {
    margin-right: 250px;
    flex: 1;
    padding: 20px;
    min-height: 100vh;
    background-color: #f8f9fa;
    width: calc(100% - 250px);
}

.sidebar-brand {
    padding: 1rem 1.5rem;
    border-bottom: 1px solid rgba(255,255,255,0.1);
    margin-bottom: 1rem;
    margin-top: 3rem;
}

.sidebar-brand h4 {
    color: #fff;
    margin: 0;
    font-size: 1.1rem;
    font-weight: 600;
}

.sidebar-brand small {
    color: rgba(255,255,255,0.7);
    font-size: 0.85rem;
}

.sidebar-nav {
    padding: 0;
    list-style: none;
}

.nav-item {
    margin-bottom: 2px;
}

.nav-link {
    display: flex;
    align-items: center;
    padding: 0.75rem 1.5rem;
    color: rgba(151, 151, 151, 0.9);
    text-decoration: none;
    border-left: 3px solid transparent;
    transition: all 0.3s ease;
    font-size: 0.9rem;
}

.nav-link:hover {
    background-color: rgba(255,255,255,0.1);
    border-left-color: rgba(255,255,255,0.3);
}

.nav-link.active {
    background-color: rgba(0,123,255,0.2);
    color: #fff;
    border-left-color: #007bff;
}

.nav-link i {
    width: 20px;
    margin-left: 10px;
    text-align: center;
    font-size: 0.9rem;
}

.nav-submenu {
    background-color: rgba(0,0,0,0.1);
    padding: 0;
    max-height: 0;
    overflow: hidden;
    transition: max-height 0.3s ease;
}

.nav-submenu.show {
    max-height: 500px;
}

.nav-submenu .nav-link {
    padding: 0.5rem 3rem;
    font-size: 0.85rem;
    border-left: none;
}

.nav-submenu .nav-link:hover {
    background-color: rgba(255,255,255,0.05);
}

.nav-submenu .nav-link.active {
    background-color: rgba(0,123,255,0.3);
}

.nav-toggle {
    float: left;
    margin-right: 10px;
    transition: transform 0.3s ease;
}

.nav-toggle.rotated {
    transform: rotate(90deg);
}

.admin-user-info {
    padding: 1rem 1.5rem;
    border-bottom: 1px solid rgba(255,255,255,0.1);
    margin-bottom: 1rem;
    margin-top: 1rem;
    display: flex;
    align-items: center;
    gap: 1rem;
}

.user-avatar {
    color: #fff;
    font-size: 2.5rem;
}

.user-details {
    flex: 1;
}

.user-name {
    color: #fff;
    font-weight: 600;
    font-size: 0.95rem;
    margin-bottom: 0.25rem;
}

.user-role {
    color: rgba(255,255,255,0.7);
    font-size: 0.8rem;
}

.breadcrumb-custom {
    background: transparent;
    padding: 0;
    margin-bottom: 1.5rem;
}

.breadcrumb-custom .breadcrumb-item {
    color: #6c757d;
}

.breadcrumb-custom .breadcrumb-item.active {
    color: #495057;
    font-weight: 500;
}

.plugin-menu-section {
    margin-top: 2rem;
    padding-top: 1rem;
    border-top: 1px solid rgba(255,255,255,0.1);
}

.plugin-menu-title {
    color: rgba(255,255,255,0.6);
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 0.5rem 1.5rem;
    margin-bottom: 0.5rem;
}

/* Scrollbar styling for sidebar */
.admin-sidebar::-webkit-scrollbar {
    width: 6px;
}

.admin-sidebar::-webkit-scrollbar-track {
    background: rgba(255,255,255,0.1);
}

.admin-sidebar::-webkit-scrollbar-thumb {
    background: rgba(255,255,255,0.3);
    border-radius: 3px;
}

.admin-sidebar::-webkit-scrollbar-thumb:hover {
    background: rgba(255,255,255,0.5);
}

/* Mobile */
@media (max-width: 768px) {
    .admin-sidebar {
        width: 280px;
        transform: translateX(100%);
        transition: transform 0.3s ease;
    }
    
    .admin-sidebar.show {
        transform: translateX(0);
    }
    
    .admin-content {
        margin-right: 0;
        width: 100%;
    }
    
    .mobile-toggle {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 10001;
        background: #007bff;
        color: white;
        border: none;
        padding: 10px;
        border-radius: 5px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.2);
    }
    
    .mobile-toggle:hover {
        background: #0056b3;
    }
    
    /* Overlay for mobile */
    .sidebar-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.5);
        z-index: 9999;
        display: none;
    }
    
    .sidebar-overlay.show {
        display: block;
    }
}

/* Print styles */
@media print {
    .admin-sidebar,
    .mobile-toggle {
        display: none !important;
    }
    
    .admin-content {
        margin-right: 0 !important;
        width: 100% !important;
    }
}
</style>

<div class="admin-layout">
    <!-- Mobile Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
    
    <!-- Sidebar -->
    <div class="admin-sidebar" id="adminSidebar">
        <!-- User Info -->
        <div class="admin-user-info">
            <?php $admin = getCurrentAdmin(); ?>
            <div class="user-avatar">
                <i class="fas fa-user-circle"></i>
            </div>
            <div class="user-details">
                <div class="user-name"><?php echo htmlspecialchars($admin['username']); ?></div>
                <div class="user-role">مدیر سیستم</div>
            </div>
        </div>
        
        <div class="sidebar-brand">
            <h4>
                <i class="fas fa-tachometer-alt me-2"></i>
                داشبورد مدیریت
            </h4>
            <small><?php echo getSetting('site_title', 'اپ مرکزی'); ?></small>
        </div>
        
        <!-- Navigation -->
        <nav class="sidebar-nav">
            <ul class="nav flex-column">
                <!-- داشبورد اصلی -->
                <li class="nav-item">
                    <a class="nav-link <?php echo ($_SERVER['REQUEST_URI'] == BASE_URL . '/admin' || $_SERVER['REQUEST_URI'] == BASE_URL . '/admin/') ? 'active' : ''; ?>" 
                       href="<?php echo BASE_URL; ?>/admin">
                        <i class="fas fa-tachometer-alt"></i>
                        داشبورد
                    </a>
                </li>
                
                <!-- نمایش سایت -->
                <li class="nav-item">
                    <a class="nav-link" href="<?php echo BASE_URL; ?>" target="_blank">
                        <i class="fas fa-external-link-alt"></i>
                        نمایش سایت
                    </a>
                </li>
                
                <!-- اپ‌های کلاینت -->
                <li class="nav-item">
                    <a class="nav-link <?php echo strpos($_SERVER['REQUEST_URI'], '/admin/client-apps') !== false ? 'active' : ''; ?>" 
                       href="<?php echo BASE_URL; ?>/admin/client-apps">
                        <i class="fas fa-mobile-alt"></i>
                        اپ‌های کلاینت
                    </a>
                </li>
                
                <!-- افزونه‌ها -->
                <li class="nav-item">
                    <a class="nav-link" href="#" onclick="toggleSubmenu('plugins-menu')">
                        <i class="fas fa-puzzle-piece"></i>
                        افزونه‌ها
                        <i class="fas fa-chevron-left nav-toggle" id="plugins-toggle"></i>
                    </a>
                    <ul class="nav-submenu" id="plugins-menu">
                        <li>
                            <a class="nav-link <?php echo strpos($_SERVER['REQUEST_URI'], '/admin/plugins') !== false && strpos($_SERVER['REQUEST_URI'], '/admin/guide') === false ? 'active' : ''; ?>" 
                               href="<?php echo BASE_URL; ?>/admin/plugins">
                                مدیریت افزونه‌ها
                            </a>
                        </li>
                        <li>
                            <a class="nav-link <?php echo strpos($_SERVER['REQUEST_URI'], '/admin/guide') !== false ? 'active' : ''; ?>" 
                               href="<?php echo BASE_URL; ?>/admin/guide">
                                راهنمای توسعه
                            </a>
                        </li>
                    </ul>
                </li>
                
                <!-- تنظیمات -->
                <li class="nav-item">
                    <a class="nav-link" href="#" onclick="toggleSubmenu('settings-menu')">
                        <i class="fas fa-cog"></i>
                        تنظیمات
                        <i class="fas fa-chevron-left nav-toggle" id="settings-toggle"></i>
                    </a>
                    <ul class="nav-submenu" id="settings-menu">
                        <li>
                            <a class="nav-link <?php echo strpos($_SERVER['REQUEST_URI'], '/admin/settings') !== false ? 'active' : ''; ?>" 
                               href="<?php echo BASE_URL; ?>/admin/settings">
                                تنظیمات عمومی
                            </a>
                        </li>
                        <li>
                            <a class="nav-link" href="<?php echo BASE_URL; ?>/admin/logs">
                                لاگ‌ها
                            </a>
                        </li>
                        <li>
                            <a class="nav-link" href="<?php echo BASE_URL; ?>/admin/cache">
                                مدیریت کش
                            </a>
                        </li>
                    </ul>
                </li>
                
                <!-- حساب کاربری -->
                <li class="nav-item">
                    <a class="nav-link" href="#" onclick="toggleSubmenu('account-menu')">
                        <i class="fas fa-user"></i>
                        حساب کاربری
                        <i class="fas fa-chevron-left nav-toggle" id="account-toggle"></i>
                    </a>
                    <ul class="nav-submenu" id="account-menu">
                        <li>
                            <a class="nav-link <?php echo strpos($_SERVER['REQUEST_URI'], '/admin/profile') !== false ? 'active' : ''; ?>" 
                               href="<?php echo BASE_URL; ?>/admin/profile">
                                ویرایش پروفایل
                            </a>
                        </li>
                        <li>
                            <a class="nav-link" href="<?php echo BASE_URL; ?>/admin/logout">
                                خروج از سیستم
                            </a>
                        </li>
                    </ul>
                </li>
                
                <!-- منوهای افزونه‌ها -->
                <?php if (!empty($adminMenuItems)): ?>
                <li class="plugin-menu-section">
                    <div class="plugin-menu-title">افزونه‌ها</div>
                    <?php foreach ($adminMenuItems as $menuItem): ?>
                    <li class="nav-item">
                        <a class="nav-link <?php echo strpos($_SERVER['REQUEST_URI'], $menuItem['url']) !== false ? 'active' : ''; ?>" 
                           href="<?php echo htmlspecialchars($menuItem['url']); ?>">
                            <i class="<?php echo htmlspecialchars($menuItem['icon'] ?? 'fas fa-circle'); ?>"></i>
                            <?php echo htmlspecialchars($menuItem['title']); ?>
                            <?php if (isset($menuItem['badge'])): ?>
                            <span class="badge bg-primary ms-auto"><?php echo htmlspecialchars($menuItem['badge']); ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <?php endforeach; ?>
                </li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>
    
    <!-- Mobile Toggle -->
    <button class="mobile-toggle d-md-none" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>
    
    <!-- Main Content -->
    <div class="admin-content">
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb breadcrumb-custom">
                <li class="breadcrumb-item">
                    <a href="<?php echo BASE_URL; ?>/admin">
                        <i class="fas fa-home"></i> داشبورد
                    </a>
                </li>
                <?php 
                $currentPath = str_replace(BASE_URL . '/admin/', '', $_SERVER['REQUEST_URI']);
                if ($currentPath && $currentPath !== '' && $currentPath !== '/admin'):
                    $pathParts = explode('/', trim($currentPath, '/'));
                    foreach ($pathParts as $part):
                        if (!empty($part)):
                ?>
                <li class="breadcrumb-item active">
                    <?php 
                    echo match($part) {
                        'plugins' => 'افزونه‌ها',
                        'client-apps' => 'اپ‌های کلاینت',
                        'settings' => 'تنظیمات',
                        'guide' => 'راهنمای توسعه',
                        default => ucfirst($part)
                    };
                    ?>
                </li>
                <?php 
                        endif;
                    endforeach;
                endif; 
                ?>
            </ol>
        </nav>
        
        <!-- Page Content -->
        <div class="page-content">
            <?php echo isset($content) ? $content : ''; ?>
        </div>
    </div>
</div>

<script>
// Toggle submenu
function toggleSubmenu(menuId) {
    const menu = document.getElementById(menuId);
    const toggle = document.getElementById(menuId.replace('-menu', '-toggle'));
    
    if (menu.classList.contains('show')) {
        menu.classList.remove('show');
        toggle.classList.remove('rotated');
    } else {
        // بستن همه منوهای باز
        document.querySelectorAll('.nav-submenu.show').forEach(submenu => {
            submenu.classList.remove('show');
        });
        document.querySelectorAll('.nav-toggle.rotated').forEach(toggle => {
            toggle.classList.remove('rotated');
        });
        
        // باز کردن منوی فعلی
        menu.classList.add('show');
        toggle.classList.add('rotated');
    }
}

// Toggle sidebar در موبایل
function toggleSidebar() {
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    sidebar.classList.toggle('show');
    overlay.classList.toggle('show');
}

// Close sidebar
function closeSidebar() {
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    sidebar.classList.remove('show');
    overlay.classList.remove('show');
}

// باز کردن خودکار منوی فعلی
document.addEventListener('DOMContentLoaded', function() {
    // یافتن منوی فعلی و باز کردن parent آن
    const activeLink = document.querySelector('.nav-submenu .nav-link.active');
    if (activeLink) {
        const parentSubmenu = activeLink.closest('.nav-submenu');
        if (parentSubmenu) {
            const menuId = parentSubmenu.id;
            const toggleId = menuId.replace('-menu', '-toggle');
            
            parentSubmenu.classList.add('show');
            const toggleElement = document.getElementById(toggleId);
            if (toggleElement) {
                toggleElement.classList.add('rotated');
            }
        }
    }
    
    // بستن sidebar در موبایل وقتی روی لینک کلیک شد
    document.querySelectorAll('.nav-link').forEach(link => {
        link.addEventListener('click', function(e) {
            if (window.innerWidth < 768 && !this.getAttribute('onclick')) {
                closeSidebar();
            }
        });
    });
});

// بستن sidebar وقتی ESC زده شد
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeSidebar();
    }
});

// مدیریت resize صفحه
window.addEventListener('resize', function() {
    if (window.innerWidth >= 768) {
        closeSidebar(); // بستن overlay در دسکتاپ
    }
});
</script>

<?php include __DIR__ . '/../themes/default/footer.php'; ?>