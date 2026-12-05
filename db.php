<?php
// Auto-detect environment: live server vs local XAMPP
if (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'localhost') === false) {
    // ── LIVE SERVER (inventory.n1space.com) ──
    $host = '127.0.0.1';
    $db   = 'oatgwnis_inventory';
    $user = 'oatgwnis_inventory';
    $pass = 'oatgwnis_inventory';
} else {
    // ── LOCAL XAMPP ──
    $host = '127.0.0.1';
    $db   = 'n1_shopping';
    $user = 'root';
    $pass = '';
}
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
     
     // Auto-migrate schema columns if missing (runs silently once)
     static $migrated = false;
     if (!$migrated) {
         $migrated = true;
         try {
             // 1. Check & Add missing columns to sales table
             $salesCols = $pdo->query("SHOW COLUMNS FROM sales")->fetchAll(PDO::FETCH_COLUMN);
             if (!in_array('type', $salesCols)) {
                 $pdo->exec("ALTER TABLE sales ADD COLUMN type VARCHAR(20) DEFAULT 'Sale'");
             }
             if (!in_array('gst_rate', $salesCols)) {
                 $pdo->exec("ALTER TABLE sales ADD COLUMN gst_rate DECIMAL(5,2) DEFAULT 0");
             }
             if (!in_array('company', $salesCols)) {
                 $pdo->exec("ALTER TABLE sales ADD COLUMN company VARCHAR(50) DEFAULT 'N1 Solution'");
             }
             if (!in_array('customer_address', $salesCols)) {
                 $pdo->exec("ALTER TABLE sales ADD COLUMN customer_address TEXT DEFAULT NULL");
             }
             if (!in_array('work_location', $salesCols)) {
                 $pdo->exec("ALTER TABLE sales ADD COLUMN work_location VARCHAR(255) DEFAULT NULL");
             }

             // 2. Check & Add missing columns to users table
             $usersCols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
             if (!in_array('role', $usersCols)) {
                 $pdo->exec("ALTER TABLE users ADD COLUMN role VARCHAR(20) DEFAULT 'admin'");
             }
             if (!in_array('permissions', $usersCols)) {
                 $pdo->exec("ALTER TABLE users ADD COLUMN permissions TEXT DEFAULT NULL");
             }

             // 3. Ensure settings table exists
             $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
                 setting_key VARCHAR(191) PRIMARY KEY,
                 setting_value LONGTEXT
             )");
         } catch (\Exception $migEx) {
             // Silently ignore if already migrated or permission restricted
         }
     }
} catch (\PDOException $e) {
     // If the database doesn't exist, we might need to handle it or the user creates it via setup.sql
     die("Database connection failed: " . $e->getMessage());
}

/**
 * Check if the currently logged in user has a specific permission.
 * Admins have all permissions automatically.
 */
function hasPermission($action) {
    global $pdo;
    
    if (!isset($_SESSION['role'])) return false;
    if ($_SESSION['role'] === 'admin') return true;
    
    static $userPerms = null;
    if ($userPerms === null && isset($_SESSION['user_id'])) {
        try {
            $stmt = $pdo->prepare("SELECT permissions FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $val = $stmt->fetchColumn();
            $userPerms = $val ? json_decode($val, true) : [];
        } catch (Exception $e) {
            $userPerms = [];
        }
    }
    
    return !empty($userPerms[$action]);
}
?>
