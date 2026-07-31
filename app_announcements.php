<?php
$now = date('Y-m-d H:i:s');
$pageNo = isset($_GET['ap']) ? (int)$_GET['ap'] : 1;
if ($pageNo < 1) {
    $pageNo = 1;
}
$pageSize = 10;
$offset = ($pageNo - 1) * $pageSize;
$total = 0;
try {
    $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM `' . $DB_PREFIX . 'announcements` WHERE `status` = 1 AND (`publish_time` IS NULL OR `publish_time` <= ?) AND (`expire_time` IS NULL OR `expire_time` > ?)');
    $stmt->execute([$now, $now]);
    $row = $stmt->fetch();
    if ($row && isset($row['c'])) {
        $total = (int)$row['c'];
    }
} catch (Exception $e) {
}
$list = [];
if ($total > 0) {
    $limitOffset = $offset;
    if ($limitOffset < 0) {
        $limitOffset = 0;
    }
    $limitSize = $pageSize;
    if ($limitSize < 1) {
        $limitSize = 10;
    }
    try {
        $stmt = $pdo->prepare('SELECT `id`,`title`,`publish_time`,`expire_time`,`created_by_name` FROM `' . $DB_PREFIX . 'announcements` WHERE `status` = 1 AND (`publish_time` IS NULL OR `publish_time` <= ?) AND (`expire_time` IS NULL OR `expire_time` > ?) ORDER BY `publish_time` DESC, `id` DESC LIMIT ' . $limitOffset . ',' . $limitSize);
        $stmt->execute([$now, $now]);
        $list = $stmt->fetchAll();
    } catch (Exception $e) {
    }
}
$detail = null;
$detailId = isset($_GET['aid']) ? (int)$_GET['aid'] : 0;
if ($detailId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT `id`,`title`,`content_html`,`publish_time`,`expire_time`,`created_by_name`,`created_at`,`updated_at` FROM `' . $DB_PREFIX . 'announcements` WHERE `id` = ? AND `status` = 1 AND (`publish_time` IS NULL OR `publish_time` <= ?) AND (`expire_time` IS NULL OR `expire_time` > ?)');
        $stmt->execute([$detailId, $now, $now]);
        $detail = $stmt->fetch();
        if ($detail && function_exists('is_user_logged_in') && is_user_logged_in()) {
            $u = current_user();
            try {
                $stmtRead = $pdo->prepare('INSERT IGNORE INTO `' . $DB_PREFIX . 'announcement_reads` (`user_id`,`announcement_id`,`read_at`) VALUES (?,?,?)');
                $stmtRead->execute([$u['id'], $detail['id'], date('Y-m-d H:i:s')]);
            } catch (Exception $e) {
            }
        }
    } catch (Exception $e) {
    }
}
$totalPages = $pageSize > 0 ? (int)ceil($total / $pageSize) : 1;
if ($totalPages < 1) {
    $totalPages = 1;
}
?>
<div class="section-title">公告与通知</div>
<div class="home-actions" style="margin-bottom:10px;">
    <a href="index.php?page=apps" onclick="if(document.referrer){history.back();return false;}">返回</a>
</div>
<?php if (!$list): ?>
    <div class="log-card">
        <div class="log-meta">当前暂无有效公告</div>
    </div>
<?php else: ?>
    <?php foreach ($list as $a): ?>
        <div class="log-card">
            <div class="log-meta">
                <?php echo htmlspecialchars($a['title'], ENT_QUOTES, 'UTF-8'); ?>
                <?php if (!empty($a['publish_time'])): ?>
                    &nbsp;&nbsp;发布时间：<?php echo htmlspecialchars($a['publish_time'], ENT_QUOTES, 'UTF-8'); ?>
                <?php endif; ?>
            </div>
            <div class="home-actions">
                <a href="index.php?page=app_announcements&amp;aid=<?php echo (int)$a['id']; ?>&amp;ap=<?php echo (int)$pageNo; ?>">查看详情</a>
            </div>
        </div>
    <?php endforeach; ?>
    <div style="margin-top:12px;font-size:13px;">
        <?php if ($pageNo > 1): ?>
            <a href="index.php?page=app_announcements&amp;ap=<?php echo (int)($pageNo - 1); ?>">上一页</a>
        <?php endif; ?>
        <?php if ($pageNo < $totalPages): ?>
            <?php if ($pageNo > 1): ?>&nbsp;&nbsp;<?php endif; ?>
            <a href="index.php?page=app_announcements&amp;ap=<?php echo (int)($pageNo + 1); ?>">下一页</a>
        <?php endif; ?>
        &nbsp;&nbsp;第 <?php echo (int)$pageNo; ?> / <?php echo (int)$totalPages; ?> 页
    </div>
<?php endif; ?>
<?php if ($detail): ?>
    <div style="margin-top:18px;" class="log-card">
        <div class="home-card-title"><?php echo htmlspecialchars($detail['title'], ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="log-meta">
            发布人：<?php echo htmlspecialchars($detail['created_by_name'], ENT_QUOTES, 'UTF-8'); ?>
            <?php if (!empty($detail['publish_time'])): ?>
                &nbsp;&nbsp;发布时间：<?php echo htmlspecialchars($detail['publish_time'], ENT_QUOTES, 'UTF-8'); ?>
            <?php endif; ?>
            <?php if (!empty($detail['expire_time'])): ?>
                &nbsp;&nbsp;有效期至：<?php echo htmlspecialchars($detail['expire_time'], ENT_QUOTES, 'UTF-8'); ?>
            <?php endif; ?>
        </div>
        <div class="log-content">
            <?php echo $detail['content_html']; ?>
        </div>
    </div>
<?php endif; ?>
