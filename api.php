<?php
// api.php - JSON API for Mobile App
// 禁用错误输出到页面，防止 HTML 混入 JSON
ini_set('display_errors', 0);
error_reporting(E_ALL);
ob_start();

function api_fail_json($code, $msg) {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    $payload = ['code' => $code, 'msg' => $msg, 'data' => null];
    echo json_encode($payload);
    exit;
}

set_exception_handler(function ($e) {
    api_fail_json(500, 'Server Error');
});

set_error_handler(function ($severity, $message, $file, $line) {
    api_fail_json(500, 'Server Error');
});

register_shutdown_function(function () {
    $err = error_get_last();
    if ($err) {
        api_fail_json(500, 'Server Error');
    }
});

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Cookie');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Credentials: true');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

if (!file_exists(__DIR__ . '/config.php')) {
    echo json_encode(['code' => 500, 'msg' => 'Config not found']);
    exit;
}
require_once __DIR__ . '/config.php';

// Initialize Session
if (session_status() === PHP_SESSION_NONE) {
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    // Ensure cookie settings are compatible with mobile app (which might use a different domain or localhost)
    // For local dev, we might need relaxed cookie params, but here we stick to config.php's defaults usually.
    // However, config.php does session_start(). Let's check if it did.
    // config.php usually contains session logic.
}

// Helper to get DB
try {
    $pdo = db();
} catch (Exception $e) {
    echo json_encode(['code' => 500, 'msg' => 'DB Connection Failed']);
    exit;
}

function api_set_cookie_compat($name, $value, $expires, $path, $secure, $httponly, $samesite)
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
function api_set_user_auth_cookie($token)
{
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    api_set_cookie_compat('gc_auth', $token, time() + 2592000, '/', $secure, true, 'Lax');
}
function api_generate_token($length = 32)
{
    try {
        $bytes = random_bytes($length);
        return bin2hex($bytes);
    } catch (Exception $e) {
    }
    if (function_exists('openssl_random_pseudo_bytes')) {
        $bytes = openssl_random_pseudo_bytes($length);
        if ($bytes !== false) {
            return bin2hex($bytes);
        }
    }
    return hash('sha256', uniqid('', true) . microtime(true) . mt_rand());
}

try {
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
} catch (Exception $e) {
}

$action = isset($_GET['action']) ? $_GET['action'] : '';
$response = ['code' => 0, 'msg' => 'Success', 'data' => null];

// Helper for current user
function api_current_user() {
    return isset($_SESSION['user']) ? $_SESSION['user'] : null;
}

function api_client_ip() {
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($parts[0]);
    }
    return !empty($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
}

function api_log($module, $action, $detail = null) {
    global $pdo, $DB_PREFIX;
    try {
        $u = api_current_user();
        $uid = $u ? (int)$u['id'] : null;
        $uname = $u ? (string)$u['username'] : null;
        $ip = api_client_ip();
        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("INSERT INTO `{$DB_PREFIX}operation_logs` (`user_id`,`username`,`is_admin`,`module`,`action`,`detail`,`ip`,`created_at`) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute([$uid, $uname, 0, $module, $action, $detail, $ip, $now]);
    } catch (Exception $e) {
    }
}

try {
    switch ($action) {
        case 'check_update':
            $file = __DIR__ . '/update.json';
            if (!file_exists($file)) {
                $response['data'] = ['has_update' => false];
                break;
            }
            $raw = @file_get_contents($file);
            $cfg = json_decode($raw, true);
            if (!$cfg || !is_array($cfg)) {
                $response['data'] = ['has_update' => false];
                break;
            }
            $latestCode = isset($cfg['version_code']) ? (int)$cfg['version_code'] : 0;
            $latestName = isset($cfg['version_name']) ? (string)$cfg['version_name'] : '';
            $apkUrl = isset($cfg['apk_url']) ? (string)$cfg['apk_url'] : '';
            $changelog = isset($cfg['changelog']) ? (string)$cfg['changelog'] : '';
            $force = !empty($cfg['force']);

            $clientCode = isset($_GET['version_code']) ? (int)$_GET['version_code'] : 0;
            $hasUpdate = $latestCode > 0 && $apkUrl !== '' && $latestCode > $clientCode;
            $response['data'] = [
                'has_update' => $hasUpdate,
                'version_code' => $latestCode,
                'version_name' => $latestName,
                'apk_url' => $apkUrl,
                'changelog' => $changelog,
                'force' => $force
            ];
            break;

        case 'login':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed');
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $username = isset($input['username']) ? trim($input['username']) : '';
            $password = isset($input['password']) ? $input['password'] : '';

            if (empty($username) || empty($password)) {
                throw new Exception('用户名或密码不能为空');
            }

            $stmt = $pdo->prepare("SELECT * FROM `{$DB_PREFIX}users` WHERE `username` = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                $_SESSION['user'] = [
                    'id' => (int)$user['id'],
                    'username' => (string)$user['username'],
                    'email' => isset($user['email']) ? (string)$user['email'] : null,
                    'is_admin' => (int)$user['is_admin']
                ];
                api_log('auth', 'login', 'mobile');
                $response['data'] = [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'email' => $user['email'],
                    'is_admin' => $user['is_admin'],
                    'session_id' => session_id()
                ];
            } else {
                throw new Exception('用户名或密码错误');
            }
            break;

        case 'logout':
            api_log('auth', 'logout', 'mobile');
            session_destroy();
            break;

        case 'check_login':
            $u = api_current_user();
            if ($u) {
                $response['data'] = [
                    'id' => $u['id'],
                    'username' => $u['username'],
                    'is_admin' => $u['is_admin']
                ];
            } else {
                $response['code'] = 401;
                $response['msg'] = 'Not logged in';
            }
            break;

        case 'twofactor_poll':
            $rid = isset($_GET['rid']) ? (int)$_GET['rid'] : 0;
            $pt = isset($_GET['pt']) ? (string)$_GET['pt'] : '';
            if ($rid <= 0 || $pt === '') {
                throw new Exception('参数错误', 400);
            }
            $stmt = $pdo->prepare("SELECT `id`,`type`,`status`,`expires_at` FROM `{$DB_PREFIX}twofactor_requests` WHERE `id` = ? AND `poll_token` = ? LIMIT 1");
            $stmt->execute([$rid, $pt]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new Exception('请求不存在', 404);
            }
            $now = date('Y-m-d H:i:s');
            $status = (string)$row['status'];
            if ($status === 'pending' && $row['expires_at'] < $now) {
                try {
                    $pdo->prepare("UPDATE `{$DB_PREFIX}twofactor_requests` SET `status` = 'expired' WHERE `id` = ?")->execute([$rid]);
                } catch (Exception $e) {
                }
                $status = 'expired';
            }
            if ($status !== 'pending') {
                if (!empty($row['type']) && $row['type'] === 'bind') {
                    if (isset($_SESSION['twofa_bind'])) {
                        $_SESSION['twofa_bind'] = null;
                    }
                }
            }
            $response['data'] = ['status' => $status, 'type' => (string)$row['type']];
            break;

        case 'twofactor_finalize_login':
            $rid = isset($_GET['rid']) ? (int)$_GET['rid'] : 0;
            $pt = isset($_GET['pt']) ? (string)$_GET['pt'] : '';
            if ($rid <= 0 || $pt === '') {
                throw new Exception('参数错误', 400);
            }
            $stmt = $pdo->prepare("SELECT * FROM `{$DB_PREFIX}twofactor_requests` WHERE `id` = ? AND `poll_token` = ? AND `type` = 'login' LIMIT 1");
            $stmt->execute([$rid, $pt]);
            $req = $stmt->fetch();
            if (!$req) {
                throw new Exception('请求不存在', 404);
            }
            $now = date('Y-m-d H:i:s');
            if ((string)$req['status'] !== 'approved') {
                if ((string)$req['status'] === 'pending' && (string)$req['expires_at'] < $now) {
                    try {
                        $pdo->prepare("UPDATE `{$DB_PREFIX}twofactor_requests` SET `status` = 'expired' WHERE `id` = ?")->execute([$rid]);
                    } catch (Exception $e) {
                    }
                }
                throw new Exception('尚未通过二次认证', 400);
            }
            if (!empty($req['web_session_id']) && (string)$req['web_session_id'] !== session_id()) {
                throw new Exception('会话不匹配', 403);
            }
            $stmtU = $pdo->prepare("SELECT `id`,`username`,`email`,`is_admin`,`last_login_ip`,`last_login_time` FROM `{$DB_PREFIX}users` WHERE `id` = ? LIMIT 1");
            $stmtU->execute([(int)$req['user_id']]);
            $user = $stmtU->fetch();
            if (!$user) {
                throw new Exception('用户不存在', 404);
            }
            $_SESSION['user'] = [
                'id' => (int)$user['id'],
                'username' => (string)$user['username'],
                'email' => isset($user['email']) ? (string)$user['email'] : null,
                'is_admin' => (int)$user['is_admin']
            ];
            $_SESSION['login_success'] = 1;
            if (isset($_SESSION['twofa_pending'])) {
                $_SESSION['twofa_pending'] = null;
            }
            $clientIp = !empty($req['web_ip']) ? (string)$req['web_ip'] : api_client_ip();
            $nowLogin = date('Y-m-d H:i:s');
            try {
                $stmtLogin = $pdo->prepare("UPDATE `{$DB_PREFIX}users` SET `prev_login_ip` = `last_login_ip`, `prev_login_time` = `last_login_time`, `last_login_ip` = ?, `last_login_time` = ? WHERE `id` = ?");
                $stmtLogin->execute([$clientIp, $nowLogin, (int)$user['id']]);
            } catch (Exception $e) {
            }
            try {
                $authToken = api_generate_token(32);
                api_set_user_auth_cookie($authToken);
                $stmtActive = $pdo->prepare("INSERT INTO `{$DB_PREFIX}active_sessions` (`user_id`,`session_id`,`auth_token`,`created_at`) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE `session_id` = VALUES(`session_id`), `auth_token` = VALUES(`auth_token`), `created_at` = VALUES(`created_at`)");
                $stmtActive->execute([(int)$user['id'], session_id(), $authToken, $nowLogin]);
            } catch (Exception $e) {
            }
            if (!empty($req['web_device_id'])) {
                try {
                    $stmtTrust = $pdo->prepare("INSERT INTO `{$DB_PREFIX}trusted_devices` (`user_id`,`web_device_id`,`first_seen_at`,`last_seen_at`,`last_ip`) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE `last_seen_at` = VALUES(`last_seen_at`), `last_ip` = VALUES(`last_ip`)");
                    $stmtTrust->execute([(int)$user['id'], (string)$req['web_device_id'], $nowLogin, $nowLogin, $clientIp]);
                } catch (Exception $e) {
                }
            }
            try {
                $pdo->prepare("DELETE FROM `{$DB_PREFIX}twofactor_requests` WHERE `id` = ?")->execute([$rid]);
            } catch (Exception $e) {
            }
            $response['data'] = ['logged_in' => true];
            break;

        case 'twofactor_poll':
            $rid = isset($_GET['rid']) ? (int)$_GET['rid'] : 0;
            $pt = isset($_GET['pt']) ? (string)$_GET['pt'] : '';
            if ($rid <= 0 || $pt === '') {
                api_fail_json(400, 'Invalid params');
            }
            $stmt = $pdo->prepare("SELECT `status` FROM `{$DB_PREFIX}twofactor_requests` WHERE `id` = ? AND `poll_token` = ? LIMIT 1");
            $stmt->execute([$rid, $pt]);
            $row = $stmt->fetch();
            if (!$row) {
                api_fail_json(404, 'Request not found');
            }
            $response['data'] = ['status' => $row['status']];
            break;

        case 'twofactor_bind_confirm':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $rid = isset($input['rid']) ? (int)$input['rid'] : 0;
            $ct = isset($input['ct']) ? (string)$input['ct'] : '';
            $deviceId = isset($input['device_id']) ? (string)$input['device_id'] : '';
            $deviceName = isset($input['device_name']) ? (string)$input['device_name'] : '';
            if ($rid <= 0 || $ct === '' || $deviceId === '') {
                throw new Exception('参数错误', 400);
            }
            if ($deviceName === '') {
                $deviceName = '手机认证器';
            }
            $stmt = $pdo->prepare("SELECT * FROM `{$DB_PREFIX}twofactor_requests` WHERE `id` = ? AND `type` = 'bind' AND `user_id` = ? AND `challenge_token` = ? LIMIT 1");
            $stmt->execute([$rid, (int)$u['id'], $ct]);
            $req = $stmt->fetch();
            if (!$req) {
                throw new Exception('请求不存在', 404);
            }
            $now = date('Y-m-d H:i:s');
            if ((string)$req['status'] !== 'pending') {
                throw new Exception('请求已处理', 400);
            }
            if ((string)$req['expires_at'] < $now) {
                try {
                    $pdo->prepare("UPDATE `{$DB_PREFIX}twofactor_requests` SET `status` = 'expired' WHERE `id` = ?")->execute([$rid]);
                } catch (Exception $e) {
                }
                throw new Exception('请求已过期', 400);
            }
            $mode = 'every_login';
            try {
                $stmtMode = $pdo->prepare("SELECT `mode` FROM `{$DB_PREFIX}user_2fa` WHERE `user_id` = ? LIMIT 1");
                $stmtMode->execute([(int)$u['id']]);
                $rm = $stmtMode->fetch();
                if ($rm && !empty($rm['mode'])) {
                    $mode = (string)$rm['mode'];
                }
            } catch (Exception $e) {
            }
            $secret = api_generate_token(32);
            try {
                $stmtUp = $pdo->prepare("INSERT INTO `{$DB_PREFIX}user_2fa` (`user_id`,`enabled`,`mode`,`device_id`,`device_name`,`device_secret`,`bound_at`,`updated_at`) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE `enabled` = 1, `device_id` = VALUES(`device_id`), `device_name` = VALUES(`device_name`), `device_secret` = VALUES(`device_secret`), `bound_at` = VALUES(`bound_at`), `updated_at` = VALUES(`updated_at`)");
                $stmtUp->execute([(int)$u['id'], 1, $mode, $deviceId, $deviceName, $secret, $now, $now]);
            } catch (Exception $e) {
                throw new Exception('绑定失败', 500);
            }
            try {
                $stmtOk = $pdo->prepare("UPDATE `{$DB_PREFIX}twofactor_requests` SET `status` = 'approved', `approved_at` = ?, `approved_device_id` = ? WHERE `id` = ?");
                $stmtOk->execute([$now, $deviceId, $rid]);
            } catch (Exception $e) {
            }
            $response['data'] = ['bound' => true, 'device_secret' => $secret];
            break;

        case 'twofactor_login_approve':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $rid = isset($input['rid']) ? (int)$input['rid'] : 0;
            $ct = isset($input['ct']) ? (string)$input['ct'] : '';
            $deviceId = isset($input['device_id']) ? (string)$input['device_id'] : '';
            $sig = isset($input['sig']) ? (string)$input['sig'] : '';
            if ($rid <= 0 || $ct === '' || $deviceId === '' || $sig === '') {
                throw new Exception('参数错误', 400);
            }
            $stmt = $pdo->prepare("SELECT * FROM `{$DB_PREFIX}twofactor_requests` WHERE `id` = ? AND `type` = 'login' AND `challenge_token` = ? LIMIT 1");
            $stmt->execute([$rid, $ct]);
            $req = $stmt->fetch();
            if (!$req) {
                throw new Exception('请求不存在', 404);
            }
            if ((int)$req['user_id'] !== (int)$u['id']) {
                throw new Exception('无权限', 403);
            }
            $now = date('Y-m-d H:i:s');
            if ((string)$req['status'] !== 'pending') {
                throw new Exception('请求已处理', 400);
            }
            if ((string)$req['expires_at'] < $now) {
                try {
                    $pdo->prepare("UPDATE `{$DB_PREFIX}twofactor_requests` SET `status` = 'expired' WHERE `id` = ?")->execute([$rid]);
                } catch (Exception $e) {
                }
                throw new Exception('请求已过期', 400);
            }
            $stmt2 = $pdo->prepare("SELECT `enabled`,`device_id`,`device_secret` FROM `{$DB_PREFIX}user_2fa` WHERE `user_id` = ? LIMIT 1");
            $stmt2->execute([(int)$u['id']]);
            $twofa = $stmt2->fetch();
            if (!$twofa || (int)$twofa['enabled'] !== 1 || empty($twofa['device_id']) || empty($twofa['device_secret'])) {
                throw new Exception('未启用二次认证', 400);
            }
            if ((string)$twofa['device_id'] !== $deviceId) {
                throw new Exception('认证设备不匹配', 403);
            }
            $expected = hash_hmac('sha256', $rid . '|' . $ct, (string)$twofa['device_secret']);
            if (!hash_equals($expected, $sig)) {
                throw new Exception('签名校验失败', 403);
            }
            try {
                $stmtOk = $pdo->prepare("UPDATE `{$DB_PREFIX}twofactor_requests` SET `status` = 'approved', `approved_at` = ?, `approved_device_id` = ? WHERE `id` = ?");
                $stmtOk->execute([$now, $deviceId, $rid]);
            } catch (Exception $e) {
            }
            $response['data'] = ['approved' => true];
            break;

        case 'change_password':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $oldPwd = isset($input['old_password']) ? (string)$input['old_password'] : '';
            $newPwd = isset($input['new_password']) ? (string)$input['new_password'] : '';
            if (trim($oldPwd) === '' || trim($newPwd) === '') {
                throw new Exception('旧密码和新密码不能为空', 400);
            }
            $stmt = $pdo->prepare("SELECT `id`,`password_hash` FROM `{$DB_PREFIX}users` WHERE `id` = ? LIMIT 1");
            $stmt->execute([(int)$u['id']]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new Exception('用户不存在', 404);
            }
            if (!password_verify($oldPwd, $row['password_hash'])) {
                throw new Exception('旧密码不正确', 400);
            }
            $hash = password_hash($newPwd, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE `{$DB_PREFIX}users` SET `password_hash` = ? WHERE `id` = ? LIMIT 1");
            $stmt->execute([$hash, (int)$u['id']]);
            api_log('auth', 'change_password', 'mobile');
            $response['data'] = ['updated' => true];
            break;

        case 'login_logs':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $stmt = $pdo->prepare("SELECT `id`,`module`,`action`,`ip`,`created_at` FROM `{$DB_PREFIX}operation_logs` WHERE `user_id` = ? AND `module` = 'auth' AND (`action` = 'login' OR `action` = 'logout' OR `action` = 'change_password') ORDER BY `id` DESC LIMIT 50");
            $stmt->execute([(int)$u['id']]);
            $response['data'] = $stmt->fetchAll();
            break;

        case 'announcements':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            
            $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
            $pageSize = 20;
            $offset = ($page - 1) * $pageSize;
            $now = date('Y-m-d H:i:s');

            $stmt = $pdo->prepare("SELECT `id`,`title`,`publish_time`,`expire_time`,`created_by_name` FROM `{$DB_PREFIX}announcements` WHERE `status` = 1 AND (`publish_time` IS NULL OR `publish_time` <= ?) AND (`expire_time` IS NULL OR `expire_time` > ?) ORDER BY `publish_time` DESC, `id` DESC LIMIT $offset, $pageSize");
            $stmt->execute([$now, $now]);
            $list = $stmt->fetchAll();
            $response['data'] = $list;
            break;

        case 'announcement_detail':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
            $now = date('Y-m-d H:i:s');
            
            $stmt = $pdo->prepare("SELECT `id`,`title`,`content_html`,`publish_time`,`expire_time`,`created_by_name`,`created_at` FROM `{$DB_PREFIX}announcements` WHERE `id` = ? AND `status` = 1");
            $stmt->execute([$id]);
            $detail = $stmt->fetch();
            
            if (!$detail) {
                throw new Exception('公告不存在或已失效');
            }
            
            // Record read
            try {
                $stmtRead = $pdo->prepare("INSERT IGNORE INTO `{$DB_PREFIX}announcement_reads` (`user_id`,`announcement_id`,`read_at`) VALUES (?,?,?)");
                $stmtRead->execute([$u['id'], $detail['id'], date('Y-m-d H:i:s')]);
            } catch (Exception $e) {}

            $response['data'] = $detail;
            break;
            
        case 'projects':
             $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $stmt = $pdo->prepare("SELECT `id`,`name`,`description`,`owner_id`,`owner_name`,`collaborators`,`start_date`,`end_date`,`status`,`created_at`,`updated_at` FROM `{$DB_PREFIX}projects` WHERE `owner_id` = ? OR FIND_IN_SET(?, `collaborators`) ORDER BY `created_at` DESC");
            $stmt->execute([(int)$u['id'], (string)$u['username']]);
            $projects = $stmt->fetchAll();
            $response['data'] = $projects;
            break;

        case 'calendar':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $start = isset($_GET['start']) ? $_GET['start'] : null;
            $end = isset($_GET['end']) ? $_GET['end'] : null;
            if ($start === null || $end === null) {
                $start = date('Y-m-01');
                $end = date('Y-m-t');
            }
            $stmt = $pdo->prepare("SELECT `id`,`user_id`,`title`,`start_time`,`end_time`,`location`,`description`,`visibility` FROM `{$DB_PREFIX}calendar_events` WHERE (`user_id` = ? OR `visibility` = 1) AND `start_time` >= ? AND `start_time` <= ? ORDER BY `start_time` ASC");
            $stmt->execute([(int)$u['id'], $start . ' 00:00:00', $end . ' 23:59:59']);
            $response['data'] = $stmt->fetchAll();
            break;

        case 'notes':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $stmt = $pdo->prepare("SELECT `id`,`title`,`category`,`is_shared_all`,`shared_usernames`,`user_id`,`created_at`,`updated_at` FROM `{$DB_PREFIX}notes` WHERE `user_id` = ? OR `is_shared_all` = 1 OR (`shared_usernames` IS NOT NULL AND `shared_usernames` <> '' AND (FIND_IN_SET(?, `shared_usernames`) OR FIND_IN_SET(?, `shared_usernames`))) ORDER BY `created_at` DESC");
            $stmt->execute([(int)$u['id'], (string)$u['username'], (string)$u['username']]);
            $response['data'] = $stmt->fetchAll();
            break;

        case 'logs':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $stmt = $pdo->prepare("SELECT `id`,`user_id`,`title`,`content`,`created_at` FROM `{$DB_PREFIX}logs` WHERE `user_id` = ? ORDER BY `created_at` DESC, `id` DESC LIMIT 50");
            $stmt->execute([(int)$u['id']]);
            $response['data'] = $stmt->fetchAll();
            break;

        case 'create_project':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $name = isset($input['name']) ? trim($input['name']) : '';
            $description = isset($input['description']) ? trim((string)$input['description']) : null;
            $startDate = isset($input['start_date']) ? trim((string)$input['start_date']) : null;
            $endDate = isset($input['end_date']) ? trim((string)$input['end_date']) : null;
            $status = isset($input['status']) ? trim((string)$input['status']) : '进行中';
            $collaborators = isset($input['collaborators']) ? trim((string)$input['collaborators']) : null;

            if ($name === '') {
                throw new Exception('项目名称不能为空', 400);
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("INSERT INTO `{$DB_PREFIX}projects` (`name`,`description`,`owner_id`,`owner_name`,`collaborators`,`start_date`,`end_date`,`status`,`created_at`,`updated_at`) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([
                $name,
                $description,
                (int)$u['id'],
                (string)$u['username'],
                $collaborators,
                $startDate !== '' ? $startDate : null,
                $endDate !== '' ? $endDate : null,
                $status !== '' ? $status : '进行中',
                $now,
                $now
            ]);
            $response['data'] = ['id' => (int)$pdo->lastInsertId()];
            break;

        case 'project_detail':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
            if ($id <= 0) {
                throw new Exception('无效的项目ID', 400);
            }
            $stmt = $pdo->prepare("SELECT `id`,`name`,`description`,`owner_id`,`owner_name`,`collaborators`,`start_date`,`end_date`,`status`,`created_at`,`updated_at` FROM `{$DB_PREFIX}projects` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new Exception('项目不存在', 404);
            }
            if ((int)$row['owner_id'] !== (int)$u['id']) {
                $collabs = isset($row['collaborators']) ? (string)$row['collaborators'] : '';
                $isCollab = $collabs !== '' && strpos(',' . $collabs . ',', ',' . (string)$u['username'] . ',') !== false;
                if (!$isCollab) {
                    throw new Exception('无权限', 403);
                }
            }
            $response['data'] = $row;
            break;

        case 'create_calendar_event':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $title = isset($input['title']) ? trim((string)$input['title']) : '';
            $startTime = isset($input['start_time']) ? trim((string)$input['start_time']) : '';
            $endTime = isset($input['end_time']) ? trim((string)$input['end_time']) : null;
            $location = isset($input['location']) ? trim((string)$input['location']) : null;
            $description = isset($input['description']) ? trim((string)$input['description']) : null;
            $visibility = isset($input['visibility']) ? (int)$input['visibility'] : 0;

            if ($title === '' || $startTime === '') {
                throw new Exception('标题和开始时间不能为空', 400);
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("INSERT INTO `{$DB_PREFIX}calendar_events` (`user_id`,`title`,`start_time`,`end_time`,`location`,`description`,`visibility`,`created_at`,`updated_at`) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->execute([
                (int)$u['id'],
                $title,
                $startTime,
                $endTime !== '' ? $endTime : null,
                $location !== '' ? $location : null,
                $description !== '' ? $description : null,
                $visibility ? 1 : 0,
                $now,
                $now
            ]);
            $response['data'] = ['id' => (int)$pdo->lastInsertId()];
            break;

        case 'create_note':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $title = isset($input['title']) ? trim((string)$input['title']) : '';
            $content = isset($input['content_markdown']) ? (string)$input['content_markdown'] : '';
            $category = isset($input['category']) ? trim((string)$input['category']) : null;
            $isSharedAll = !empty($input['is_shared_all']) ? 1 : 0;
            $sharedUsernames = isset($input['shared_usernames']) ? trim((string)$input['shared_usernames']) : null;

            if ($title === '' || trim($content) === '') {
                throw new Exception('标题和内容不能为空', 400);
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("INSERT INTO `{$DB_PREFIX}notes` (`user_id`,`title`,`content_markdown`,`category`,`is_shared_all`,`shared_usernames`,`created_at`,`updated_at`) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->execute([
                (int)$u['id'],
                $title,
                $content,
                $category !== '' ? $category : null,
                $isSharedAll,
                $sharedUsernames !== '' ? $sharedUsernames : null,
                $now,
                $now
            ]);
            $response['data'] = ['id' => (int)$pdo->lastInsertId()];
            break;

        case 'note_detail':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
            if ($id <= 0) {
                throw new Exception('无效的笔记ID', 400);
            }
            $stmt = $pdo->prepare("SELECT `id`,`user_id`,`title`,`content_markdown`,`category`,`is_shared_all`,`shared_usernames`,`created_at`,`updated_at` FROM `{$DB_PREFIX}notes` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new Exception('笔记不存在', 404);
            }
            $ownerOk = (int)$row['user_id'] === (int)$u['id'];
            $shareAllOk = (int)$row['is_shared_all'] === 1;
            $sharedUsernamesVal = isset($row['shared_usernames']) ? (string)$row['shared_usernames'] : '';
            $sharedOk = $sharedUsernamesVal !== '' && strpos(',' . $sharedUsernamesVal . ',', ',' . (string)$u['username'] . ',') !== false;
            if (!$ownerOk && !$shareAllOk && !$sharedOk) {
                throw new Exception('无权限', 403);
            }
            $response['data'] = $row;
            break;

        case 'note_versions':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
            if ($id <= 0) {
                throw new Exception('无效的笔记ID', 400);
            }
            $stmt = $pdo->prepare("SELECT `user_id`,`is_shared_all`,`shared_usernames` FROM `{$DB_PREFIX}notes` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$id]);
            $noteRow = $stmt->fetch();
            if (!$noteRow) {
                throw new Exception('笔记不存在', 404);
            }
            $ownerOk = (int)$noteRow['user_id'] === (int)$u['id'];
            $shareAllOk = (int)$noteRow['is_shared_all'] === 1;
            $sharedUsernamesVal = isset($noteRow['shared_usernames']) ? (string)$noteRow['shared_usernames'] : '';
            $sharedOk = $sharedUsernamesVal !== '' && strpos(',' . $sharedUsernamesVal . ',', ',' . (string)$u['username'] . ',') !== false;
            if (!$ownerOk && !$shareAllOk && !$sharedOk) {
                throw new Exception('无权限', 403);
            }
            $stmt = $pdo->prepare("SELECT `id`,`note_id`,`version_no`,`created_at` FROM `{$DB_PREFIX}note_versions` WHERE `note_id` = ? ORDER BY `version_no` DESC LIMIT 50");
            $stmt->execute([$id]);
            $response['data'] = $stmt->fetchAll();
            break;

        case 'note_version_detail':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $versionId = isset($_GET['version_id']) ? (int)$_GET['version_id'] : 0;
            if ($versionId <= 0) {
                throw new Exception('无效的版本ID', 400);
            }
            $stmt = $pdo->prepare("SELECT v.`id`,v.`note_id`,v.`version_no`,v.`content_markdown`,v.`created_at`,n.`user_id`,n.`is_shared_all`,n.`shared_usernames` FROM `{$DB_PREFIX}note_versions` v INNER JOIN `{$DB_PREFIX}notes` n ON n.`id` = v.`note_id` WHERE v.`id` = ? LIMIT 1");
            $stmt->execute([$versionId]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new Exception('版本不存在', 404);
            }
            $ownerOk = (int)$row['user_id'] === (int)$u['id'];
            $shareAllOk = (int)$row['is_shared_all'] === 1;
            $sharedUsernamesVal = isset($row['shared_usernames']) ? (string)$row['shared_usernames'] : '';
            $sharedOk = $sharedUsernamesVal !== '' && strpos(',' . $sharedUsernamesVal . ',', ',' . (string)$u['username'] . ',') !== false;
            if (!$ownerOk && !$shareAllOk && !$sharedOk) {
                throw new Exception('无权限', 403);
            }
            $response['data'] = [
                'id' => (int)$row['id'],
                'note_id' => (int)$row['note_id'],
                'version_no' => (int)$row['version_no'],
                'content_markdown' => (string)$row['content_markdown'],
                'created_at' => (string)$row['created_at']
            ];
            break;

        case 'update_note':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : 0;
            $title = isset($input['title']) ? trim((string)$input['title']) : '';
            $content = isset($input['content_markdown']) ? (string)$input['content_markdown'] : '';
            $category = isset($input['category']) ? trim((string)$input['category']) : null;
            $isSharedAll = !empty($input['is_shared_all']) ? 1 : 0;
            $sharedUsernames = isset($input['shared_usernames']) ? trim((string)$input['shared_usernames']) : null;

            if ($id <= 0) {
                throw new Exception('无效的笔记ID', 400);
            }
            if ($title === '' || trim($content) === '') {
                throw new Exception('标题和内容不能为空', 400);
            }
            $stmt = $pdo->prepare("SELECT `user_id`,`content_markdown` FROM `{$DB_PREFIX}notes` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new Exception('笔记不存在', 404);
            }
            if ((int)$row['user_id'] !== (int)$u['id']) {
                throw new Exception('无权限', 403);
            }

            $oldContent = (string)$row['content_markdown'];
            $now = date('Y-m-d H:i:s');
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("SELECT COALESCE(MAX(`version_no`), 0) AS v FROM `{$DB_PREFIX}note_versions` WHERE `note_id` = ?");
                $stmt->execute([$id]);
                $v = (int)$stmt->fetchColumn();
                $stmt = $pdo->prepare("INSERT INTO `{$DB_PREFIX}note_versions` (`note_id`,`version_no`,`content_markdown`,`created_at`) VALUES (?,?,?,?)");
                $stmt->execute([$id, $v + 1, $oldContent, $now]);

                $stmt = $pdo->prepare("UPDATE `{$DB_PREFIX}notes` SET `title` = ?, `content_markdown` = ?, `category` = ?, `is_shared_all` = ?, `shared_usernames` = ?, `updated_at` = ? WHERE `id` = ? LIMIT 1");
                $stmt->execute([
                    $title,
                    $content,
                    $category !== '' ? $category : null,
                    $isSharedAll,
                    $sharedUsernames !== '' ? $sharedUsernames : null,
                    $now,
                    $id
                ]);
                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            $response['data'] = ['id' => $id];
            break;

        case 'delete_note':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : 0;
            if ($id <= 0) {
                throw new Exception('无效的笔记ID', 400);
            }
            $stmt = $pdo->prepare("DELETE FROM `{$DB_PREFIX}notes` WHERE `id` = ? AND `user_id` = ? LIMIT 1");
            $stmt->execute([$id, (int)$u['id']]);
            $response['data'] = ['deleted' => $stmt->rowCount() > 0];
            break;

        case 'update_calendar_event':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : 0;
            $title = isset($input['title']) ? trim((string)$input['title']) : '';
            $startTime = isset($input['start_time']) ? trim((string)$input['start_time']) : '';
            $endTime = isset($input['end_time']) ? trim((string)$input['end_time']) : null;
            $location = isset($input['location']) ? trim((string)$input['location']) : null;
            $description = isset($input['description']) ? trim((string)$input['description']) : null;
            if ($id <= 0) {
                throw new Exception('无效的日程ID', 400);
            }
            if ($title === '' || $startTime === '') {
                throw new Exception('标题和开始时间不能为空', 400);
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("UPDATE `{$DB_PREFIX}calendar_events` SET `title` = ?, `start_time` = ?, `end_time` = ?, `location` = ?, `description` = ?, `updated_at` = ? WHERE `id` = ? AND `user_id` = ? LIMIT 1");
            $stmt->execute([
                $title,
                $startTime,
                $endTime !== '' ? $endTime : null,
                $location !== '' ? $location : null,
                $description !== '' ? $description : null,
                $now,
                $id,
                (int)$u['id']
            ]);
            $response['data'] = ['updated' => $stmt->rowCount() > 0];
            break;

        case 'delete_calendar_event':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : 0;
            if ($id <= 0) {
                throw new Exception('无效的日程ID', 400);
            }
            $stmt = $pdo->prepare("DELETE FROM `{$DB_PREFIX}calendar_events` WHERE `id` = ? AND `user_id` = ? LIMIT 1");
            $stmt->execute([$id, (int)$u['id']]);
            $response['data'] = ['deleted' => $stmt->rowCount() > 0];
            break;

        case 'set_project_collaborators':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : 0;
            $collaborators = isset($input['collaborators']) ? trim((string)$input['collaborators']) : '';
            if ($id <= 0) {
                throw new Exception('无效的项目ID', 400);
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("UPDATE `{$DB_PREFIX}projects` SET `collaborators` = ?, `updated_at` = ? WHERE `id` = ? AND `owner_id` = ? LIMIT 1");
            $stmt->execute([$collaborators !== '' ? $collaborators : null, $now, $id, (int)$u['id']]);
            $response['data'] = ['updated' => $stmt->rowCount() > 0];
            break;

        case 'list_project_followups':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $projectId = isset($_GET['project_id']) ? (int)$_GET['project_id'] : 0;
            if ($projectId <= 0) {
                throw new Exception('无效的项目ID', 400);
            }
            $stmt = $pdo->prepare("SELECT `owner_id`,`collaborators` FROM `{$DB_PREFIX}projects` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$projectId]);
            $p = $stmt->fetch();
            if (!$p) {
                throw new Exception('项目不存在', 404);
            }
            if ((int)$p['owner_id'] !== (int)$u['id']) {
                $collabs = isset($p['collaborators']) ? (string)$p['collaborators'] : '';
                $isCollab = $collabs !== '' && strpos(',' . $collabs . ',', ',' . (string)$u['username'] . ',') !== false;
                if (!$isCollab) {
                    throw new Exception('无权限', 403);
                }
            }
            $stmt = $pdo->prepare("SELECT `id`,`project_id`,`user_id`,`user_name`,`content_markdown`,`created_at` FROM `{$DB_PREFIX}project_followups` WHERE `project_id` = ? ORDER BY `id` DESC LIMIT 100");
            $stmt->execute([$projectId]);
            $response['data'] = $stmt->fetchAll();
            break;

        case 'add_project_followup':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $projectId = isset($input['project_id']) ? (int)$input['project_id'] : 0;
            $content = isset($input['content_markdown']) ? trim((string)$input['content_markdown']) : '';
            if ($projectId <= 0) {
                throw new Exception('无效的项目ID', 400);
            }
            if ($content === '') {
                throw new Exception('跟进内容不能为空', 400);
            }
            $stmt = $pdo->prepare("SELECT `owner_id`,`collaborators` FROM `{$DB_PREFIX}projects` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$projectId]);
            $p = $stmt->fetch();
            if (!$p) {
                throw new Exception('项目不存在', 404);
            }
            if ((int)$p['owner_id'] !== (int)$u['id']) {
                $collabs = isset($p['collaborators']) ? (string)$p['collaborators'] : '';
                $isCollab = $collabs !== '' && strpos(',' . $collabs . ',', ',' . (string)$u['username'] . ',') !== false;
                if (!$isCollab) {
                    throw new Exception('无权限', 403);
                }
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("INSERT INTO `{$DB_PREFIX}project_followups` (`project_id`,`user_id`,`user_name`,`content_markdown`,`created_at`) VALUES (?,?,?,?,?)");
            $stmt->execute([$projectId, (int)$u['id'], (string)$u['username'], $content, $now]);
            $response['data'] = ['id' => (int)$pdo->lastInsertId()];
            break;

        case 'cooperate_create_room':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $now = date('Y-m-d H:i:s');
            $roomCode = '';
            for ($i = 0; $i < 5; $i++) {
                $roomCode = strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
                $stmt = $pdo->prepare("SELECT `id` FROM `{$DB_PREFIX}cooperate_rooms` WHERE `room_code` = ? LIMIT 1");
                $stmt->execute([$roomCode]);
                if (!$stmt->fetch()) break;
            }
            if ($roomCode === '') {
                throw new Exception('创建失败', 500);
            }
            $stmt = $pdo->prepare("INSERT INTO `{$DB_PREFIX}cooperate_rooms` (`room_code`,`creator_id`,`creator_name`,`status`,`created_at`,`last_creator_ping`,`last_keepalive_at`) VALUES (?,?,?,?,?,?,?)");
            $stmt->execute([$roomCode, (int)$u['id'], (string)$u['username'], 1, $now, $now, $now]);
            $roomId = (int)$pdo->lastInsertId();
            $stmt = $pdo->prepare("INSERT IGNORE INTO `{$DB_PREFIX}cooperate_room_users` (`room_id`,`user_id`,`username`,`is_creator`,`last_seen_at`) VALUES (?,?,?,?,?)");
            $stmt->execute([$roomId, (int)$u['id'], (string)$u['username'], 1, $now]);
            $response['data'] = ['room_id' => $roomId, 'room_code' => $roomCode];
            break;

        case 'cooperate_join_room':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $roomCode = isset($input['room_code']) ? trim((string)$input['room_code']) : '';
            if ($roomCode === '') {
                throw new Exception('房间码不能为空', 400);
            }
            $stmt = $pdo->prepare("SELECT `id`,`room_code`,`status` FROM `{$DB_PREFIX}cooperate_rooms` WHERE `room_code` = ? LIMIT 1");
            $stmt->execute([$roomCode]);
            $room = $stmt->fetch();
            if (!$room || (int)$room['status'] !== 1) {
                throw new Exception('房间不存在或已关闭', 404);
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("INSERT IGNORE INTO `{$DB_PREFIX}cooperate_room_users` (`room_id`,`user_id`,`username`,`is_creator`,`last_seen_at`) VALUES (?,?,?,?,?)");
            $stmt->execute([(int)$room['id'], (int)$u['id'], (string)$u['username'], 0, $now]);
            $response['data'] = ['room_id' => (int)$room['id'], 'room_code' => (string)$room['room_code']];
            break;

        case 'cooperate_ping':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $roomId = isset($input['room_id']) ? (int)$input['room_id'] : 0;
            if ($roomId <= 0) {
                throw new Exception('无效的房间ID', 400);
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("UPDATE `{$DB_PREFIX}cooperate_room_users` SET `last_seen_at` = ? WHERE `room_id` = ? AND `user_id` = ? LIMIT 1");
            $stmt->execute([$now, $roomId, (int)$u['id']]);
            $stmt = $pdo->prepare("SELECT `user_id`,`username`,`is_creator`,`last_seen_at` FROM `{$DB_PREFIX}cooperate_room_users` WHERE `room_id` = ? ORDER BY `is_creator` DESC, `id` ASC");
            $stmt->execute([$roomId]);
            $response['data'] = ['users' => $stmt->fetchAll()];
            break;

        case 'cooperate_send_message':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $roomId = isset($input['room_id']) ? (int)$input['room_id'] : 0;
            $content = isset($input['content']) ? trim((string)$input['content']) : '';
            if ($roomId <= 0) {
                throw new Exception('无效的房间ID', 400);
            }
            if ($content === '') {
                throw new Exception('消息不能为空', 400);
            }
            $stmt = $pdo->prepare("SELECT `id`,`status` FROM `{$DB_PREFIX}cooperate_rooms` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$roomId]);
            $room = $stmt->fetch();
            if (!$room || (int)$room['status'] !== 1) {
                throw new Exception('房间已关闭', 400);
            }
            $stmt = $pdo->prepare("SELECT `id` FROM `{$DB_PREFIX}cooperate_room_users` WHERE `room_id` = ? AND `user_id` = ? LIMIT 1");
            $stmt->execute([$roomId, (int)$u['id']]);
            if (!$stmt->fetch()) {
                throw new Exception('未加入房间', 403);
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("INSERT INTO `{$DB_PREFIX}cooperate_messages` (`room_id`,`user_id`,`username`,`content`,`created_at`) VALUES (?,?,?,?,?)");
            $stmt->execute([$roomId, (int)$u['id'], (string)$u['username'], $content, $now]);
            $response['data'] = ['id' => (int)$pdo->lastInsertId()];
            break;

        case 'cooperate_messages':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            $roomId = isset($_GET['room_id']) ? (int)$_GET['room_id'] : 0;
            $sinceId = isset($_GET['since_id']) ? (int)$_GET['since_id'] : 0;
            if ($roomId <= 0) {
                throw new Exception('无效的房间ID', 400);
            }
            $stmt = $pdo->prepare("SELECT `id` FROM `{$DB_PREFIX}cooperate_room_users` WHERE `room_id` = ? AND `user_id` = ? LIMIT 1");
            $stmt->execute([$roomId, (int)$u['id']]);
            if (!$stmt->fetch()) {
                throw new Exception('未加入房间', 403);
            }
            $stmt = $pdo->prepare("SELECT `id`,`room_id`,`user_id`,`username`,`content`,`created_at` FROM `{$DB_PREFIX}cooperate_messages` WHERE `room_id` = ? AND `id` > ? ORDER BY `id` ASC LIMIT 100");
            $stmt->execute([$roomId, $sinceId]);
            $response['data'] = $stmt->fetchAll();
            break;

        case 'cooperate_end_room':
            $u = api_current_user();
            if (!$u) {
                throw new Exception('请先登录', 401);
            }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method Not Allowed', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $roomId = isset($input['room_id']) ? (int)$input['room_id'] : 0;
            if ($roomId <= 0) {
                throw new Exception('无效的房间ID', 400);
            }
            $stmt = $pdo->prepare("SELECT `creator_id`,`status` FROM `{$DB_PREFIX}cooperate_rooms` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$roomId]);
            $room = $stmt->fetch();
            if (!$room) {
                throw new Exception('房间不存在', 404);
            }
            if ((int)$room['creator_id'] !== (int)$u['id']) {
                throw new Exception('仅房主可结束房间', 403);
            }
            $now = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("UPDATE `{$DB_PREFIX}cooperate_rooms` SET `status` = 0, `closed_at` = ? WHERE `id` = ? LIMIT 1");
            $stmt->execute([$now, $roomId]);
            $response['data'] = ['closed' => true];
            break;

        default:
            throw new Exception('Invalid Action');
    }
} catch (Exception $e) {
    $code = $e->getCode();
    $response['code'] = $code && is_int($code) ? $code : 1;
    $response['msg'] = $e->getMessage();
}

echo json_encode($response);
