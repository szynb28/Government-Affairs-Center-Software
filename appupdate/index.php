<?php
require_once dirname(__DIR__) . '/config.php';
date_default_timezone_set('Asia/Shanghai');

if (!isset($_SESSION['admin'])) {
    $_SESSION['admin'] = null;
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

function is_admin_logged_in()
{
    return isset($_SESSION['admin']['id']);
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

function verify_user_password($userRow, $inputPassword)
{
    if (!$userRow || !isset($userRow['password_hash'])) {
        return false;
    }
    return password_verify($inputPassword, $userRow['password_hash']);
}

$pdo = db();
$error = '';
$success = '';

try {
    $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $DB_PREFIX . 'admin_sessions` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `admin_id` INT UNSIGNED NOT NULL,
        `auth_token` VARCHAR(128) DEFAULT NULL,
        `created_at` DATETIME NOT NULL,
        UNIQUE KEY `admin_id` (`admin_id`),
        UNIQUE KEY `auth_token` (`auth_token`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
} catch (Exception $e) {
}

$adminCookie = isset($_COOKIE['gc_admin_auth']) ? trim($_COOKIE['gc_admin_auth']) : '';
if (!is_admin_logged_in() && $adminCookie !== '') {
    try {
        $stmt = $pdo->prepare('SELECT u.`id`,u.`username` FROM `' . $DB_PREFIX . 'users` AS u INNER JOIN `' . $DB_PREFIX . 'admin_sessions` AS s ON s.`admin_id` = u.`id` WHERE u.`is_admin` = 1 AND s.`auth_token` = ? LIMIT 1');
        $stmt->execute([$adminCookie]);
        $row = $stmt->fetch();
        if ($row) {
            $_SESSION['admin'] = ['id' => (int)$row['id'], 'username' => (string)$row['username']];
            $stmtUp = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'admin_sessions` SET `created_at` = ? WHERE `admin_id` = ?');
            $stmtUp->execute([date('Y-m-d H:i:s'), (int)$row['id']]);
        }
    } catch (Exception $e) {
    }
}

if (isset($_GET['logout'])) {
    if (is_admin_logged_in()) {
        try {
            $stmt = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'admin_sessions` WHERE `admin_id` = ?');
            $stmt->execute([$_SESSION['admin']['id']]);
        } catch (Exception $e) {
        }
    }
    $_SESSION['admin'] = null;
    clear_admin_auth_cookie();
    header('Location: ./');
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
            $_SESSION['admin'] = ['id' => (int)$user['id'], 'username' => (string)$user['username']];
            $token = generate_admin_auth_token(32);
            $now = date('Y-m-d H:i:s');
            $stmtIns = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'admin_sessions` (`admin_id`,`auth_token`,`created_at`) VALUES (?,?,?) ON DUPLICATE KEY UPDATE `auth_token` = VALUES(`auth_token`), `created_at` = VALUES(`created_at`)');
            $stmtIns->execute([(int)$user['id'], $token, $now]);
            set_admin_auth_cookie($token);
            header('Location: ./');
            exit;
        } else {
            $error = '账号或密码错误';
        }
    }
}

$updateFile = dirname(__DIR__) . '/update.json';
$update = [
    'version_code' => 1,
    'version_name' => '1.0.0',
    'apk_url' => '',
    'changelog' => '',
    'force' => false
];
if (file_exists($updateFile)) {
    $raw = @file_get_contents($updateFile);
    $cfg = json_decode($raw, true);
    if (is_array($cfg)) {
        $update = array_merge($update, $cfg);
    }
}

if (is_admin_logged_in() && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_update'])) {
    $versionCode = isset($_POST['version_code']) ? (int)$_POST['version_code'] : 0;
    $versionName = isset($_POST['version_name']) ? trim($_POST['version_name']) : '';
    $apkUrl = isset($_POST['apk_url']) ? trim($_POST['apk_url']) : '';
    $changelog = isset($_POST['changelog']) ? trim($_POST['changelog']) : '';
    $force = isset($_POST['force']) ? true : false;

    if ($versionCode <= 0) {
        $error = 'version_code 必须为正整数';
    } elseif ($versionName === '') {
        $error = 'version_name 不能为空';
    } elseif ($apkUrl === '') {
        $error = 'apk_url 不能为空';
    } else {
        $payload = [
            'version_code' => $versionCode,
            'version_name' => $versionName,
            'apk_url' => $apkUrl,
            'changelog' => $changelog,
            'force' => $force
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            $error = '写入失败：JSON 编码失败';
        } else {
            $ok = @file_put_contents($updateFile, $json);
            if ($ok === false) {
                $error = '写入失败：请检查服务器文件权限（update.json 是否可写）';
            } else {
                $success = '已保存。手机端下次启动会自动检测更新。';
                $update = $payload;
            }
        }
    }
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>App 更新配置</title>
    <style>
        :root{--primary:#1E80FF;--bg:#F5F6F8;--text:#111827;--muted:#6B7280;--border:#E5E7EB}
        body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,'Noto Sans SC',sans-serif;background:linear-gradient(180deg,#EAF2FF,#F7FAFF 40%,#FFFFFF);color:var(--text)}
        .wrap{max-width:920px;margin:0 auto;padding:18px}
        .top{display:flex;align-items:center;justify-content:space-between;padding:14px 16px;border-radius:16px;background:rgba(255,255,255,.75);backdrop-filter:saturate(180%) blur(12px);border:1px solid rgba(255,255,255,.5)}
        .brand{display:flex;align-items:center;gap:10px}
        .logo{width:34px;height:34px;border-radius:10px;background:var(--primary);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700}
        .card{margin-top:14px;padding:16px;border-radius:16px;background:rgba(255,255,255,.78);backdrop-filter:saturate(180%) blur(12px);border:1px solid rgba(255,255,255,.55)}
        .row{display:grid;grid-template-columns:180px 1fr;gap:10px;align-items:center;margin:10px 0}
        label{color:var(--muted);font-size:13px}
        input[type=text],input[type=number],textarea{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:12px;font-size:14px;box-sizing:border-box;background:#fff;color:var(--text);outline:none}
        input[type=text]:focus,input[type=number]:focus,textarea:focus{border-color:var(--primary);box-shadow:0 0 0 3px rgba(30,128,255,.18)}
        textarea{min-height:120px;resize:vertical}
        .btn{display:inline-flex;align-items:center;justify-content:center;padding:10px 14px;border-radius:12px;border:0;background:var(--primary);color:#fff;font-weight:700;cursor:pointer}
        .btn-link{color:var(--primary);text-decoration:none}
        .msg{margin-top:10px;padding:10px 12px;border-radius:12px;border:1px solid var(--border);background:#fff}
        .msg.ok{border-color:#BBF7D0;background:#F0FDF4}
        .msg.err{border-color:#FECACA;background:#FEF2F2}
        @media (max-width:720px){.row{grid-template-columns:1fr}}
    </style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <div class="brand">
            <div class="logo">政</div>
            <div>
                <div style="font-weight:800">App 更新配置</div>
                <div style="color:var(--muted);font-size:12px">路径：/appupdate</div>
            </div>
        </div>
        <div>
            <?php if (is_admin_logged_in()): ?>
                <span style="color:var(--muted);font-size:13px">管理员：<?php echo htmlspecialchars($_SESSION['admin']['username']); ?></span>
                <a class="btn-link" href="?logout=1" style="margin-left:10px">退出</a>
            <?php else: ?>
                <a class="btn-link" href="/admin/">进入后台</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!is_admin_logged_in()): ?>
        <div class="card">
            <div style="font-weight:800;margin-bottom:8px">管理员登录</div>
            <?php if ($error !== ''): ?><div class="msg err"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
            <form method="post">
                <input type="hidden" name="admin_login" value="1">
                <div class="row">
                    <label>用户名</label>
                    <input type="text" name="username" autocomplete="username">
                </div>
                <div class="row">
                    <label>密码</label>
                    <input type="password" name="password" autocomplete="current-password">
                </div>
                <div style="margin-top:12px">
                    <button class="btn" type="submit">登录</button>
                </div>
            </form>
        </div>
    <?php else: ?>
        <div class="card">
            <div style="font-weight:800;margin-bottom:8px">更新参数（保存后立即生效）</div>
            <div style="color:var(--muted);font-size:13px;line-height:1.6">
                客户端启动会请求 <code>api.php?action=check_update&amp;version_code=当前版本号</code>。只要 <b>version_code 大于客户端</b> 且 apk_url 可下载，就会提示更新。
                <div>update.json 位置：与 api.php 同目录（站点根目录）。</div>
            </div>
            <?php if ($success !== ''): ?><div class="msg ok"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
            <?php if ($error !== ''): ?><div class="msg err"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
            <form method="post" style="margin-top:10px">
                <input type="hidden" name="save_update" value="1">
                <div class="row">
                    <label>version_code</label>
                    <input type="number" name="version_code" value="<?php echo htmlspecialchars((string)$update['version_code']); ?>">
                </div>
                <div class="row">
                    <label>version_name</label>
                    <input type="text" name="version_name" value="<?php echo htmlspecialchars((string)$update['version_name']); ?>">
                </div>
                <div class="row">
                    <label>apk_url</label>
                    <input type="text" name="apk_url" value="<?php echo htmlspecialchars((string)$update['apk_url']); ?>">
                </div>
                <div class="row">
                    <label>changelog</label>
                    <textarea name="changelog"><?php echo htmlspecialchars((string)$update['changelog']); ?></textarea>
                </div>
                <div class="row">
                    <label>force</label>
                    <div>
                        <label style="display:inline-flex;gap:8px;align-items:center;color:var(--text)">
                            <input type="checkbox" name="force" <?php echo !empty($update['force']) ? 'checked' : ''; ?>>
                            强制更新（不允许“稍后”）
                        </label>
                    </div>
                </div>
                <div style="margin-top:12px;display:flex;gap:10px;flex-wrap:wrap">
                    <button class="btn" type="submit">保存 update.json</button>
                    <?php if (!empty($update['apk_url'])): ?>
                        <a class="btn-link" href="<?php echo htmlspecialchars((string)$update['apk_url']); ?>" target="_blank">测试下载 APK</a>
                    <?php endif; ?>
                    <a class="btn-link" href="/api.php?action=check_update&version_code=0" target="_blank">测试接口</a>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
