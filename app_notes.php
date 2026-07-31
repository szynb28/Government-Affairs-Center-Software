<?php
$noteError = '';
$noteSuccess = '';
$noteTitle = '';
$noteCategory = '';
$noteContent = '';
$noteSharedAll = 0;
$noteSharedUsers = '';
$user = current_user();
$selectedNoteId = isset($_GET['note_id']) ? (int)$_GET['note_id'] : 0;
$mode = isset($_GET['mode']) ? $_GET['mode'] : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['note_action'])) {
    if ($_POST['note_action'] === 'create') {
        $noteTitle = isset($_POST['title']) ? trim($_POST['title']) : '';
        $noteCategory = isset($_POST['category']) ? trim($_POST['category']) : '';
        $noteContent = isset($_POST['content']) ? trim($_POST['content']) : '';
        $noteSharedAll = isset($_POST['is_shared_all']) ? 1 : 0;
        $noteSharedUsers = isset($_POST['shared_users']) ? trim($_POST['shared_users']) : '';
        if ($noteTitle === '' || $noteContent === '') {
            $noteError = '请填写标题和内容';
        } else {
            $sharedUsernames = '';
            if ($noteSharedAll === 0 && $noteSharedUsers !== '') {
                $parts = preg_split('/[,\s]+/', $noteSharedUsers);
                $names = [];
                foreach ($parts as $p) {
                    $p = trim($p);
                    if ($p === '') {
                        continue;
                    }
                    if ($p === $user['username']) {
                        continue;
                    }
                    if (!in_array($p, $names, true)) {
                        $names[] = $p;
                    }
                }
                if ($names) {
                    $sharedUsernames = implode(',', $names);
                }
            }
            try {
                $now = date('Y-m-d H:i:s');
                $stmt = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'notes` (`user_id`,`title`,`content_markdown`,`category`,`is_shared_all`,`shared_usernames`,`created_at`) VALUES (?,?,?,?,?,?,?)');
                $stmt->execute([$user['id'], $noteTitle, $noteContent, $noteCategory !== '' ? $noteCategory : null, $noteSharedAll, $sharedUsernames !== '' ? $sharedUsernames : null, $now]);
                $noteId = (int)$pdo->lastInsertId();
                if ($noteId > 0) {
                    $stmtVer = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'note_versions` (`note_id`,`version_no`,`content_markdown`,`created_at`) VALUES (?,?,?,?)');
                    $stmtVer->execute([$noteId, 1, $noteContent, $now]);
                    $selectedNoteId = $noteId;
                }
                $noteSuccess = '笔记已创建';
                app_log('notes', 'create', '创建笔记:' . $noteTitle);
                $noteTitle = '';
                $noteCategory = '';
                $noteContent = '';
                $noteSharedAll = 0;
                $noteSharedUsers = '';
                $mode = '';
            } catch (Exception $e) {
                $noteError = '创建笔记失败';
            }
        }
    } elseif ($_POST['note_action'] === 'delete') {
        $noteId = isset($_POST['note_id']) ? (int)$_POST['note_id'] : 0;
        if ($noteId > 0) {
            try {
                $stmt = $pdo->prepare('SELECT `user_id`,`title` FROM `' . $DB_PREFIX . 'notes` WHERE `id` = ?');
                $stmt->execute([$noteId]);
                $row = $stmt->fetch();
                if ($row && (int)$row['user_id'] === (int)$user['id']) {
                    $stmtDelVer = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'note_versions` WHERE `note_id` = ?');
                    $stmtDelVer->execute([$noteId]);
                    $stmtDelAttach = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'note_attachments` WHERE `note_id` = ?');
                    $stmtDelAttach->execute([$noteId]);
                    $stmtDel = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'notes` WHERE `id` = ?');
                    $stmtDel->execute([$noteId]);
                    $noteSuccess = '笔记已删除';
                    app_log('notes', 'delete', '删除笔记ID:' . $noteId);
                    if ($selectedNoteId === $noteId) {
                        $selectedNoteId = 0;
                    }
                } else {
                    $noteError = '无权删除该笔记';
                }
            } catch (Exception $e) {
                $noteError = '删除笔记失败';
            }
        }
    } elseif ($_POST['note_action'] === 'update') {
        $noteId = isset($_POST['note_id']) ? (int)$_POST['note_id'] : 0;
        $noteTitle = isset($_POST['title']) ? trim($_POST['title']) : '';
        $noteCategory = isset($_POST['category']) ? trim($_POST['category']) : '';
        $noteContent = isset($_POST['content']) ? trim($_POST['content']) : '';
        $noteSharedAll = isset($_POST['is_shared_all']) ? 1 : 0;
        $noteSharedUsers = isset($_POST['shared_users']) ? trim($_POST['shared_users']) : '';
        if ($noteId > 0) {
            if ($noteTitle === '' || $noteContent === '') {
                $noteError = '请填写标题和内容';
                $selectedNoteId = $noteId;
                $mode = 'edit';
            } else {
                try {
                    $stmt = $pdo->prepare('SELECT `user_id`,`title` FROM `' . $DB_PREFIX . 'notes` WHERE `id` = ?');
                    $stmt->execute([$noteId]);
                    $row = $stmt->fetch();
                    if ($row && (int)$row['user_id'] === (int)$user['id']) {
                        $sharedUsernames = '';
                        if ($noteSharedAll === 0 && $noteSharedUsers !== '') {
                            $parts = preg_split('/[,\s]+/', $noteSharedUsers);
                            $names = [];
                            foreach ($parts as $p) {
                                $p = trim($p);
                                if ($p === '') {
                                    continue;
                                }
                                if ($p === $user['username']) {
                                    continue;
                                }
                                if (!in_array($p, $names, true)) {
                                    $names[] = $p;
                                }
                            }
                            if ($names) {
                                $sharedUsernames = implode(',', $names);
                            }
                        }
                        $now = date('Y-m-d H:i:s');
                        $stmtUpd = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'notes` SET `title` = ?, `content_markdown` = ?, `category` = ?, `is_shared_all` = ?, `shared_usernames` = ?, `updated_at` = ? WHERE `id` = ?');
                        $stmtUpd->execute([
                            $noteTitle,
                            $noteContent,
                            $noteCategory !== '' ? $noteCategory : null,
                            $noteSharedAll,
                            $sharedUsernames !== '' ? $sharedUsernames : null,
                            $now,
                            $noteId
                        ]);
                        $stmtMax = $pdo->prepare('SELECT MAX(`version_no`) AS v FROM `' . $DB_PREFIX . 'note_versions` WHERE `note_id` = ?');
                        $stmtMax->execute([$noteId]);
                        $rowMax = $stmtMax->fetch();
                        $nextVer = $rowMax && (int)$rowMax['v'] > 0 ? ((int)$rowMax['v'] + 1) : 1;
                        $stmtVer = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'note_versions` (`note_id`,`version_no`,`content_markdown`,`created_at`) VALUES (?,?,?,?)');
                        $stmtVer->execute([$noteId, $nextVer, $noteContent, $now]);
                        $noteSuccess = '笔记已更新';
                        app_log('notes', 'update', '更新笔记ID:' . $noteId);
                        $selectedNoteId = $noteId;
                        $mode = '';
                        $noteTitle = '';
                        $noteCategory = '';
                        $noteContent = '';
                        $noteSharedAll = 0;
                        $noteSharedUsers = '';
                    } else {
                        $noteError = '无权更新该笔记';
                        $selectedNoteId = 0;
                    }
                } catch (Exception $e) {
                    $noteError = '更新笔记失败';
                    $selectedNoteId = $noteId;
                    $mode = 'edit';
                }
            }
        }
    } elseif ($_POST['note_action'] === 'update_share') {
        $noteId = isset($_POST['note_id']) ? (int)$_POST['note_id'] : 0;
        $noteSharedAll = isset($_POST['is_shared_all']) ? 1 : 0;
        $noteSharedUsers = isset($_POST['shared_users']) ? trim($_POST['shared_users']) : '';
        if ($noteId > 0) {
            try {
                $stmt = $pdo->prepare('SELECT `user_id`,`title` FROM `' . $DB_PREFIX . 'notes` WHERE `id` = ?');
                $stmt->execute([$noteId]);
                $row = $stmt->fetch();
                if ($row && (int)$row['user_id'] === (int)$user['id']) {
                    $sharedUsernames = '';
                    if ($noteSharedAll === 0 && $noteSharedUsers !== '') {
                        $parts = preg_split('/[,\s]+/', $noteSharedUsers);
                        $names = [];
                        foreach ($parts as $p) {
                            $p = trim($p);
                            if ($p === '') {
                                continue;
                            }
                            if ($p === $user['username']) {
                                continue;
                            }
                            if (!in_array($p, $names, true)) {
                                $names[] = $p;
                            }
                        }
                        if ($names) {
                            $sharedUsernames = implode(',', $names);
                        }
                    }
                    $stmtUpd = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'notes` SET `is_shared_all` = ?, `shared_usernames` = ? WHERE `id` = ?');
                    $stmtUpd->execute([$noteSharedAll, $sharedUsernames !== '' ? $sharedUsernames : null, $noteId]);
                    $noteSuccess = '共享设置已更新';
                    app_log('notes', 'update_share', '更新笔记共享设置ID:' . $noteId);
                    $selectedNoteId = $noteId;
                    $mode = '';
                } else {
                    $noteError = '无权更新该笔记';
                }
            } catch (Exception $e) {
                $noteError = '更新共享设置失败';
            }
        }
    }
}
$notes = [];
try {
    $stmt = $pdo->prepare('SELECT n.`id`,n.`title`,n.`category`,n.`is_shared_all`,n.`shared_usernames`,n.`user_id`,n.`content_markdown`,n.`created_at`,n.`updated_at`,u.`username` AS owner_name FROM `' . $DB_PREFIX . 'notes` AS n LEFT JOIN `' . $DB_PREFIX . 'users` AS u ON n.`user_id` = u.`id` WHERE n.`user_id` = ? OR n.`is_shared_all` = 1 OR (n.`shared_usernames` IS NOT NULL AND n.`shared_usernames` <> \'\' AND (FIND_IN_SET(?, n.`shared_usernames`) OR FIND_IN_SET(?, n.`shared_usernames`))) ORDER BY n.`created_at` DESC');
    $stmt->execute([$user['id'], $user['username'], $user['username']]);
    $notes = $stmt->fetchAll();
} catch (Exception $e) {
}
$privateNotes = [];
$publicNotes = [];
foreach ($notes as $n) {
    if ((int)$n['user_id'] === (int)$user['id']) {
        $privateNotes[] = $n;
    } else {
        if ((int)$n['is_shared_all'] === 1 || (!empty($n['shared_usernames']) && (strpos(',' . $n['shared_usernames'] . ',', ',' . $user['username'] . ',') !== false))) {
            $publicNotes[] = $n;
        }
    }
}
$selectedNote = null;
if ($mode !== 'create') {
    if ($selectedNoteId > 0) {
        foreach ($notes as $n) {
            if ((int)$n['id'] === $selectedNoteId) {
                $selectedNote = $n;
                break;
            }
        }
    }
    if ($selectedNote === null) {
        if ($privateNotes) {
            $selectedNote = $privateNotes[0];
        } elseif ($publicNotes) {
            $selectedNote = $publicNotes[0];
        }
    }
}
?>
<div class="section-title">笔记应用</div>
<div class="home-actions" style="margin-bottom:10px;">
    <a href="index.php?page=apps" onclick="if(document.referrer){history.back();return false;}">返回</a>
</div>
<?php if ($noteError !== ''): ?>
    <div class="msg error"><?php echo htmlspecialchars($noteError, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>
<?php if ($noteSuccess !== ''): ?>
    <div class="msg success"><?php echo htmlspecialchars($noteSuccess, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>
<div style="display:flex;gap:12px;">
    <div style="width:32%;min-width:220px;">
        <div class="profile-form" style="margin-bottom:12px;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
                <div style="font-size:13px;color:#111827;">笔记列表</div>
                <a href="index.php?page=app_notes&amp;mode=create" class="btn" style="padding:4px 10px;font-size:12px;">新建</a>
            </div>
            <div style="font-size:12px;color:#6b7280;margin-bottom:6px;">我的笔记</div>
            <?php if (!$privateNotes): ?>
                <div style="font-size:12px;color:#9ca3af;margin-bottom:8px;">暂无个人笔记</div>
            <?php else: ?>
                <?php foreach ($privateNotes as $n): ?>
                    <?php $isActive = $selectedNote !== null && (int)$selectedNote['id'] === (int)$n['id']; ?>
                    <a href="index.php?page=app_notes&amp;note_id=<?php echo (int)$n['id']; ?>" style="display:block;padding:6px 8px;margin-bottom:6px;border-radius:8px;border:1px solid <?php echo $isActive ? '#6366f1' : '#e5e7eb'; ?>;background:<?php echo $isActive ? '#eef2ff' : '#ffffff'; ?>;font-size:12px;color:#111827;">
                        <div style="font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo htmlspecialchars($n['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div style="margin-top:2px;color:#6b7280;"><?php echo htmlspecialchars($n['created_at'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
            <div style="font-size:12px;color:#6b7280;margin:6px 0 4px;">公开笔记</div>
            <?php if (!$publicNotes): ?>
                <div style="font-size:12px;color:#9ca3af;">暂无公开笔记</div>
            <?php else: ?>
                <?php foreach ($publicNotes as $n): ?>
                    <?php $isActive = $selectedNote !== null && (int)$selectedNote['id'] === (int)$n['id']; ?>
                    <a href="index.php?page=app_notes&amp;note_id=<?php echo (int)$n['id']; ?>" style="display:block;padding:6px 8px;margin-bottom:6px;border-radius:8px;border:1px solid <?php echo $isActive ? '#6366f1' : '#e5e7eb'; ?>;background:<?php echo $isActive ? '#eef2ff' : '#ffffff'; ?>;font-size:12px;color:#111827;">
                        <div style="font-weight:500;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo htmlspecialchars($n['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div style="margin-top:2px;color:#6b7280;"><?php echo htmlspecialchars($n['created_at'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    <div style="flex:1;min-width:0;">
        <?php if ($mode === 'create' || (!$selectedNote && !$notes)): ?>
            <div class="profile-form">
                <form method="post">
                    <input type="hidden" name="note_action" value="create">
                    <div class="form-group">
                        <label for="note_title">标题</label>
                        <input type="text" id="note_title" name="title" class="input-inline" value="<?php echo htmlspecialchars($noteTitle, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="note_category">分类</label>
                        <input type="text" id="note_category" name="category" class="input-inline" value="<?php echo htmlspecialchars($noteCategory, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="note_content">内容（支持 Markdown）</label>
                        <textarea id="note_content" name="content"><?php echo htmlspecialchars($noteContent, ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>共享设置</label>
                        <label><input type="checkbox" name="is_shared_all" value="1" <?php echo $noteSharedAll ? 'checked' : ''; ?>> 全员可见</label>
                    </div>
                    <div class="form-group">
                        <label for="note_shared_users">指定共享用户（用户名，多个以逗号分隔）</label>
                        <input type="text" id="note_shared_users" name="shared_users" class="input-inline" value="<?php echo htmlspecialchars($noteSharedUsers, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <button type="submit" class="btn">新建笔记</button>
                </form>
            </div>
        <?php elseif ($selectedNote && $mode === 'edit' && (int)$selectedNote['user_id'] === (int)$user['id']): ?>
            <div class="profile-form">
                <form method="post">
                    <input type="hidden" name="note_action" value="update">
                    <input type="hidden" name="note_id" value="<?php echo (int)$selectedNote['id']; ?>">
                    <div class="form-group">
                        <label for="note_title">标题</label>
                        <input type="text" id="note_title" name="title" class="input-inline" value="<?php echo htmlspecialchars($noteTitle !== '' ? $noteTitle : $selectedNote['title'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="note_category">分类</label>
                        <input type="text" id="note_category" name="category" class="input-inline" value="<?php echo htmlspecialchars($noteCategory !== '' ? $noteCategory : (string)$selectedNote['category'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="note_content">内容（支持 Markdown）</label>
                        <textarea id="note_content" name="content"><?php echo htmlspecialchars($noteContent !== '' ? $noteContent : $selectedNote['content_markdown'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>共享设置</label>
                        <?php
                        $currentSharedAll = $noteSharedAll ? 1 : (int)$selectedNote['is_shared_all'];
                        $currentSharedUsers = $noteSharedUsers !== '' ? $noteSharedUsers : (string)$selectedNote['shared_usernames'];
                        ?>
                        <label><input type="checkbox" name="is_shared_all" value="1" <?php echo $currentSharedAll ? 'checked' : ''; ?>> 全员可见</label>
                    </div>
                    <div class="form-group">
                        <label for="note_shared_users">指定共享用户（用户名，多个以逗号分隔）</label>
                        <input type="text" id="note_shared_users" name="shared_users" class="input-inline" value="<?php echo htmlspecialchars($currentSharedUsers, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <button type="submit" class="btn">保存修改</button>
                </form>
            </div>
        <?php elseif ($selectedNote): ?>
            <div class="profile-form">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
                    <div style="font-size:18px;font-weight:600;"><?php echo htmlspecialchars($selectedNote['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php if ((int)$selectedNote['user_id'] === (int)$user['id']): ?>
                        <div>
                            <a href="index.php?page=app_notes&amp;note_id=<?php echo (int)$selectedNote['id']; ?>&amp;mode=edit" class="btn" style="padding:4px 10px;font-size:12px;margin-right:6px;">编辑</a>
                            <button type="button" class="btn" id="note-share-btn" data-note-id="<?php echo (int)$selectedNote['id']; ?>" data-note-shared-all="<?php echo (int)$selectedNote['is_shared_all']; ?>" data-note-shared-users="<?php echo htmlspecialchars($selectedNote['shared_usernames'], ENT_QUOTES, 'UTF-8'); ?>" style="padding:4px 10px;font-size:12px;margin-right:6px;">设置</button>
                            <form method="post" style="display:inline-block;" onsubmit="return confirm('确定要删除该笔记吗？');">
                                <input type="hidden" name="note_action" value="delete">
                                <input type="hidden" name="note_id" value="<?php echo (int)$selectedNote['id']; ?>">
                                <button type="submit" class="btn" style="background:#e74c3c;padding:4px 10px;font-size:12px;">删除</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="log-meta" style="margin-bottom:10px;">
                    创建人：<?php echo htmlspecialchars($selectedNote['owner_name'], ENT_QUOTES, 'UTF-8'); ?>
                    &nbsp;&nbsp;时间：<?php echo htmlspecialchars($selectedNote['created_at'], ENT_QUOTES, 'UTF-8'); ?>
                    &nbsp;&nbsp;
                    <?php if ((int)$selectedNote['is_shared_all'] === 1): ?>
                        <span style="color:#2e7d32;">全员可见</span>
                    <?php elseif (!empty($selectedNote['shared_usernames'])): ?>
                        <span style="color:#1e88e5;">部分共享：<?php echo htmlspecialchars($selectedNote['shared_usernames'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php else: ?>
                        <span style="color:#888;">仅自己可见</span>
                    <?php endif; ?>
                    <?php if (!empty($selectedNote['category'])): ?>
                        &nbsp;&nbsp;<span class="position-badge" style="background:#f3e5f5;border-color:#ce93d8;color:#8e24aa;"><?php echo htmlspecialchars($selectedNote['category'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="note-content" data-markdown="<?php echo htmlspecialchars($selectedNote['content_markdown'], ENT_QUOTES, 'UTF-8'); ?>"></div>
            </div>
        <?php else: ?>
            <div class="log-card">
                <div class="log-meta">当前暂无笔记</div>
            </div>
        <?php endif; ?>
    </div>
</div>
<div id="note-share-modal" style="display:none;position:fixed;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.35);z-index:80;align-items:center;justify-content:center;">
    <div style="width:320px;max-width:90%;background:#ffffff;border-radius:12px;border:1px solid #e5e7eb;box-shadow:0 18px 40px rgba(15,23,42,.18);padding:14px 16px;box-sizing:border-box;">
        <div style="font-size:14px;font-weight:500;margin-bottom:10px;">共享设置</div>
        <form method="post">
            <input type="hidden" name="note_action" value="update_share">
            <input type="hidden" name="note_id" id="share_note_id" value="">
            <div class="form-group">
                <label><input type="checkbox" name="is_shared_all" id="share_is_all" value="1"> 全员可见</label>
            </div>
            <div class="form-group">
                <label for="share_users">指定共享用户（用户名，多个以逗号分隔）</label>
                <input type="text" id="share_users" name="shared_users" class="input-inline">
            </div>
            <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:10px;">
                <button type="button" class="btn" id="share_cancel_btn" style="background:#e5e7eb;color:#111827;">取消</button>
                <button type="submit" class="btn">保存</button>
            </div>
        </form>
    </div>
</div>
