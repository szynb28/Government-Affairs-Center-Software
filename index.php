<?php
if (!file_exists(__DIR__ . '/config.php')) {
    header('Location: install.php');
    exit;
}
require_once __DIR__ . '/config.php';

// Auto-update DB schema (Run once per session or on demand)
if (!isset($_SESSION['db_v4_check'])) {
    try {
        $pdo = db();
        // 1. Add email to users
        try {
            $pdo->exec("ALTER TABLE `{$DB_PREFIX}users` ADD COLUMN `email` VARCHAR(100) NULL AFTER `password_hash`");
        } catch (Exception $e) {}
        // 2. Settings table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `{$DB_PREFIX}settings` (`name` VARCHAR(50) PRIMARY KEY, `value` TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // 3. Office docs
        $pdo->exec("CREATE TABLE IF NOT EXISTS `{$DB_PREFIX}office_docs` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(255) NOT NULL, `type` ENUM('word', 'ppt', 'excel') NOT NULL, `content` MEDIUMTEXT, `creator_id` INT UNSIGNED NOT NULL, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // 3b. Office collaborators
        $pdo->exec("CREATE TABLE IF NOT EXISTS `{$DB_PREFIX}office_collaborators` (`doc_id` INT UNSIGNED NOT NULL, `user_id` INT UNSIGNED NOT NULL, `added_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`doc_id`,`user_id`), KEY `idx_user` (`user_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // 4. Email codes
        $pdo->exec("CREATE TABLE IF NOT EXISTS `{$DB_PREFIX}email_codes` (`email` VARCHAR(100) NOT NULL, `code` VARCHAR(6) NOT NULL, `created_at` DATETIME NOT NULL, PRIMARY KEY (`email`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `{$DB_PREFIX}login_options` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `api_key` VARCHAR(50) NOT NULL UNIQUE,
            `app_secret` VARCHAR(100) DEFAULT NULL,
            `name` VARCHAR(100) NOT NULL,
            `auth_url` VARCHAR(255) DEFAULT NULL,
            `api_url` VARCHAR(255) NOT NULL,
            `enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        try {
            $check = $pdo->query("SHOW COLUMNS FROM `{$DB_PREFIX}login_options` LIKE 'app_secret'");
            if (!$check->fetch()) {
                $pdo->exec("ALTER TABLE `{$DB_PREFIX}login_options` ADD `app_secret` VARCHAR(100) DEFAULT NULL AFTER `api_key`");
            }
        } catch (Exception $e) {}
        try {
            $check = $pdo->query("SHOW COLUMNS FROM `{$DB_PREFIX}login_options` LIKE 'auth_url'");
            if (!$check->fetch()) {
                $pdo->exec("ALTER TABLE `{$DB_PREFIX}login_options` ADD `auth_url` VARCHAR(255) DEFAULT NULL AFTER `name`");
            }
        } catch (Exception $e) {}
        $pdo->exec("CREATE TABLE IF NOT EXISTS `{$DB_PREFIX}user_login_bindings` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `user_id` INT UNSIGNED NOT NULL, `api_key` VARCHAR(50) NOT NULL, `external_id` VARCHAR(100) NOT NULL, `bound_at` DATETIME NOT NULL, UNIQUE KEY `uid_key` (`user_id`,`api_key`), KEY `idx_lookup` (`api_key`,`external_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Exception $e) {}
    $_SESSION['db_v4_check'] = true;
}

// Ensure collaborators table exists even if session flag was previously set
try {
    $pdo2 = db();
    $pdo2->exec("CREATE TABLE IF NOT EXISTS `{$DB_PREFIX}office_collaborators` (`doc_id` INT UNSIGNED NOT NULL, `user_id` INT UNSIGNED NOT NULL, `added_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`doc_id`,`user_id`), KEY `idx_user` (`user_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo2->exec("CREATE TABLE IF NOT EXISTS `{$DB_PREFIX}login_options` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `api_key` VARCHAR(50) NOT NULL UNIQUE,
        `app_secret` VARCHAR(100) DEFAULT NULL,
        `name` VARCHAR(100) NOT NULL,
        `auth_url` VARCHAR(255) DEFAULT NULL,
        `api_url` VARCHAR(255) NOT NULL,
        `enabled` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    try {
        $check = $pdo2->query("SHOW COLUMNS FROM `{$DB_PREFIX}login_options` LIKE 'app_secret'");
        if (!$check->fetch()) {
            $pdo2->exec("ALTER TABLE `{$DB_PREFIX}login_options` ADD `app_secret` VARCHAR(100) DEFAULT NULL AFTER `api_key`");
        }
    } catch (Exception $e) {}
    try {
        $check = $pdo2->query("SHOW COLUMNS FROM `{$DB_PREFIX}login_options` LIKE 'auth_url'");
        if (!$check->fetch()) {
            $pdo2->exec("ALTER TABLE `{$DB_PREFIX}login_options` ADD `auth_url` VARCHAR(255) DEFAULT NULL AFTER `name`");
        }
    } catch (Exception $e) {}
    $pdo2->exec("CREATE TABLE IF NOT EXISTS `{$DB_PREFIX}user_login_bindings` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `user_id` INT UNSIGNED NOT NULL, `api_key` VARCHAR(50) NOT NULL, `external_id` VARCHAR(100) NOT NULL, `bound_at` DATETIME NOT NULL, UNIQUE KEY `uid_key` (`user_id`,`api_key`), KEY `idx_lookup` (`api_key`,`external_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Exception $e) {}

// Handle Email Binding Actions
if (isset($_POST['op']) && $_POST['op'] === 'bind_email_submit') {
    require_user_login();
    $email = trim($_POST['email']);
    $error = '';
    
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        // Success
        try {
            $pdo = db();
            if (!$pdo) throw new Exception("Database connection failed");
            
            $uid = $_SESSION['user']['id'];
            $pdo->prepare("UPDATE `{$DB_PREFIX}users` SET `email` = ? WHERE `id` = ?")->execute([$email, $uid]);
            $_SESSION['user']['email'] = $email; // Update session
            header('Location: index.php?page=home');
            exit;
        } catch (Exception $e) {
            $error = '系统错误: ' . $e->getMessage();
        }
    } else {
        $error = '邮箱格式不正确';
    }
}
if (isset($_POST['op']) && $_POST['op'] === 'send_email_code') {
    // Deprecated
    exit;
}
function smtp_dummy() {} // Just to separate code block if needed
date_default_timezone_set('Asia/Shanghai');
if (!isset($_SESSION['user'])) {
    $_SESSION['user'] = null;
}
function is_user_logged_in()
{
    return isset($_SESSION['user']['id']);
}
function require_user_login()
{
    if (!is_user_logged_in()) {
        header('Location: index.php');
        exit;
    }
}
function current_user()
{
    return is_user_logged_in() ? $_SESSION['user'] : null;
}
function set_user_auth_cookie($token)
{
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    set_cookie_compat('gc_auth', $token, time() + 2592000, '/', $secure, true, 'Lax');
}
function clear_user_auth_cookie()
{
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    set_cookie_compat('gc_auth', '', time() - 3600, '/', $secure, true, 'Lax');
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
function client_ip()
{
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($parts[0]);
    }
    return !empty($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
}
function get_or_set_web_device_id()
{
    $id = isset($_COOKIE['gc_device_id']) ? (string)$_COOKIE['gc_device_id'] : '';
    if ($id === '' || strlen($id) < 16 || strlen($id) > 128) {
        $id = generate_auth_token(16);
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        set_cookie_compat('gc_device_id', $id, time() + 31536000, '/', $secure, true, 'Lax');
        $_COOKIE['gc_device_id'] = $id;
    }
    return $id;
}
function generate_auth_token($length = 32)
{
    if (function_exists('openssl_random_pseudo_bytes')) {
        $bytes = openssl_random_pseudo_bytes($length);
        if ($bytes !== false) {
            return bin2hex($bytes);
        }
    }
    return hash('sha256', uniqid('', true) . microtime(true) . mt_rand());
}
function icon_src($key)
{
    $base = __DIR__ . '/assets/icons/';
    $candidates = [$key . '.png', $key . '.svg', $key . '.jpg', $key . '.webp'];
    foreach ($candidates as $f) {
        if (file_exists($base . $f)) {
            return 'assets/icons/' . $f;
        }
    }
    return '';
}
function icon_html($key, $class = 'menu-icon')
{
    $src = icon_src($key);
    if ($src !== '') {
        return '<img class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="">';
    }
    $fa = [
        'home' => 'fa-home',
        'logs' => 'fa-book',
        'apps' => 'fa-th-large',
        'profile' => 'fa-user-circle',
        'announcements' => 'fa-bullhorn',
        'calendar' => 'fa-calendar',
        'projects' => 'fa-tasks',
        'notes' => 'fa-sticky-note',
        'cooperate' => 'fa-video-camera',
        'bell' => 'fa-bullhorn',
        'language' => 'fa-language'
    ];
    $faClass = isset($fa[$key]) ? $fa[$key] : 'fa-cube';
    return '<span class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"><i class="fa ' . $faClass . '" aria-hidden="true"></i></span>';
}
$pdo = db();
try {
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'users` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `username` VARCHAR(50) NOT NULL UNIQUE,
        `password_hash` VARCHAR(255) NOT NULL,
        `email` VARCHAR(100) DEFAULT NULL,
        `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` DATETIME NOT NULL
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
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'announcement_reads` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT UNSIGNED NOT NULL,
        `announcement_id` INT UNSIGNED NOT NULL,
        `read_at` DATETIME NOT NULL,
        UNIQUE KEY `uid_aid` (`user_id`,`announcement_id`),
        KEY `idx_aid` (`announcement_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'calendar_events` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT UNSIGNED NOT NULL,
        `title` VARCHAR(200) NOT NULL,
        `start_time` DATETIME NOT NULL,
        `end_time` DATETIME DEFAULT NULL,
        `location` VARCHAR(200) DEFAULT NULL,
        `description` TEXT DEFAULT NULL,
        `visibility` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'projects` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(200) NOT NULL,
        `description` TEXT NULL,
        `owner_id` INT UNSIGNED NOT NULL,
        `owner_name` VARCHAR(50) NOT NULL,
        `collaborators` TEXT NULL,
        `start_date` DATE DEFAULT NULL,
        `end_date` DATE DEFAULT NULL,
        `status` VARCHAR(30) NOT NULL DEFAULT \'进行中\',
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'project_followups` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `project_id` INT UNSIGNED NOT NULL,
        `user_id` INT UNSIGNED NOT NULL,
        `user_name` VARCHAR(50) NOT NULL,
        `content_markdown` MEDIUMTEXT NOT NULL,
        `created_at` DATETIME NOT NULL,
        KEY `idx_project` (`project_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'notes` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT UNSIGNED NOT NULL,
        `title` VARCHAR(200) NOT NULL,
        `content_markdown` MEDIUMTEXT NOT NULL,
        `category` VARCHAR(100) DEFAULT NULL,
        `is_shared_all` TINYINT(1) NOT NULL DEFAULT 0,
        `shared_usernames` TEXT NULL,
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'note_versions` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `note_id` INT UNSIGNED NOT NULL,
        `version_no` INT UNSIGNED NOT NULL,
        `content_markdown` MEDIUMTEXT NOT NULL,
        `created_at` DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'note_attachments` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `note_id` INT UNSIGNED NOT NULL,
        `file_name` VARCHAR(255) NOT NULL,
        `file_path` VARCHAR(255) NOT NULL,
        `uploaded_at` DATETIME NOT NULL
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
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'cooperate_rooms` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `room_code` VARCHAR(20) NOT NULL UNIQUE,
        `creator_id` INT UNSIGNED NOT NULL,
        `creator_name` VARCHAR(50) NOT NULL,
        `status` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` DATETIME NOT NULL,
        `closed_at` DATETIME DEFAULT NULL,
        `last_creator_ping` DATETIME DEFAULT NULL,
        `last_keepalive_at` DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'cooperate_room_users` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `room_id` INT UNSIGNED NOT NULL,
        `user_id` INT UNSIGNED NOT NULL,
        `username` VARCHAR(50) NOT NULL,
        `is_creator` TINYINT(1) NOT NULL DEFAULT 0,
        `last_seen_at` DATETIME NOT NULL,
        UNIQUE KEY `room_user` (`room_id`,`user_id`),
        KEY `idx_room` (`room_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'cooperate_messages` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `room_id` INT UNSIGNED NOT NULL,
        `user_id` INT UNSIGNED NOT NULL,
        `username` VARCHAR(50) NOT NULL,
        `content` TEXT NOT NULL,
        `created_at` DATETIME NOT NULL,
        KEY `idx_room_time` (`room_id`,`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'cooperate_queue` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT UNSIGNED NOT NULL,
        `username` VARCHAR(50) NOT NULL,
        `status` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'active_sessions` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT UNSIGNED NOT NULL,
        `session_id` VARCHAR(128) NOT NULL,
        `auth_token` VARCHAR(128) DEFAULT NULL,
        `created_at` DATETIME NOT NULL,
        UNIQUE KEY `uid` (`user_id`),
        UNIQUE KEY `auth_token` (`auth_token`),
        KEY `sid` (`session_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'user_2fa` (
        `user_id` INT UNSIGNED NOT NULL,
        `enabled` TINYINT(1) NOT NULL DEFAULT 0,
        `mode` ENUM(\'every_login\',\'new_device_or_ip\') NOT NULL DEFAULT \'every_login\',
        `device_id` VARCHAR(64) DEFAULT NULL,
        `device_name` VARCHAR(100) DEFAULT NULL,
        `device_secret` VARCHAR(128) DEFAULT NULL,
        `bound_at` DATETIME DEFAULT NULL,
        `updated_at` DATETIME NOT NULL,
        PRIMARY KEY (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'trusted_devices` (
        `user_id` INT UNSIGNED NOT NULL,
        `web_device_id` VARCHAR(64) NOT NULL,
        `first_seen_at` DATETIME NOT NULL,
        `last_seen_at` DATETIME NOT NULL,
        `last_ip` VARCHAR(64) DEFAULT NULL,
        PRIMARY KEY (`user_id`,`web_device_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'twofactor_requests` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `type` ENUM(\'login\',\'bind\') NOT NULL,
        `user_id` INT UNSIGNED NOT NULL,
        `poll_token` VARCHAR(64) NOT NULL,
        `challenge_token` VARCHAR(64) NOT NULL,
        `web_session_id` VARCHAR(128) DEFAULT NULL,
        `web_device_id` VARCHAR(64) DEFAULT NULL,
        `web_ip` VARCHAR(64) DEFAULT NULL,
        `status` ENUM(\'pending\',\'approved\',\'rejected\',\'expired\') NOT NULL DEFAULT \'pending\',
        `created_at` DATETIME NOT NULL,
        `expires_at` DATETIME NOT NULL,
        `approved_at` DATETIME DEFAULT NULL,
        `approved_device_id` VARCHAR(64) DEFAULT NULL,
        UNIQUE KEY `uniq_poll` (`poll_token`),
        KEY `idx_user_type` (`user_id`,`type`),
        KEY `idx_exp` (`expires_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'cooperate_invitations` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `room_id` INT UNSIGNED NOT NULL,
        `room_code` VARCHAR(20) NOT NULL,
        `inviter_id` INT UNSIGNED NOT NULL,
        `inviter_name` VARCHAR(50) NOT NULL,
        `invitee_id` INT UNSIGNED NOT NULL,
        `invitee_name` VARCHAR(50) NOT NULL,
        `status` TINYINT(1) NOT NULL DEFAULT 0,
        `is_read` TINYINT(1) NOT NULL DEFAULT 0,
        `created_at` DATETIME NOT NULL,
        `responded_at` DATETIME DEFAULT NULL,
        KEY `idx_invitee_status` (`invitee_id`,`status`),
        KEY `idx_room` (`room_id`),
        KEY `idx_created` (`created_at`),
        UNIQUE KEY `uniq_pending` (`room_id`,`invitee_id`,`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
} catch (Exception $e) {
}
try {
    $check = $pdo->query('SHOW COLUMNS FROM `' . $DB_PREFIX . 'active_sessions` LIKE \'auth_token\'');
    if (!$check->fetch()) {
        $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'active_sessions` ADD COLUMN `auth_token` VARCHAR(128) DEFAULT NULL AFTER `session_id`');
    }
} catch (Exception $e) {
}
try {
    $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'users` ADD COLUMN `last_login_ip` VARCHAR(64) DEFAULT NULL');
} catch (Exception $e) {
}
try {
    $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'users` ADD COLUMN `last_login_time` DATETIME DEFAULT NULL');
} catch (Exception $e) {
}
try {
    $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'users` ADD COLUMN `prev_login_ip` VARCHAR(64) DEFAULT NULL');
} catch (Exception $e) {
}
try {
    $pdo->exec('ALTER TABLE `' . $DB_PREFIX . 'users` ADD COLUMN `prev_login_time` DATETIME DEFAULT NULL');
} catch (Exception $e) {
}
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
$cookieToken = isset($_COOKIE['gc_auth']) ? trim($_COOKIE['gc_auth']) : '';
if (!is_user_logged_in() && $cookieToken !== '') {
    try {
        $stmtAuth = $pdo->prepare('SELECT u.`id`,u.`username`,u.`email` FROM `' . $DB_PREFIX . 'users` AS u INNER JOIN `' . $DB_PREFIX . 'active_sessions` AS s ON s.`user_id` = u.`id` WHERE s.`auth_token` = ? LIMIT 1');
        $stmtAuth->execute([$cookieToken]);
        $rowAuth = $stmtAuth->fetch();
        if ($rowAuth) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['user'] = [
                'id' => $rowAuth['id'],
                'username' => $rowAuth['username'],
                'email' => isset($rowAuth['email']) ? $rowAuth['email'] : null
            ];
            $nowAuth = date('Y-m-d H:i:s');
            $stmtAuthUpdate = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'active_sessions` SET `session_id` = ?, `created_at` = ? WHERE `user_id` = ?');
            $stmtAuthUpdate->execute([session_id(), $nowAuth, $rowAuth['id']]);
        }
    } catch (Exception $e) {
    }
}
$currentUserPosition = null;
$currentLoginIpFromUserTable = null;
$prevLoginIpFromUserTable = null;
$prevLoginTimeFromUserTable = null;
if (is_user_logged_in()) {
    try {
        $stmt = $pdo->prepare('SELECT `position`,`last_login_ip`,`last_login_time`,`prev_login_ip`,`prev_login_time` FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
        $stmt->execute([$_SESSION['user']['id']]);
        $row = $stmt->fetch();
        if ($row && $row['position'] !== null && $row['position'] !== '') {
            $currentUserPosition = $row['position'];
        }
        if ($row) {
            if ($row['last_login_ip'] !== null && $row['last_login_ip'] !== '') {
                $currentLoginIpFromUserTable = $row['last_login_ip'];
            }
            if ($row['prev_login_ip'] !== null && $row['prev_login_ip'] !== '') {
                $prevLoginIpFromUserTable = $row['prev_login_ip'];
            }
            if ($row['prev_login_time'] !== null && $row['prev_login_time'] !== '0000-00-00 00:00:00') {
                $prevLoginTimeFromUserTable = $row['prev_login_time'];
            }
        }
    } catch (Exception $e) {
    }
}
if (is_user_logged_in()) {
    try {
        $stmtActiveSession = $pdo->prepare('SELECT `session_id`,`auth_token` FROM `' . $DB_PREFIX . 'active_sessions` WHERE `user_id` = ?');
        $stmtActiveSession->execute([$_SESSION['user']['id']]);
        $rowActiveSession = $stmtActiveSession->fetch();
        if (!$rowActiveSession) {
            $authToken = $cookieToken !== '' ? $cookieToken : generate_auth_token(32);
            $nowLogin = date('Y-m-d H:i:s');
            $stmtInsert = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'active_sessions` (`user_id`,`session_id`,`auth_token`,`created_at`) VALUES (?,?,?,?)');
            $stmtInsert->execute([$_SESSION['user']['id'], session_id(), $authToken, $nowLogin]);
            if ($cookieToken === '') {
                set_user_auth_cookie($authToken);
            }
        } else {
            $sessionOk = !empty($rowActiveSession['session_id']) && $rowActiveSession['session_id'] === session_id();
            $tokenOk = ($cookieToken !== '' && !empty($rowActiveSession['auth_token']) && $rowActiveSession['auth_token'] === $cookieToken);
            if (!$sessionOk && !$tokenOk) {
                $_SESSION['user'] = null;
                $_SESSION['login_kicked'] = 1;
            } else {
                if ($cookieToken === '' && !empty($rowActiveSession['auth_token'])) {
                    set_user_auth_cookie($rowActiveSession['auth_token']);
                } elseif ($cookieToken !== '' && empty($rowActiveSession['auth_token'])) {
                    $stmtFix = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'active_sessions` SET `auth_token` = ? WHERE `user_id` = ?');
                    $stmtFix->execute([$cookieToken, $_SESSION['user']['id']]);
                }
            }
        }
    } catch (Exception $e) {
    }
}
$error = '';
$success = '';
$kickedMessage = '';
$forcePage = null;
function app_log($module, $action, $detail)
{
    global $pdo, $DB_PREFIX;
    if (!is_user_logged_in()) {
        return;
    }
    $uid = $_SESSION['user']['id'];
    $uname = $_SESSION['user']['username'];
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
    if ($module === 'login' && $action === 'success' && $ip !== '') {
        $location = get_ip_location($ip);
    }
    try {
        $stmt = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'operation_logs` (`user_id`,`username`,`is_admin`,`module`,`action`,`detail`,`ip`,`device`,`browser`,`location`,`created_at`) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([$uid, $uname, 0, $module, $action, $detail, $ip, $device, $browser, $location, $now]);
        if ($module === 'login' && $action === 'success') {
            $stmtKeep = $pdo->prepare('SELECT `id` FROM `' . $DB_PREFIX . 'operation_logs` WHERE `user_id` = ? AND `is_admin` = 0 AND `module` = ? AND `action` = ? ORDER BY `created_at` DESC, `id` DESC LIMIT 10');
            $stmtKeep->execute([$uid, 'login', 'success']);
            $rowsKeep = $stmtKeep->fetchAll();
            if ($rowsKeep && count($rowsKeep) >= 10) {
                $idsKeep = [];
                foreach ($rowsKeep as $rk) {
                    $idsKeep[] = (int)$rk['id'];
                }
                $placeholders = implode(',', array_fill(0, count($idsKeep), '?'));
                $params = $idsKeep;
                array_unshift($params, $uid);
                $params[] = 'login';
                $params[] = 'success';
                $sqlDel = 'DELETE FROM `' . $DB_PREFIX . 'operation_logs` WHERE `user_id` = ? AND `is_admin` = 0 AND `module` = ? AND `action` = ? AND `id` NOT IN (' . $placeholders . ')';
                $stmtDel = $pdo->prepare($sqlDel);
                $stmtDel->execute($params);
            }
        }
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
/**
 * 从外部 API 同步用户信息（如用户名、职位、邮箱等）
 */
function sync_external_user_info($pdo, $DB_PREFIX, $userId, $apiKey, $externalId) {
    try {
        // 1. 获取登录配置
        $stmt = $pdo->prepare('SELECT `api_url`, `app_secret` FROM `' . $DB_PREFIX . 'login_options` WHERE `api_key` = ? AND `enabled` = 1');
        $stmt->execute([$apiKey]);
        $opt = $stmt->fetch();
        if (!$opt || empty($opt['api_url'])) return false;

        // 2. 准备请求 URL
        $url = $opt['api_url'];
        $sep = strpos($url, '?') !== false ? '&' : '?';
        // 假设外部系统支持 action=get_user_info 接口
        $query = http_build_query([
            'action' => 'get_user_info',
            'app_key' => $apiKey,
            'app_secret' => $opt['app_secret'] ?? '',
            'external_id' => $externalId
        ]);
        $url .= $sep . $query;

        // 3. 发起请求
        $ctx = stream_context_create(['http' => ['timeout' => 5]]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp === false) return false;

        $data = json_decode($resp, true);
        // 如果返回的数据中包含用户信息，则进行更新
        if (!$data || !is_array($data)) return false;

        $updates = [];
        $params = [];
        
        // 映射字段：外部字段 => 本地字段
        $fieldsMap = [
            'username' => 'username',
            'position' => 'position',
            'email' => 'email'
        ];

        foreach ($fieldsMap as $extKey => $localField) {
            if (isset($data[$extKey]) && $data[$extKey] !== '') {
                $updates[] = "`$localField` = ?";
                $params[] = $data[$extKey];
                
                // 如果是当前登录用户，同步更新 Session
                if (isset($_SESSION['user']) && $_SESSION['user']['id'] == $userId) {
                    $_SESSION['user'][$localField] = $data[$extKey];
                }
            }
        }

        if (empty($updates)) return true;

        $params[] = $userId;
        $sql = 'UPDATE `' . $DB_PREFIX . 'users` SET ' . implode(', ', $updates) . ' WHERE `id` = ?';
        $stmtUp = $pdo->prepare($sql);
        return $stmtUp->execute($params);
    } catch (Exception $e) {
        return false;
    }
}
function get_ip_location($ip)
{
    if ($ip === null || $ip === '') {
        return null;
    }
    $url = 'http://ip-api.com/json/' . urlencode($ip) . '?lang=zh-CN&fields=status,country,regionName,city';
    $ctx = stream_context_create(['http' => ['timeout' => 2]]);
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp === false) {
        return null;
    }
    $data = json_decode($resp, true);
    if (!is_array($data)) {
        return null;
    }
    if (isset($data['status']) && $data['status'] !== 'success') {
        return null;
    }
    if (!empty($data['regionName'])) {
        $name = $data['regionName'];
        if (function_exists('mb_strpos')) {
            if (mb_strpos($name, '省') === false && mb_strpos($name, '市') === false) {
                $name .= '省';
            }
        } else {
            if (strpos($name, '省') === false && strpos($name, '市') === false) {
                $name .= '省';
            }
        }
        return $name;
    }
    if (!empty($data['city'])) {
        return $data['city'];
    }
    if (!empty($data['country'])) {
        return $data['country'];
    }
    return null;
}
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    if (is_user_logged_in()) {
        try {
            $stmtLogout = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'active_sessions` WHERE `user_id` = ?');
            $stmtLogout->execute([$_SESSION['user']['id']]);
        } catch (Exception $e) {
        }
    }
    $_SESSION['user'] = null;
    clear_user_auth_cookie();
    header('Location: index.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_login'])) {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    if ($username === '' || $password === '') {
        $error = '请输入用户名和密码';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM `' . $DB_PREFIX . 'users` WHERE `username` = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if ($user && (int)$user['is_admin'] === 0 && verify_user_password($user, $password)) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['twofa_pending'] = null;
            $clientIpLogin = client_ip();
            $webDeviceId = get_or_set_web_device_id();
            $nowLogin = date('Y-m-d H:i:s');
            $twofaRow = null;
            try {
                $stmt2fa = $pdo->prepare('SELECT `enabled`,`mode`,`device_id`,`device_name`,`device_secret` FROM `' . $DB_PREFIX . 'user_2fa` WHERE `user_id` = ? LIMIT 1');
                $stmt2fa->execute([(int)$user['id']]);
                $twofaRow = $stmt2fa->fetch();
            } catch (Exception $e) {
                $twofaRow = null;
            }
            $twofaEnabled = $twofaRow && (int)$twofaRow['enabled'] === 1 && !empty($twofaRow['device_id']) && !empty($twofaRow['device_secret']);
            $twofaMode = $twofaRow && !empty($twofaRow['mode']) ? (string)$twofaRow['mode'] : 'every_login';
            $requireTwofa = false;
            if ($twofaEnabled) {
                if ($twofaMode === 'every_login') {
                    $requireTwofa = true;
                } else {
                    $deviceKnown = false;
                    try {
                        $stmtDev = $pdo->prepare('SELECT 1 FROM `' . $DB_PREFIX . 'trusted_devices` WHERE `user_id` = ? AND `web_device_id` = ? LIMIT 1');
                        $stmtDev->execute([(int)$user['id'], $webDeviceId]);
                        $deviceKnown = (bool)$stmtDev->fetch();
                    } catch (Exception $e) {
                        $deviceKnown = false;
                    }
                    $lastIp = isset($user['last_login_ip']) ? (string)$user['last_login_ip'] : '';
                    $ipKnown = ($clientIpLogin !== '' && $lastIp !== '' && $clientIpLogin === $lastIp);
                    $requireTwofa = (!$deviceKnown || !$ipKnown);
                }
            }
            if ($requireTwofa) {
                try {
                    $pollToken = generate_auth_token(16);
                    $challengeToken = generate_auth_token(16);
                    $expiresAt = date('Y-m-d H:i:s', time() + 300);
                    $stmtReq = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'twofactor_requests` (`type`,`user_id`,`poll_token`,`challenge_token`,`web_session_id`,`web_device_id`,`web_ip`,`status`,`created_at`,`expires_at`) VALUES (?,?,?,?,?,?,?,\'pending\',?,?)');
                    $stmtReq->execute(['login', (int)$user['id'], $pollToken, $challengeToken, session_id(), $webDeviceId, $clientIpLogin, $nowLogin, $expiresAt]);
                    $rid = (int)$pdo->lastInsertId();
                    $_SESSION['twofa_pending'] = [
                        'rid' => $rid,
                        'poll_token' => $pollToken,
                        'challenge_token' => $challengeToken,
                        'username' => $user['username'],
                        'expires_at' => $expiresAt
                    ];
                    $forcePage = 'login_2fa';
                } catch (Exception $e) {
                    $error = '二次认证初始化失败，请重试';
                }
            } else {
                $_SESSION['user'] = [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'email' => isset($user['email']) ? $user['email'] : null
                ];
                try {
                    $stmtLogin = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `prev_login_ip` = `last_login_ip`, `prev_login_time` = `last_login_time`, `last_login_ip` = ?, `last_login_time` = ? WHERE `id` = ?');
                    $stmtLogin->execute([$clientIpLogin, $nowLogin, $user['id']]);
                } catch (Exception $e) {
                }
                try {
                    $authToken = generate_auth_token(32);
                    set_user_auth_cookie($authToken);
                    $stmtActiveSession = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'active_sessions` (`user_id`,`session_id`,`auth_token`,`created_at`) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE `session_id` = VALUES(`session_id`), `auth_token` = VALUES(`auth_token`), `created_at` = VALUES(`created_at`)');
                    $stmtActiveSession->execute([$user['id'], session_id(), $authToken, $nowLogin]);
                } catch (Exception $e) {
                }
                try {
                    $stmtTrust = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'trusted_devices` (`user_id`,`web_device_id`,`first_seen_at`,`last_seen_at`,`last_ip`) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE `last_seen_at` = VALUES(`last_seen_at`), `last_ip` = VALUES(`last_ip`)');
                    $stmtTrust->execute([(int)$user['id'], $webDeviceId, $nowLogin, $nowLogin, $clientIpLogin]);
                } catch (Exception $e) {
                }
                app_log('login', 'success', '用户登录成功');
                $_SESSION['login_success'] = 1;
                header('Location: index.php');
                exit;
            }
        } elseif ($user && (int)$user['is_admin'] === 1 && verify_user_password($user, $password)) {
            $error = '管理员请通过 /admin 入口登录';
        } else {
            $error = '账号或密码错误';
        }
    }
}
$api = isset($_GET['api']) ? $_GET['api'] : null;
if ($api !== null) {
    header('Content-Type: application/json; charset=utf-8');
    if (!is_user_logged_in()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => '未登录']);
        exit;
    }
    $user = current_user();
    if ($api === 'announcements') {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $now = date('Y-m-d H:i:s');
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT `id`,`title`,`content_html`,`status`,`publish_time`,`expire_time`,`created_by_name`,`created_at`,`updated_at` FROM `' . $DB_PREFIX . 'announcements` WHERE `id` = ? AND `status` = 1 AND (`publish_time` IS NULL OR `publish_time` <= ?) AND (`expire_time` IS NULL OR `expire_time` > ?)');
            $stmt->execute([$id, $now, $now]);
            $row = $stmt->fetch();
            if ($row) {
                echo json_encode(['success' => true, 'data' => $row]);
            } else {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => '公告不存在或已失效']);
            }
        } else {
            $stmt = $pdo->prepare('SELECT `id`,`title`,`publish_time`,`expire_time`,`created_by_name` FROM `' . $DB_PREFIX . 'announcements` WHERE `status` = 1 AND (`publish_time` IS NULL OR `publish_time` <= ?) AND (`expire_time` IS NULL OR `expire_time` > ?) ORDER BY `publish_time` DESC, `id` DESC');
            $stmt->execute([$now, $now]);
            $rows = $stmt->fetchAll();
            echo json_encode(['success' => true, 'data' => $rows]);
        }
    } elseif ($api === 'calendar') {
        $start = isset($_GET['start']) ? $_GET['start'] : null;
        $end = isset($_GET['end']) ? $_GET['end'] : null;
        if ($start === null || $end === null) {
            $start = date('Y-m-01');
            $end = date('Y-m-t');
        }
        $stmt = $pdo->prepare('SELECT `id`,`user_id`,`title`,`start_time`,`end_time`,`location`,`description`,`visibility` FROM `' . $DB_PREFIX . 'calendar_events` WHERE (`user_id` = ? OR `visibility` = 1) AND `start_time` >= ? AND `start_time` <= ? ORDER BY `start_time` ASC');
        $stmt->execute([$user['id'], $start . ' 00:00:00', $end . ' 23:59:59']);
        $rows = $stmt->fetchAll();
        echo json_encode(['success' => true, 'data' => $rows]);
    } elseif ($api === 'projects') {
        $stmt = $pdo->prepare('SELECT `id`,`name`,`description`,`owner_id`,`owner_name`,`collaborators`,`start_date`,`end_date`,`status`,`created_at`,`updated_at` FROM `' . $DB_PREFIX . 'projects` WHERE `owner_id` = ? OR FIND_IN_SET(?, `collaborators`) ORDER BY `created_at` DESC');
        $stmt->execute([$user['id'], $user['username']]);
        $rows = $stmt->fetchAll();
        echo json_encode(['success' => true, 'data' => $rows]);
    } elseif ($api === 'notes') {
        $stmt = $pdo->prepare('SELECT `id`,`title`,`category`,`is_shared_all`,`shared_usernames`,`user_id`,`created_at`,`updated_at` FROM `' . $DB_PREFIX . 'notes` WHERE `user_id` = ? OR `is_shared_all` = 1 OR (`shared_usernames` IS NOT NULL AND `shared_usernames` <> \'\' AND (FIND_IN_SET(?, `shared_usernames`) OR FIND_IN_SET(?, `shared_usernames`))) ORDER BY `created_at` DESC');
        $stmt->execute([$user['id'], $user['username'], $user['username']]);
        $rows = $stmt->fetchAll();
        echo json_encode(['success' => true, 'data' => $rows]);
    } elseif ($api === 'cooperate') {
        $action = isset($_GET['action']) ? $_GET['action'] : (isset($_POST['action']) ? $_POST['action'] : '');
        if ($action === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => '缺少操作类型']);
            exit;
        }
        $now = date('Y-m-d H:i:s');
        if ($action === 'create_room_request') {
            $stmt = $pdo->prepare('SELECT `id`,`creator_name` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `status` = 1 LIMIT 1');
            $stmt->execute();
            $activeRoom = $stmt->fetch();
            if (!$activeRoom) {
                $roomCode = (string)rand(100000, 999999);
                $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `room_code` = ?');
                $stmt->execute([$roomCode]);
                $row = $stmt->fetch();
                if ($row && (int)$row['c'] > 0) {
                    $roomCode = (string)rand(100000, 999999);
                }
                $stmtIns = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'cooperate_rooms` (`room_code`,`creator_id`,`creator_name`,`status`,`created_at`,`last_creator_ping`,`last_keepalive_at`) VALUES (?,?,?,?,?,?,?)');
                $stmtIns->execute([$roomCode, $user['id'], $user['username'], 1, $now, $now, $now]);
                $roomId = (int)$pdo->lastInsertId();
                $stmtUser = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'cooperate_room_users` (`room_id`,`user_id`,`username`,`is_creator`,`last_seen_at`) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE `username` = VALUES(`username`), `is_creator` = VALUES(`is_creator`), `last_seen_at` = VALUES(`last_seen_at`)');
                $stmtUser->execute([$roomId, $user['id'], $user['username'], 1, $now]);
                echo json_encode(['success' => true, 'queued' => false, 'room_id' => $roomId, 'room_code' => $roomCode]);
            } else {
                $stmtQueue = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'cooperate_queue` (`user_id`,`username`,`status`,`created_at`) VALUES (?,?,0,?)');
                $stmtQueue->execute([$user['id'], $user['username'], $now]);
                $queueId = (int)$pdo->lastInsertId();
                $stmtPos = $pdo->prepare('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'cooperate_queue` WHERE `status` = 0 AND `id` < ?');
                $stmtPos->execute([$queueId]);
                $rowPos = $stmtPos->fetch();
                $ahead = $rowPos ? (int)$rowPos['c'] : 0;
                $currentCreator = $activeRoom && isset($activeRoom['creator_name']) ? $activeRoom['creator_name'] : null;
                echo json_encode(['success' => true, 'queued' => true, 'queue_id' => $queueId, 'ahead' => $ahead, 'current_creator' => $currentCreator]);
            }
        } elseif ($action === 'queue_status') {
            $queueId = isset($_GET['queue_id']) ? (int)$_GET['queue_id'] : 0;
            if ($queueId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '无效的队列ID']);
                exit;
            }
            $stmtQ = $pdo->prepare('SELECT `id`,`status`,`user_id` FROM `' . $DB_PREFIX . 'cooperate_queue` WHERE `id` = ?');
            $stmtQ->execute([$queueId]);
            $qRow = $stmtQ->fetch();
            if (!$qRow || (int)$qRow['user_id'] !== (int)$user['id']) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => '队列不存在']);
                exit;
            }
            if ((int)$qRow['status'] !== 0) {
                echo json_encode(['success' => true, 'finished' => true]);
                exit;
            }
            $stmtPos = $pdo->prepare('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'cooperate_queue` WHERE `status` = 0 AND `id` < ?');
            $stmtPos->execute([$queueId]);
            $rowPos = $stmtPos->fetch();
            $ahead = $rowPos ? (int)$rowPos['c'] : 0;
            $stmtActive = $pdo->prepare('SELECT `id`,`creator_name` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `status` = 1 LIMIT 1');
            $stmtActive->execute();
            $activeRoom = $stmtActive->fetch();
            $canCreate = !$activeRoom && $ahead === 0;
            $currentCreator = $activeRoom && isset($activeRoom['creator_name']) ? $activeRoom['creator_name'] : null;
            echo json_encode(['success' => true, 'finished' => false, 'ahead' => $ahead, 'can_create' => $canCreate, 'current_creator' => $currentCreator]);
        } elseif ($action === 'queue_stream') {
            $queueId = isset($_GET['queue_id']) ? (int)$_GET['queue_id'] : 0;
            if ($queueId <= 0) {
                header('Content-Type: text/event-stream');
                header('Cache-Control: no-cache');
                echo "data: " . json_encode(['success' => false, 'error' => '无效的队列ID']) . "\n\n";
                exit;
            }
            header('Content-Type: text/event-stream');
            header('Cache-Control: no-cache');
            header('Connection: keep-alive');
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
            @ini_set('zlib.output_compression', 0);
            @ini_set('output_buffering', 'off');
            @ini_set('implicit_flush', 1);
            ob_implicit_flush(true);
            $startTs = time();
            $lastPayload = '';
            while (true) {
                if (connection_aborted()) {
                    break;
                }
                if (time() - $startTs > 180) {
                    echo "event: end\n";
                    echo "data: " . json_encode(['success' => true, 'finished' => false]) . "\n\n";
                    break;
                }
                $stmtQ = $pdo->prepare('SELECT `id`,`status`,`user_id` FROM `' . $DB_PREFIX . 'cooperate_queue` WHERE `id` = ?');
                $stmtQ->execute([$queueId]);
                $qRow = $stmtQ->fetch();
                if (!$qRow || (int)$qRow['user_id'] !== (int)$user['id']) {
                    echo "data: " . json_encode(['success' => false, 'finished' => true]) . "\n\n";
                    break;
                }
                if ((int)$qRow['status'] !== 0) {
                    echo "data: " . json_encode(['success' => true, 'finished' => true]) . "\n\n";
                    break;
                }
                $stmtPos = $pdo->prepare('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'cooperate_queue` WHERE `status` = 0 AND `id` < ?');
                $stmtPos->execute([$queueId]);
                $rowPos = $stmtPos->fetch();
                $ahead = $rowPos ? (int)$rowPos['c'] : 0;
                $stmtActive = $pdo->prepare('SELECT `id`,`creator_name` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `status` = 1 LIMIT 1');
                $stmtActive->execute();
                $activeRoom = $stmtActive->fetch();
                $canCreate = !$activeRoom && $ahead === 0;
                $currentCreator = $activeRoom && isset($activeRoom['creator_name']) ? $activeRoom['creator_name'] : null;
                $payload = json_encode(['success' => true, 'finished' => false, 'ahead' => $ahead, 'can_create' => $canCreate, 'current_creator' => $currentCreator]);
                if ($payload !== $lastPayload) {
                    echo "data: " . $payload . "\n\n";
                    $lastPayload = $payload;
                }
                usleep(300000);
            }
            exit;
        } elseif ($action === 'start_room_from_queue') {
            $queueId = isset($_POST['queue_id']) ? (int)$_POST['queue_id'] : 0;
            if ($queueId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '无效的队列ID']);
                exit;
            }
            $stmtQ = $pdo->prepare('SELECT `id`,`status`,`user_id`,`username` FROM `' . $DB_PREFIX . 'cooperate_queue` WHERE `id` = ? FOR UPDATE');
            $pdo->beginTransaction();
            try {
                $stmtQ->execute([$queueId]);
                $qRow = $stmtQ->fetch();
                if (!$qRow || (int)$qRow['user_id'] !== (int)$user['id'] || (int)$qRow['status'] !== 0) {
                    $pdo->rollBack();
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => '队列状态异常']);
                    exit;
                }
                $stmtActive = $pdo->prepare('SELECT `id` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `status` = 1 LIMIT 1');
                $stmtActive->execute();
                $activeRoom = $stmtActive->fetch();
                if ($activeRoom) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'error' => '已有房间正在使用']);
                    exit;
                }
                $roomCode = (string)rand(100000, 999999);
                $stmtRoom = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'cooperate_rooms` (`room_code`,`creator_id`,`creator_name`,`status`,`created_at`,`last_creator_ping`,`last_keepalive_at`) VALUES (?,?,?,?,?,?,?)');
                $stmtRoom->execute([$roomCode, $user['id'], $user['username'], 1, $now, $now, $now]);
                $roomId = (int)$pdo->lastInsertId();
                $stmtUser = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'cooperate_room_users` (`room_id`,`user_id`,`username`,`is_creator`,`last_seen_at`) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE `username` = VALUES(`username`), `is_creator` = VALUES(`is_creator`), `last_seen_at` = VALUES(`last_seen_at`)');
                $stmtUser->execute([$roomId, $user['id'], $user['username'], 1, $now]);
                $stmtUpQ = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'cooperate_queue` SET `status` = 1 WHERE `id` = ?');
                $stmtUpQ->execute([$queueId]);
                $pdo->commit();
                echo json_encode(['success' => true, 'room_id' => $roomId, 'room_code' => $roomCode]);
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => '创建房间失败']);
            }
        } elseif ($action === 'cancel_queue') {
            $queueId = isset($_POST['queue_id']) ? (int)$_POST['queue_id'] : 0;
            if ($queueId > 0) {
                $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'cooperate_queue` SET `status` = 2 WHERE `id` = ? AND `user_id` = ?');
                $stmt->execute([$queueId, $user['id']]);
            }
            echo json_encode(['success' => true]);
        } elseif ($action === 'join_room') {
            $roomCode = isset($_POST['room_code']) ? trim($_POST['room_code']) : '';
            if ($roomCode === '') {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '请输入房间号']);
                exit;
            }
            $stmt = $pdo->prepare('SELECT `id`,`status`,`creator_id`,`creator_name` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `room_code` = ? LIMIT 1');
            $stmt->execute([$roomCode]);
            $room = $stmt->fetch();
            if (!$room || (int)$room['status'] !== 1) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => '房间不存在或已关闭']);
                exit;
            }
            $stmtUser = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'cooperate_room_users` (`room_id`,`user_id`,`username`,`is_creator`,`last_seen_at`) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE `username` = VALUES(`username`), `last_seen_at` = VALUES(`last_seen_at`)');
            $stmtUser->execute([$room['id'], $user['id'], $user['username'], (int)$room['creator_id'] === (int)$user['id'] ? 1 : 0, $now]);
            echo json_encode(['success' => true, 'room_id' => (int)$room['id'], 'room_code' => $roomCode, 'creator_name' => $room['creator_name']]);
        } elseif ($action === 'ping') {
            $roomId = isset($_POST['room_id']) ? (int)$_POST['room_id'] : 0;
            if ($roomId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '无效的房间']);
                exit;
            }
            $stmtRoom = $pdo->prepare('SELECT `id`,`creator_id`,`room_code`,`status`,`created_at`,`last_creator_ping`,`last_keepalive_at` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `id` = ?');
            $stmtRoom->execute([$roomId]);
            $room = $stmtRoom->fetch();
            if (!$room) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => '房间不存在']);
                exit;
            }
            if ((int)$room['status'] !== 1) {
                echo json_encode(['success' => true, 'closed' => true]);
                exit;
            }
            $stmtUser = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'cooperate_room_users` (`room_id`,`user_id`,`username`,`is_creator`,`last_seen_at`) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE `username` = VALUES(`username`), `is_creator` = VALUES(`is_creator`), `last_seen_at` = VALUES(`last_seen_at`)');
            $stmtUser->execute([$roomId, $user['id'], $user['username'], (int)$room['creator_id'] === (int)$user['id'] ? 1 : 0, $now]);
            if ((int)$room['creator_id'] === (int)$user['id']) {
                $stmtUp = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'cooperate_rooms` SET `last_creator_ping` = ? WHERE `id` = ?');
                $stmtUp->execute([$now, $roomId]);
            }
            $stmtClean = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'cooperate_room_users` WHERE `room_id` = ? AND `last_seen_at` < ?');
            $threshold = date('Y-m-d H:i:s', time() - 30);
            $stmtClean->execute([$roomId, $threshold]);
            $stmtUsers = $pdo->prepare('SELECT `user_id`,`username`,`is_creator` FROM `' . $DB_PREFIX . 'cooperate_room_users` WHERE `room_id` = ? ORDER BY `id` ASC');
            $stmtUsers->execute([$roomId]);
            $usersInRoom = $stmtUsers->fetchAll();
            $stmtCount = $pdo->prepare('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'cooperate_room_users` WHERE `room_id` = ?');
            $stmtCount->execute([$roomId]);
            $rowCount = $stmtCount->fetch();
            $count = $rowCount ? (int)$rowCount['c'] : 0;
            $closedByTimeout = false;
            if ($room['last_creator_ping'] !== null && strtotime($room['last_creator_ping']) < time() - 300) {
                $stmtClose = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'cooperate_rooms` SET `status` = 2, `closed_at` = ? WHERE `id` = ? AND `status` = 1');
                $stmtClose->execute([$now, $roomId]);
                $closedByTimeout = true;
            }
            echo json_encode(['success' => true, 'closed' => $closedByTimeout, 'room_code' => $room['room_code'], 'count' => $count, 'users' => $usersInRoom, 'created_at' => $room['created_at']]);
        } elseif ($action === 'send_message') {
            $roomId = isset($_POST['room_id']) ? (int)$_POST['room_id'] : 0;
            $content = isset($_POST['content']) ? trim($_POST['content']) : '';
            if ($roomId <= 0 || $content === '') {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '内容不能为空']);
                exit;
            }
            $stmtRoom = $pdo->prepare('SELECT `id`,`status` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `id` = ?');
            $stmtRoom->execute([$roomId]);
            $room = $stmtRoom->fetch();
            if (!$room || (int)$room['status'] !== 1) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => '房间不存在或已关闭']);
                exit;
            }
            $stmtIn = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'cooperate_messages` (`room_id`,`user_id`,`username`,`content`,`created_at`) VALUES (?,?,?,?,?)');
            $stmtIn->execute([$roomId, $user['id'], $user['username'], $content, $now]);
            echo json_encode(['success' => true]);
        } elseif ($action === 'messages') {
            $roomId = isset($_GET['room_id']) ? (int)$_GET['room_id'] : 0;
            $sinceId = isset($_GET['since_id']) ? (int)$_GET['since_id'] : 0;
            if ($roomId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '无效的房间']);
                exit;
            }
            $sql = 'SELECT `id`,`user_id`,`username`,`content`,`created_at` FROM `' . $DB_PREFIX . 'cooperate_messages` WHERE `room_id` = ?';
            $params = [$roomId];
            if ($sinceId > 0) {
                $sql .= ' AND `id` > ?';
                $params[] = $sinceId;
            }
            $sql .= ' ORDER BY `id` ASC LIMIT 100';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            echo json_encode(['success' => true, 'data' => $rows]);
        } elseif ($action === 'keepalive') {
            $roomId = isset($_POST['room_id']) ? (int)$_POST['room_id'] : 0;
            if ($roomId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '无效的房间']);
                exit;
            }
            $stmtRoom = $pdo->prepare('SELECT `id`,`creator_id`,`status` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `id` = ?');
            $stmtRoom->execute([$roomId]);
            $room = $stmtRoom->fetch();
            if (!$room || (int)$room['status'] !== 1 || (int)$room['creator_id'] !== (int)$user['id']) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => '无权执行此操作']);
                exit;
            }
            $stmtUp = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'cooperate_rooms` SET `last_keepalive_at` = ? WHERE `id` = ?');
            $stmtUp->execute([$now, $roomId]);
            echo json_encode(['success' => true]);
        } elseif ($action === 'end_room') {
            $roomId = isset($_POST['room_id']) ? (int)$_POST['room_id'] : 0;
            if ($roomId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '无效的房间']);
                exit;
            }
            $stmtRoom = $pdo->prepare('SELECT `id`,`creator_id`,`status` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `id` = ?');
            $stmtRoom->execute([$roomId]);
            $room = $stmtRoom->fetch();
            if (!$room || (int)$room['creator_id'] !== (int)$user['id']) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => '无权结束房间']);
                exit;
            }
            $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'cooperate_rooms` SET `status` = 2, `closed_at` = ? WHERE `id` = ?');
            $stmt->execute([$now, $roomId]);
            $stmtDelUsers = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'cooperate_room_users` WHERE `room_id` = ?');
            $stmtDelUsers->execute([$roomId]);
            $stmtDelMsg = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'cooperate_messages` WHERE `room_id` = ?');
            $stmtDelMsg->execute([$roomId]);
            echo json_encode(['success' => true]);
        } elseif ($action === 'invite_friends') {
            $roomId = isset($_POST['room_id']) ? (int)$_POST['room_id'] : 0;
            $idsRaw = isset($_POST['invitee_ids']) ? trim($_POST['invitee_ids']) : '';
            if ($roomId <= 0 || $idsRaw === '') {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '参数错误']);
                exit;
            }
            $stmtRoom = $pdo->prepare('SELECT `id`,`room_code`,`status` FROM `' . $DB_PREFIX . 'cooperate_rooms` WHERE `id` = ?');
            $stmtRoom->execute([$roomId]);
            $room = $stmtRoom->fetch();
            if (!$room || (int)$room['status'] !== 1) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => '房间不存在或已关闭']);
                exit;
            }
            $stmtInRoom = $pdo->prepare('SELECT `id` FROM `' . $DB_PREFIX . 'cooperate_room_users` WHERE `room_id` = ? AND `user_id` = ?');
            $stmtInRoom->execute([$roomId, $user['id']]);
            $rowInRoom = $stmtInRoom->fetch();
            if (!$rowInRoom) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => '无权邀请']);
                exit;
            }
            $parts = explode(',', $idsRaw);
            $ids = [];
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p === '') {
                    continue;
                }
                $v = (int)$p;
                if ($v > 0 && $v !== (int)$user['id']) {
                    $ids[$v] = true;
                }
            }
            if (!$ids) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '无效的邀请对象']);
                exit;
            }
            $idList = array_keys($ids);
            $placeholders = implode(',', array_fill(0, count($idList), '?'));
            $stmtUsers = $pdo->prepare('SELECT `id`,`username` FROM `' . $DB_PREFIX . 'users` WHERE `id` IN (' . $placeholders . ')');
            $stmtUsers->execute($idList);
            $targetUsers = $stmtUsers->fetchAll();
            if (!$targetUsers) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '无效的邀请对象']);
                exit;
            }
            $stmtIns = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'cooperate_invitations` (`room_id`,`room_code`,`inviter_id`,`inviter_name`,`invitee_id`,`invitee_name`,`status`,`is_read`,`created_at`) VALUES (?,?,?,?,?,?,0,0,?) ON DUPLICATE KEY UPDATE `inviter_id` = VALUES(`inviter_id`), `inviter_name` = VALUES(`inviter_name`), `is_read` = 0, `created_at` = VALUES(`created_at`)');
            foreach ($targetUsers as $tu) {
                $inviteeId = (int)$tu['id'];
                $inviteeName = $tu['username'];
                $stmtIns->execute([$room['id'], $room['room_code'], $user['id'], $user['username'], $inviteeId, $inviteeName, $now]);
            }
            echo json_encode(['success' => true]);
        } elseif ($action === 'list_invitations') {
            $stmtInv = $pdo->prepare('SELECT i.`id`,i.`room_id`,i.`room_code`,i.`inviter_id`,i.`inviter_name`,i.`invitee_id`,i.`invitee_name`,i.`status`,i.`is_read`,i.`created_at`,r.`status` AS room_status FROM `' . $DB_PREFIX . 'cooperate_invitations` AS i LEFT JOIN `' . $DB_PREFIX . 'cooperate_rooms` AS r ON i.`room_id` = r.`id` WHERE i.`invitee_id` = ? AND i.`status` = 0 ORDER BY i.`created_at` DESC, i.`id` DESC LIMIT 20');
            $stmtInv->execute([$user['id']]);
            $rows = $stmtInv->fetchAll();
            echo json_encode(['success' => true, 'data' => $rows]);
        } elseif ($action === 'respond_invitation') {
            $invId = isset($_POST['invitation_id']) ? (int)$_POST['invitation_id'] : 0;
            $decision = isset($_POST['decision']) ? trim($_POST['decision']) : '';
            if ($invId <= 0 || ($decision !== 'accept' && $decision !== 'decline')) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '参数错误']);
                exit;
            }
            $stmtInv = $pdo->prepare('SELECT `id`,`invitee_id`,`status` FROM `' . $DB_PREFIX . 'cooperate_invitations` WHERE `id` = ?');
            $stmtInv->execute([$invId]);
            $inv = $stmtInv->fetch();
            if (!$inv || (int)$inv['invitee_id'] !== (int)$user['id']) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => '邀请不存在']);
                exit;
            }
            if ((int)$inv['status'] !== 0) {
                echo json_encode(['success' => true]);
                exit;
            }
            $newStatus = $decision === 'accept' ? 1 : 2;
            $stmtUpInv = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'cooperate_invitations` SET `status` = ?, `is_read` = 1, `responded_at` = ? WHERE `id` = ? AND `invitee_id` = ?');
            $stmtUpInv->execute([$newStatus, $now, $invId, $user['id']]);
            echo json_encode(['success' => true]);
        } elseif ($action === 'mark_invitation_read') {
            $invId = isset($_POST['invitation_id']) ? (int)$_POST['invitation_id'] : 0;
            if ($invId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => '参数错误']);
                exit;
            }
            $stmtInv = $pdo->prepare('SELECT `id`,`invitee_id` FROM `' . $DB_PREFIX . 'cooperate_invitations` WHERE `id` = ?');
            $stmtInv->execute([$invId]);
            $inv = $stmtInv->fetch();
            if (!$inv || (int)$inv['invitee_id'] !== (int)$user['id']) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => '邀请不存在']);
                exit;
            }
            $stmtUp = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'cooperate_invitations` SET `is_read` = 1 WHERE `id` = ? AND `invitee_id` = ?');
            $stmtUp->execute([$invId, $user['id']]);
            echo json_encode(['success' => true]);
        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => '未知操作']);
        }
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => '未知接口']);
    }
    exit;
}
if (isset($_GET['action']) && $_GET['action'] === 'api_login_start') {
    $apiKey = isset($_GET['api_key']) ? trim($_GET['api_key']) : '';
    if ($apiKey !== '') {
        $stmt = $pdo->prepare('SELECT `auth_url`,`api_url`,`app_secret` FROM `' . $DB_PREFIX . 'login_options` WHERE `api_key` = ? AND `enabled` = 1');
        $stmt->execute([$apiKey]);
        $opt = $stmt->fetch();
        $targetUrl = !empty($opt['auth_url']) ? $opt['auth_url'] : $opt['api_url'];
        if ($opt && $targetUrl !== '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $baseUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['PHP_SELF'];
            $returnUrl = $baseUrl . '?action=api_login_callback&api_key=' . urlencode($apiKey);
            $sep = strpos($targetUrl, '?') !== false ? '&' : '?';
            $redirectUrl = $targetUrl . $sep . 'return_url=' . urlencode($returnUrl) . '&app_key=' . urlencode($apiKey);
            if (!empty($opt['app_secret'])) {
                $redirectUrl .= '&app_secret=' . urlencode($opt['app_secret']);
            }
            header('Location: ' . $redirectUrl);
            exit;
        }
    }
    $error = '登录方式无效';
    $forcePage = 'login';
}
if (isset($_GET['action']) && $_GET['action'] === 'api_login_callback') {
    $apiKey = isset($_GET['api_key']) ? trim($_GET['api_key']) : '';
    $externalId = isset($_GET['external_id']) ? trim($_GET['external_id']) : '';
    if ($apiKey === '' || $externalId === '') {
        $error = '登录失败：缺少授权信息';
        $forcePage = 'login';
    } else {
        $stmt = $pdo->prepare('SELECT b.`user_id`,u.`username`,u.`email` FROM `' . $DB_PREFIX . 'user_login_bindings` AS b INNER JOIN `' . $DB_PREFIX . 'users` AS u ON b.`user_id` = u.`id` WHERE b.`api_key` = ? AND b.`external_id` = ? LIMIT 1');
        $stmt->execute([$apiKey, $externalId]);
        $row = $stmt->fetch();
        if ($row) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['user'] = [
                'id' => $row['user_id'],
                'username' => $row['username'],
                'email' => $row['email']
            ];
            $clientIpLogin = '';
            if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                $partsIpLogin = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
                $clientIpLogin = trim($partsIpLogin[0]);
            } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
                $clientIpLogin = $_SERVER['REMOTE_ADDR'];
            }
            $nowLogin = date('Y-m-d H:i:s');
            try {
                $stmtLogin = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `prev_login_ip` = `last_login_ip`, `prev_login_time` = `last_login_time`, `last_login_ip` = ?, `last_login_time` = ? WHERE `id` = ?');
                $stmtLogin->execute([$clientIpLogin, $nowLogin, $row['user_id']]);
            } catch (Exception $e) {
            }
            try {
                $authToken = generate_auth_token(32);
                set_user_auth_cookie($authToken);
                $stmtActiveSession = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'active_sessions` (`user_id`,`session_id`,`auth_token`,`created_at`) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE `session_id` = VALUES(`session_id`), `auth_token` = VALUES(`auth_token`), `created_at` = VALUES(`created_at`)');
                $stmtActiveSession->execute([$row['user_id'], session_id(), $authToken, $nowLogin]);
            } catch (Exception $e) {
            }
            app_log('login', 'success', '用户登录成功');
            $_SESSION['login_success'] = 1;
            header('Location: index.php');
            exit;
        } else {
            $error = '该登录方式未绑定本网站账号';
            $forcePage = 'login';
        }
    }
}
if (isset($_GET['action']) && $_GET['action'] === 'bind_start') {
    require_user_login();
    $apiKey = isset($_GET['api_key']) ? trim($_GET['api_key']) : '';
    if ($apiKey !== '') {
        $stmt = $pdo->prepare('SELECT `auth_url`,`api_url`,`app_secret` FROM `' . $DB_PREFIX . 'login_options` WHERE `api_key` = ? AND `enabled` = 1');
        $stmt->execute([$apiKey]);
        $opt = $stmt->fetch();
        $targetUrl = !empty($opt['auth_url']) ? $opt['auth_url'] : $opt['api_url'];
        if ($opt && $targetUrl !== '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $baseUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['PHP_SELF'];
            $returnUrl = $baseUrl . '?action=bind_callback&api_key=' . urlencode($apiKey);
            $sep = strpos($targetUrl, '?') !== false ? '&' : '?';
            $redirectUrl = $targetUrl . $sep . 'return_url=' . urlencode($returnUrl) . '&app_key=' . urlencode($apiKey);
            if (!empty($opt['app_secret'])) {
                $redirectUrl .= '&app_secret=' . urlencode($opt['app_secret']);
            }
            header('Location: ' . $redirectUrl);
            exit;
        }
    }
    $error = '绑定方式无效';
    $forcePage = 'profile';
}
if (isset($_GET['action']) && $_GET['action'] === 'bind_callback') {
    require_user_login();
    $apiKey = isset($_GET['api_key']) ? trim($_GET['api_key']) : '';
    $externalId = isset($_GET['external_id']) ? trim($_GET['external_id']) : '';
    if ($apiKey === '' || $externalId === '') {
        $error = '绑定失败：缺少授权信息';
    } else {
        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare('REPLACE INTO `' . $DB_PREFIX . 'user_login_bindings` (`user_id`,`api_key`,`external_id`,`bound_at`) VALUES (?,?,?,?)');
        $stmt->execute([$_SESSION['user']['id'], $apiKey, $externalId, $now]);
        
        // 立即同步外部用户信息
        sync_external_user_info($pdo, $DB_PREFIX, $_SESSION['user']['id'], $apiKey, $externalId);
        
        $_SESSION['bind_success'] = 1;
        header('Location: index.php?page=profile');
        exit;
    }
    $forcePage = 'profile';
}
$bindSuccessFlag = false;
if (is_user_logged_in() && isset($_SESSION['bind_success']) && $_SESSION['bind_success']) {
    $bindSuccessFlag = true;
    $_SESSION['bind_success'] = 0;
}
$page = isset($_GET['page']) ? $_GET['page'] : 'home';
if ($forcePage !== null) {
    $page = $forcePage;
}
if (!is_user_logged_in()) {
    $hasTwofaPending = isset($_SESSION['twofa_pending']) && is_array($_SESSION['twofa_pending']) && !empty($_SESSION['twofa_pending']['rid']) && !empty($_SESSION['twofa_pending']['poll_token']) && !empty($_SESSION['twofa_pending']['challenge_token']);
    $page = $hasTwofaPending ? 'login_2fa' : 'login';
}
if (!is_user_logged_in() && isset($_SESSION['login_kicked']) && $_SESSION['login_kicked']) {
    $kickedMessage = '账号在其他设备登录，你已下线';
    $_SESSION['login_kicked'] = 0;
}
 $loginSuccessFlag = false;
 if (is_user_logged_in() && isset($_SESSION['login_success']) && $_SESSION['login_success']) {
     $loginSuccessFlag = true;
     $_SESSION['login_success'] = 0;
 }
if (is_user_logged_in() && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['user_login'])) {
    if (isset($_POST['op']) && $_POST['op'] === 'create_log') {
        $content = isset($_POST['content']) ? trim($_POST['content']) : '';
        if ($content === '') {
            $error = '请填写工作日志内容';
            $page = 'logs';
        } else {
            $user = current_user();
            try {
                $stmtCheck = $pdo->prepare('SELECT `id` FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
                $stmtCheck->execute([$user['id']]);
                $rowCheck = $stmtCheck->fetch();
                if (!$rowCheck) {
                    $_SESSION['user'] = null;
                    $error = '当前账号已失效，请重新登录后再发布工作日志';
                    $page = 'login';
                } else {
                    $now = date('Y-m-d H:i:s');
                    $stmt = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'logs` (`user_id`,`username`,`content_markdown`,`created_at`) VALUES (?,?,?,?)');
                    $stmt->execute([$user['id'], $user['username'], $content, $now]);
                    $success = '工作日志发布成功';
                    $page = 'logs';
                }
            } catch (Exception $e) {
                if ($error === '') {
                    $error = '发布工作日志失败';
                    $page = 'logs';
                }
            }
        }
    } elseif (isset($_POST['op']) && $_POST['op'] === 'change_username') {
        $newUsername = isset($_POST['new_username']) ? trim($_POST['new_username']) : '';
        if ($newUsername === '') {
            $error = '用户名不能为空';
            $page = 'profile';
        } else {
            $user = current_user();
            $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'users` WHERE `username` = ? AND `id` <> ?');
            $stmt->execute([$newUsername, $user['id']]);
            $row = $stmt->fetch();
            if ($row && (int)$row['c'] > 0) {
                $error = '该用户名已被占用';
            } else {
                $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `username` = ? WHERE `id` = ?');
                $stmt->execute([$newUsername, $user['id']]);
                $_SESSION['user']['username'] = $newUsername;
                $success = '用户名修改成功';
            }
            $page = 'profile';
        }
    } elseif (isset($_POST['op']) && $_POST['op'] === 'change_password') {
        $oldPassword = isset($_POST['old_password']) ? $_POST['old_password'] : '';
        $newPassword = isset($_POST['new_password']) ? $_POST['new_password'] : '';
        if ($oldPassword === '' || $newPassword === '') {
            $error = '请填写原密码和新密码';
        } else {
            $user = current_user();
            $stmt = $pdo->prepare('SELECT `password_hash` FROM `' . $DB_PREFIX . 'users` WHERE `id` = ?');
            $stmt->execute([$user['id']]);
            $row = $stmt->fetch();
            if ($row && password_verify($oldPassword, $row['password_hash'])) {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'users` SET `password_hash` = ? WHERE `id` = ?');
                $stmt->execute([$hash, $user['id']]);
                $success = '密码修改成功';
            } else {
                $error = '原密码不正确';
            }
        }
        $page = 'profile';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'twofactor_save') {
        $user = current_user();
        $enabled = isset($_POST['twofa_enabled']) && $_POST['twofa_enabled'] === '1' ? 1 : 0;
        $mode = isset($_POST['twofa_mode']) && $_POST['twofa_mode'] === 'new_device_or_ip' ? 'new_device_or_ip' : 'every_login';
        $now = date('Y-m-d H:i:s');
        try {
            $stmtUp = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'user_2fa` (`user_id`,`enabled`,`mode`,`updated_at`) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE `enabled` = VALUES(`enabled`), `mode` = VALUES(`mode`), `updated_at` = VALUES(`updated_at`)');
            $stmtUp->execute([(int)$user['id'], $enabled, $mode, $now]);
            if ($enabled === 1) {
                $stmtGet = $pdo->prepare('SELECT `device_id`,`device_secret` FROM `' . $DB_PREFIX . 'user_2fa` WHERE `user_id` = ? LIMIT 1');
                $stmtGet->execute([(int)$user['id']]);
                $r = $stmtGet->fetch();
                $hasDevice = $r && !empty($r['device_id']) && !empty($r['device_secret']);
                if (!$hasDevice) {
                    $pollToken = generate_auth_token(16);
                    $challengeToken = generate_auth_token(16);
                    $expiresAt = date('Y-m-d H:i:s', time() + 600);
                    $webDeviceId = get_or_set_web_device_id();
                    $webIp = client_ip();
                    $stmtReq = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'twofactor_requests` (`type`,`user_id`,`poll_token`,`challenge_token`,`web_session_id`,`web_device_id`,`web_ip`,`status`,`created_at`,`expires_at`) VALUES (?,?,?,?,?,?,?,\'pending\',?,?)');
                    $stmtReq->execute(['bind', (int)$user['id'], $pollToken, $challengeToken, session_id(), $webDeviceId, $webIp, $now, $expiresAt]);
                    $rid = (int)$pdo->lastInsertId();
                    $_SESSION['twofa_bind'] = [
                        'rid' => $rid,
                        'poll_token' => $pollToken,
                        'challenge_token' => $challengeToken,
                        'expires_at' => $expiresAt
                    ];
                    $success = '请使用手机扫码绑定认证设备';
                } else {
                    $success = '二次认证设置已保存';
                }
            } else {
                $_SESSION['twofa_bind'] = null;
                $success = '二次认证已关闭';
            }
        } catch (Exception $e) {
            $error = '二次认证设置保存失败';
        }
        $page = 'profile';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'twofactor_rebind') {
        $user = current_user();
        $now = date('Y-m-d H:i:s');
        try {
            $stmtEnable = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'user_2fa` (`user_id`,`enabled`,`mode`,`updated_at`) VALUES (?,1,\'every_login\',?) ON DUPLICATE KEY UPDATE `enabled` = 1, `updated_at` = VALUES(`updated_at`)');
            $stmtEnable->execute([(int)$user['id'], $now]);
            $pollToken = generate_auth_token(16);
            $challengeToken = generate_auth_token(16);
            $expiresAt = date('Y-m-d H:i:s', time() + 600);
            $webDeviceId = get_or_set_web_device_id();
            $webIp = client_ip();
            $stmtReq = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'twofactor_requests` (`type`,`user_id`,`poll_token`,`challenge_token`,`web_session_id`,`web_device_id`,`web_ip`,`status`,`created_at`,`expires_at`) VALUES (?,?,?,?,?,?,?,\'pending\',?,?)');
            $stmtReq->execute(['bind', (int)$user['id'], $pollToken, $challengeToken, session_id(), $webDeviceId, $webIp, $now, $expiresAt]);
            $rid = (int)$pdo->lastInsertId();
            $_SESSION['twofa_bind'] = [
                'rid' => $rid,
                'poll_token' => $pollToken,
                'challenge_token' => $challengeToken,
                'expires_at' => $expiresAt
            ];
            $success = '请使用手机重新扫码绑定认证设备';
        } catch (Exception $e) {
            $error = '发起更换设备失败';
        }
        $page = 'profile';
    } elseif (isset($_POST['op']) && $_POST['op'] === 'clear_notices') {
        $user = current_user();
        try {
            $nowClear = date('Y-m-d H:i:s');
            $stmtClear = $pdo->prepare('INSERT IGNORE INTO `' . $DB_PREFIX . 'announcement_reads` (`user_id`,`announcement_id`,`read_at`) SELECT ?,a.`id`,? FROM `' . $DB_PREFIX . 'announcements` AS a WHERE a.`status` = 1 AND (a.`publish_time` IS NULL OR a.`publish_time` <= ?) AND (a.`expire_time` IS NULL OR a.`expire_time` > ?)');
            $stmtClear->execute([$user['id'], $nowClear, $nowClear, $nowClear]);
            $success = '已清空通知';
        } catch (Exception $e) {
        }
    }
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>Geek Creative 工作室政务平台 工作日志系统</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if (is_user_logged_in()): ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/font-awesome@4.7.0/css/font-awesome.min.css">
    <?php endif; ?>
    <?php if (is_user_logged_in() && ($page === 'logs' || $page === 'app_notes')): ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/easymde/dist/easymde.min.css">
    <?php endif; ?>
    <style>
        body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;background:#f5f7fb;color:#111827}
        a{text-decoration:none;color:inherit}
        .login-page{display:flex;align-items:center;justify-content:center;height:100vh;background:url('https://pic1.imgdb.cn/item/696b270955fa3078186f06e7.jpg') center center/cover no-repeat fixed;opacity:0;animation:loginFadeIn .45s ease-out forwards}
        .login-box{width:360px;max-width:92%;background:#ffffff;border-radius:14px;box-shadow:0 18px 45px rgba(15,23,42,.08);padding:26px 24px;border:1px solid #e5e7eb;position:relative;opacity:0;transform:translateY(10px);transition:transform .16s ease,box-shadow .16s ease,opacity .16s ease}
        .login-box-enter{opacity:1;transform:translateY(0)}
        .login-box.login-box-loading::after{content:'';position:absolute;left:0;top:0;right:0;bottom:0;background:rgba(255,255,255,.7);display:flex;align-items:center;justify-content:center}
        .login-title{text-align:center;font-size:19px;margin-bottom:18px;color:#111827;font-weight:600}
        .login-alt{margin-top:14px;border-top:1px dashed #e5e7eb;padding-top:12px}
        .login-alt-title{font-size:12px;color:#6b7280;margin-bottom:8px;text-align:center}
        .login-alt-list{display:flex;flex-wrap:wrap;gap:8px;justify-content:center}
        .login-alt-item{display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border:1px solid #e5e7eb;border-radius:999px;background:#ffffff;font-size:12px;color:#111827}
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
        .sidebar{width:64px;background:rgba(255,255,255,0.85);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);color:#111827;display:flex;flex-direction:column;border-right:1px solid rgba(229,231,235,0.6);transition:all .3s cubic-bezier(0.4, 0, 0.2, 1);overflow:hidden;position:relative;z-index:20;box-shadow:4px 0 24px rgba(0,0,0,0.02);}
        .sidebar:hover{width:260px;box-shadow:4px 0 32px rgba(0,0,0,0.08);}
        .sidebar-header{padding:20px;font-size:14px;border-bottom:1px solid rgba(229,231,235,0.6);font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#4b5563;white-space:nowrap;overflow:hidden;opacity:0;transition:opacity .2s;}
        .sidebar:hover .sidebar-header{opacity:1;}
        .sidebar-menu{padding:10px 0;}
        .sidebar-menu a{display:flex;align-items:center;padding:10px 16px;font-size:14px;color:#4b5563;transition:all .2s ease;position:relative;border-radius:6px;margin:4px 12px;justify-content:center;white-space:nowrap;overflow:hidden;}
        .sidebar:hover .sidebar-menu a{justify-content:flex-start;padding-left:16px;}
        .sidebar .menu-text{display:inline-block;max-width:0;overflow:hidden;opacity:0;margin-left:0;white-space:nowrap;transition:all .3s ease;}
        .sidebar:hover .menu-text{max-width:150px;opacity:1;margin-left:12px;}
        .sidebar-menu a:hover{background:rgba(243,244,246,0.8);color:#111827;}
        .sidebar-menu a.active{background:rgba(255,255,255,0.9);color:#2563eb;box-shadow:0 2px 10px rgba(37,99,235,0.1);}
        .sidebar-menu a::before{content:'';position:absolute;left:0;top:8px;bottom:8px;width:3px;border-radius:0 4px 4px 0;background:transparent;transition:background .2s;}
        .sidebar-menu a.active::before{background:#2563eb;}
        .sidebar-footer{margin-top:auto;padding:16px;font-size:12px;color:#9ca3af;border-top:1px solid rgba(229,231,235,0.6);white-space:nowrap;overflow:hidden;opacity:0.6;transition:opacity .2s;}
        .sidebar:hover .sidebar-footer{opacity:1;}
        .main{flex:1;display:flex;flex-direction:column;background:radial-gradient(circle at top,#eff6ff,#f9fafb)}
        .topbar{height:52px;background:rgba(255,255,255,.92);border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;padding:0 20px;box-sizing:border-box;backdrop-filter:blur(10px);position:sticky;top:0;z-index:5}
        .topbar-title{font-size:15px;color:#111827;font-weight:500}
        .topbar-user{font-size:13px;color:#6b7280}
        .lang-toggle{width:28px;height:28px;border-radius:999px;border:1px solid #d1d5db;background:#ffffff;color:#4b5563;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:box-shadow .12s ease,transform .12s ease}
        .lang-toggle:hover{transform:translateY(-1px);box-shadow:0 10px 22px rgba(15,23,42,.12)}
        .lang-panel{position:absolute;right:0;top:34px;width:180px;background:#ffffff;border-radius:10px;border:1px solid #e5e7eb;box-shadow:0 18px 40px rgba(15,23,42,.15);padding:6px;display:flex;flex-direction:column;gap:4px;z-index:50}
        .lang-panel button{border:none;background:#ffffff;color:#111827;padding:6px 8px;border-radius:8px;font-size:12px;text-align:left;cursor:pointer}
        .lang-panel button:hover{background:#f3f4f6}
        .lang-panel button.active{background:#eef2ff;color:#3730a3}
        .content{padding:18px 20px;overflow:auto}
        .section-title{font-size:14px;margin-bottom:10px;color:#111827;font-weight:500}
        .log-toolbar{display:flex;justify-content:flex-end;margin-bottom:10px}
        .log-card{background:#ffffff;border-radius:12px;padding:12px 14px;margin-bottom:10px;border:1px solid #e5e7eb;box-shadow:0 10px 25px rgba(15,23,42,.04)}
        .log-meta{font-size:12px;color:#6b7280;margin-bottom:6px}
        .log-content{font-size:14px;color:#111827}
        .log-content h1,.log-content h2,.log-content h3{margin:10px 0 6px}
        .log-content p{margin:6px 0}
        .log-content ul{padding-left:20px}
        .profile-form{background:#ffffff;padding:16px;border-radius:12px;margin-bottom:18px;border:1px solid #e5e7eb;box-shadow:0 10px 25px rgba(15,23,42,.04)}
        .profile-form .form-group{margin-bottom:12px}
        textarea{width:100%;min-height:160px;padding:8px 10px;border:1px solid #d1d5db;border-radius:9px;font-size:14px;box-sizing:border-box;background:#ffffff;color:#111827;outline:none}
        textarea:focus{border-color:#6366f1;box-shadow:0 0 0 1px rgba(99,102,241,.25)}
        .input-inline{padding:6px 8px;border:1px solid #d1d5db;border-radius:9px;font-size:14px;width:260px;max-width:100%;background:#ffffff;color:#111827;outline:none}
        .input-inline:focus{border-color:#6366f1;box-shadow:0 0 0 1px rgba(99,102,241,.25)}
        .position-badge{display:inline-block;margin-left:4px;padding:1px 7px;border-radius:999px;font-size:11px;background:#fef3c7;color:#92400e;border:1px solid #fbbf24;vertical-align:middle}
        .home-card-title{font-size:15px;margin-bottom:6px;color:#111827;font-weight:500}
        .home-card-text{font-size:13px;color:#6b7280;margin-bottom:10px}
        .home-actions{margin-top:6px;display:flex;flex-wrap:wrap;gap:6px}
        .home-actions a{display:inline-flex;align-items:center;justify-content:center;padding:6px 11px;border-radius:999px;font-size:12px;background:#111827;color:#f9fafb;border:1px solid #111827}
        .home-actions a.secondary{background:#f3f4f6;color:#111827;border-color:#e5e7eb}
        .apps-grid{display:grid;grid-template-columns:repeat(3, minmax(0, 1fr));gap:16px}
        .app-card{display:block;background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:14px;transition:all .2s;box-shadow:0 2px 6px rgba(0,0,0,0.04)}
        .app-card:hover{border-color:#6366f1;transform:translateY(-2px)}
        .menu-icon{display:inline-flex;width:18px;height:18px;align-items:center;justify-content:center;margin-right:0}
        .menu-icon img,.menu-icon i{width:18px;height:18px}
        .app-icon{display:inline-flex;width:32px;height:32px;border-radius:8px;background:#eef2ff;color:#3730a3;align-items:center;justify-content:center}
        .mobile-bottom-nav{display:none;position:fixed;left:0;right:0;bottom:0;height:56px;background:#fff;border-top:1px solid #e5e7eb;z-index:100;box-shadow:0 -6px 18px rgba(0,0,0,0.05)}
        .mobile-bottom-nav .nav-wrap{height:100%;display:grid;grid-template-columns:repeat(4,1fr)}
        .mobile-bottom-nav a{display:flex;flex-direction:column;align-items:center;justify-content:center;font-size:11px;color:#6b7280}
        .mobile-bottom-nav a .icon{display:inline-flex;width:24px;height:24px;border-radius:6px;background:#eef2ff;color:#3730a3;align-items:center;justify-content:center;margin-bottom:2px}
        @keyframes loginFadeIn{
            from{opacity:0;transform:translateY(6px)}
            to{opacity:1;transform:translateY(0)}
        }
        @media (max-width: 768px){
            .layout{flex-direction:column;height:auto;min-height:100vh;padding-bottom:56px}
            .sidebar{display:none}
            .main{min-height:0}
            .topbar{padding:0 12px}
            .topbar-title{font-size:13px}
            .topbar-user{font-size:12px}
            .content{padding:12px}
            .login-page{align-items:flex-start;padding-top:40px}
            .login-box{width:92%;padding:22px}
            .log-card{padding:10px 12px;margin-bottom:8px;border-radius:10px}
            .profile-form{padding:12px;border-radius:10px}
            textarea{min-height:140px}
            .apps-grid{grid-template-columns:1fr !important}
            .mobile-bottom-nav{display:block}
        }
    </style>
</head>
<body>
<?php if ($page === 'login'): ?>
    <div class="login-page">
        <div class="login-box">
            <div class="login-title">Geek Creative 工作室政务平台 用户登录</div>
            <?php if ($error !== ''): ?>
                <div class="msg error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if ($kickedMessage !== ''): ?>
                <div class="msg error"><?php echo htmlspecialchars($kickedMessage, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <form method="post">
                <input type="hidden" name="user_login" value="1">
                <div class="form-group">
                    <label for="username">用户名</label>
                    <input type="text" id="username" name="username" value="<?php echo isset($username) ? htmlspecialchars($username, ENT_QUOTES, 'UTF-8') : ''; ?>">
                </div>
                <div class="form-group">
                    <label for="password">密码</label>
                    <input type="password" id="password" name="password">
                </div>
                <button type="submit" class="btn" style="width:100%;">登录</button>
                <div style="margin-top:12px;font-size:12px;color:#888;">如需开通账号，请联系系统管理员。</div>
            </form>
            <?php
            $loginOpts = [];
            try {
                $stmt = $pdo->query('SELECT `api_key`,`name` FROM `' . $DB_PREFIX . 'login_options` WHERE `enabled` = 1 ORDER BY `id` ASC');
                $loginOpts = $stmt->fetchAll();
            } catch (Exception $e) {
                $loginOpts = [];
            }
            ?>
            <?php if ($loginOpts): ?>
                <div class="login-alt">
                    <div class="login-alt-title">其他登录方式</div>
                    <div class="login-alt-list">
                        <?php foreach ($loginOpts as $opt): ?>
                            <a class="login-alt-item" href="index.php?action=api_login_start&api_key=<?php echo urlencode($opt['api_key']); ?>">使用<?php echo htmlspecialchars($opt['name'], ENT_QUOTES, 'UTF-8'); ?>进行登录</a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php elseif ($page === 'login_2fa'): ?>
    <?php
    $p2 = isset($_SESSION['twofa_pending']) && is_array($_SESSION['twofa_pending']) ? $_SESSION['twofa_pending'] : null;
    $p2Rid = $p2 && isset($p2['rid']) ? (int)$p2['rid'] : 0;
    $p2Poll = $p2 && isset($p2['poll_token']) ? (string)$p2['poll_token'] : '';
    $p2Challenge = $p2 && isset($p2['challenge_token']) ? (string)$p2['challenge_token'] : '';
    $p2User = $p2 && isset($p2['username']) ? (string)$p2['username'] : '';
    $p2Expires = $p2 && isset($p2['expires_at']) ? (string)$p2['expires_at'] : '';
    $qrPayload = $p2Rid > 0 && $p2Challenge !== '' ? ('govapp://twofactor?type=login&rid=' . $p2Rid . '&ct=' . urlencode($p2Challenge)) : '';
    ?>
    <div class="login-page">
        <div class="login-box login-box-enter">
            <div class="login-title">扫码二次认证</div>
            <?php if ($p2Rid <= 0 || $p2Poll === '' || $p2Challenge === ''): ?>
                <div class="msg error">当前登录请求已失效，请返回重新登录。</div>
                <a class="btn" style="width:100%;margin-top:10px;" href="index.php">返回登录</a>
            <?php else: ?>
                <div class="msg" style="background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe;">
                    账号：<?php echo htmlspecialchars($p2User, ENT_QUOTES, 'UTF-8'); ?><br>
                    请在手机端打开“设置”，点击右上角“扫码”，扫描下方二维码完成登录。
                </div>
                <div style="display:flex;justify-content:center;">
                    <div id="twofaLoginQr" style="background:#fff;border-radius:12px;border:1px solid #e5e7eb;padding:10px;"></div>
                </div>
                <div class="log-meta" style="margin-top:10px;word-break:break-all;">
                    如无法扫码，可复制：<?php echo htmlspecialchars($qrPayload, ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <div id="twofaLoginStatus" class="log-meta" style="margin-top:10px;color:#6b7280;">等待手机确认...</div>
                <a class="btn" style="width:100%;margin-top:12px;background:linear-gradient(135deg,#111827,#374151);" href="index.php">取消并返回登录</a>
                <script src="js/qrcode.min.js"></script>
                <script>
                    (function(){
                        var rid=<?php echo (int)$p2Rid; ?>;
                        var pollToken=<?php echo json_encode($p2Poll, JSON_UNESCAPED_UNICODE); ?>;
                        var qrText=<?php echo json_encode($qrPayload, JSON_UNESCAPED_UNICODE); ?>;
                        var statusEl=document.getElementById('twofaLoginStatus');
                        var qrEl=document.getElementById('twofaLoginQr');
                        
                        function renderQr() {
                            if (window.QRCode && qrEl && qrText) {
                                try {
                                    qrEl.innerHTML = '';
                                    new QRCode(qrEl, {
                                        text: qrText,
                                        width: 200,
                                        height: 200,
                                        colorDark : "#000000",
                                        colorLight : "#ffffff",
                                        correctLevel : QRCode.CorrectLevel.H
                                    });
                                } catch (e) {
                                    console.error(e);
                                    if(statusEl) statusEl.textContent = '二维码生成失败，请手动复制链接';
                                }
                            } else {
                                setTimeout(renderQr, 100);
                            }
                        }
                        renderQr();

                        function poll(){
                            fetch('api.php?action=twofactor_poll&rid='+encodeURIComponent(rid)+'&pt='+encodeURIComponent(pollToken), {credentials:'include'})
                                .then(function(r){return r.json();})
                                .then(function(j){
                                    if (!j || j.code !== 0 || !j.data) return;
                                    var st=j.data.status;
                                    if (st === 'approved') {
                                        statusEl.textContent='已确认，正在登录...';
                                        fetch('api.php?action=twofactor_finalize_login&rid='+encodeURIComponent(rid)+'&pt='+encodeURIComponent(pollToken), {credentials:'include'})
                                            .then(function(r){return r.json();})
                                            .then(function(x){
                                                if (x && x.code === 0) {
                                                    window.location.href='index.php';
                                                } else {
                                                    statusEl.textContent='登录失败，请返回重试';
                                                }
                                            })
                                            .catch(function(){ statusEl.textContent='登录失败，请返回重试'; });
                                        return;
                                    }
                                    if (st === 'expired' || st === 'rejected') {
                                        statusEl.textContent='请求已失效，请返回重新登录';
                                        return;
                                    }
                                    setTimeout(poll, 1500);
                                })
                                .catch(function(){ setTimeout(poll, 2000); });
                        }
                        poll();
                    })();
                </script>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
<?php require_user_login(); ?>
<?php 
// Enforce Email Binding
$curUserCheck = current_user();
if ($curUserCheck && empty($curUserCheck['email']) && $page !== 'bind_email' && $page !== 'logout') {
    // If not bound, redirect
    echo "<script>window.location.href='index.php?page=bind_email';</script>";
    exit;
}
?>
    <div class="layout">
        <div class="sidebar">
            <div class="sidebar-header">工作室政务平台</div>
            <div class="sidebar-menu">
                <a href="index.php?page=home" class="<?php echo $page === 'home' ? 'active' : ''; ?>" title="主页"><?php echo icon_html('home','menu-icon'); ?><span class="menu-text">主页</span></a>
                <a href="index.php?page=logs" class="<?php echo $page === 'logs' ? 'active' : ''; ?>" title="工作日志"><?php echo icon_html('logs','menu-icon'); ?><span class="menu-text">工作日志</span></a>
                <a href="index.php?page=apps" class="<?php echo $page === 'apps' ? 'active' : ''; ?>" title="应用中心"><?php echo icon_html('apps','menu-icon'); ?><span class="menu-text">应用中心</span></a>
                <a href="index.php?page=profile" class="<?php echo $page === 'profile' ? 'active' : ''; ?>" title="用户中心"><?php echo icon_html('profile','menu-icon'); ?><span class="menu-text">用户中心</span></a>
            </div>
            <div class="sidebar-footer">
                当前用户：<?php echo htmlspecialchars(current_user()['username'], ENT_QUOTES, 'UTF-8'); ?>
                <?php if ($currentUserPosition !== null): ?>
                    <span class="position-badge"><?php echo htmlspecialchars($currentUserPosition, ENT_QUOTES, 'UTF-8'); ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="main">
            <div class="topbar">
                <div class="topbar-title">
                    <?php if ($page === 'home'): ?>
                        用户主页
                    <?php elseif ($page === 'logs'): ?>
                        工作日志
                    <?php elseif ($page === 'apps'): ?>
                        应用中心
                    <?php elseif ($page === 'app_announcements'): ?>
                        公告与通知
                    <?php elseif ($page === 'app_calendar'): ?>
                        日程表
                    <?php elseif ($page === 'app_projects'): ?>
                        工作项目
                    <?php elseif ($page === 'app_notes'): ?>
                        笔记
                    <?php elseif ($page === 'app_cooperate'): ?>
                        合作房间
                    <?php elseif ($page === 'profile'): ?>
                        用户中心
                    <?php endif; ?>
                </div>
                <div class="topbar-user" style="display:flex;align-items:center;gap:12px;position:relative;">
                    <div class="lang-switch" style="position:relative;">
                        <button type="button" id="lang-toggle" class="lang-toggle" aria-label="Language"><?php echo icon_html('language','menu-icon'); ?></button>
                        <div id="lang-panel" class="lang-panel" style="display:none;">
                            <button type="button" data-lang="zh-CN">中文</button>
                            <button type="button" data-lang="en-US">English</button>
                            <button type="button" data-lang="ja-JP">日本語</button>
                            <button type="button" data-lang="ko-KR">한국어</button>
                            <button type="button" data-lang="fr-FR">Français</button>
                            <button type="button" data-lang="de-DE">Deutsch</button>
                            <button type="button" data-lang="es-ES">Español</button>
                            <button type="button" data-lang="ru-RU">Русский</button>
                            <button type="button" data-lang="ar-SA">العربية</button>
                            <button type="button" data-lang="hi-IN">हिन्दी</button>
                        </div>
                    </div>
                    <div id="notice-bell" style="display:inline-flex;align-items:center;cursor:pointer;font-size:13px;color:#4b5563;position:relative;">
                        <span style="display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:999px;border:1px solid #d1d5db;background:#ffffff;"><?php echo icon_html('bell','menu-icon'); ?></span>
                        <?php
                        $globalNoticeCount = 0;
                        if (is_user_logged_in()) {
                            try {
                                $nowGlobal = date('Y-m-d H:i:s');
                                $userIdGlobal = $_SESSION['user']['id'];
                                $stmtGlobal = $pdo->prepare('SELECT a.`id`,a.`title`,a.`publish_time` FROM `' . $DB_PREFIX . 'announcements` AS a LEFT JOIN `' . $DB_PREFIX . 'announcement_reads` AS r ON a.`id` = r.`announcement_id` AND r.`user_id` = ? WHERE a.`status` = 1 AND (a.`publish_time` IS NULL OR a.`publish_time` <= ?) AND (a.`expire_time` IS NULL OR a.`expire_time` > ?) AND r.`id` IS NULL ORDER BY a.`publish_time` DESC, a.`id` DESC LIMIT 5');
                                $stmtGlobal->execute([$userIdGlobal, $nowGlobal, $nowGlobal]);
                                $globalNotices = $stmtGlobal->fetchAll();
                                $globalNoticeCount = $globalNotices ? count($globalNotices) : 0;
                            } catch (Exception $e) {
                                $globalNotices = [];
                                $globalNoticeCount = 0;
                            }
                        } else {
                            $globalNotices = [];
                        }
                        $cooperateInvites = [];
                        $cooperateInviteCount = 0;
                        if (is_user_logged_in()) {
                            try {
                                $userIdInvite = $_SESSION['user']['id'];
                                $stmtInvite = $pdo->prepare('SELECT i.`id`,i.`room_id`,i.`room_code`,i.`inviter_name`,i.`created_at`,r.`status` AS room_status FROM `' . $DB_PREFIX . 'cooperate_invitations` AS i LEFT JOIN `' . $DB_PREFIX . 'cooperate_rooms` AS r ON i.`room_id` = r.`id` WHERE i.`invitee_id` = ? AND i.`status` = 0 ORDER BY i.`created_at` DESC, i.`id` DESC LIMIT 5');
                                $stmtInvite->execute([$userIdInvite]);
                                $cooperateInvites = $stmtInvite->fetchAll();
                                $cooperateInviteCount = $cooperateInvites ? count($cooperateInvites) : 0;
                            } catch (Exception $e) {
                                $cooperateInvites = [];
                                $cooperateInviteCount = 0;
                            }
                        }
                        if ($globalNoticeCount > 0):
                        ?>
                            <span id="notice-badge" style="position:absolute;top:-4px;right:-4px;min-width:16px;padding:0 4px;height:16px;border-radius:999px;background:#ef4444;color:#f9fafb;font-size:11px;line-height:16px;text-align:center;"><?php echo (int)$globalNoticeCount; ?></span>
                        <?php endif; ?>
                    </div>
                    <div id="notice-panel" style="display:none;position:absolute;right:0;top:28px;width:260px;background:#ffffff;border-radius:10px;border:1px solid #e5e7eb;box-shadow:0 18px 40px rgba(15,23,42,.15);padding:10px 12px;font-size:12px;box-sizing:border-box;">
                        <?php if (isset($globalNotices) && $globalNotices): ?>
                            <?php foreach ($globalNotices as $na): ?>
                                <a href="index.php?page=app_announcements&amp;aid=<?php echo (int)$na['id']; ?>" style="display:block;padding:6px 0;border-bottom:1px solid #f3f4f6;color:inherit;">
                                    <div style="font-size:12px;color:#111827;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo htmlspecialchars($na['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php if (!empty($na['publish_time'])): ?>
                                        <div style="font-size:11px;color:#9ca3af;margin-top:2px;"><?php echo htmlspecialchars($na['publish_time'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                            <div style="padding-top:6px;display:flex;justify-content:space-between;align-items:center;">
                                <form method="post" style="margin:0;">
                                    <input type="hidden" name="op" value="clear_notices">
                                    <button type="submit" style="border:none;background:none;color:#6b7280;font-size:12px;cursor:pointer;padding:0;">清空通知</button>
                                </form>
                                <a href="index.php?page=app_announcements" style="font-size:12px;color:#2563eb;">查看全部公告</a>
                            </div>
                        <?php else: ?>
                            <div style="font-size:12px;color:#9ca3af;">当前暂无公告</div>
                        <?php endif; ?>
                        <?php if (isset($cooperateInvites) && $cooperateInvites): ?>
                            <div style="margin-top:8px;border-top:1px solid #f3f4f6;padding-top:6px;">
                                <div style="font-size:12px;color:#6b7280;margin-bottom:4px;">合作邀请</div>
                                <?php foreach ($cooperateInvites as $ci): ?>
                                    <?php
                                    $roomClosed = isset($ci['room_status']) && (int)$ci['room_status'] !== 1;
                                    $inviteText = $ci['inviter_name'] . ' 邀请你加入合作房间';
                                    if ($roomClosed) {
                                        $inviteText .= '（房间已关闭）';
                                    }
                                    ?>
                                    <a href="index.php?page=app_cooperate&amp;invite_room_code=<?php echo htmlspecialchars($ci['room_code'], ENT_QUOTES, 'UTF-8'); ?>&amp;inv_id=<?php echo (int)$ci['id']; ?>" style="display:block;padding:6px 0;border-bottom:1px solid #f3f4f6;color:inherit;">
                                        <div style="font-size:12px;color:#111827;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo htmlspecialchars($inviteText, ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php if (!empty($ci['created_at'])): ?>
                                            <div style="font-size:11px;color:#9ca3af;margin-top:2px;"><?php echo htmlspecialchars($ci['created_at'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div>
                        您好！<?php echo htmlspecialchars(current_user()['username'], ENT_QUOTES, 'UTF-8'); ?>
                        <?php if ($currentUserPosition !== null): ?>
                            <span class="position-badge"><?php echo htmlspecialchars($currentUserPosition, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="content">
                <?php if ($error !== ''): ?>
                    <div class="msg error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <?php if ($success !== ''): ?>
                    <div class="msg success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <?php if ($loginSuccessFlag): ?>
                    <?php
                    $ipWarning = false;
                    if ($currentLoginIpFromUserTable !== null && $prevLoginIpFromUserTable !== null) {
                        $partsNow = explode('.', $currentLoginIpFromUserTable);
                        $partsPrev = explode('.', $prevLoginIpFromUserTable);
                        if (count($partsNow) >= 2 && count($partsPrev) >= 2 && ($partsNow[0] !== $partsPrev[0] || $partsNow[1] !== $partsPrev[1])) {
                            $ipWarning = true;
                        }
                    }
                    $currentIpDisplay = $currentLoginIpFromUserTable !== null ? $currentLoginIpFromUserTable : '';
                    $prevIpDisplay = $prevLoginIpFromUserTable !== null ? $prevLoginIpFromUserTable : '';
                    $prevTimeDisplay = $prevLoginTimeFromUserTable !== null ? $prevLoginTimeFromUserTable : '';
                    $currentLocationDisplay = '';
                    $prevLocationDisplay = '';
                    if ($currentIpDisplay !== '') {
                        $locNow = get_ip_location($currentIpDisplay);
                        if ($locNow !== null) {
                            $currentLocationDisplay = $locNow;
                        }
                    }
                    if ($prevIpDisplay !== '') {
                        $locPrev = get_ip_location($prevIpDisplay);
                        if ($locPrev !== null) {
                            $prevLocationDisplay = $locPrev;
                        }
                    }
                    $uaToast = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
                    $deviceToast = '未知设备';
                    $browserToast = '未知浏览器';
                    if ($uaToast !== '') {
                        $uaLowerToast = strtolower($uaToast);
                        if (strpos($uaLowerToast, 'iphone') !== false || strpos($uaLowerToast, 'ipad') !== false) {
                            $deviceToast = 'iOS 设备';
                        } elseif (strpos($uaLowerToast, 'android') !== false) {
                            $deviceToast = 'Android 设备';
                        } elseif (strpos($uaLowerToast, 'windows nt 10.0') !== false) {
                            $deviceToast = 'Windows 10';
                        } elseif (strpos($uaLowerToast, 'windows nt 11.0') !== false) {
                            $deviceToast = 'Windows 11';
                        } elseif (strpos($uaLowerToast, 'windows') !== false) {
                            $deviceToast = 'Windows 设备';
                        } elseif (strpos($uaLowerToast, 'mac os x') !== false) {
                            $deviceToast = 'macOS 设备';
                        }
                        if (strpos($uaLowerToast, 'micromessenger') !== false) {
                            $browserToast = '微信内置浏览器';
                        } elseif (strpos($uaLowerToast, 'qq/') !== false) {
                            $browserToast = 'QQ 浏览器';
                        } elseif (strpos($uaLowerToast, 'edge/') !== false || strpos($uaLowerToast, 'edg/') !== false) {
                            $browserToast = 'Microsoft Edge';
                        } elseif (strpos($uaLowerToast, 'chrome/') !== false && strpos($uaLowerToast, 'safari/') !== false) {
                            $browserToast = 'Chrome 浏览器';
                        } elseif (strpos($uaLowerToast, 'firefox/') !== false) {
                            $browserToast = 'Firefox 浏览器';
                        } elseif (strpos($uaLowerToast, 'safari/') !== false) {
                            $browserToast = 'Safari 浏览器';
                        }
                    }
                    ?>
                    <div id="login-success-toast" style="position:fixed;right:20px;top:70px;z-index:60;width:320px;background:#ffffff;border-radius:10px;border:1px solid #e5e7eb;box-shadow:0 18px 40px rgba(15,23,42,.12);padding:10px 12px;font-size:12px;color:#111827;box-sizing:border-box;">
                        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
                            <div style="display:flex;align-items:center;gap:6px;font-size:14px;">
                                <span style="width:18px;height:18px;border-radius:999px;background:#16a34a;display:inline-flex;align-items:center;justify-content:center;color:#f9fafb;font-size:12px;">✓</span>
                                <span>登录成功</span>
                            </div>
                            <button type="button" style="border:none;background:transparent;font-size:14px;cursor:pointer;color:#9ca3af;" onclick="var t=document.getElementById('login-success-toast');if(t)t.style.display='none';">×</button>
                        </div>
                        <div style="margin-bottom:4px;">当前登录信息：</div>
                        <table style="width:100%;border-collapse:collapse;font-size:12px;margin-bottom:8px;">
                            <tr>
                                <td style="width:60px;border:1px solid #e5e7eb;padding:4px 6px;background:#f9fafb;">IP</td>
                                <td style="border:1px solid #e5e7eb;padding:4px 6px;"><?php echo htmlspecialchars($currentIpDisplay, ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                            <tr>
                                <td style="border:1px solid #e5e7eb;padding:4px 6px;background:#f9fafb;">归属地</td>
                                <td style="border:1px solid #e5e7eb;padding:4px 6px;"><?php echo htmlspecialchars($currentLocationDisplay !== '' ? $currentLocationDisplay : '未知', ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                            <tr>
                                <td style="border:1px solid #e5e7eb;padding:4px 6px;background:#f9fafb;">设备</td>
                                <td style="border:1px solid #e5e7eb;padding:4px 6px;"><?php echo htmlspecialchars($deviceToast, ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                            <tr>
                                <td style="border:1px solid #e5e7eb;padding:4px 6px;background:#f9fafb;">浏览器</td>
                                <td style="border:1px solid #e5e7eb;padding:4px 6px;"><?php echo htmlspecialchars($browserToast, ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                        </table>
                        <div style="margin-bottom:4px;">上次登录信息：</div>
                        <?php if ($prevIpDisplay !== '' || $prevTimeDisplay !== ''): ?>
                            <table style="width:100%;border-collapse:collapse;font-size:12px;">
                                <tr>
                                    <td style="width:60px;border:1px solid #e5e7eb;padding:4px 6px;background:#f9fafb;">IP</td>
                                    <td style="border:1px solid #e5e7eb;padding:4px 6px;"><?php echo htmlspecialchars($prevIpDisplay !== '' ? $prevIpDisplay : '未知', ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                                <tr>
                                    <td style="border:1px solid #e5e7eb;padding:4px 6px;background:#f9fafb;">归属地</td>
                                    <td style="border:1px solid #e5e7eb;padding:4px 6px;"><?php echo htmlspecialchars($prevLocationDisplay !== '' ? $prevLocationDisplay : '未知', ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                                <tr>
                                    <td style="border:1px solid #e5e7eb;padding:4px 6px;background:#f9fafb;">时间</td>
                                    <td style="border:1px solid #e5e7eb;padding:4px 6px;"><?php echo htmlspecialchars($prevTimeDisplay !== '' ? $prevTimeDisplay : '未知', ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            </table>
                        <?php else: ?>
                            <div style="font-size:12px;color:#6b7280;margin-bottom:4px;">暂无上次登录记录</div>
                        <?php endif; ?>
                        <?php if ($ipWarning): ?>
                            <div style="font-size:12px;color:#b91c1c;margin-top:6px;">
                                您的IP跨度过大，请小心，必要时请修改密码
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($page === 'home'): ?>
                    <h1 style="font-size:28px;margin:0 0 16px;color:#111827;font-family:'Microsoft YaHei UI',-apple-system,BlinkMacSystemFont,sans-serif;font-weight:700;">欢迎访问 Geek Creative 工作室政务平台</h1>
                    <div class="log-card">
                        <div class="home-card-title">
                            您好，<?php echo htmlspecialchars(current_user()['username'], ENT_QUOTES, 'UTF-8'); ?>
                            <?php if ($currentUserPosition !== null): ?>
                                <span class="position-badge"><?php echo htmlspecialchars($currentUserPosition, ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php
                        $clientIp = '';
                        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                            $partsIp = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
                            $clientIp = trim($partsIp[0]);
                        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
                            $clientIp = $_SERVER['REMOTE_ADDR'];
                        }
                        $clientLocation = '';
                        if ($clientIp !== '') {
                            $locHome = get_ip_location($clientIp);
                            if ($locHome !== null && $locHome !== '') {
                                $clientLocation = $locHome;
                            }
                        }
                        $uaHome = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
                        $deviceHome = '未知设备';
                        $browserHome = '未知浏览器';
                        if ($uaHome !== '') {
                            $uaLowerHome = strtolower($uaHome);
                            if (strpos($uaLowerHome, 'iphone') !== false || strpos($uaLowerHome, 'ipad') !== false) {
                                $deviceHome = 'iOS 设备';
                            } elseif (strpos($uaLowerHome, 'android') !== false) {
                                $deviceHome = 'Android 设备';
                            } elseif (strpos($uaLowerHome, 'windows nt 10.0') !== false) {
                                $deviceHome = 'Windows 10';
                            } elseif (strpos($uaLowerHome, 'windows nt 11.0') !== false) {
                                $deviceHome = 'Windows 11';
                            } elseif (strpos($uaLowerHome, 'windows') !== false) {
                                $deviceHome = 'Windows 设备';
                            } elseif (strpos($uaLowerHome, 'mac os x') !== false) {
                                $deviceHome = 'macOS 设备';
                            }
                            if (strpos($uaLowerHome, 'micromessenger') !== false) {
                                $browserHome = '微信内置浏览器';
                            } elseif (strpos($uaLowerHome, 'qq/') !== false) {
                                $browserHome = 'QQ 浏览器';
                            } elseif (strpos($uaLowerHome, 'edge/') !== false || strpos($uaLowerHome, 'edg/') !== false) {
                                $browserHome = 'Microsoft Edge';
                            } elseif (strpos($uaLowerHome, 'chrome/') !== false && strpos($uaLowerHome, 'safari/') !== false) {
                                $browserHome = 'Chrome 浏览器';
                            } elseif (strpos($uaLowerHome, 'firefox/') !== false) {
                                $browserHome = 'Firefox 浏览器';
                            } elseif (strpos($uaLowerHome, 'safari/') !== false) {
                                $browserHome = 'Safari 浏览器';
                            }
                        }
                        ?>
                        <div class="log-meta">
                            当前IP：<?php echo htmlspecialchars($clientIp, ENT_QUOTES, 'UTF-8'); ?>
                            <?php if ($clientLocation !== ''): ?>
                                &nbsp;&nbsp;位置：<?php echo htmlspecialchars($clientLocation, ENT_QUOTES, 'UTF-8'); ?>
                            <?php endif; ?>
                            &nbsp;&nbsp;设备：<?php echo htmlspecialchars($deviceHome, ENT_QUOTES, 'UTF-8'); ?>
                            &nbsp;&nbsp;浏览器：<?php echo htmlspecialchars($browserHome, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div class="home-card-text">
                            欢迎来到 Geek Creative 工作室政务平台，您可以在此记录每日工作、查看历史日志，并维护个人信息。
                        </div>
                        <?php
                        $projectTasks = [];
                        try {
                            $homeUser = current_user();
                            $stmtProj = $pdo->prepare('SELECT `id`,`name`,`status`,`end_date` FROM `' . $DB_PREFIX . 'projects` WHERE (`owner_id` = ? OR FIND_IN_SET(?, `collaborators`)) AND `status` <> ? ORDER BY `created_at` DESC LIMIT 5');
                            $stmtProj->execute([$homeUser['id'], $homeUser['username'], '已结束']);
                            $projectTasks = $stmtProj->fetchAll();
                        } catch (Exception $e) {
                        }
                        if ($projectTasks):
                        ?>
                        <div class="log-card" style="margin-top:10px;">
                            <div class="home-card-title">您正在进行的任务</div>
                            <div class="log-meta" style="margin-bottom:4px;">最多展示最近的 5 个进行中项目</div>
                            <ul style="margin:0;padding-left:18px;font-size:13px;color:#374151;">
                                <?php foreach ($projectTasks as $pt): ?>
                                    <li style="margin-bottom:3px;">
                                        <?php echo htmlspecialchars($pt['name'], ENT_QUOTES, 'UTF-8'); ?>
                                        <?php if (!empty($pt['end_date'])): ?>
                                            <span style="font-size:11px;color:#6b7280;">(预计完成：<?php echo htmlspecialchars($pt['end_date'], ENT_QUOTES, 'UTF-8'); ?>)</span>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endif; ?>
                        <div class="home-actions">
                            <a href="index.php?page=logs"><i class="fa fa-pencil-square-o" aria-hidden="true" style="margin-right:4px;"></i>去写工作日志</a>
                            <a href="index.php?page=profile" class="secondary"><i class="fa fa-user" aria-hidden="true" style="margin-right:4px;"></i>管理个人信息</a>
                        </div>
                    </div>
                <?php elseif ($page === 'logs'): ?>
                    <div class="log-toolbar">
                        <button type="button" class="btn" id="btn-add-log">添加</button>
                    </div>
                    <div id="add-log-panel" style="display:none;margin-bottom:16px;">
                        <form method="post">
                            <input type="hidden" name="op" value="create_log">
                            <div class="form-group">
                                <label for="log_content">工作日志内容（支持 Markdown 格式）</label>
                                <textarea id="log_content" name="content"></textarea>
                            </div>
                            <button type="submit" class="btn">发布</button>
                        </form>
                    </div>
                    <div class="section-title">全部工作日志</div>
                    <?php
                    $stmt = $pdo->query('SELECT l.`id`,l.`username`,l.`created_at`,l.`content_markdown`,u.`position` FROM `' . $DB_PREFIX . 'logs` AS l LEFT JOIN `' . $DB_PREFIX . 'users` AS u ON l.`user_id` = u.`id` ORDER BY l.`created_at` DESC');
                    $logs = $stmt->fetchAll();
                    if (!$logs):
                    ?>
                        <div class="log-card">
                            <div class="log-meta">暂无工作日志</div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <div class="log-card">
                                <div class="log-meta">
                                    发布人：<?php echo htmlspecialchars($log['username'], ENT_QUOTES, 'UTF-8'); ?>
                                    <?php if ($log['position'] !== null && $log['position'] !== ''): ?>
                                        <span class="position-badge"><?php echo htmlspecialchars($log['position'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                    &nbsp;&nbsp;时间：<?php echo htmlspecialchars($log['created_at'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                                <div class="log-content" data-markdown="<?php echo htmlspecialchars($log['content_markdown'], ENT_QUOTES, 'UTF-8'); ?>"></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php elseif ($page === 'apps'): ?>
                    <div class="section-title">应用中心</div>
                    <?php
                    $stmt = $pdo->query('SELECT `app_key`,`name`,`description`,`enabled` FROM `' . $DB_PREFIX . 'apps` WHERE `enabled` = 1 ORDER BY `sort_order` ASC, `id` ASC');
                    $apps = $stmt->fetchAll();
                    ?>
                    <div class="apps-grid">
                        <?php if (!$apps): ?>
                            <div class="log-card"><div class="log-meta">暂无可用应用</div></div>
                        <?php else: foreach ($apps as $app): 
                            $key = $app['app_key'];
                            $name = htmlspecialchars($app['name'], ENT_QUOTES, 'UTF-8');
                            $desc = htmlspecialchars($app['description'], ENT_QUOTES, 'UTF-8');
                            $icon = 'fa-cube';
                            $link = '#';
                            if ($key === 'announcements') { $link = 'index.php?page=app_announcements'; }
                            elseif ($key === 'calendar') { $link = 'index.php?page=app_calendar'; }
                            elseif ($key === 'projects') { $link = 'index.php?page=app_projects'; }
                            elseif ($key === 'notes') { $link = 'index.php?page=app_notes'; }
                            elseif ($key === 'cooperate') { $link = 'index.php?page=app_cooperate'; }
                        ?>
                            <a href="<?php echo $link; ?>" class="app-card">
                                <div style="display:grid;grid-template-columns:40px 1fr;column-gap:10px;row-gap:6px;align-items:start;">
                                    <div style="grid-row:1/span 2;display:flex;align-items:flex-start;">
                                        <?php echo icon_html($key,'app-icon'); ?>
                                    </div>
                                    <div style="font-weight:600;color:#111827;"><?php echo $name; ?></div>
                                    <div style="font-size:12px;color:#6b7280;"><?php echo $desc; ?></div>
                                </div>
                            </a>
                        <?php endforeach; endif; ?>
                    </div>
                <?php elseif ($page === 'app_announcements'): ?>
                    <?php require __DIR__ . '/app_announcements.php'; ?>
                <?php elseif ($page === 'app_calendar'): ?>
                    <?php require __DIR__ . '/app_calendar.php'; ?>
                <?php elseif ($page === 'app_projects'): ?>
                    <?php require __DIR__ . '/app_projects.php'; ?>
                <?php elseif ($page === 'app_notes'): ?>
                    <?php require __DIR__ . '/app_notes.php'; ?>
                <?php elseif ($page === 'app_cooperate'): ?>
                    <?php require __DIR__ . '/app_cooperate.php'; ?>
                <?php elseif ($page === 'bind_email'): ?>
                    <div class="login-box" style="margin:40px auto;width:400px;opacity:1;transform:none;">
                        <div class="login-title">绑定安全邮箱</div>
                        <div class="msg" style="background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe;">为了您的账号安全，请绑定邮箱。如果不绑定，将无法继续使用系统。</div>
                        <form method="post" id="bind-form">
                            <input type="hidden" name="op" value="bind_email_submit">
                            <div class="form-group">
                                <label>邮箱地址</label>
                                <input type="text" id="email" name="email" placeholder="请输入您的邮箱" required>
                            </div>
                            <button type="submit" class="btn" style="width:100%;">立即绑定</button>
                        </form>
                    </div>
                <?php elseif ($page === 'profile'): ?>
                    <?php if ($bindSuccessFlag): ?>
                        <div class="msg success">绑定成功，已自动同步用户信息。</div>
                    <?php endif; ?>
                    <div class="section-title">基本信息</div>
                    <div class="profile-form">
                        <form method="post">
                            <input type="hidden" name="op" value="change_username">
                            <div class="form-group">
                                <label for="new_username">用户名</label>
                                <input type="text" id="new_username" name="new_username" class="input-inline" value="<?php echo htmlspecialchars(current_user()['username'], ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <button type="submit" class="btn">修改用户名</button>
                        </form>
                    </div>
                    <div class="section-title">密码修改</div>
                    <div class="profile-form">
                        <form method="post">
                            <input type="hidden" name="op" value="change_password">
                            <div class="form-group">
                                <label for="old_password">原密码</label>
                                <input type="password" id="old_password" name="old_password" class="input-inline">
                            </div>
                            <div class="form-group">
                                <label for="new_password">新密码</label>
                                <input type="password" id="new_password" name="new_password" class="input-inline">
                            </div>
                            <button type="submit" class="btn">修改密码</button>
                        </form>
                    </div>
                    <?php
                    $loginLogs = [];
                    if (is_user_logged_in()) {
                        $loginUser = current_user();
                        try {
                            $stmt = $pdo->prepare('SELECT `ip`,`device`,`browser`,`location`,`created_at` FROM `' . $DB_PREFIX . 'operation_logs` WHERE `user_id` = ? AND `is_admin` = 0 AND `module` = ? AND `action` = ? ORDER BY `created_at` DESC LIMIT 10');
                            $stmt->execute([$loginUser['id'], 'login', 'success']);
                            $loginLogs = $stmt->fetchAll();
                        } catch (Exception $e) {
                        }
                    }
                    ?>
                    <div class="section-title">登录日志</div>
                    <div class="profile-form">
                        <?php if (!$loginLogs): ?>
                            <div class="log-meta">暂无登录记录</div>
                        <?php else: ?>
                            <table style="width:100%;border-collapse:collapse;font-size:12px;">
                                <thead>
                                <tr>
                                    <th style="text-align:left;padding:4px 6px;border-bottom:1px solid #e5e7eb;">时间</th>
                                    <th style="text-align:left;padding:4px 6px;border-bottom:1px solid #e5e7eb;">IP</th>
                                    <th style="text-align:left;padding:4px 6px;border-bottom:1px solid #e5e7eb;">位置</th>
                                    <th style="text-align:left;padding:4px 6px;border-bottom:1px solid #e5e7eb;">设备</th>
                                    <th style="text-align:left;padding:4px 6px;border-bottom:1px solid #e5e7eb;">浏览器</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php
                                $ipLocationCache = [];
                                foreach ($loginLogs as $logRow):
                                    $ipVal = $logRow['ip'];
                                    $locationVal = $logRow['location'];
                                    $deviceVal = $logRow['device'];
                                    $browserVal = $logRow['browser'];
                                    $locationText = '';
                                    if ($locationVal !== null && $locationVal !== '') {
                                        $locationText = $locationVal;
                                    } elseif ($ipVal !== null && $ipVal !== '') {
                                        if (isset($ipLocationCache[$ipVal])) {
                                            $loc = $ipLocationCache[$ipVal];
                                        } else {
                                            $loc = get_ip_location($ipVal);
                                            $ipLocationCache[$ipVal] = $loc;
                                        }
                                        if ($loc !== null && $loc !== '') {
                                            $locationText = $loc;
                                        }
                                    }
                                    ?>
                                    <tr>
                                        <td style="padding:4px 6px;border-bottom:1px solid #f3f4f6;"><?php echo htmlspecialchars($logRow['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td style="padding:4px 6px;border-bottom:1px solid #f3f4f6;"><?php echo htmlspecialchars($ipVal !== null ? $ipVal : '', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td style="padding:4px 6px;border-bottom:1px solid #f3f4f6;"><?php echo htmlspecialchars($locationText !== '' ? $locationText : '未知', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td style="padding:4px 6px;border-bottom:1px solid #f3f4f6;"><?php echo htmlspecialchars($deviceVal !== null && $deviceVal !== '' ? $deviceVal : '未知', ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td style="padding:4px 6px;border-bottom:1px solid #f3f4f6;"><?php echo htmlspecialchars($browserVal !== null && $browserVal !== '' ? $browserVal : '未知', ENT_QUOTES, 'UTF-8'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                    <div class="section-title">登录方式绑定</div>
                    <div class="profile-form">
                        <?php
                        $loginOpts = [];
                        $bindMap = [];
                        try {
                            $stmt = $pdo->query('SELECT `api_key`,`name`,`api_url`,`enabled` FROM `' . $DB_PREFIX . 'login_options` ORDER BY `id` ASC');
                            $loginOpts = $stmt->fetchAll();
                            $stmtB = $pdo->prepare('SELECT `api_key`,`external_id` FROM `' . $DB_PREFIX . 'user_login_bindings` WHERE `user_id` = ?');
                            $stmtB->execute([$_SESSION['user']['id']]);
                            $binds = $stmtB->fetchAll();
                            foreach ($binds as $b) {
                                $bindMap[$b['api_key']] = $b['external_id'];
                            }
                        } catch (Exception $e) {
                            $loginOpts = [];
                        }
                        ?>
                        <?php if (!$loginOpts): ?>
                            <div class="log-meta">暂无可用登录方式</div>
                        <?php else: ?>
                            <table style="width:100%;border-collapse:collapse;font-size:12px;">
                                <thead>
                                <tr>
                                    <th style="text-align:left;padding:4px 6px;border-bottom:1px solid #e5e7eb;">名称</th>
                                    <th style="text-align:left;padding:4px 6px;border-bottom:1px solid #e5e7eb;">状态</th>
                                    <th style="text-align:left;padding:4px 6px;border-bottom:1px solid #e5e7eb;">操作</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($loginOpts as $opt): 
                                    $key = $opt['api_key'];
                                    $bound = isset($bindMap[$key]);
                                ?>
                                    <tr>
                                        <td style="padding:4px 6px;border-bottom:1px solid #f3f4f6;"><?php echo htmlspecialchars($opt['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td style="padding:4px 6px;border-bottom:1px solid #f3f4f6;"><?php echo $bound ? '已绑定' : '未绑定'; ?></td>
                                        <td style="padding:4px 6px;border-bottom:1px solid #f3f4f6;">
                                            <?php if ((int)$opt['enabled'] === 1): ?>
                                                <?php if ($bound): ?>
                                                    <span class="log-meta">已绑定</span>
                                                <?php else: ?>
                                                    <a class="btn" style="padding:4px 10px;font-size:12px;border-radius:999px;" href="index.php?action=bind_start&api_key=<?php echo urlencode($key); ?>">绑定</a>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="log-meta">不可用</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                    <div class="section-title">二次认证</div>
                    <div class="profile-form">
                        <?php
                        $twofaEnabledUi = 0;
                        $twofaModeUi = 'every_login';
                        $twofaHasDeviceUi = false;
                        $twofaDeviceNameUi = '未绑定';
                        try {
                            $stmt2faUi = $pdo->prepare('SELECT `enabled`,`mode`,`device_id`,`device_name`,`device_secret` FROM `' . $DB_PREFIX . 'user_2fa` WHERE `user_id` = ? LIMIT 1');
                            $stmt2faUi->execute([(int)$_SESSION['user']['id']]);
                            $row2faUi = $stmt2faUi->fetch();
                            if ($row2faUi) {
                                $twofaEnabledUi = (int)$row2faUi['enabled'] === 1 ? 1 : 0;
                                $twofaModeUi = !empty($row2faUi['mode']) ? (string)$row2faUi['mode'] : 'every_login';
                                $twofaHasDeviceUi = !empty($row2faUi['device_id']) && !empty($row2faUi['device_secret']);
                                if (!empty($row2faUi['device_name'])) {
                                    $twofaDeviceNameUi = (string)$row2faUi['device_name'];
                                } elseif (!empty($row2faUi['device_id'])) {
                                    $twofaDeviceNameUi = '已绑定设备';
                                }
                            }
                        } catch (Exception $e) {
                        }
                        $bindUi = isset($_SESSION['twofa_bind']) && is_array($_SESSION['twofa_bind']) ? $_SESSION['twofa_bind'] : null;
                        $bindRidUi = $bindUi && isset($bindUi['rid']) ? (int)$bindUi['rid'] : 0;
                        $bindPollUi = $bindUi && isset($bindUi['poll_token']) ? (string)$bindUi['poll_token'] : '';
                        $bindChallengeUi = $bindUi && isset($bindUi['challenge_token']) ? (string)$bindUi['challenge_token'] : '';
                        $bindPayloadUi = ($bindRidUi > 0 && $bindChallengeUi !== '') ? ('govapp://twofactor?type=bind&rid=' . $bindRidUi . '&ct=' . urlencode($bindChallengeUi)) : '';
                        ?>
                        <form method="post" style="margin:0;">
                            <input type="hidden" name="op" value="twofactor_save">
                            <div class="form-group" style="margin-bottom:10px;">
                                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                    <input type="checkbox" name="twofa_enabled" value="1" <?php echo $twofaEnabledUi === 1 ? 'checked' : ''; ?>>
                                    <span>启用登录扫码二次认证</span>
                                </label>
                            </div>
                            <div class="form-group" style="margin-bottom:10px;">
                                <label style="font-size:13px;color:#4b5563;margin-bottom:6px;">触发方式</label>
                                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;margin-bottom:6px;">
                                    <input type="radio" name="twofa_mode" value="every_login" <?php echo $twofaModeUi === 'every_login' ? 'checked' : ''; ?>>
                                    <span>每次登录都需要手机扫码</span>
                                </label>
                                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                                    <input type="radio" name="twofa_mode" value="new_device_or_ip" <?php echo $twofaModeUi === 'new_device_or_ip' ? 'checked' : ''; ?>>
                                    <span>仅新设备或新 IP 登录时需要扫码</span>
                                </label>
                            </div>
                            <button type="submit" class="btn" style="padding:6px 14px;font-size:12px;">保存二次认证设置</button>
                        </form>
                        <?php if ($twofaEnabledUi === 1): ?>
                            <div class="log-meta" style="margin-top:10px;">
                                当前扫码设备：<?php echo htmlspecialchars($twofaDeviceNameUi, ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <form method="post" style="margin-top:10px;">
                                <input type="hidden" name="op" value="twofactor_rebind">
                                <button type="submit" class="btn" style="padding:6px 14px;font-size:12px;background:linear-gradient(135deg,#111827,#374151);">更换扫码设备</button>
                            </form>
                            <?php if (!$twofaHasDeviceUi): ?>
                                <div class="msg" style="margin-top:12px;background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe;">
                                    首次启用需绑定手机认证器：请在手机端打开“设置”，点击右上角“扫码”完成绑定。
                                </div>
                            <?php endif; ?>
                            <?php if ($bindPayloadUi !== ''): ?>
                                <div style="display:flex;justify-content:center;margin-top:10px;">
                                    <div id="twofaBindQr" style="background:#fff;border-radius:12px;border:1px solid #e5e7eb;padding:10px;"></div>
                                </div>
                                <div class="log-meta" style="margin-top:10px;word-break:break-all;">
                                    如无法扫码，可复制：<?php echo htmlspecialchars($bindPayloadUi, ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                                <div id="twofaBindStatus" class="log-meta" style="margin-top:10px;color:#6b7280;">等待手机完成绑定...</div>
                                <script src="js/qrcode.min.js"></script>
                                <script>
                                    (function(){
                                        var rid=<?php echo (int)$bindRidUi; ?>;
                                        var pollToken=<?php echo json_encode($bindPollUi, JSON_UNESCAPED_UNICODE); ?>;
                                        var qrText=<?php echo json_encode($bindPayloadUi, JSON_UNESCAPED_UNICODE); ?>;
                                        var statusEl=document.getElementById('twofaBindStatus');
                                        var qrEl=document.getElementById('twofaBindQr');
                                        
                                        function renderQr() {
                                            if (window.QRCode && qrEl && qrText) {
                                                try {
                                                    qrEl.innerHTML = '';
                                                    new QRCode(qrEl, {
                                                        text: qrText,
                                                        width: 200,
                                                        height: 200,
                                                        colorDark : "#000000",
                                                        colorLight : "#ffffff",
                                                        correctLevel : QRCode.CorrectLevel.H
                                                    });
                                                } catch (e) {
                                                    console.error(e);
                                                    if(statusEl) statusEl.textContent = '二维码生成失败，请手动复制链接';
                                                }
                                            } else {
                                                // 还没加载完，等待
                                                setTimeout(renderQr, 100);
                                            }
                                        }
                                        renderQr();

                                        function poll(){
                                            if (!rid || !pollToken) return;
                                            fetch('api.php?action=twofactor_poll&rid='+encodeURIComponent(rid)+'&pt='+encodeURIComponent(pollToken), {credentials:'include'})
                                                .then(function(r){return r.json();})
                                                .then(function(j){
                                                    if (!j || j.code !== 0 || !j.data) return;
                                                    var st=j.data.status;
                                                    if (st === 'approved') {
                                                        if(statusEl) statusEl.textContent='绑定成功，正在刷新...';
                                                        window.location.href='index.php?page=profile';
                                                        return;
                                                    }
                                                    if (st === 'expired' || st === 'rejected') {
                                                        if(statusEl) statusEl.textContent='绑定请求已失效，请重新生成二维码';
                                                        return;
                                                    }
                                                    setTimeout(poll, 1500);
                                                })
                                                .catch(function(){ setTimeout(poll, 2000); });
                                        }
                                        poll();
                                    })();
                                </script>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <div class="section-title">安全</div>
                    <div class="profile-form">
                        <button type="button" class="btn" onclick="confirmLogout()">退出登录</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php if (is_user_logged_in() && ($page === 'logs' || $page === 'app_notes')): ?>
<script src="https://cdn.jsdelivr.net/npm/easymde/dist/easymde.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/dompurify@2.4.0/dist/purify.min.js"></script>
<?php endif; ?>
<?php if (is_user_logged_in()): ?>
<div class="mobile-bottom-nav">
    <div class="nav-wrap">
        <a href="index.php?page=home"><span class="icon"><?php echo icon_html('home','menu-icon'); ?></span>主页</a>
        <a href="index.php?page=logs"><span class="icon"><?php echo icon_html('logs','menu-icon'); ?></span>日志</a>
        <a href="index.php?page=apps"><span class="icon"><?php echo icon_html('apps','menu-icon'); ?></span>应用</a>
        <a href="index.php?page=profile"><span class="icon"><?php echo icon_html('profile','menu-icon'); ?></span>我的</a>
    </div>
    </div>
<?php endif; ?>
<script>
    (function(){
        var translations={
            'zh-CN':{
                'Geek Creative 工作室政务平台 工作日志系统':'Geek Creative 工作室政务平台 工作日志系统',
                'Geek Creative 工作室政务平台 用户登录':'Geek Creative 工作室政务平台 用户登录',
                '工作室政务平台':'工作室政务平台',
                '主页':'主页',
                '工作日志':'工作日志',
                '应用中心':'应用中心',
                '用户中心':'用户中心',
                '当前用户：':'当前用户：',
                '用户主页':'用户主页',
                '公告与通知':'公告与通知',
                '日程表':'日程表',
                '工作项目':'工作项目',
                '笔记':'笔记',
                '合作房间':'合作房间',
                '您好！':'您好！',
                '清空通知':'清空通知',
                '查看全部公告':'查看全部公告',
                '当前暂无公告':'当前暂无公告',
                '合作邀请':'合作邀请',
                '安全':'安全',
                '退出登录':'退出登录',
                '确定要退出登录吗？':'确定要退出登录吗？',
                '有人':'有人',
                '{name} 邀请你加入合作房间':'{name} 邀请你加入合作房间',
                '（房间已关闭）':'（房间已关闭）',
                '，点击“确定”同意，点击“取消”拒绝。':'，点击“确定”同意，点击“取消”拒绝。',
                '登录':'登录',
                '登录中...':'登录中...',
                '用户名':'用户名',
                '密码':'密码',
                '如需开通账号，请联系系统管理员。':'如需开通账号，请联系系统管理员。'
            },
            'en-US':{
                'Geek Creative 工作室政务平台 工作日志系统':'Geek Creative Government Platform Work Log System',
                'Geek Creative 工作室政务平台 用户登录':'Geek Creative Government Platform Login',
                '工作室政务平台':'Government Platform',
                '主页':'Home',
                '工作日志':'Work Logs',
                '应用中心':'App Center',
                '用户中心':'User Center',
                '当前用户：':'Current user:',
                '用户主页':'Home',
                '公告与通知':'Announcements',
                '日程表':'Calendar',
                '工作项目':'Projects',
                '笔记':'Notes',
                '合作房间':'Collaboration Room',
                '您好！':'Hello!',
                '清空通知':'Clear notifications',
                '查看全部公告':'View all announcements',
                '当前暂无公告':'No announcements',
                '合作邀请':'Collaboration invites',
                '安全':'Security',
                '退出登录':'Log out',
                '确定要退出登录吗？':'Are you sure you want to log out?',
                '有人':'Someone',
                '{name} 邀请你加入合作房间':'{name} invited you to join a collaboration room',
                '（房间已关闭）':'(Room closed)',
                '，点击“确定”同意，点击“取消”拒绝。':', click “OK” to accept or “Cancel” to decline.',
                '登录':'Log in',
                '登录中...':'Logging in...',
                '用户名':'Username',
                '密码':'Password',
                '如需开通账号，请联系系统管理员。':'To request an account, contact the administrator.'
            },
            'ja-JP':{
                'Geek Creative 工作室政务平台 工作日志系统':'Geek Creative 事務プラットフォーム 作業ログシステム',
                'Geek Creative 工作室政务平台 用户登录':'Geek Creative 事務プラットフォーム ログイン',
                '工作室政务平台':'事務プラットフォーム',
                '主页':'ホーム',
                '工作日志':'業務ログ',
                '应用中心':'アプリセンター',
                '用户中心':'ユーザーセンター',
                '当前用户：':'現在のユーザー：',
                '用户主页':'ホーム',
                '公告与通知':'お知らせ',
                '日程表':'カレンダー',
                '工作项目':'プロジェクト',
                '笔记':'ノート',
                '合作房间':'コラボルーム',
                '您好！':'こんにちは！',
                '清空通知':'通知をクリア',
                '查看全部公告':'すべてのお知らせ',
                '当前暂无公告':'お知らせはありません',
                '合作邀请':'コラボ招待',
                '安全':'セキュリティ',
                '退出登录':'ログアウト',
                '确定要退出登录吗？':'ログアウトしますか？',
                '有人':'誰か',
                '{name} 邀请你加入合作房间':'{name} さんがコラボルームに招待しました',
                '（房间已关闭）':'（ルームは閉鎖済み）',
                '，点击“确定”同意，点击“取消”拒绝。':'。「OK」で承認、「キャンセル」で拒否します。',
                '登录':'ログイン',
                '登录中...':'ログイン中...',
                '用户名':'ユーザー名',
                '密码':'パスワード',
                '如需开通账号，请联系系统管理员。':'アカウント開通は管理者に連絡してください。'
            },
            'ko-KR':{
                'Geek Creative 工作室政务平台 工作日志系统':'Geek Creative 행정 플랫폼 업무 로그 시스템',
                'Geek Creative 工作室政务平台 用户登录':'Geek Creative 행정 플랫폼 로그인',
                '工作室政务平台':'행정 플랫폼',
                '主页':'홈',
                '工作日志':'업무 로그',
                '应用中心':'앱 센터',
                '用户中心':'사용자 센터',
                '当前用户：':'현재 사용자:',
                '用户主页':'홈',
                '公告与通知':'공지',
                '日程表':'캘린더',
                '工作项目':'프로젝트',
                '笔记':'노트',
                '合作房间':'협업 방',
                '您好！':'안녕하세요!',
                '清空通知':'알림 비우기',
                '查看全部公告':'공지 전체 보기',
                '当前暂无公告':'공지 없음',
                '合作邀请':'협업 초대',
                '安全':'보안',
                '退出登录':'로그아웃',
                '确定要退出登录吗？':'로그아웃하시겠습니까?',
                '有人':'누군가',
                '{name} 邀请你加入合作房间':'{name} 님이 협업 방에 초대했습니다',
                '（房间已关闭）':'(방이 닫힘)',
                '，点击“确定”同意，点击“取消”拒绝。':'“확인”으로 수락, “취소”로 거절합니다.',
                '登录':'로그인',
                '登录中...':'로그인 중...',
                '用户名':'사용자 이름',
                '密码':'비밀번호',
                '如需开通账号，请联系系统管理员。':'계정 개설은 관리자에게 문의하세요.'
            },
            'fr-FR':{
                'Geek Creative 工作室政务平台 工作日志系统':'Plateforme administrative Geek Creative - Journal de travail',
                'Geek Creative 工作室政务平台 用户登录':'Plateforme administrative Geek Creative - Connexion',
                '工作室政务平台':'Plateforme administrative',
                '主页':'Accueil',
                '工作日志':'Journal de travail',
                '应用中心':'Centre d’applications',
                '用户中心':'Centre utilisateur',
                '当前用户：':'Utilisateur actuel :',
                '用户主页':'Accueil',
                '公告与通知':'Annonces',
                '日程表':'Calendrier',
                '工作项目':'Projets',
                '笔记':'Notes',
                '合作房间':'Salle de collaboration',
                '您好！':'Bonjour !',
                '清空通知':'Vider les notifications',
                '查看全部公告':'Voir toutes les annonces',
                '当前暂无公告':'Aucune annonce',
                '合作邀请':'Invitations de collaboration',
                '安全':'Sécurité',
                '退出登录':'Se déconnecter',
                '确定要退出登录吗？':'Voulez-vous vous déconnecter ?',
                '有人':'Quelqu’un',
                '{name} 邀请你加入合作房间':'{name} vous invite à rejoindre une salle de collaboration',
                '（房间已关闭）':'(Salle fermée)',
                '，点击“确定”同意，点击“取消”拒绝。':', cliquez sur « OK » pour accepter ou « Annuler » pour refuser.',
                '登录':'Se connecter',
                '登录中...':'Connexion...',
                '用户名':'Nom d’utilisateur',
                '密码':'Mot de passe',
                '如需开通账号，请联系系统管理员。':'Pour obtenir un compte, contactez l’administrateur.'
            },
            'de-DE':{
                'Geek Creative 工作室政务平台 工作日志系统':'Geek Creative Verwaltungsplattform Arbeitslog-System',
                'Geek Creative 工作室政务平台 用户登录':'Geek Creative Verwaltungsplattform Anmeldung',
                '工作室政务平台':'Verwaltungsplattform',
                '主页':'Start',
                '工作日志':'Arbeitsprotokolle',
                '应用中心':'App-Center',
                '用户中心':'Benutzerzentrum',
                '当前用户：':'Aktueller Benutzer:',
                '用户主页':'Start',
                '公告与通知':'Ankündigungen',
                '日程表':'Kalender',
                '工作项目':'Projekte',
                '笔记':'Notizen',
                '合作房间':'Kooperationsraum',
                '您好！':'Hallo!',
                '清空通知':'Benachrichtigungen löschen',
                '查看全部公告':'Alle Ankündigungen',
                '当前暂无公告':'Keine Ankündigungen',
                '合作邀请':'Kooperationsanfragen',
                '安全':'Sicherheit',
                '退出登录':'Abmelden',
                '确定要退出登录吗？':'Möchten Sie sich abmelden?',
                '有人':'Jemand',
                '{name} 邀请你加入合作房间':'{name} hat Sie in einen Kooperationsraum eingeladen',
                '（房间已关闭）':'(Raum geschlossen)',
                '，点击“确定”同意，点击“取消”拒绝。':', klicken Sie auf „OK“, um zu akzeptieren, oder „Abbrechen“, um abzulehnen.',
                '登录':'Anmelden',
                '登录中...':'Anmeldung...',
                '用户名':'Benutzername',
                '密码':'Passwort',
                '如需开通账号，请联系系统管理员。':'Für ein Konto wenden Sie sich an den Administrator.'
            },
            'es-ES':{
                'Geek Creative 工作室政务平台 工作日志系统':'Plataforma administrativa Geek Creative - Sistema de registros',
                'Geek Creative 工作室政务平台 用户登录':'Plataforma administrativa Geek Creative - Iniciar sesión',
                '工作室政务平台':'Plataforma administrativa',
                '主页':'Inicio',
                '工作日志':'Registros de trabajo',
                '应用中心':'Centro de aplicaciones',
                '用户中心':'Centro de usuarios',
                '当前用户：':'Usuario actual:',
                '用户主页':'Inicio',
                '公告与通知':'Anuncios',
                '日程表':'Calendario',
                '工作项目':'Proyectos',
                '笔记':'Notas',
                '合作房间':'Sala de colaboración',
                '您好！':'Hola!',
                '清空通知':'Borrar notificaciones',
                '查看全部公告':'Ver todos los anuncios',
                '当前暂无公告':'No hay anuncios',
                '合作邀请':'Invitaciones de colaboración',
                '安全':'Seguridad',
                '退出登录':'Cerrar sesión',
                '确定要退出登录吗？':'¿Desea cerrar sesión?',
                '有人':'Alguien',
                '{name} 邀请你加入合作房间':'{name} te invitó a una sala de colaboración',
                '（房间已关闭）':'(Sala cerrada)',
                '，点击“确定”同意，点击“取消”拒绝。':', pulsa “Aceptar” para confirmar o “Cancelar” para rechazar.',
                '登录':'Iniciar sesión',
                '登录中...':'Iniciando sesión...',
                '用户名':'Nombre de usuario',
                '密码':'Contraseña',
                '如需开通账号，请联系系统管理员。':'Para obtener una cuenta, contacta al administrador.'
            },
            'ru-RU':{
                'Geek Creative 工作室政务平台 工作日志系统':'Административная платформа Geek Creative — журнал работы',
                'Geek Creative 工作室政务平台 用户登录':'Административная платформа Geek Creative — вход',
                '工作室政务平台':'Административная платформа',
                '主页':'Главная',
                '工作日志':'Рабочие журналы',
                '应用中心':'Центр приложений',
                '用户中心':'Центр пользователя',
                '当前用户：':'Текущий пользователь:',
                '用户主页':'Главная',
                '公告与通知':'Объявления',
                '日程表':'Календарь',
                '工作项目':'Проекты',
                '笔记':'Заметки',
                '合作房间':'Комната сотрудничества',
                '您好！':'Здравствуйте!',
                '清空通知':'Очистить уведомления',
                '查看全部公告':'Все объявления',
                '当前暂无公告':'Нет объявлений',
                '合作邀请':'Приглашения к сотрудничеству',
                '安全':'Безопасность',
                '退出登录':'Выйти',
                '确定要退出登录吗？':'Выйти из системы?',
                '有人':'Кто-то',
                '{name} 邀请你加入合作房间':'{name} пригласил(а) вас в комнату сотрудничества',
                '（房间已关闭）':'(Комната закрыта)',
                '，点击“确定”同意，点击“取消”拒绝。':', нажмите «ОК», чтобы принять, или «Отмена», чтобы отклонить.',
                '登录':'Войти',
                '登录中...':'Вход...',
                '用户名':'Имя пользователя',
                '密码':'Пароль',
                '如需开通账号，请联系系统管理员。':'Чтобы получить доступ, свяжитесь с администратором.'
            },
            'ar-SA':{
                'Geek Creative 工作室政务平台 工作日志系统':'منصة Geek Creative الإدارية - نظام سجل العمل',
                'Geek Creative 工作室政务平台 用户登录':'منصة Geek Creative الإدارية - تسجيل الدخول',
                '工作室政务平台':'المنصة الإدارية',
                '主页':'الرئيسية',
                '工作日志':'سجل العمل',
                '应用中心':'مركز التطبيقات',
                '用户中心':'مركز المستخدم',
                '当前用户：':'المستخدم الحالي:',
                '用户主页':'الرئيسية',
                '公告与通知':'الإعلانات',
                '日程表':'التقويم',
                '工作项目':'المشاريع',
                '笔记':'ملاحظات',
                '合作房间':'غرفة تعاون',
                '您好！':'مرحبًا!',
                '清空通知':'مسح الإشعارات',
                '查看全部公告':'عرض كل الإعلانات',
                '当前暂无公告':'لا توجد إعلانات',
                '合作邀请':'دعوات تعاون',
                '安全':'الأمان',
                '退出登录':'تسجيل الخروج',
                '确定要退出登录吗？':'هل تريد تسجيل الخروج؟',
                '有人':'شخص ما',
                '{name} 邀请你加入合作房间':'{name} دعاك للانضمام إلى غرفة تعاون',
                '（房间已关闭）':'(الغرفة مغلقة)',
                '，点击“确定”同意，点击“取消”拒绝。':'، انقر “موافق” للقبول أو “إلغاء” للرفض.',
                '登录':'تسجيل الدخول',
                '登录中...':'جارٍ تسجيل الدخول...',
                '用户名':'اسم المستخدم',
                '密码':'كلمة المرور',
                '如需开通账号，请联系系统管理员。':'لطلب حساب، تواصل مع المسؤول.'
            },
            'hi-IN':{
                'Geek Creative 工作室政务平台 工作日志系统':'Geek Creative प्रशासन प्लेटफ़ॉर्म कार्य लॉग प्रणाली',
                'Geek Creative 工作室政务平台 用户登录':'Geek Creative प्रशासन प्लेटफ़ॉर्म लॉगिन',
                '工作室政务平台':'प्रशासन प्लेटफ़ॉर्म',
                '主页':'होम',
                '工作日志':'कार्य लॉग',
                '应用中心':'ऐप सेंटर',
                '用户中心':'उपयोगकर्ता केंद्र',
                '当前用户：':'वर्तमान उपयोगकर्ता:',
                '用户主页':'होम',
                '公告与通知':'घोषणाएँ',
                '日程表':'कैलेंडर',
                '工作项目':'परियोजनाएँ',
                '笔记':'नोट्स',
                '合作房间':'सहयोग कक्ष',
                '您好！':'नमस्ते!',
                '清空通知':'सूचनाएँ साफ करें',
                '查看全部公告':'सभी घोषणाएँ देखें',
                '当前暂无公告':'कोई घोषणा नहीं',
                '合作邀请':'सहयोग आमंत्रण',
                '安全':'सुरक्षा',
                '退出登录':'लॉग आउट',
                '确定要退出登录吗？':'क्या आप लॉग आउट करना चाहते हैं?',
                '有人':'कोई',
                '{name} 邀请你加入合作房间':'{name} ने आपको सहयोग कक्ष में आमंत्रित किया',
                '（房间已关闭）':'(कक्ष बंद है)',
                '，点击“确定”同意，点击“取消”拒绝。':'“ठीक है” से स्वीकार करें, “रद्द करें” से अस्वीकार करें।',
                '登录':'लॉगिन',
                '登录中...':'लॉगिन हो रहा है...',
                '用户名':'उपयोगकर्ता नाम',
                '密码':'पासवर्ड',
                '如需开通账号，请联系系统管理员。':'खाता खोलने के लिए व्यवस्थापक से संपर्क करें।'
            }
        };
        var i18nOriginal=new WeakMap();
        var originalTitle=document.title;
        var currentLang='zh-CN';
        function getStoredLang(){
            try{
                var val=localStorage.getItem('gc_lang');
                return val||'zh-CN';
            }catch(e){
                return 'zh-CN';
            }
        }
        function t(key){
            var map=translations[currentLang]||{};
            return map[key]||key;
        }
        function shouldSkipNode(node){
            var parent=node.parentElement;
            if(!parent){
                return true;
            }
            if(parent.closest('script,style,textarea,pre,code,.log-content,.note-content')){
                return true;
            }
            return false;
        }
        function applyLanguage(lang){
            currentLang=lang in translations?lang:'zh-CN';
            document.documentElement.lang=currentLang;
            document.documentElement.dir=currentLang==='ar-SA'?'rtl':'ltr';
            var titleMap=translations[currentLang]||{};
            if(titleMap[originalTitle]){
                document.title=titleMap[originalTitle];
            }else{
                document.title=originalTitle;
            }
            var walker=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT,null,false);
            var node;
            while(node=walker.nextNode()){
                if(shouldSkipNode(node)){
                    continue;
                }
                var original=i18nOriginal.get(node);
                if(!original){
                    i18nOriginal.set(node,node.nodeValue);
                    original=node.nodeValue;
                }
                var trimmed=original.trim();
                if(!trimmed){
                    continue;
                }
                var map=translations[currentLang]||{};
                if(map[trimmed]){
                    var left=original.indexOf(trimmed);
                    var right=original.length-left-trimmed.length;
                    node.nodeValue=original.slice(0,left)+map[trimmed]+original.slice(original.length-right);
                }else{
                    node.nodeValue=original;
                }
            }
            var panel=document.getElementById('lang-panel');
            if(panel){
                var btns=panel.querySelectorAll('button[data-lang]');
                btns.forEach(function(btn){
                    btn.classList.toggle('active',btn.getAttribute('data-lang')===currentLang);
                });
            }
            var placeholders=document.querySelectorAll('[data-i18n-placeholder]');
            placeholders.forEach(function(el){
                var key=el.getAttribute('data-i18n-placeholder');
                if(key){
                    el.setAttribute('placeholder',t(key));
                }
            });
        }
        function setLanguage(lang){
            applyLanguage(lang);
            try{
                localStorage.setItem('gc_lang',currentLang);
            }catch(e){
            }
        }
        window.confirmLogout=function(){
            if(confirm(t('确定要退出登录吗？'))){
                window.location.href='index.php?action=logout';
            }
        };
        var addBtn=document.getElementById('btn-add-log');
        var panel=document.getElementById('add-log-panel');
        if(addBtn&&panel){
            addBtn.addEventListener('click',function(){
                panel.style.display=panel.style.display==='none'?'block':'none';
            });
        }
        if(typeof EasyMDE!=='undefined'){
            var logArea=document.getElementById('log_content');
            if(logArea){
                new EasyMDE({element:logArea});
            }
            var noteArea=document.getElementById('note_content');
            if(noteArea){
                new EasyMDE({element:noteArea});
            }
        }
        if(typeof marked!=='undefined'&&typeof DOMPurify!=='undefined'){
            var nodes=document.querySelectorAll('.log-content[data-markdown],.note-content[data-markdown]');
            nodes.forEach(function(node){
                var raw=node.getAttribute('data-markdown')||'';
                var html=marked.parse(raw);
                node.innerHTML=DOMPurify.sanitize(html);
            });
        }
        var bell=document.getElementById('notice-bell');
        var panelNotice=document.getElementById('notice-panel');
        if(bell&&panelNotice){
            bell.addEventListener('click',function(e){
                e.stopPropagation();
                panelNotice.style.display=panelNotice.style.display==='none'||panelNotice.style.display===''?'block':'none';
            });
            document.addEventListener('click',function(){
                panelNotice.style.display='none';
            });
        }
        var langToggle=document.getElementById('lang-toggle');
        var langPanel=document.getElementById('lang-panel');
        if(langToggle&&langPanel){
            langToggle.addEventListener('click',function(e){
                e.stopPropagation();
                langPanel.style.display=langPanel.style.display==='none'||langPanel.style.display===''?'flex':'none';
            });
            langPanel.addEventListener('click',function(e){
                e.stopPropagation();
                var btn=e.target.closest('button[data-lang]');
                if(!btn){
                    return;
                }
                setLanguage(btn.getAttribute('data-lang'));
                langPanel.style.display='none';
            });
            document.addEventListener('click',function(){
                langPanel.style.display='none';
            });
        }
        setLanguage(getStoredLang());
        if(window.fetch){
            var invitePolling=false;
            function buildInviteText(inv){
                var name=inv&&inv.inviter_name?inv.inviter_name:t('有人');
                var text=t('{name} 邀请你加入合作房间').replace('{name}',name);
                if(inv&&inv.room_status&&parseInt(inv.room_status,10)!==1){
                    text+=t('（房间已关闭）');
                }
                text+=t('，点击“确定”同意，点击“取消”拒绝。');
                return text;
            }
            function handleInvite(inv){
                if(!inv||!inv.id){
                    return;
                }
                var accepted=confirm(buildInviteText(inv));
                var id=inv.id;
                var roomCode=inv.room_code||'';
                var body='invitation_id='+encodeURIComponent(id)+'&decision='+(accepted?'accept':'decline');
                fetch('index.php?api=cooperate&action=respond_invitation',{
                    method:'POST',
                    headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},
                    body:body
                }).then(function(){
                    if(accepted&&roomCode){
                        window.location.href='index.php?page=app_cooperate&invite_room_code='+encodeURIComponent(roomCode)+'&inv_id='+encodeURIComponent(id);
                    }
                }).catch(function(){
                    if(accepted&&roomCode){
                        window.location.href='index.php?page=app_cooperate&invite_room_code='+encodeURIComponent(roomCode)+'&inv_id='+encodeURIComponent(id);
                    }
                });
            }
            function pollInvitations(){
                if(invitePolling){
                    return;
                }
                invitePolling=true;
                fetch('index.php?api=cooperate&action=list_invitations').then(function(resp){
                    invitePolling=false;
                    if(!resp.ok){
                        return null;
                    }
                    return resp.json();
                }).then(function(res){
                    if(!res||!res.success||!res.data){
                        return;
                    }
                    var list=res.data;
                    for(var i=0;i<list.length;i++){
                        var item=list[i];
                        if(item.is_read===0||item.is_read==='0'){
                            (function(it){
                                var id=it.id;
                                fetch('index.php?api=cooperate&action=mark_invitation_read',{
                                    method:'POST',
                                    headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},
                                    body:'invitation_id='+encodeURIComponent(id)
                                }).then(function(){ handleInvite(it); }).catch(function(){ handleInvite(it); });
                            })(item);
                            break;
                        }
                    }
                }).catch(function(){
                    invitePolling=false;
                });
            }
            pollInvitations();
            setInterval(pollInvitations,15000);
        }
        var shareBtn=document.getElementById('note-share-btn');
        var shareModal=document.getElementById('note-share-modal');
        if(shareBtn&&shareModal){
            shareBtn.addEventListener('click',function(){
                var noteId=shareBtn.getAttribute('data-note-id');
                var sharedAll=shareBtn.getAttribute('data-note-shared-all');
                var sharedUsers=shareBtn.getAttribute('data-note-shared-users')||'';
                var inputId=document.getElementById('share_note_id');
                var inputAll=document.getElementById('share_is_all');
                var inputUsers=document.getElementById('share_users');
                if(inputId){
                    inputId.value=noteId;
                }
                if(inputAll){
                    inputAll.checked=sharedAll==='1';
                }
                if(inputUsers){
                    inputUsers.value=sharedUsers;
                }
                shareModal.style.display='flex';
            });
            var cancelBtn=document.getElementById('share_cancel_btn');
            if(cancelBtn){
                cancelBtn.addEventListener('click',function(){
                    shareModal.style.display='none';
                });
            }
            shareModal.addEventListener('click',function(e){
                if(e.target===shareModal){
                    shareModal.style.display='none';
                }
            });
        }
        var toast=document.getElementById('login-success-toast');
        if(toast){
            setTimeout(function(){
                toast.style.transition='opacity .4s ease';
                toast.style.opacity='0';
                setTimeout(function(){
                    if(toast&&toast.parentNode){
                        toast.parentNode.removeChild(toast);
                    }
                },400);
            },8000);
        }
        var loginPage=document.querySelector('.login-page');
        if(loginPage){
            var box=document.querySelector('.login-box');
            if(box){
                box.classList.add('login-box-enter');
            }
            var form=loginPage.querySelector('form');
            if(form){
                var btn=form.querySelector('button[type=\"submit\"]');
                form.addEventListener('submit',function(){
                    if(btn){
                        btn.disabled=true;
                        btn.innerText=t('登录中...');
                    }
                    if(box){
                        box.classList.add('login-box-loading');
                    }
                });
            }
        }
    })();
</script>
</body>
</html>
