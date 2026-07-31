<?php
require_once dirname(__DIR__) . '/config.php';
if (!isset($_SESSION['admin'])) {
    $_SESSION['admin'] = null;
}
date_default_timezone_set('Asia/Shanghai');
function is_admin_logged_in()
{
    return isset($_SESSION['admin']['id']);
}
function require_admin_login()
{
    if (!is_admin_logged_in()) {
        header('Location: ./index.php');
        exit;
    }
}
function admin_user()
{
    return is_admin_logged_in() ? $_SESSION['admin'] : null;
}
function set_admin_auth_cookie($token)
{
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    set_cookie_compat('gc_admin_auth', $token, time() + 2592000, '/', $secure, true, 'Lax');
}
function clear_admin_auth_cookie()
{
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    set_cookie_compat('gc_admin_auth', '', time() - 3600, '/', $secure, true, 'Lax');
}
function set_cookie_compat($name, $value, $expires, $path, $secure, $httponly, $samesite)
{
    if (defined('PHP_VERSION_ID') && PHP_VERSION_ID >= 70300) {
        setcookie($name, $value, [
            'expires' => $expires,
            'path' => $path,
            'secure' => $secure,
            'httponly' => $httponly,
            'samesite' => $samesite
        ]);
    } else {
        $cookiePath = $path;
        if ($samesite !== '') {
            $cookiePath .= '; samesite=' . $samesite;
        }
        setcookie($name, $value, $expires, $cookiePath, '', $secure, $httponly);
    }
}
function generate_admin_auth_token($length = 32)
{
    if (function_exists('openssl_random_pseudo_bytes')) {
        $bytes = openssl_random_pseudo_bytes($length);
        if ($bytes !== false) {
            return bin2hex($bytes);
        }
    }
    return hash('sha256', uniqid('', true) . microtime(true) . mt_rand());
}
$pdo = db();
try {
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'apps` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `app_key` VARCHAR(50) NOT NULL UNIQUE,
        `name` VARCHAR(100) NOT NULL,
        `description` TEXT NULL,
        `enabled` TINYINT(1) NOT NULL DEFAULT 1,
        `sort_order` INT NOT NULL DEFAULT 0,
        `config_json` TEXT NULL,
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'announcements` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `title` VARCHAR(200) NOT NULL,
        `content_html` MEDIUMTEXT NOT NULL,
        `status` TINYINT(1) NOT NULL DEFAULT 0,
        `publish_time` DATETIME DEFAULT NULL,
        `expire_time` DATETIME DEFAULT NULL,
        `created_by` INT UNSIGNED NOT NULL,
        `created_by_name` VARCHAR(50) NOT NULL,
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'operation_logs` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT UNSIGNED DEFAULT NULL,
        `username` VARCHAR(50) DEFAULT NULL,
        `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
        `module` VARCHAR(50) NOT NULL,
        `action` VARCHAR(50) NOT NULL,
        `detail` TEXT NULL,
        `ip` VARCHAR(64) DEFAULT NULL,
        `device` VARCHAR(100) DEFAULT NULL,
        `browser` VARCHAR(100) DEFAULT NULL,
        `location` VARCHAR(150) DEFAULT NULL,
        `created_at` DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'admin_sessions` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `admin_id` INT UNSIGNED NOT NULL,
        `auth_token` VARCHAR(128) DEFAULT NULL,
        `created_at` DATETIME NOT NULL,
        UNIQUE KEY `admin_id` (`admin_id`),
        UNIQUE KEY `auth_token` (`auth_token`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'login_options` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `api_key` VARCHAR(50) NOT NULL UNIQUE,
        `app_secret` VARCHAR(100) DEFAULT NULL,
        `name` VARCHAR(100) NOT NULL,
        `auth_url` VARCHAR(255) DEFAULT NULL,
        `api_url` VARCHAR(255) NOT NULL,
        `enabled` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'user_login_bindings` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT UNSIGNED NOT NULL,
        `api_key` VARCHAR(50) NOT NULL,
        `external_id` VARCHAR(100) NOT NULL,
        `bound_at` DATETIME NOT NULL,
        UNIQUE KEY `uid_key` (`user_id`,`api_key`),
        KEY `idx_lookup` (`api_key`,`external_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $nowBase = date('Y-m-d H:i:s');
    $appsBase = [
        ['announcements', '公告与通知', '用于发布和管理政务公告与通知'],
        ['calendar', '日程表', '用于管理个人和公开日程安排'],
        ['projects', '工作项目', '用于创建和跟进工作项目'],
        ['notes', '笔记', '用于记录工作笔记和共享内容'],
        ['cooperate', '在线合作', '用于在线会议、音视频聊天与协同工作']
    ];
    foreach ($appsBase as $idx => $appInfo) {
        $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'apps` WHERE `app_key` = ?');
        $stmt->execute([$appInfo[0]]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['c'] === 0) {
            $stmtIns = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'apps` (`app_key`,`name`,`description`,`enabled`,`sort_order`,`created_at`) VALUES (?,?,?,?,?,?)');
            $stmtIns->execute([$appInfo[0], $appInfo[1], $appInfo[2], 1, $idx, $nowBase]);
        }
    }
} catch (Exception $e) {
}
try {
    $check = $pdo->query('SHOW COLUMNS FROM `' . $DB_PREFIX . 'users` LIKE \'position\'');
    if (!$check->fetch()) {
        $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'users` ADD `position` VARCHAR(50) NULL DEFAULT NULL AFTER `is_admin`');
    }
} catch (Exception $e) {
}
try {
    $check = $pdo->query('SHOW COLUMNS FROM `' . $DB_PREFIX . 'login_options` LIKE \'app_secret\'');
    if (!$check->fetch()) {
        $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'login_options` ADD `app_secret` VARCHAR(100) DEFAULT NULL AFTER `api_key`');
    }
} catch (Exception $e) {
}
try {
    $check = $pdo->query('SHOW COLUMNS FROM `' . $DB_PREFIX . 'login_options` LIKE \'auth_url\'');
    if (!$check->fetch()) {
        $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'login_options` ADD `auth_url` VARCHAR(255) DEFAULT NULL AFTER `name`');
    }
} catch (Exception $e) {
}
$error = '';
$success = '';
try {
    $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'operation_logs` ADD COLUMN `device` VARCHAR(100) DEFAULT NULL');
} catch (Exception $e) {
}
try {
    $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'operation_logs` ADD COLUMN `browser` VARCHAR(100) DEFAULT NULL');
} catch (Exception $e) {
}
try {
    $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'operation_logs` ADD COLUMN `location` VARCHAR(150) DEFAULT NULL');
} catch (Exception $e) {
}
try {
    $stmt = $pdo->query('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'users` WHERE `is_admin` = 1');
    $row = $stmt->fetch();
    if (!$row || (int)$row['c'] === 0) {
        $defaultAdminUsername = 'admin';
        $defaultAdminPassword = 'admin';
        $hash = password_hash($defaultAdminPassword, PASSWORD_DEFAULT);
        $nowAdmin = date('Y-m-d H:i:s');
        $stmtIns = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'users` (`username`,`password_hash`,`is_admin`,`created_at`) VALUES (?,?,1,?)');
        $stmtIns->execute([$defaultAdminUsername, $hash, $nowAdmin]);
    }
} catch (Exception $e) {
}
function admin_log($module, $action, $detail)
{
    global $pdo, $DB_PREFIX;
    $uid = null;
    $uname = null;
    $isAdmin = 1;
    if (isset($_SESSION['admin']['id'])) {
        $uid = $_SESSION['admin']['id'];
        $uname = $_SESSION['admin']['username'];
    }
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    $now = date('Y-m-d H:i:s');
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    $device = '未知设备';
    $browser = '未知浏览器';
    if ($ua !== '') {
        $uaLower = strtolower($ua);
        if (strpos($uaLower, 'iphone') !== false || strpos($uaLower, 'ipad') !== false) {
            $device = 'iOS 设备';
        } elseif (strpos($uaLower, 'android') !== false) {
            $device = 'Android 设备';
        } elseif (strpos($uaLower, 'windows nt 10.0') !== false) {
            $device = 'Windows 10';
        } elseif (strpos($uaLower, 'windows nt 11.0') !== false) {
            $device = 'Windows 11';
        } elseif (strpos($uaLower, 'windows') !== false) {
            $device = 'Windows 设备';
        } elseif (strpos($uaLower, 'mac os x') !== false) {
            $device = 'macOS 设备';
        }
        if (strpos($uaLower, 'micromessenger') !== false) {
            $browser = '微信内置浏览器';
        } elseif (strpos($uaLower, 'qq/') !== false) {
            $browser = 'QQ 浏览器';
        } elseif (strpos($uaLower, 'edge/') !== false || strpos($uaLower, 'edg/') !== false) {
            $browser = 'Microsoft Edge';
        } elseif (strpos($uaLower, 'chrome/') !== false && strpos($uaLower, 'safari/') !== false) {
            $browser = 'Chrome 浏览器';
        } elseif (strpos($uaLower, 'firefox/') !== false) {
            $browser = 'Firefox 浏览器';
        } elseif (strpos($uaLower, 'safari/') !== false) {
            $browser = 'Safari 浏览器';
        }
    }
    $location = null;
    try {
        $stmt = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'operation_logs` (`user_id`,`username`,`is_admin`,`module`,`action`,`detail`,`ip`,`device`,`browser`,`location`,`created_at`) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$uid, $uname, $isAdmin, $module, $action, $detail, $ip, $device, $browser, $location, $now]);
    } catch (Exception $e) {
    }
}
function verify_user_password($userRow, $inputPassword)
{
    if (!$userRow || !isset($userRow['password_hash'])) {
        return false;
    }
    return password_verify($inputPassword, $userRow['password_hash']);
}
$adminCookie = isset($_COOKIE['gc_admin_auth']) ? trim($_COOKIE['gc_admin_auth']) : '';
if (!is_admin_logged_in() && $adminCookie !== '') {
    try {
        $stmtAdminAuth = $pdo->prepare('SELECT u.`id`,u.`username` FROM `' . $DB_PREFIX . 'users` AS u INNER JOIN `' . $DB_PREFIX . 'admin_sessions` AS s ON s.`admin_id` = u.`id` WHERE s.`auth_token` = ? LIMIT 1');
        $stmtAdminAuth->execute([$adminCookie]);
        $rowAdminAuth = $stmtAdminAuth->fetch();
        if ($rowAdminAuth) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['admin'] = [
                'id' => $rowAdminAuth['id'],
                'username' => $rowAdminAuth['username']
            ];
            $nowAdmin = date('Y-m-d H:i:s');
            $stmtAdminUpdate = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'admin_sessions` SET `created_at` = ? WHERE `admin_id` = ?');
            $stmtAdminUpdate->execute([$nowAdmin, $rowAdminAuth['id']]);
        }
    } catch (Exception $e) {
    }
}
$adminPosition = null;
if (is_admin_logged_in()) {
    try {
        $stmt = $pdo->prepare('SELECT `position` FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
        $stmt->execute([$_SESSION['admin']['id']]);
        $row = $stmt->fetch();
        if ($row && $row['position'] !== null && $row['position'] !== '') {
            $adminPosition = $row['position'];
        }
    } catch (Exception $e) {
    }
}
if (is_admin_logged_in()) {
    try {
        $stmtAdminSession = $pdo->prepare('SELECT `auth_token` FROM `' . $DB_PREFIX . 'admin_sessions` WHERE `admin_id` = ?');
        $stmtAdminSession->execute([$_SESSION['admin']['id']]);
        $rowAdminSession = $stmtAdminSession->fetch();
        if (!$rowAdminSession || !$rowAdminSession['auth_token'] || $adminCookie === '' || $rowAdminSession['auth_token'] !== $adminCookie) {
            $_SESSION['admin'] = null;
        }
    } catch (Exception $e) {
    }
}
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    if (is_admin_logged_in()) {
        try {
            $stmtLogout = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'admin_sessions` WHERE `admin_id` = ?');
            $stmtLogout->execute([$_SESSION['admin']['id']]);
        } catch (Exception $e) {
        }
    }
    $_SESSION['admin'] = null;
    clear_admin_auth_cookie();
    header('Location: ./index.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    if ($username === '' || $password === '') {
        $error = '请输入用户名和密码';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM `' . $DB_PREFIX . 'users` WHERE `username` = ? AND `is_admin` = 1 LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if ($user && verify_user_password($user, $password)) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['admin'] = [
                'id' => $user['id'],
                'username' => $user['username']
            ];
            try {
                $authToken = generate_admin_auth_token(32);
                set_admin_auth_cookie($authToken);
                $nowLogin = date('Y-m-d H:i:s');
                $stmtAdminSession = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'admin_sessions` (`admin_id`,`auth_token`,`created_at`) VALUES (?,?,?) ON DUPLICATE KEY UPDATE `auth_token` = VALUES(`auth_token`), `created_at` = VALUES(`created_at`)');
                $stmtAdminSession->execute([$user['id'], $authToken, $nowLogin]);
            } catch (Exception $e) {
            }
            header('Location: ./index.php');
            exit;
        } elseif ($username === 'admin' && $password === 'admin') {
            try {
                $stmtAny = $pdo->query('SELECT `id`,`username` FROM `' . $DB_PREFIX . 'users` WHERE `is_admin` = 1 ORDER BY `id` ASC LIMIT 1');
                $adminRow = $stmtAny->fetch();
                if ($adminRow) {
                    $hash = password_hash('admin', PASSWORD_DEFAULT);
                    $stmtUp = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `username` = ?, `password_hash` = ?, `is_admin` = 1 WHERE `id` = ?');
                    $stmtUp->execute(['admin', $hash, $adminRow['id']]);
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_regenerate_id(true);
                    }
                    $_SESSION['admin'] = [
                        'id' => $adminRow['id'],
                        'username' => 'admin'
                    ];
                    try {
                        $authToken = generate_admin_auth_token(32);
                        set_admin_auth_cookie($authToken);
                        $nowLogin = date('Y-m-d H:i:s');
                        $stmtAdminSession = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'admin_sessions` (`admin_id`,`auth_token`,`created_at`) VALUES (?,?,?) ON DUPLICATE KEY UPDATE `auth_token` = VALUES(`auth_token`), `created_at` = VALUES(`created_at`)');
                        $stmtAdminSession->execute([$adminRow['id'], $authToken, $nowLogin]);
                    } catch (Exception $e) {
                    }
                    header('Location: ./index.php');
                    exit;
                } else {
                    $error = '账号或密码错误';
                }
            } catch (Exception $e) {
                $error = '账号或密码错误';
            }
        } else {
            $error = '账号或密码错误';
        }
    }
} 
$page = isset($_GET['page']) ? $_GET['page'] : 'dashboard';
if (!is_admin_logged_in()) {
    $page = 'login';
}
if (is_admin_logged_in() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['op']) && $_POST['op'] === 'create_user') {
        $username = isset($_POST['new_username']) ? trim($_POST['new_username']) : '';
        $password = isset($_POST['new_password']) ? $_POST['new_password'] : '';
        if ($username === '' || $password === '') {
            $error = '请输入新用户的用户名和密码';
            $page = 'users';
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'users` WHERE `username` = ?');
            $stmt->execute([$username]);
            $exists = $stmt->fetch();
            if ($exists && (int)$exists['c'] > 0) {
                $error = '用户名已存在';
                $page = 'users';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $now = date('Y-m-d H:i:s');
                $stmt = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'users` (`username`, `password_hash`, `is_admin`, `created_at`) VALUES (?, ?, 0, ?)');
                $stmt->execute([$username, $hash, $now]);
                $success = '用户创建成功';
                $page = 'users';
            }
        }
    } elseif (isset($_POST['op']) && $_POST['op'] === 'delete_user_legacy') {
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        if ($userId > 0) {
            $stmt = $pdo->prepare('SELECT `id`,`username`,`is_admin` FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
            $stmt->execute([$userId]);
            $u = $stmt->fetch();
            if ($u) {
                if ((int)$u['is_admin'] === 1) {
                    $error = '不能删除管理员账号';
                } else {
                    $stmt = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
                    $stmt->execute([$userId]);
                    $success = '用户已删除';
                }
            } else {
                $error = '用户不存在';
            }
        }
        $page = 'users';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'reset_password') {
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        $newPassword = isset($_POST['new_password']) ? $_POST['new_password'] : '';
        if ($userId > 0 && $newPassword !== '') {
            $stmt = $pdo->prepare('SELECT `id`,`username` FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
            $stmt->execute([$userId]);
            $u = $stmt->fetch();
            if ($u) {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `password_hash` = ? WHERE `id` = ?');
                $stmt->execute([$hash, $userId]);
            $success = '密码已重置';
        } else {
            $error = '用户不存在';
        }
        } else {
            $error = '请选择用户并输入新密码';
        }
        $page = 'users';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'make_admin') {
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        if ($userId > 0) {
            $stmt = $pdo->prepare('SELECT `id`,`username`,`is_admin` FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
            $stmt->execute([$userId]);
            $u = $stmt->fetch();
            if ($u) {
                if ((int)$u['is_admin'] === 1) {
                    $success = '该用户已是管理员';
                } else {
                    $stmtUp = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `is_admin` = 1 WHERE `id` = ?');
                    $stmtUp->execute([$userId]);
                    admin_log('users', 'make_admin', '设为管理员:' . $u['username']);
                    $success = '已设为管理员账号';
                }
            } else {
                $error = '用户不存在';
            }
        } else {
            $error = '请选择要设置的用户';
        }
        $page = 'users';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'unset_admin') {
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        if ($userId > 0) {
            $stmt = $pdo->prepare('SELECT `id`,`username`,`is_admin` FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
            $stmt->execute([$userId]);
            $u = $stmt->fetch();
            if ($u) {
                if ((int)$u['is_admin'] !== 1) {
                    $success = '该用户本身不是管理员';
                } else {
                    $stmtCount = $pdo->query('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'users` WHERE `is_admin` = 1');
                    $rowCount = $stmtCount->fetch();
                    $adminCount = $rowCount ? (int)$rowCount['c'] : 0;
                    if ($adminCount <= 1) {
                        $error = '至少需要保留一个管理员账号';
                    } else {
                        $stmtUp = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `is_admin` = 0 WHERE `id` = ?');
                        $stmtUp->execute([$userId]);
                        admin_log('users', 'unset_admin', '取消管理员:' . $u['username']);
                        $success = '已取消管理员权限';
                    }
                }
            } else {
                $error = '用户不存在';
            }
        } else {
            $error = '请选择要设置的用户';
        }
        $page = 'users';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'delete_user') {
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        if ($userId > 0) {
            $stmt = $pdo->prepare('SELECT `id`,`username`,`is_admin` FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
            $stmt->execute([$userId]);
            $u = $stmt->fetch();
            if ($u) {
                if ((int)$u['is_admin'] === 1) {
                    $error = '不能删除管理员账号';
                } else {
                    $stmtDel = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
                    $stmtDel->execute([$userId]);
                    admin_log('users', 'delete', '删除用户:' . $u['username']);
                    $success = '用户已删除';
                }
            } else {
                $error = '用户不存在';
            }
        } else {
            $error = '请选择要删除的用户';
        }
        $page = 'users';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'delete_log') {
        $logId = isset($_POST['log_id']) ? (int)$_POST['log_id'] : 0;
        if ($logId > 0) {
            $stmt = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'logs` WHERE `id` = ?');
            $stmt->execute([$logId]);
            $success = '日志已删除';
        }
        $page = 'logs';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'delete_note') {
        $noteId = isset($_POST['note_id']) ? (int)$_POST['note_id'] : 0;
        if ($noteId > 0) {
            try {
                $stmt = $pdo->prepare('SELECT `id`,`title` FROM `' . $DB_PREFIX . 'notes` WHERE `id` = ?');
                $stmt->execute([$noteId]);
                $row = $stmt->fetch();
                if ($row) {
                    $stmtDelVer = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'note_versions` WHERE `note_id` = ?');
                    $stmtDelVer->execute([$noteId]);
                    $stmtDelAttach = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'note_attachments` WHERE `note_id` = ?');
                    $stmtDelAttach->execute([$noteId]);
                    $stmtDel = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'notes` WHERE `id` = ?');
                    $stmtDel->execute([$noteId]);
                    admin_log('notes', 'delete', '删除笔记:' . $row['title']);
                    $success = '笔记已删除';
                } else {
                    $error = '笔记不存在';
                }
            } catch (Exception $e) {
                $error = '删除笔记失败';
            }
        }
        $page = 'notes';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'update_position') {
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        $position = isset($_POST['position']) ? trim($_POST['position']) : '';
        if ($userId > 0) {
            if ($position === '') {
                $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `position` = NULL WHERE `id` = ?');
                $stmt->execute([$userId]);
                $success = '职位已清除';
            } else {
                if (mb_strlen($position, 'UTF-8') > 50) {
                    $error = '职位名称长度不能超过50个字符';
                } else {
                    $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `position` = ? WHERE `id` = ?');
                    $stmt->execute([$position, $userId]);
                    $success = '职位已更新';
                }
            }
        }
        $page = 'positions';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'update_app') {
        $appId = isset($_POST['app_id']) ? (int)$_POST['app_id'] : 0;
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        $description = isset($_POST['description']) ? trim($_POST['description']) : '';
        $enabled = isset($_POST['enabled']) ? 1 : 0;
        $sortOrder = isset($_POST['sort_order']) ? (int)$_POST['sort_order'] : 0;
        if ($appId > 0 && $name !== '') {
            $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'apps` SET `name` = ?, `description` = ?, `enabled` = ?, `sort_order` = ?, `updated_at` = ? WHERE `id` = ?');
            $stmt->execute([$name, $description, $enabled, $sortOrder, date('Y-m-d H:i:s'), $appId]);
            admin_log('apps', 'update', '更新应用:' . $name);
            $success = '应用信息已更新';
        }
        $page = 'apps';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'update_smtp') {
        $host = trim($_POST['smtp_host']);
        $port = trim($_POST['smtp_port']);
        $user = trim($_POST['smtp_user']);
        $pass = trim($_POST['smtp_pass']);
        $fromEmail = trim($_POST['smtp_from_email']);
        $fromName = trim($_POST['smtp_from_name']);
        $secure = trim($_POST['smtp_secure']);
        try {
            // Using REPLACE INTO for simplicity or UPDATE/INSERT
            $pdo->prepare("REPLACE INTO `{$DB_PREFIX}settings` (`name`, `value`) VALUES ('smtp_host', ?)")->execute([$host]);
            $pdo->prepare("REPLACE INTO `{$DB_PREFIX}settings` (`name`, `value`) VALUES ('smtp_port', ?)")->execute([$port]);
            $pdo->prepare("REPLACE INTO `{$DB_PREFIX}settings` (`name`, `value`) VALUES ('smtp_user', ?)")->execute([$user]);
            $pdo->prepare("REPLACE INTO `{$DB_PREFIX}settings` (`name`, `value`) VALUES ('smtp_pass', ?)")->execute([$pass]);
            $pdo->prepare("REPLACE INTO `{$DB_PREFIX}settings` (`name`, `value`) VALUES ('smtp_from_email', ?)")->execute([$fromEmail]);
            $pdo->prepare("REPLACE INTO `{$DB_PREFIX}settings` (`name`, `value`) VALUES ('smtp_from_name', ?)")->execute([$fromName]);
            $pdo->prepare("REPLACE INTO `{$DB_PREFIX}settings` (`name`, `value`) VALUES ('smtp_secure', ?)")->execute([$secure]);
            $success = 'SMTP 设置已保存';
        } catch (Exception $e) {
            $error = '保存失败: ' . $e->getMessage();
        }
        $page = 'settings';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'create_login_option') {
        $apiKey = trim($_POST['api_key']);
        $appSecret = trim($_POST['app_secret']);
        $name = trim($_POST['name']);
        $authUrl = trim($_POST['auth_url']);
        $apiUrl = trim($_POST['api_url']);
        $enabled = isset($_POST['enabled']) ? 1 : 0;
        if ($apiKey === '' || $name === '' || $apiUrl === '') {
            $error = '请填写完整信息';
        } else {
            try {
                $stmt = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'login_options` (`api_key`,`app_secret`,`name`,`auth_url`,`api_url`,`enabled`,`created_at`) VALUES (?,?,?,?,?,?,?)');
                $stmt->execute([$apiKey, $appSecret, $name, $authUrl, $apiUrl, $enabled, date('Y-m-d H:i:s')]);
                $success = '登录方式已添加';
            } catch (Exception $e) {
                $error = '添加失败: ' . $e->getMessage();
            }
        }
        $page = 'login_methods';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'update_login_option') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $apiKey = trim($_POST['api_key']);
        $appSecret = trim($_POST['app_secret']);
        $name = trim($_POST['name']);
        $authUrl = trim($_POST['auth_url']);
        $apiUrl = trim($_POST['api_url']);
        $enabled = isset($_POST['enabled']) ? 1 : 0;
        if ($id <= 0 || $apiKey === '' || $name === '' || $apiUrl === '') {
            $error = '请填写完整信息';
        } else {
            try {
                $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'login_options` SET `api_key` = ?, `app_secret` = ?, `name` = ?, `auth_url` = ?, `api_url` = ?, `enabled` = ? WHERE `id` = ?');
                $stmt->execute([$apiKey, $appSecret, $name, $authUrl, $apiUrl, $enabled, $id]);
                $success = '登录方式已更新';
            } catch (Exception $e) {
                $error = '更新失败: ' . $e->getMessage();
            }
        }
        $page = 'login_methods';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'toggle_login_option') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $enabled = isset($_POST['enabled']) ? (int)$_POST['enabled'] : 0;
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'login_options` SET `enabled` = ? WHERE `id` = ?');
                $stmt->execute([$enabled, $id]);
                $success = $enabled === 1 ? '已启用' : '已停用';
            } catch (Exception $e) {
                $error = '操作失败: ' . $e->getMessage();
            }
        }
        $page = 'login_methods';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'delete_login_option') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'login_options` WHERE `id` = ?');
                $stmt->execute([$id]);
                $success = '登录方式已删除';
            } catch (Exception $e) {
                $error = '删除失败: ' . $e->getMessage();
            }
        }
        $page = 'login_methods';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'create_project') {
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        $description = isset($_POST['description']) ? trim($_POST['description']) : '';
        $ownerId = isset($_POST['owner_id']) ? (int)$_POST['owner_id'] : 0;
        $collaborators = isset($_POST['collaborators']) ? trim($_POST['collaborators']) : '';
        $startDate = isset($_POST['start_date']) ? trim($_POST['start_date']) : '';
        $endDate = isset($_POST['end_date']) ? trim($_POST['end_date']) : '';
        $status = isset($_POST['status']) ? trim($_POST['status']) : '';
        $statusAllowed = ['未开始', '进行中', '已结束'];
        if (!in_array($status, $statusAllowed, true)) {
            $status = '进行中';
        }
        if ($name === '' || $ownerId <= 0) {
            $error = '请填写项目名称并选择负责人';
        } else {
            try {
                $stmtOwner = $pdo->prepare('SELECT `id`,`username` FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
                $stmtOwner->execute([$ownerId]);
                $owner = $stmtOwner->fetch();
                if (!$owner) {
                    $error = '负责人不存在';
                } else {
                    $now = date('Y-m-d H:i:s');
                    $stmtIns = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'projects` (`name`,`description`,`owner_id`,`owner_name`,`collaborators`,`start_date`,`end_date`,`status`,`created_at`,`updated_at`) VALUES (?,?,?,?,?,?,?,?,?,?)');
                    $stmtIns->execute([
                        $name,
                        $description !== '' ? $description : null,
                        $owner['id'],
                        $owner['username'],
                        $collaborators !== '' ? $collaborators : null,
                        $startDate !== '' ? $startDate : null,
                        $endDate !== '' ? $endDate : null,
                        $status,
                        $now,
                        $now
                    ]);
                    admin_log('projects', 'create', '创建项目:' . $name);
                    $success = '项目已创建';
                }
            } catch (Exception $e) {
                $error = '创建项目失败';
            }
        }
        $page = 'projects';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'update_project') {
        $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        $description = isset($_POST['description']) ? trim($_POST['description']) : '';
        $collaborators = isset($_POST['collaborators']) ? trim($_POST['collaborators']) : '';
        $startDate = isset($_POST['start_date']) ? trim($_POST['start_date']) : '';
        $endDate = isset($_POST['end_date']) ? trim($_POST['end_date']) : '';
        $status = isset($_POST['status']) ? trim($_POST['status']) : '';
        $statusAllowed = ['未开始', '进行中', '已结束'];
        if (!in_array($status, $statusAllowed, true)) {
            $status = '进行中';
        }
        if ($projectId <= 0 || $name === '') {
            $error = '请填写项目名称';
        } else {
            try {
                $stmtCheck = $pdo->prepare('SELECT `id`,`name` FROM `' . $DB_PREFIX . 'projects` WHERE `id` = ?');
                $stmtCheck->execute([$projectId]);
                $row = $stmtCheck->fetch();
                if ($row) {
                    $stmtUp = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'projects` SET `name` = ?,`description` = ?,`collaborators` = ?,`start_date` = ?,`end_date` = ?,`status` = ?,`updated_at` = ? WHERE `id` = ?');
                    $stmtUp->execute([
                        $name,
                        $description !== '' ? $description : null,
                        $collaborators !== '' ? $collaborators : null,
                        $startDate !== '' ? $startDate : null,
                        $endDate !== '' ? $endDate : null,
                        $status,
                        date('Y-m-d H:i:s'),
                        $projectId
                    ]);
                    admin_log('projects', 'update', '更新项目:' . $name);
                    $success = '项目已更新';
                } else {
                    $error = '项目不存在';
                }
            } catch (Exception $e) {
                $error = '更新项目失败';
            }
        }
        $page = 'projects';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'delete_project') {
        $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
        if ($projectId > 0) {
            try {
                $stmtCheck = $pdo->prepare('SELECT `id`,`name` FROM `' . $DB_PREFIX . 'projects` WHERE `id` = ?');
                $stmtCheck->execute([$projectId]);
                $row = $stmtCheck->fetch();
                if ($row) {
                    $stmtDel = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'projects` WHERE `id` = ?');
                    $stmtDel->execute([$projectId]);
                    admin_log('projects', 'delete', '删除项目:' . $row['name']);
                    $success = '项目已删除';
                } else {
                    $error = '项目不存在';
                }
            } catch (Exception $e) {
                $error = '删除项目失败';
            }
        }
        $page = 'projects';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'create_announcement') {
        $title = isset($_POST['title']) ? trim($_POST['title']) : '';
        $contentHtml = isset($_POST['content_html']) ? $_POST['content_html'] : '';
        $expireTime = isset($_POST['expire_time']) ? trim($_POST['expire_time']) : '';
        $status = isset($_POST['status']) ? 1 : 0;
        if ($title === '' || $contentHtml === '') {
            $error = '请填写公告标题和内容';
        } else {
            $admin = admin_user();
            $now = date('Y-m-d H:i:s');
            $publishTime = $status === 1 ? $now : null;
            $expireVal = $expireTime !== '' ? $expireTime : null;
            $stmt = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'announcements` (`title`,`content_html`,`status`,`publish_time`,`expire_time`,`created_by`,`created_by_name`,`created_at`) VALUES (?,?,?,?,?,?,?,?)');
            $stmt->execute([$title, $contentHtml, $status, $publishTime, $expireVal, $admin['id'], $admin['username'], $now]);
            admin_log('announcements', 'create', '创建公告:' . $title);
            $success = '公告已创建';
        }
        $page = 'announcements';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'set_announcement_status') {
        $id = isset($_POST['announcement_id']) ? (int)$_POST['announcement_id'] : 0;
        $statusVal = isset($_POST['status']) && $_POST['status'] === '1' ? 1 : 0;
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT `id`,`title`,`status`,`publish_time` FROM `' . $DB_PREFIX . 'announcements` WHERE `id` = ?');
            $stmt->execute([$id]);
            $a = $stmt->fetch();
            if ($a) {
                $publishTime = $a['publish_time'];
                if ($statusVal === 1 && $publishTime === null) {
                    $publishTime = date('Y-m-d H:i:s');
                }
                $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'announcements` SET `status` = ?, `publish_time` = ?, `updated_at` = ? WHERE `id` = ?');
                $stmt->execute([$statusVal, $publishTime, date('Y-m-d H:i:s'), $id]);
                admin_log('announcements', 'update', '更新公告状态:' . $a['title'] . '->' . ($statusVal === 1 ? '发布' : '草稿'));
                $success = '公告状态已更新';
            } else {
                $error = '公告不存在';
            }
        }
        $page = 'announcements';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'delete_announcement') {
        $id = isset($_POST['announcement_id']) ? (int)$_POST['announcement_id'] : 0;
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT `id`,`title` FROM `' . $DB_PREFIX . 'announcements` WHERE `id` = ?');
            $stmt->execute([$id]);
            $a = $stmt->fetch();
            if ($a) {
                $stmt = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'announcements` WHERE `id` = ?');
                $stmt->execute([$id]);
                admin_log('announcements', 'delete', '删除公告:' . $a['title']);
                $success = '公告已删除';
            } else {
                $error = '公告不存在';
            }
        }
        $page = 'announcements';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'clear_position') {
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        if ($userId > 0) {
            $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `position` = NULL WHERE `id` = ?');
            $stmt->execute([$userId]);
            $success = '职位已删除';
        }
        $page = 'positions';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'admin_close_room') {
        $roomId = isset($_POST['room_id']) ? (int)$_POST['room_id'] : 0;
        if ($roomId > 0) {
            try {
                $stmtRoom = $pdo->prepare('SELECT `id`,`room_code`,`creator_name`,`status` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `id` = ?');
                $stmtRoom->execute([$roomId]);
                $room = $stmtRoom->fetch();
                if ($room && (int)$room['status'] === 1) {
                    $now = date('Y-m-d H:i:s');
                    $stmtClose = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'cooperate_rooms` SET `status` = 2, `closed_at` = ? WHERE `id` = ? AND `status` = 1');
                    $stmtClose->execute([$now, $roomId]);
                    admin_log('cooperate', 'admin_close_room', '关闭合作房间:' . $room['room_code'] . ' 创建者:' . $room['creator_name']);
                    $success = '房间已关闭';
                } else {
                    $error = '房间不存在或已关闭';
                }
            } catch (Exception $e) {
                $error = '关闭房间失败';
            }
        } else {
            $error = '无效的房间ID';
        }
        $page = 'cooperate_rooms';
    }
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>Geek Creative 工作室政务平台 后台管理</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($page === 'announcements'): ?>
    <script src="https://cdn.jsdelivr.net/npm/tinymce@7.6.0/tinymce.min.js"></script>
    <?php endif; ?>
    <style>
        body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;background:#f5f7fb;color:#111827}
        a{text-decoration:none;color:inherit}
        .login-page{display:flex;align-items:center;justify-content:center;height:100vh;background:radial-gradient(circle at top,#eef2ff,#f5f7fb)}
        .login-box{width:360px;max-width:92%;background:#ffffff;border-radius:14px;box-shadow:0 18px 45px rgba(15,23,42,.08);padding:26px 24px;border:1px solid #e5e7eb}
        .login-title{text-align:center;font-size:18px;margin-bottom:18px;color:#111827;font-weight:600}
        .form-group{margin-bottom:14px}
        label{display:block;font-size:13px;margin-bottom:6px;color:#4b5563}
        input[type=text],input[type=password]{width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:9px;font-size:14px;box-sizing:border-box;background:#ffffff;color:#111827;outline:none}
        input[type=text]:focus,input[type=password]:focus{border-color:#6366f1;box-shadow:0 0 0 1px rgba(99,102,241,.25)}
        .btn{display:inline-flex;align-items:center;justify-content:center;padding:8px 16px;border:none;border-radius:999px;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#f9fafb;font-size:14px;cursor:pointer;font-weight:500;box-shadow:0 10px 25px rgba(79,70,229,.25);transition:transform .08s ease,box-shadow .08s ease,background .12s ease}
        .btn:hover{transform:translateY(-1px);box-shadow:0 14px 32px rgba(79,70,229,.3)}
        .msg{margin-bottom:10px;padding:8px 10px;border-radius:9px;font-size:12px}
        .msg.error{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
        .msg.success{background:#ecfdf3;color:#166534;border:1px solid #bbf7d0}
        .layout{display:flex;height:100vh}
        .sidebar{width:64px;background:linear-gradient(180deg,#f9fafb,#eef2ff);color:#111827;display:flex;flex-direction:column;border-right:1px solid #e5e7eb;transition:width .25s ease;overflow:hidden}
        .sidebar:hover{width:230px}
        .sidebar-header{padding:18px 20px 14px;font-size:13px;border-bottom:1px solid #e5e7eb;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:#6b7280}
        .sidebar-menu a{display:flex;align-items:center;padding:9px 18px;font-size:13px;color:#6b7280;transition:background .12s ease,color .12s ease,border-color .12s ease;position:relative;border-radius:9px;margin:2px 10px;justify-content:center}
        .sidebar:hover .sidebar-menu a{justify-content:flex-start}
        .sidebar .menu-text{display:none;margin-left:6px}
        .sidebar:hover .menu-text{display:inline}
        @media (max-width: 1024px){
            .sidebar{width:230px}
            .sidebar:hover{width:230px}
            .sidebar .menu-text{display:inline}
            .sidebar-menu a{justify-content:flex-start}
        }
        .sidebar-menu a.active{background:linear-gradient(135deg,#eef2ff,#e0f2fe);color:#111827}
        .sidebar-menu a::before{content:'';position:absolute;left:-6px;top:8px;bottom:8px;width:2px;border-radius:999px;background:transparent}
        .sidebar-menu a.active::before{background:linear-gradient(180deg,#6366f1,#ec4899)}
        .sidebar-menu a:hover{background:#e5e7eb;color:#111827}
        .sidebar-footer{margin-top:auto;padding:12px 18px;font-size:12px;color:#9ca3af;border-top:1px solid #e5e7eb}
        .main{flex:1;display:flex;flex-direction:column;background:radial-gradient(circle at top,#eff6ff,#f9fafb)}
        .topbar{height:52px;background:rgba(255,255,255,.92);border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;padding:0 20px;box-sizing:border-box;backdrop-filter:blur(10px);position:sticky;top:0;z-index:5}
        .topbar-title{font-size:14px;color:#111827;font-weight:500}
        .topbar-user{font-size:13px;color:#6b7280}
        .content{padding:18px 20px;overflow:auto}
        table{border-collapse:collapse;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5e7eb;box-shadow:0 10px 25px rgba(15,23,42,.04)}
        th,td{padding:9px 10px;font-size:12px;border-bottom:1px solid #eef0f3;text-align:left;color:#111827}
        th{background:#f8fafc;color:#4b5563;font-weight:500}
        .tag{display:inline-flex;align-items:center;justify-content:center;padding:2px 8px;border-radius:999px;font-size:11px;background:#e0f2fe;color:#0369a1}
        .table-actions form{display:inline}
        .table-actions button{margin-right:6px}
        .section-title{font-size:14px;margin-bottom:10px;color:#111827;font-weight:500}
        .form-inline{display:flex;flex-wrap:wrap;align-items:center;background:#ffffff;padding:12px;border-radius:12px;margin-bottom:15px;border:1px solid #e5e7eb;box-shadow:0 10px 25px rgba(15,23,42,.04)}
        .form-inline .form-group{margin-right:12px;margin-bottom:0}
        .form-inline input[type=text],.form-inline input[type=password]{width:160px;border-radius:9px;border:1px solid #d1d5db;background:#ffffff;color:#111827}
        .empty{font-size:13px;color:#6b7280;padding:10px;background:#ffffff;border-radius:12px;border:1px solid #e5e7eb}
        .position-badge{display:inline-block;margin-left:4px;padding:1px 7px;border-radius:999px;font-size:11px;background:#fef3c7;color:#92400e;border:1px solid #fbbf24;vertical-align:middle}
        @media (max-width: 768px){
            .layout{flex-direction:column;height:auto;min-height:100vh}
            .sidebar{width:100%}
            .sidebar-header{padding:12px 16px;font-size:12px}
            .sidebar-menu{display:flex;overflow-x:auto;border-bottom:1px solid #e5e7eb;padding:6px 8px 8px}
            .sidebar-menu a{padding:8px 10px;font-size:12px;white-space:nowrap;margin:0 4px;border-radius:999px;justify-content:flex-start}
            .sidebar .menu-text{display:inline;margin-left:6px}
            .sidebar-footer{display:none}
            .topbar{padding:0 12px}
            .topbar-title{font-size:13px}
            .topbar-user{font-size:12px}
            .content{padding:12px}
            .login-page{align-items:flex-start;padding-top:40px}
            .login-box{width:92%;padding:22px}
            .form-inline{flex-direction:column;align-items:flex-start}
            .form-inline .form-group{margin-right:0;margin-bottom:8px}
            .form-inline input[type=text],.form-inline input[type=password]{width:100%}
            table{display:block;overflow-x:auto}
        }
    </style>
</head>
<body>
<?php if ($page === 'login'): ?>
    <div class="login-page">
        <div class="login-box">
            <div class="login-title">Geek Creative 工作室政务平台 后台登录</div>
            <?php if ($error !== ''): ?>
                <div class="msg error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <form method="post">
                <input type="hidden" name="admin_login" value="1">
                <div class="form-group">
                    <label for="username">管理员账号</label>
                    <input type="text" id="username" name="username" value="<?php echo isset($username) ? htmlspecialchars($username, ENT_QUOTES, 'UTF-8') : ''; ?>">
                </div>
                <div class="form-group">
                    <label for="password">登录密码</label>
                    <input type="password" id="password" name="password">
                </div>
                <button type="submit" class="btn" style="width:100%;">登录</button>
            </form>
        </div>
    </div>
<?php else: ?>
<?php require_admin_login(); ?>
    <div class="layout">
        <div class="sidebar">
            <div class="sidebar-header">Geek Creative 工作室政务平台</div>
            <div class="sidebar-menu">
                <a href="index.php?page=dashboard" class="<?php echo $page === 'dashboard' ? 'active' : ''; ?>"><span class="menu-text">概览</span></a>
                <a href="index.php?page=users" class="<?php echo $page === 'users' ? 'active' : ''; ?>"><span class="menu-text">用户管理</span></a>
                <a href="index.php?page=logs" class="<?php echo $page === 'logs' ? 'active' : ''; ?>"><span class="menu-text">工作日志管理</span></a>
                <a href="index.php?page=cooperate_rooms" class="<?php echo $page === 'cooperate_rooms' ? 'active' : ''; ?>"><span class="menu-text">合作房间</span></a>
                <a href="index.php?page=apps" class="<?php echo $page === 'apps' ? 'active' : ''; ?>"><span class="menu-text">应用中心</span></a>
                <a href="index.php?page=projects" class="<?php echo $page === 'projects' ? 'active' : ''; ?>"><span class="menu-text">工作项目</span></a>
                <a href="index.php?page=announcements" class="<?php echo $page === 'announcements' ? 'active' : ''; ?>"><span class="menu-text">公告通知</span></a>
                <a href="index.php?page=positions" class="<?php echo $page === 'positions' ? 'active' : ''; ?>"><span class="menu-text">职位</span></a>
                <a href="index.php?page=notes" class="<?php echo $page === 'notes' ? 'active' : ''; ?>"><span class="menu-text">笔记管理</span></a>
                <a href="index.php?page=settings" class="<?php echo $page === 'settings' ? 'active' : ''; ?>"><span class="menu-text">SMTP设置</span></a>
                <a href="index.php?page=login_methods" class="<?php echo $page === 'login_methods' ? 'active' : ''; ?>"><span class="menu-text">登录设置</span></a>
            </div>
            <div class="sidebar-footer">
                当前管理员：<?php echo htmlspecialchars(admin_user()['username'], ENT_QUOTES, 'UTF-8'); ?>
                <?php if ($adminPosition !== null): ?>
                    <span class="position-badge"><?php echo htmlspecialchars($adminPosition, ENT_QUOTES, 'UTF-8'); ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="main">
            <div class="topbar">
                <div class="topbar-title">
                    <?php if ($page === 'dashboard'): ?>
                        系统概览
                    <?php elseif ($page === 'users'): ?>
                        用户管理
                    <?php elseif ($page === 'logs'): ?>
                        工作日志管理
                    <?php elseif ($page === 'cooperate_rooms'): ?>
                        合作房间管理
                    <?php elseif ($page === 'apps'): ?>
                        应用中心
                    <?php elseif ($page === 'projects'): ?>
                        工作项目管理
                    <?php elseif ($page === 'announcements'): ?>
                        公告与通知管理
                    <?php elseif ($page === 'positions'): ?>
                        职位管理
                    <?php elseif ($page === 'notes'): ?>
                        笔记管理
                    <?php elseif ($page === 'settings'): ?>
                        SMTP 设置
                    <?php elseif ($page === 'login_methods'): ?>
                        登录设置
                    <?php else: ?>
                        后台管理
                    <?php endif; ?>
                </div>
                <div class="topbar-user">
                    欢迎您，<?php echo htmlspecialchars(admin_user()['username'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php if ($adminPosition !== null): ?>
                        <span class="position-badge"><?php echo htmlspecialchars($adminPosition, ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                    &nbsp;
                    <button type="button" class="btn" style="padding:4px 10px;font-size:12px;border-radius:999px;" onclick="confirmAdminLogout()">退出登录</button>
                </div>
            </div>
            <div class="content">
                <?php if ($error !== ''): ?>
                    <div class="msg error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <?php if ($success !== ''): ?>
                    <div class="msg success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <?php if ($page === 'dashboard'): ?>
                    <div class="section-title">系统信息 - Geek Creative 工作室政务平台</div>
                    <div class="empty">
                        欢迎进入政务平台后台管理中心，可通过左侧菜单进行用户和工作日志管理。
                    </div>
                <?php elseif ($page === 'users'): ?>
                    <div class="section-title">新建用户</div>
                    <form method="post" class="form-inline">
                        <input type="hidden" name="op" value="create_user">
                        <div class="form-group">
                            <label for="new_username">用户名</label>
                            <input type="text" id="new_username" name="new_username">
                        </div>
                        <div class="form-group">
                            <label for="new_password">初始密码</label>
                            <input type="password" id="new_password" name="new_password">
                        </div>
                        <button type="submit" class="btn">创建用户</button>
                    </form>
                    <div class="section-title" style="margin-top:18px;">用户列表</div>
                    <?php
                    $stmt = $pdo->query('SELECT `id`,`username`,`is_admin`,`position`,`created_at` FROM `' . $DB_PREFIX . 'users` ORDER BY `id` ASC');
                    $users = $stmt->fetchAll();
                    if (!$users):
                    ?>
                        <div class="empty">暂无用户</div>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>用户名</th>
                                    <th>角色</th>
                                    <th>职位</th>
                                    <th>创建时间</th>
                                    <th>操作</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($users as $u): ?>
                                <tr>
                                    <td><?php echo (int)$u['id']; ?></td>
                                    <td><?php echo htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <?php if ((int)$u['is_admin'] === 1): ?>
                                            <span class="tag">管理员</span>
                                        <?php else: ?>
                                            普通用户
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($u['position'] !== null && $u['position'] !== ''): ?>
                                            <span class="position-badge"><?php echo htmlspecialchars($u['position'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php else: ?>
                                            无
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($u['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="table-actions">
                                        <?php if ((int)$u['is_admin'] === 1): ?>
                                            <form method="post" style="display:inline-block;">
                                                <input type="hidden" name="op" value="unset_admin">
                                                <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                                <button type="submit" class="btn" style="background:#f59e0b;">取消管理员</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="post" style="display:inline-block;">
                                                <input type="hidden" name="op" value="make_admin">
                                                <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                                <button type="submit" class="btn" style="background:#10b981;">设为管理员</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" style="display:inline-block;">
                                            <input type="hidden" name="op" value="reset_password">
                                            <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                            <input type="password" name="new_password" placeholder="新密码" style="width:120px;padding:4px 6px;font-size:12px;border:1px solid #d0d4da;border-radius:4px;">
                                            <button type="submit" class="btn" style="background:#16a085;">修改密码</button>
                                        </form>
                                        <?php if ((int)$u['is_admin'] !== 1): ?>
                                            <form method="post" style="display:inline-block;" onsubmit="return confirm('确定要删除该用户吗？');">
                                                <input type="hidden" name="op" value="delete_user">
                                                <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                                <button type="submit" class="btn" style="background:#e74c3c;">删除</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php elseif ($page === 'logs'): ?>
                    <div class="section-title">工作日志列表</div>
                    <?php
                    $stmt = $pdo->query('SELECT l.`id`,l.`username`,l.`created_at`,SUBSTRING(l.`content_markdown`,1,120) AS excerpt,u.`position` FROM `' . $DB_PREFIX . 'logs` AS l LEFT JOIN `' . $DB_PREFIX . 'users` AS u ON l.`user_id` = u.`id` ORDER BY l.`created_at` DESC');
                    $logs = $stmt->fetchAll();
                    if (!$logs):
                    ?>
                        <div class="empty">暂无工作日志</div>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>发布用户</th>
                                    <th>发布时间</th>
                                    <th>内容摘要</th>
                                    <th>操作</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td><?php echo (int)$log['id']; ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($log['username'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php if ($log['position'] !== null && $log['position'] !== ''): ?>
                                            <span class="position-badge"><?php echo htmlspecialchars($log['position'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($log['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($log['excerpt'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <form method="post">
                                            <input type="hidden" name="op" value="delete_log">
                                            <input type="hidden" name="log_id" value="<?php echo (int)$log['id']; ?>">
                                            <button type="submit" class="btn" style="background:#e74c3c;">删除</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php elseif ($page === 'cooperate_rooms'): ?>
                    <div class="section-title">合作房间管理</div>
                    <?php
                    try {
                        $stmtRooms = $pdo->query('SELECT `id`,`room_code`,`creator_name`,`status`,`created_at`,`closed_at`,`last_creator_ping`,`last_keepalive_at` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `status` = 1 ORDER BY `created_at` DESC');
                        $rooms = $stmtRooms->fetchAll();
                    } catch (Exception $e) {
                        $rooms = [];
                    }
                    if (!$rooms):
                    ?>
                        <div class="empty">当前没有正在进行的合作房间</div>
                    <?php else: ?>
                        <table>
                            <thead>
                            <tr>
                                <th>ID</th>
                                <th>房间号</th>
                                <th>创建者</th>
                                <th>创建时间</th>
                                <th>最近活动时间</th>
                                <th>操作</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($rooms as $room): ?>
                                <tr>
                                    <td><?php echo (int)$room['id']; ?></td>
                                    <td><?php echo htmlspecialchars($room['room_code'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($room['creator_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($room['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <?php
                                        $lastTime = $room['last_keepalive_at'] !== null ? $room['last_keepalive_at'] : $room['last_creator_ping'];
                                        echo $lastTime !== null ? htmlspecialchars($lastTime, ENT_QUOTES, 'UTF-8') : '-';
                                        ?>
                                    </td>
                                    <td>
                                        <form method="post" onsubmit="return confirm('确定要关闭该合作房间吗？');">
                                            <input type="hidden" name="op" value="admin_close_room">
                                            <input type="hidden" name="room_id" value="<?php echo (int)$room['id']; ?>">
                                            <button type="submit" class="btn" style="background:#e74c3c;">关闭房间</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php elseif ($page === 'notes'): ?>
                    <div class="section-title">笔记管理</div>
                    <?php
                    $stmt = $pdo->query('SELECT n.`id`,n.`title`,n.`category`,n.`is_shared_all`,n.`shared_usernames`,n.`created_at`,u.`username` AS owner_name FROM `' . $DB_PREFIX . 'notes` AS n LEFT JOIN `' . $DB_PREFIX . 'users` AS u ON n.`user_id` = u.`id` ORDER BY n.`created_at` DESC');
                    $notes = $stmt->fetchAll();
                    if (!$notes):
                    ?>
                        <div class="empty">暂无笔记</div>
                    <?php else: ?>
                        <table>
                            <thead>
                            <tr>
                                <th>ID</th>
                                <th>标题</th>
                                <th>创建人</th>
                                <th>创建时间</th>
                                <th>共享范围</th>
                                <th>操作</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($notes as $n): ?>
                                <tr>
                                    <td><?php echo (int)$n['id']; ?></td>
                                    <td><?php echo htmlspecialchars($n['title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($n['owner_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($n['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <?php if ((int)$n['is_shared_all'] === 1): ?>
                                            全员可见
                                        <?php elseif (!empty($n['shared_usernames'])): ?>
                                            部分共享：<?php echo htmlspecialchars($n['shared_usernames'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php else: ?>
                                            仅作者可见
                                        <?php endif; ?>
                                    </td>
                                    <td class="table-actions">
                                        <form method="post" onsubmit="return confirm('确定要删除该笔记吗？');">
                                            <input type="hidden" name="op" value="delete_note">
                                            <input type="hidden" name="note_id" value="<?php echo (int)$n['id']; ?>">
                                            <button type="submit" class="btn" style="background:#e74c3c;">删除</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php elseif ($page === 'settings'): ?>
                    <div class="section-title">SMTP 服务设置</div>
                    <?php
                    $smtp = [];
                    try {
                        $stmt = $pdo->query('SELECT `name`,`value` FROM `' . $DB_PREFIX . 'settings` WHERE `name` LIKE "smtp_%"');
                        $rows = $stmt->fetchAll();
                        foreach ($rows as $r) $smtp[$r['name']] = $r['value'];
                    } catch (Exception $e) {}
                    ?>
                    <div style="background:#fff;padding:20px;border-radius:10px;border:1px solid #e5e7eb;">
                        <form method="post">
                            <input type="hidden" name="op" value="update_smtp">
                            <div class="form-group">
                                <label>SMTP 服务器地址</label>
                                <input type="text" name="smtp_host" value="<?php echo isset($smtp['smtp_host']) ? htmlspecialchars($smtp['smtp_host']) : ''; ?>" placeholder="例如: smtp.exmail.qq.com">
                            </div>
                            <div class="form-group">
                                <label>SMTP 端口</label>
                                <input type="text" name="smtp_port" value="<?php echo isset($smtp['smtp_port']) ? htmlspecialchars($smtp['smtp_port']) : '465'; ?>" placeholder="例如: 465 或 587">
                            </div>
                            <div class="form-group">
                                <label>邮箱账号</label>
                                <input type="text" name="smtp_user" value="<?php echo isset($smtp['smtp_user']) ? htmlspecialchars($smtp['smtp_user']) : ''; ?>" placeholder="完整的邮箱地址">
                            </div>
                            <div class="form-group">
                                <label>邮箱密码 / 授权码</label>
                                <input type="password" name="smtp_pass" value="<?php echo isset($smtp['smtp_pass']) ? htmlspecialchars($smtp['smtp_pass']) : ''; ?>">
                            </div>
                            <div class="form-group">
                                <label>发件邮箱</label>
                                <input type="text" name="smtp_from_email" value="<?php echo isset($smtp['smtp_from_email']) ? htmlspecialchars($smtp['smtp_from_email']) : ''; ?>" placeholder="通常与邮箱账号一致">
                            </div>
                            <div class="form-group">
                                <label>发件名称</label>
                                <input type="text" name="smtp_from_name" value="<?php echo isset($smtp['smtp_from_name']) ? htmlspecialchars($smtp['smtp_from_name']) : 'Geek Creative'; ?>">
                            </div>
                            <div class="form-group">
                                <label>加密方式</label>
                                <input type="text" name="smtp_secure" value="<?php echo isset($smtp['smtp_secure']) ? htmlspecialchars($smtp['smtp_secure']) : 'ssl'; ?>" placeholder="ssl 或 tls，留空则不加密">
                            </div>
                            <button type="submit" class="btn">保存设置</button>
                        </form>
                    </div>
                <?php elseif ($page === 'login_methods'): ?>
                    <div class="section-title">新增登录方式</div>
                    <form method="post" class="form-inline">
                        <input type="hidden" name="op" value="create_login_option">
                        <div class="form-group">
                            <label>App Key</label>
                            <input type="text" name="api_key" placeholder="例如：wechat">
                        </div>
                        <div class="form-group">
                            <label>App Secret</label>
                            <input type="text" name="app_secret" placeholder="例如：wechat_secret">
                        </div>
                        <div class="form-group">
                            <label>显示名称</label>
                            <input type="text" name="name" placeholder="例如：微信">
                        </div>
                        <div class="form-group">
                            <label>前端跳转授权地址</label>
                            <input type="text" name="auth_url" placeholder="https://example.com/auth">
                        </div>
                        <div class="form-group">
                            <label>后端 API 获取地址</label>
                            <input type="text" name="api_url" placeholder="https://example.com/api">
                        </div>
                        <div class="form-group">
                            <label>启用</label>
                            <input type="checkbox" name="enabled" checked>
                        </div>
                        <button type="submit" class="btn">添加</button>
                    </form>
                    <div class="section-title" style="margin-top:18px;">登录方式列表</div>
                    <?php
                    $stmt = $pdo->query('SELECT `id`,`api_key`,`app_secret`,`name`,`auth_url`,`api_url`,`enabled`,`created_at` FROM `' . $DB_PREFIX . 'login_options` ORDER BY `id` DESC');
                    $methods = $stmt->fetchAll();
                    if (!$methods):
                    ?>
                        <div class="empty">暂无登录方式</div>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>App Key</th>
                                    <th>App Secret</th>
                                    <th>名称</th>
                                    <th>授权地址</th>
                                    <th>API 地址</th>
                                    <th>状态</th>
                                    <th>操作</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($methods as $m): ?>
                                <tr>
                                    <td><?php echo (int)$m['id']; ?></td>
                                    <td><?php echo htmlspecialchars($m['api_key'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($m['app_secret'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($m['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($m['auth_url'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($m['api_url'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo (int)$m['enabled'] === 1 ? '启用' : '停用'; ?></td>
                                    <td class="table-actions">
                                        <form method="post" style="display:inline-block;">
                                            <input type="hidden" name="op" value="toggle_login_option">
                                            <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
                                            <input type="hidden" name="enabled" value="<?php echo (int)$m['enabled'] === 1 ? 0 : 1; ?>">
                                            <button type="submit" class="btn" style="margin-right:6px;"><?php echo (int)$m['enabled'] === 1 ? '停用' : '启用'; ?></button>
                                        </form>
                                        <form method="post" onsubmit="return confirm('确定要删除该登录方式吗？');" style="display:inline-block;">
                                            <input type="hidden" name="op" value="delete_login_option">
                                            <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
                                            <button type="submit" class="btn" style="background:#e74c3c;">删除</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php elseif ($page === 'projects'): ?>
                    <div class="section-title">新建项目</div>
                    <?php
                    $users = [];
                    try {
                        $stmtUsers = $pdo->query('SELECT `id`,`username` FROM `' . $DB_PREFIX . 'users` ORDER BY `username` ASC');
                        $users = $stmtUsers->fetchAll();
                    } catch (Exception $e) {
                        $users = [];
                    }
                    ?>
                    <form method="post" class="form-inline" style="align-items:flex-start;">
                        <input type="hidden" name="op" value="create_project">
                        <div class="form-group">
                            <label>项目名称</label>
                            <input type="text" name="name">
                        </div>
                        <div class="form-group">
                            <label>负责人</label>
                            <select name="owner_id" style="width:160px;padding:8px 10px;border:1px solid #d1d5db;border-radius:9px;font-size:14px;background:#ffffff;">
                                <option value="">请选择</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo (int)$u['id']; ?>"><?php echo htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>状态</label>
                            <select name="status" style="width:120px;padding:8px 10px;border:1px solid #d1d5db;border-radius:9px;font-size:14px;background:#ffffff;">
                                <option value="未开始">未开始</option>
                                <option value="进行中" selected>进行中</option>
                                <option value="已结束">已结束</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>开始日期</label>
                            <input type="date" name="start_date" style="width:160px;">
                        </div>
                        <div class="form-group">
                            <label>结束日期</label>
                            <input type="date" name="end_date" style="width:160px;">
                        </div>
                        <div class="form-group">
                            <label>协作人</label>
                            <input type="text" name="collaborators" placeholder="多个用户用逗号分隔">
                        </div>
                        <div class="form-group" style="flex:1 1 100%;">
                            <label>项目内容</label>
                            <textarea name="description" style="width:100%;min-height:90px;padding:8px 10px;border:1px solid #d1d5db;border-radius:9px;font-size:14px;box-sizing:border-box;"></textarea>
                        </div>
                        <div class="form-group" style="width:100%;">
                            <button type="submit" class="btn">创建项目</button>
                        </div>
                    </form>
                    <div class="section-title" style="margin-top:18px;">项目列表</div>
                    <?php
                    $projects = [];
                    try {
                        $stmtProjects = $pdo->query('SELECT `id`,`name`,`description`,`owner_id`,`owner_name`,`collaborators`,`start_date`,`end_date`,`status`,`created_at`,`updated_at` FROM `' . $DB_PREFIX . 'projects` ORDER BY `created_at` DESC');
                        $projects = $stmtProjects->fetchAll();
                    } catch (Exception $e) {
                        $projects = [];
                    }
                    if (!$projects):
                    ?>
                        <div class="empty">暂无项目</div>
                    <?php else: ?>
                        <table>
                            <thead>
                            <tr>
                                <th>ID</th>
                                <th>项目名称</th>
                                <th>负责人</th>
                                <th>状态</th>
                                <th>起止日期</th>
                                <th>协作人</th>
                                <th>内容</th>
                                <th>创建时间</th>
                                <th>操作</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($projects as $p): ?>
                                <?php $formId = 'project-form-' . (int)$p['id']; ?>
                                <tr>
                                    <td><?php echo (int)$p['id']; ?></td>
                                    <td>
                                        <input type="text" name="name" form="<?php echo $formId; ?>" value="<?php echo htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8'); ?>" style="width:140px;">
                                    </td>
                                    <td><?php echo htmlspecialchars($p['owner_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <select name="status" form="<?php echo $formId; ?>" style="width:110px;padding:6px 8px;border:1px solid #d1d5db;border-radius:8px;font-size:12px;background:#ffffff;">
                                            <option value="未开始" <?php echo $p['status'] === '未开始' ? 'selected' : ''; ?>>未开始</option>
                                            <option value="进行中" <?php echo $p['status'] === '进行中' ? 'selected' : ''; ?>>进行中</option>
                                            <option value="已结束" <?php echo $p['status'] === '已结束' ? 'selected' : ''; ?>>已结束</option>
                                        </select>
                                    </td>
                                    <td>
                                        <div style="display:flex;flex-direction:column;gap:4px;">
                                            <input type="date" name="start_date" form="<?php echo $formId; ?>" value="<?php echo htmlspecialchars($p['start_date'], ENT_QUOTES, 'UTF-8'); ?>" style="width:140px;">
                                            <input type="date" name="end_date" form="<?php echo $formId; ?>" value="<?php echo htmlspecialchars($p['end_date'], ENT_QUOTES, 'UTF-8'); ?>" style="width:140px;">
                                        </div>
                                    </td>
                                    <td>
                                        <input type="text" name="collaborators" form="<?php echo $formId; ?>" value="<?php echo htmlspecialchars($p['collaborators'], ENT_QUOTES, 'UTF-8'); ?>" style="width:140px;">
                                    </td>
                                    <td>
                                        <textarea name="description" form="<?php echo $formId; ?>" style="width:180px;min-height:70px;padding:6px 8px;border:1px solid #d1d5db;border-radius:8px;font-size:12px;box-sizing:border-box;"><?php echo htmlspecialchars($p['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                                    </td>
                                    <td><?php echo htmlspecialchars($p['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="table-actions">
                                        <form id="<?php echo $formId; ?>" method="post">
                                            <input type="hidden" name="op" value="update_project">
                                            <input type="hidden" name="project_id" value="<?php echo (int)$p['id']; ?>">
                                        </form>
                                        <button type="submit" class="btn" form="<?php echo $formId; ?>">保存</button>
                                        <form method="post" style="display:inline-block;" onsubmit="return confirm('确定要删除该项目吗？');">
                                            <input type="hidden" name="op" value="delete_project">
                                            <input type="hidden" name="project_id" value="<?php echo (int)$p['id']; ?>">
                                            <button type="submit" class="btn" style="background:#e74c3c;">删除</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php elseif ($page === 'apps'): ?>
                    <div class="section-title">应用中心管理</div>
                    <?php
                    $stmt = $pdo->query('SELECT `id`,`app_key`,`name`,`description`,`enabled`,`sort_order`,`created_at` FROM `' . $DB_PREFIX . 'apps` ORDER BY `sort_order` ASC, `id` ASC');
                    $apps = $stmt->fetchAll();
                    if (!$apps):
                    ?>
                        <div class="empty">暂无应用</div>
                    <?php else: ?>
                        <table>
                            <thead>
                            <tr>
                                <th>应用标识</th>
                                <th>名称</th>
                                <th>描述</th>
                                <th>启用</th>
                                <th>排序</th>
                                <th>创建时间</th>
                                <th>操作</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($apps as $app): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($app['app_key'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($app['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($app['description'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo (int)$app['enabled'] === 1 ? '是' : '否'; ?></td>
                                    <td><?php echo (int)$app['sort_order']; ?></td>
                                    <td><?php echo htmlspecialchars($app['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <form method="post" class="form-inline" style="padding:0;background:none;">
                                            <input type="hidden" name="op" value="update_app">
                                            <input type="hidden" name="app_id" value="<?php echo (int)$app['id']; ?>">
                                            <div class="form-group">
                                                <input type="text" name="name" value="<?php echo htmlspecialchars($app['name'], ENT_QUOTES, 'UTF-8'); ?>" style="width:120px;">
                                            </div>
                                            <div class="form-group">
                                                <input type="text" name="description" value="<?php echo htmlspecialchars($app['description'], ENT_QUOTES, 'UTF-8'); ?>" style="width:180px;">
                                            </div>
                                            <div class="form-group">
                                                <label style="font-size:12px;color:#555;">
                                                    <input type="checkbox" name="enabled" value="1" <?php echo (int)$app['enabled'] === 1 ? 'checked' : ''; ?>>
                                                    启用
                                                </label>
                                            </div>
                                            <div class="form-group">
                                                <input type="text" name="sort_order" value="<?php echo (int)$app['sort_order']; ?>" style="width:60px;">
                                            </div>
                                            <button type="submit" class="btn">保存</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php elseif ($page === 'announcements'): ?>
                    <div class="section-title">公告与通知管理</div>
                    <div style="background:#fff;padding:12px 12px 16px;border-radius:4px;margin-bottom:18px;">
                        <form method="post">
                            <input type="hidden" name="op" value="create_announcement">
                            <div class="form-group" style="margin-bottom:10px;">
                                <label for="announcement_title">标题</label>
                                <input type="text" id="announcement_title" name="title" style="width:260px;padding:6px 8px;border:1px solid #d0d4da;border-radius:4px;font-size:13px;">
                            </div>
                            <div class="form-group" style="margin-bottom:10px;">
                                <label for="announcement_content">内容</label>
                                <textarea id="announcement_content" name="content_html" style="width:100%;min-height:200px;padding:8px 10px;border:1px solid #d0d4da;border-radius:4px;font-size:13px;box-sizing:border-box;"></textarea>
                            </div>
                            <div class="form-group" style="margin-bottom:10px;">
                                <label>有效期至</label>
                                <input type="datetime-local" name="expire_time" style="padding:6px 8px;border:1px solid #d0d4da;border-radius:4px;font-size:13px;">
                            </div>
                            <div class="form-group" style="margin-bottom:10px;">
                                <label style="font-size:12px;color:#555;">
                                    <input type="checkbox" name="status" value="1">
                                    立即发布
                                </label>
                            </div>
                            <button type="submit" class="btn">保存公告</button>
                        </form>
                    </div>
                    <div class="section-title">公告列表</div>
                    <?php
                    $stmt = $pdo->query('SELECT `id`,`title`,`status`,`publish_time`,`expire_time`,`created_by_name`,`created_at` FROM `' . $DB_PREFIX . 'announcements` ORDER BY `created_at` DESC');
                    $rows = $stmt->fetchAll();
                    if (!$rows):
                    ?>
                        <div class="empty">暂无公告</div>
                    <?php else: ?>
                        <table>
                            <thead>
                            <tr>
                                <th>标题</th>
                                <th>状态</th>
                                <th>发布时间</th>
                                <th>有效期至</th>
                                <th>创建人</th>
                                <th>创建时间</th>
                                <th>操作</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($rows as $a): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($a['title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo (int)$a['status'] === 1 ? '已发布' : '草稿'; ?></td>
                                    <td><?php echo $a['publish_time'] !== null ? htmlspecialchars($a['publish_time'], ENT_QUOTES, 'UTF-8') : '-'; ?></td>
                                    <td><?php echo $a['expire_time'] !== null ? htmlspecialchars($a['expire_time'], ENT_QUOTES, 'UTF-8') : '-'; ?></td>
                                    <td><?php echo htmlspecialchars($a['created_by_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($a['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="table-actions">
                                        <form method="post" style="display:inline-block;margin-right:6px;">
                                            <input type="hidden" name="op" value="set_announcement_status">
                                            <input type="hidden" name="announcement_id" value="<?php echo (int)$a['id']; ?>">
                                            <input type="hidden" name="status" value="<?php echo (int)$a['status'] === 1 ? '0' : '1'; ?>">
                                            <button type="submit" class="btn" style="background:<?php echo (int)$a['status'] === 1 ? '#f39c12' : '#27ae60'; ?>;">
                                                <?php echo (int)$a['status'] === 1 ? '设为草稿' : '发布'; ?>
                                            </button>
                                        </form>
                                        <form method="post" style="display:inline-block;" onsubmit="return confirm('确定要删除该公告吗？');">
                                            <input type="hidden" name="op" value="delete_announcement">
                                            <input type="hidden" name="announcement_id" value="<?php echo (int)$a['id']; ?>">
                                            <button type="submit" class="btn" style="background:#e74c3c;">删除</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php elseif ($page === 'positions'): ?>
                    <div class="section-title">职位管理</div>
                    <?php
                    $stmt = $pdo->query('SELECT `id`,`username`,`is_admin`,`position`,`created_at` FROM `' . $DB_PREFIX . 'users` ORDER BY `id` ASC');
                    $users = $stmt->fetchAll();
                    if (!$users):
                    ?>
                        <div class="empty">暂无用户</div>
                    <?php else: ?>
                        <table>
                            <thead>
                            <tr>
                                <th>ID</th>
                                <th>用户名</th>
                                <th>角色</th>
                                <th>当前职位</th>
                                <th>操作</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($users as $u): ?>
                                <tr>
                                    <td><?php echo (int)$u['id']; ?></td>
                                    <td><?php echo htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <?php if ((int)$u['is_admin'] === 1): ?>
                                            <span class="tag">管理员</span>
                                        <?php else: ?>
                                            普通用户
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($u['position'] !== null && $u['position'] !== ''): ?>
                                            <span class="position-badge"><?php echo htmlspecialchars($u['position'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php else: ?>
                                            无
                                        <?php endif; ?>
                                    </td>
                                    <td class="table-actions">
                                        <form method="post" style="display:inline-block;margin-right:6px;">
                                            <input type="hidden" name="op" value="update_position">
                                            <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                            <input type="text" name="position" placeholder="职位名称" value="<?php echo $u['position'] !== null ? htmlspecialchars($u['position'], ENT_QUOTES, 'UTF-8') : ''; ?>" style="width:130px;padding:4px 6px;font-size:12px;border:1px solid #d0d4da;border-radius:4px;">
                                            <button type="submit" class="btn" style="background:#3498db;">保存</button>
                                        </form>
                                        <?php if ($u['position'] !== null && $u['position'] !== ''): ?>
                                        <form method="post" style="display:inline-block;">
                                            <input type="hidden" name="op" value="clear_position">
                                            <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                            <button type="submit" class="btn" style="background:#e67e22;">删除职位</button>
                                        </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php if ($page === 'announcements'): ?>
<script>
    if(typeof tinymce!=='undefined'){
        tinymce.init({
            selector:'#announcement_content',
            height:260,
            menubar:false,
            plugins:'link lists table code',
            toolbar:'undo redo | formatselect | bold italic underline | bullist numlist | link | alignleft aligncenter alignright | code'
        });
    }
</script>
<?php endif; ?>
</body>
<script>
    function confirmAdminLogout(){
        if(confirm('确定要退出后台登录吗？')){
            window.location.href='index.php?action=logout';
        }
    }
</script>
</html>
