<?php
$configFile = __DIR__ . '/config.php';
if (file_exists($configFile)) {
    header('Location: index.php');
    exit;
}
$error = '';
$success = '';
date_default_timezone_set('Asia/Shanghai');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dbHost = isset($_POST['db_host']) ? trim($_POST['db_host']) : '';
    $dbName = isset($_POST['db_name']) ? trim($_POST['db_name']) : '';
    $dbUser = isset($_POST['db_user']) ? trim($_POST['db_user']) : '';
    $dbPass = isset($_POST['db_pass']) ? trim($_POST['db_pass']) : '';
    $dbPrefix = isset($_POST['db_prefix']) ? trim($_POST['db_prefix']) : 'gov_';
    if ($dbHost === '' || $dbName === '' || $dbUser === '') {
        $error = '请完整填写数据库信息';
    } else {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $dbPrefix)) {
            $error = '数据表前缀只能包含字母、数字和下划线';
        } else {
            try {
                $dsn = 'mysql:host=' . $dbHost . ';dbname=' . $dbName . ';charset=utf8mb4';
                $options = [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ];
                $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
                $usersTable = $dbPrefix . 'users';
                $logsTable = $dbPrefix . 'logs';
                $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $usersTable . '` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `username` VARCHAR(50) NOT NULL UNIQUE,
                    `password_hash` VARCHAR(255) NOT NULL,
                    `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
                    `created_at` DATETIME NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
                $pdo->exec('CREATE TABLE IF NOT EXISTS `' . $logsTable . '` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT UNSIGNED NOT NULL,
                    `username` VARCHAR(50) NOT NULL,
                    `content_markdown` MEDIUMTEXT NOT NULL,
                    `created_at` DATETIME NOT NULL,
                    CONSTRAINT `fk_' . $logsTable . '_user` FOREIGN KEY (`user_id`) REFERENCES `' . $usersTable . '`(`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
                $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM `' . $usersTable . '` WHERE `username` = ?');
                $stmt->execute(['admin']);
                $row = $stmt->fetch();
                if (!$row || (int)$row['c'] === 0) {
                    $passwordHash = password_hash('admin', PASSWORD_DEFAULT);
                    $now = date('Y-m-d H:i:s');
                    $stmt = $pdo->prepare('INSERT INTO `' . $usersTable . '` (`username`, `password_hash`, `is_admin`, `created_at`) VALUES (?, ?, 1, ?)');
                    $stmt->execute(['admin', $passwordHash, $now]);
                }
                $cfgHost = str_replace("'", "\\'", $dbHost);
                $cfgName = str_replace("'", "\\'", $dbName);
                $cfgUser = str_replace("'", "\\'", $dbUser);
                $cfgPass = str_replace("'", "\\'", $dbPass);
                $cfgPrefix = str_replace("'", "\\'", $dbPrefix);
                $configContent = "<?php\n";
                $configContent .= "\$DB_HOST = '" . $cfgHost . "';\n";
                $configContent .= "\$DB_NAME = '" . $cfgName . "';\n";
                $configContent .= "\$DB_USER = '" . $cfgUser . "';\n";
                $configContent .= "\$DB_PASS = '" . $cfgPass . "';\n";
                $configContent .= "\$DB_PREFIX = '" . $cfgPrefix . "';\n";
                $configContent .= "date_default_timezone_set('Asia/Shanghai');\n";
                $configContent .= "function db()\n{\n    static \$pdo = null;\n    global \$DB_HOST, \$DB_NAME, \$DB_USER, \$DB_PASS;\n    if (\$pdo === null) {\n        \$dsn = 'mysql:host=' . \$DB_HOST . ';dbname=' . \$DB_NAME . ';charset=utf8mb4';\n        \$options = [\n            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,\n            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n            PDO::ATTR_EMULATE_PREPARES => false\n        ];\n        \$pdo = new PDO(\$dsn, \$DB_USER, \$DB_PASS, \$options);\n    }\n    return \$pdo;\n}\n";
                $configContent .= "if (session_status() === PHP_SESSION_NONE) {\n    \$secure = !empty(\$_SERVER['HTTPS']) && \$_SERVER['HTTPS'] !== 'off';\n    session_set_cookie_params(0, '/', '', \$secure, true);\n    session_start();\n}\n";
                $written = file_put_contents($configFile, $configContent);
                if ($written === false) {
                    $error = '写入配置文件失败，请检查目录写入权限';
                } else {
                    $success = '安装完成，默认后台账号和密码均为 admin';
                }
            } catch (Exception $e) {
                $error = '数据库连接或初始化失败：' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
            }
        }
    }
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <title>Geek Creative 工作室政务平台 安装向导</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;background:#f5f6f8;margin:0;padding:0}
        .container{max-width:480px;margin:60px auto;background:#fff;border-radius:6px;box-shadow:0 2px 8px rgba(0,0,0,.06);padding:30px}
        h1{font-size:20px;margin:0 0 20px;color:#333;text-align:center}
        .form-group{margin-bottom:15px}
        label{display:block;margin-bottom:6px;font-size:14px;color:#555}
        input[type=text],input[type=password]{width:100%;padding:8px 10px;border:1px solid #d0d4da;border-radius:4px;font-size:14px;box-sizing:border-box}
        .btn{display:inline-block;width:100%;padding:10px 0;border:none;border-radius:4px;font-size:15px;background:#1e80ff;color:#fff;cursor:pointer}
        .btn:hover{background:#166ad8}
        .msg{margin-bottom:15px;padding:10px 12px;border-radius:4px;font-size:14px}
        .msg.error{background:#ffecec;color:#c0392b;border:1px solid #f5b7b1}
        .msg.success{background:#e8f8f5;color:#148f77;border:1px solid #a3e4d7}
        .help{font-size:12px;color:#888}
        .links{margin-top:15px;font-size:14px;text-align:center}
        .links a{color:#1e80ff;text-decoration:none}
        .links a:hover{text-decoration:underline}
    </style>
</head>
<body>
<div class="container">
    <h1>Geek Creative 工作室政务平台 安装向导</h1>
    <?php if ($error !== ''): ?>
        <div class="msg error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>
    <?php if ($success !== ''): ?>
        <div class="msg success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="links">
            <div><a href="admin/">进入后台管理</a></div>
            <div><a href="index.php">进入前台系统</a></div>
        </div>
    <?php else: ?>
    <form method="post">
        <div class="form-group">
            <label for="db_host">数据库主机</label>
            <input type="text" id="db_host" name="db_host" value="<?php echo isset($dbHost) ? htmlspecialchars($dbHost, ENT_QUOTES, 'UTF-8') : 'localhost'; ?>">
        </div>
        <div class="form-group">
            <label for="db_name">数据库名称</label>
            <input type="text" id="db_name" name="db_name" value="<?php echo isset($dbName) ? htmlspecialchars($dbName, ENT_QUOTES, 'UTF-8') : ''; ?>">
        </div>
        <div class="form-group">
            <label for="db_user">数据库用户名</label>
            <input type="text" id="db_user" name="db_user" value="<?php echo isset($dbUser) ? htmlspecialchars($dbUser, ENT_QUOTES, 'UTF-8') : ''; ?>">
        </div>
        <div class="form-group">
            <label for="db_pass">数据库密码</label>
            <input type="password" id="db_pass" name="db_pass" value="">
        </div>
        <div class="form-group">
            <label for="db_prefix">数据表前缀</label>
            <input type="text" id="db_prefix" name="db_prefix" value="<?php echo isset($dbPrefix) ? htmlspecialchars($dbPrefix, ENT_QUOTES, 'UTF-8') : 'gov_'; ?>">
            <div class="help">建议使用默认值或自定义前缀增强安全性</div>
        </div>
        <button type="submit" class="btn">开始安装</button>
    </form>
    <?php endif; ?>
</div>
</body>
</html>

