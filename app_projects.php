<?php
$projectError = '';
$projectSuccess = '';
$selectedProjectId = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['project_action'])) {
    $user = current_user();
    if ($_POST['project_action'] === 'create') {
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        $description = isset($_POST['description']) ? trim($_POST['description']) : '';
        $collaboratorsRaw = isset($_POST['collaborators']) ? trim($_POST['collaborators']) : '';
        $startDate = isset($_POST['start_date']) ? trim($_POST['start_date']) : '';
        $endDate = isset($_POST['end_date']) ? trim($_POST['end_date']) : '';
        if ($name === '') {
            $projectError = '请填写项目名称';
        } else {
            $collaborators = '';
            if ($collaboratorsRaw !== '') {
                $parts = preg_split('/[,\s]+/', $collaboratorsRaw);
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
                    $collaborators = implode(',', $names);
                }
            }
            $status = '未开始';
            try {
                $stmt = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'projects` (`name`,`description`,`owner_id`,`owner_name`,`collaborators`,`start_date`,`end_date`,`status`,`created_at`) VALUES (?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$name, $description, $user['id'], $user['username'], $collaborators !== '' ? $collaborators : null, $startDate !== '' ? $startDate : null, $endDate !== '' ? $endDate : null, $status, date('Y-m-d H:i:s')]);
                $projectSuccess = '项目已创建';
                app_log('projects', 'create', '创建项目:' . $name);
            } catch (Exception $e) {
                $projectError = '创建项目失败';
            }
        }
    } elseif ($_POST['project_action'] === 'update') {
        $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
        $name = isset($_POST['name']) ? trim($_POST['name']) : '';
        $description = isset($_POST['description']) ? trim($_POST['description']) : '';
        $collaboratorsRaw = isset($_POST['collaborators']) ? trim($_POST['collaborators']) : '';
        $startDate = isset($_POST['start_date']) ? trim($_POST['start_date']) : '';
        $endDate = isset($_POST['end_date']) ? trim($_POST['end_date']) : '';
        $status = isset($_POST['status']) ? trim($_POST['status']) : '';
        if ($projectId <= 0) {
            $projectError = '无效的项目';
        } elseif ($name === '') {
            $projectError = '请填写项目名称';
        } else {
            $collaborators = '';
            if ($collaboratorsRaw !== '') {
                $parts = preg_split('/[,\s]+/', $collaboratorsRaw);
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
                    $collaborators = implode(',', $names);
                }
            }
            $statusAllowed = ['未开始', '进行中', '已结束'];
            if (!in_array($status, $statusAllowed, true)) {
                $status = '进行中';
            }
            try {
                $stmt = $pdo->prepare('SELECT `owner_id`,`name`,`collaborators` FROM `' . $DB_PREFIX . 'projects` WHERE `id` = ?');
                $stmt->execute([$projectId]);
                $row = $stmt->fetch();
                if ($row) {
                    $isOwner = (int)$row['owner_id'] === (int)$user['id'];
                    $isCollaborator = false;
                    if (!$isOwner && !empty($row['collaborators'])) {
                        $parts = explode(',', $row['collaborators']);
                        foreach ($parts as $c) {
                            if (trim($c) === $user['username']) {
                                $isCollaborator = true;
                                break;
                            }
                        }
                    }
                    if ($isOwner || $isCollaborator) {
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
                        $projectSuccess = '项目已更新';
                        app_log('projects', 'update', '更新项目:' . $name);
                    } else {
                        $projectError = '无权编辑该项目';
                    }
                } else {
                    $projectError = '无权编辑该项目';
                }
            } catch (Exception $e) {
                $projectError = '更新项目失败';
            }
        }
    } elseif ($_POST['project_action'] === 'status') {
        $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
        $status = isset($_POST['status']) ? trim($_POST['status']) : '';
        $statusAllowed = ['未开始', '进行中', '已结束'];
        if (!in_array($status, $statusAllowed, true)) {
            $status = '进行中';
        }
        if ($projectId > 0) {
            try {
                $stmt = $pdo->prepare('SELECT `owner_id`,`name`,`collaborators` FROM `' . $DB_PREFIX . 'projects` WHERE `id` = ?');
                $stmt->execute([$projectId]);
                $row = $stmt->fetch();
                if ($row) {
                    $isOwner = (int)$row['owner_id'] === (int)$user['id'];
                    $isCollaborator = false;
                    if (!$isOwner && !empty($row['collaborators'])) {
                        $parts = explode(',', $row['collaborators']);
                        foreach ($parts as $c) {
                            if (trim($c) === $user['username']) {
                                $isCollaborator = true;
                                break;
                            }
                        }
                    }
                    if ($isOwner || $isCollaborator) {
                        $stmtUp = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'projects` SET `status` = ?,`updated_at` = ? WHERE `id` = ?');
                        $stmtUp->execute([$status, date('Y-m-d H:i:s'), $projectId]);
                        $projectSuccess = '项目状态已更新';
                        app_log('projects', 'status', '更新项目状态:' . $row['name'] . ' -> ' . $status);
                    } else {
                        $projectError = '无权更新该项目状态';
                    }
                } else {
                    $projectError = '无权更新该项目状态';
                }
            } catch (Exception $e) {
                $projectError = '更新项目状态失败';
            }
        }
    } elseif ($_POST['project_action'] === 'delete') {
        $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
        if ($projectId > 0) {
            try {
                $stmt = $pdo->prepare('SELECT `owner_id`,`name` FROM `' . $DB_PREFIX . 'projects` WHERE `id` = ?');
                $stmt->execute([$projectId]);
                $row = $stmt->fetch();
                if ($row && (int)$row['owner_id'] === (int)$user['id']) {
                    $stmtDel = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'projects` WHERE `id` = ?');
                    $stmtDel->execute([$projectId]);
                    $projectSuccess = '项目已删除';
                    app_log('projects', 'delete', '删除项目ID:' . $projectId);
                } else {
                    $projectError = '无权删除该项目';
                }
            } catch (Exception $e) {
                $projectError = '删除项目失败';
            }
        }
    } elseif ($_POST['project_action'] === 'delay') {
        $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
        $newEndDate = isset($_POST['end_date']) ? trim($_POST['end_date']) : '';
        if ($projectId <= 0 || $newEndDate === '') {
            $projectError = '请选择延期时间';
        } else {
            try {
                $stmt = $pdo->prepare('SELECT `owner_id`,`name`,`collaborators` FROM `' . $DB_PREFIX . 'projects` WHERE `id` = ?');
                $stmt->execute([$projectId]);
                $row = $stmt->fetch();
                if ($row) {
                    $isOwner = (int)$row['owner_id'] === (int)$user['id'];
                    $isCollaborator = false;
                    if (!$isOwner && !empty($row['collaborators'])) {
                        $parts = explode(',', $row['collaborators']);
                        foreach ($parts as $c) {
                            if (trim($c) === $user['username']) {
                                $isCollaborator = true;
                                break;
                            }
                        }
                    }
                    if ($isOwner || $isCollaborator) {
                        $stmtUp = $pdo->prepare('UPDATE `' . $DB_PREFIX . 'projects` SET `end_date` = ?,`updated_at` = ? WHERE `id` = ?');
                        $stmtUp->execute([$newEndDate !== '' ? $newEndDate : null, date('Y-m-d H:i:s'), $projectId]);
                        $projectSuccess = '项目已延期';
                        app_log('projects', 'delay', '延期项目:' . $row['name'] . ' -> ' . $newEndDate);
                    } else {
                        $projectError = '无权延期该项目';
                    }
                } else {
                    $projectError = '无权延期该项目';
                }
            } catch (Exception $e) {
                $projectError = '延期项目失败';
            }
        }
    } elseif ($_POST['project_action'] === 'add_followup') {
        $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
        $content = isset($_POST['content']) ? trim($_POST['content']) : '';
        if ($projectId <= 0 || $content === '') {
            $projectError = '请填写跟进内容';
        } else {
            try {
                $stmt = $pdo->prepare('SELECT `owner_id`,`name`,`collaborators` FROM `' . $DB_PREFIX . 'projects` WHERE `id` = ?');
                $stmt->execute([$projectId]);
                $row = $stmt->fetch();
                if ($row) {
                    $isOwner = (int)$row['owner_id'] === (int)$user['id'];
                    $isCollaborator = false;
                    if (!$isOwner && !empty($row['collaborators'])) {
                        $parts = explode(',', $row['collaborators']);
                        foreach ($parts as $c) {
                            if (trim($c) === $user['username']) {
                                $isCollaborator = true;
                                break;
                            }
                        }
                    }
                    if ($isOwner || $isCollaborator) {
                        $now = date('Y-m-d H:i:s');
                        $stmtIns = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'project_followups` (`project_id`,`user_id`,`user_name`,`content_markdown`,`created_at`) VALUES (?,?,?,?,?)');
                        $stmtIns->execute([$projectId, $user['id'], $user['username'], $content, $now]);
                        $projectSuccess = '跟进内容已添加';
                        app_log('projects', 'followup', '项目跟进:' . $row['name']);
                        $selectedProjectId = $projectId;
                    } else {
                        $projectError = '无权为该项目添加跟进';
                    }
                } else {
                    $projectError = '无权为该项目添加跟进';
                }
            } catch (Exception $e) {
                $projectError = '添加跟进失败';
            }
        }
    }
}
$getSelectedId = isset($_GET['pid']) ? (int)$_GET['pid'] : 0;
if ($selectedProjectId === 0 && $getSelectedId > 0) {
    $selectedProjectId = $getSelectedId;
}
$user = current_user();
$projects = [];
$allUsers = [];
try {
    $stmt = $pdo->prepare('SELECT `id`,`name`,`description`,`owner_id`,`owner_name`,`collaborators`,`start_date`,`end_date`,`status`,`created_at`,`updated_at` FROM `' . $DB_PREFIX . 'projects` ORDER BY `created_at` DESC');
    $stmt->execute();
    $projects = $stmt->fetchAll();
} catch (Exception $e) {
}
try {
    $stmtUsers = $pdo->prepare('SELECT `id`,`username`,`is_admin` FROM `' . $DB_PREFIX . 'users` ORDER BY `username` ASC');
    $stmtUsers->execute();
    $allUsers = $stmtUsers->fetchAll();
} catch (Exception $e) {
}
?>
<div class="section-title">工作项目</div>
<div class="home-actions" style="margin-bottom:10px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
    <a href="index.php?page=apps" onclick="if(document.referrer){history.back();return false;}">返回</a>
    <button type="button" class="btn" style="background:#4b5563;padding:6px 14px;font-size:13px;" onclick="openProjectCreate()">新建项目</button>
</div>
<?php if ($projectError !== ''): ?>
    <div class="msg error"><?php echo htmlspecialchars($projectError, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>
<?php if ($projectSuccess !== ''): ?>
    <div class="msg success"><?php echo htmlspecialchars($projectSuccess, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>
<?php if (!$projects): ?>
    <div class="log-card">
        <div class="log-meta">当前暂无项目</div>
    </div>
<?php else: ?>
    <?php foreach ($projects as $p): ?>
        <?php
        $isOwner = (int)$p['owner_id'] === (int)$user['id'];
        $isCollaborator = false;
        if (!$isOwner && !empty($p['collaborators'])) {
            $partsTmp = explode(',', $p['collaborators']);
            foreach ($partsTmp as $c) {
                if (trim($c) === $user['username']) {
                    $isCollaborator = true;
                    break;
                }
            }
        }
        if ($p['status'] === '已结束' && !$isOwner) {
            continue;
        }
        $statusBoxBg = '#dcfce7';
        $statusBoxBorder = '#16a34a';
        $statusBoxText = '#166534';
        if ($p['status'] === '进行中') {
            $statusBoxBg = '#bbf7d0';
            $statusBoxBorder = '#16a34a';
            $statusBoxText = '#166534';
        } elseif ($p['status'] === '已结束') {
            $statusBoxBg = '#fee2e2';
            $statusBoxBorder = '#ef4444';
            $statusBoxText = '#b91c1c';
        }
        $allNames = [];
        if ($p['owner_name'] !== '') {
            $allNames[] = $p['owner_name'];
        }
        if (!empty($p['collaborators'])) {
            $partsNames = explode(',', $p['collaborators']);
            foreach ($partsNames as $nn) {
                $nn = trim($nn);
                if ($nn !== '' && !in_array($nn, $allNames, true)) {
                    $allNames[] = $nn;
                }
            }
        }
        $todayDate = date('Y-m-d');
        $nearEnd = false;
        if (!empty($p['end_date']) && $p['status'] !== '已结束' && ($isOwner || $isCollaborator)) {
            $endTs = strtotime($p['end_date']);
            $todayTs = strtotime($todayDate);
            if ($endTs !== false && $todayTs !== false) {
                $diffDays = (int)(($endTs - $todayTs) / 86400);
                if ($diffDays >= 0 && $diffDays <= 3) {
                    $nearEnd = true;
                }
            }
        }
        ?>
        <div class="log-card project-card"
             data-project-id="<?php echo (int)$p['id']; ?>"
             data-project-name="<?php echo htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8'); ?>"
             data-project-description="<?php echo htmlspecialchars($p['description'], ENT_QUOTES, 'UTF-8'); ?>"
             data-project-collaborators="<?php echo htmlspecialchars($p['collaborators'], ENT_QUOTES, 'UTF-8'); ?>"
             data-project-start="<?php echo htmlspecialchars($p['start_date'], ENT_QUOTES, 'UTF-8'); ?>"
             data-project-end="<?php echo htmlspecialchars($p['end_date'], ENT_QUOTES, 'UTF-8'); ?>"
             data-project-status="<?php echo htmlspecialchars($p['status'], ENT_QUOTES, 'UTF-8'); ?>"
             style="background:rgba(255,255,255,.75);backdrop-filter:blur(16px);border:1px solid rgba(148,163,184,.35);position:relative;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                <div class="home-card-title" style="margin-bottom:0;">
                    <?php echo htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <div style="display:flex;align-items:center;gap:6px;">
                    <span style="display:inline-flex;align-items:center;justify-content:center;padding:2px 8px;border-radius:6px;font-size:11px;border:1px solid <?php echo $statusBoxBorder; ?>;background:<?php echo $statusBoxBg; ?>;color:<?php echo $statusBoxText; ?>;">
                        <?php echo htmlspecialchars($p['status'], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <button type="button" class="btn" style="padding:4px 10px;font-size:12px;background:#2563eb;" onclick="openProjectDetail(this)">详情</button>
                    <?php if ($isOwner || $isCollaborator): ?>
                        <div class="project-menu" style="position:relative;">
                            <button type="button" style="border:none;background:transparent;cursor:pointer;font-size:16px;line-height:1;color:#6b7280;padding:2px 4px;" onclick="toggleProjectMenu(this)">⋯</button>
                            <div class="project-menu-panel" style="display:none;position:absolute;right:0;top:20px;width:120px;background:#ffffff;border-radius:8px;border:1px solid #e5e7eb;box-shadow:0 10px 25px rgba(15,23,42,.15);font-size:12px;z-index:30;">
                                <button type="button" style="display:block;width:100%;padding:6px 10px;border:none;background:transparent;text-align:left;cursor:pointer;" onclick="openProjectEditFromMenu(this)">编辑</button>
                                <button type="button" style="display:block;width:100%;padding:6px 10px;border:none;background:transparent;text-align:left;cursor:pointer;" onclick="openProjectDelay(this)">延期</button>
                                <?php if ($isOwner): ?>
                                <button type="button" style="display:block;width:100%;padding:6px 10px;border:none;background:transparent;text-align:left;color:#b91c1c;cursor:pointer;" onclick="deleteProjectConfirm(this)">删除</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="log-meta">
                项目负责人：
                <?php echo htmlspecialchars(implode('、', $allNames), ENT_QUOTES, 'UTF-8'); ?>
                <?php if (!empty($p['start_date'])): ?>
                    &nbsp;&nbsp;开始：<?php echo htmlspecialchars($p['start_date'], ENT_QUOTES, 'UTF-8'); ?>
                <?php endif; ?>
                <?php if (!empty($p['end_date'])): ?>
                    &nbsp;&nbsp;预计完成：<?php echo htmlspecialchars($p['end_date'], ENT_QUOTES, 'UTF-8'); ?>
                <?php endif; ?>
            </div>
            <?php if ($nearEnd): ?>
                <div style="font-size:12px;color:#b45309;margin-top:4px;">
                    该项目预计于 <?php echo htmlspecialchars($p['end_date'], ENT_QUOTES, 'UTF-8'); ?> 结束，请及时跟进。
                </div>
            <?php endif; ?>
            <?php if (!empty($p['description'])): ?>
        <div class="log-content" style="margin-top:6px;white-space:pre-wrap;word-break:break-word;">
            <?php echo nl2br(htmlspecialchars($p['description'], ENT_QUOTES, 'UTF-8')); ?>
        </div>
            <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php
$selectedProject = null;
$projectFollowups = [];
if ($selectedProjectId > 0 && $projects) {
    foreach ($projects as $pp) {
        if ((int)$pp['id'] === $selectedProjectId) {
            $selectedProject = $pp;
            break;
        }
    }
}
if ($selectedProject !== null) {
    try {
        $stmtF = $pdo->prepare('SELECT `user_name`,`content_markdown`,`created_at` FROM `' . $DB_PREFIX . 'project_followups` WHERE `project_id` = ? ORDER BY `created_at` ASC');
        $stmtF->execute([$selectedProjectId]);
        $projectFollowups = $stmtF->fetchAll();
    } catch (Exception $e) {
        $projectFollowups = [];
    }
}
?>
<?php if ($selectedProject !== null): ?>
<div id="project-detail-fullscreen" style="position:fixed;z-index:45;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.45);display:flex;align-items:center;justify-content:center;">
    <div style="width:92%;max-width:1100px;max-height:90vh;background:#f9fafb;border-radius:16px;box-shadow:0 24px 60px rgba(15,23,42,.4);display:flex;flex-direction:column;">
        <div style="padding:12px 18px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;">
            <div style="font-size:14px;color:#111827;">
                项目详情：<?php echo htmlspecialchars($selectedProject['name'], ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <div>
                <button type="button" class="btn" style="padding:4px 10px;font-size:12px;background:#e5e7eb;color:#111827;box-shadow:none;margin-right:8px;" onclick="window.location.href='index.php?page=app_projects';">返回列表</button>
            </div>
        </div>
        <div style="flex:1;display:flex;min-height:0;flex-wrap:wrap;">
            <div style="flex:1 1 320px;padding:14px 16px;overflow:auto;border-right:1px solid #e5e7eb;">
                <div style="font-size:15px;font-weight:500;margin-bottom:6px;">
                    <?php echo htmlspecialchars($selectedProject['name'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <div class="log-meta" style="margin-bottom:8px;">
                    负责人：<?php echo htmlspecialchars($selectedProject['owner_name'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php if (!empty($selectedProject['start_date'])): ?>
                        &nbsp;&nbsp;开始：<?php echo htmlspecialchars($selectedProject['start_date'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                    <?php if (!empty($selectedProject['end_date'])): ?>
                        &nbsp;&nbsp;预计完成：<?php echo htmlspecialchars($selectedProject['end_date'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                    &nbsp;&nbsp;状态：<?php echo htmlspecialchars($selectedProject['status'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <?php if (!empty($selectedProject['description'])): ?>
                    <div class="log-content" style="margin-top:6px;white-space:pre-wrap;word-break:break-word;">
                        <?php echo nl2br(htmlspecialchars($selectedProject['description'], ENT_QUOTES, 'UTF-8')); ?>
                    </div>
                <?php endif; ?>
            </div>
            <div style="flex:1 1 320px;padding:14px 16px;overflow:auto;">
                <div style="font-size:13px;font-weight:500;margin-bottom:6px;">项目跟进</div>
                <?php if (!$projectFollowups): ?>
                    <div class="log-meta">暂无跟进内容</div>
                <?php else: ?>
                    <?php foreach ($projectFollowups as $f): ?>
                        <div style="border-bottom:1px solid #f3f4f6;padding-bottom:6px;margin-bottom:6px;">
                            <div class="log-meta">
                                填写人：<?php echo htmlspecialchars($f['user_name'], ENT_QUOTES, 'UTF-8'); ?>
                                &nbsp;&nbsp;时间：<?php echo htmlspecialchars($f['created_at'], ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <div class="log-content">
                                <?php echo nl2br(htmlspecialchars($f['content_markdown'], ENT_QUOTES, 'UTF-8')); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php
                $canAddFollowup = false;
                if ((int)$selectedProject['owner_id'] === (int)$user['id']) {
                    $canAddFollowup = true;
                } elseif (!empty($selectedProject['collaborators'])) {
                    $partsSel = explode(',', $selectedProject['collaborators']);
                    foreach ($partsSel as $cSel) {
                        if (trim($cSel) === $user['username']) {
                            $canAddFollowup = true;
                            break;
                        }
                    }
                }
                ?>
                <?php if ($canAddFollowup): ?>
                    <form method="post" style="margin-top:8px;">
                        <input type="hidden" name="project_action" value="add_followup">
                        <input type="hidden" name="project_id" value="<?php echo (int)$selectedProject['id']; ?>">
                        <div class="form-group">
                            <label for="project_followup_content">新增跟进内容</label>
                            <textarea id="project_followup_content" name="content"></textarea>
                        </div>
                        <button type="submit" class="btn">提交跟进</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<div id="project-create-mask" style="display:none;position:fixed;z-index:50;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.35);align-items:center;justify-content:center;">
    <div class="profile-form" style="width:460px;max-width:94%;max-height:90vh;overflow:auto;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
            <div style="font-size:14px;color:#111827;">新建项目</div>
            <button type="button" class="btn" style="padding:4px 10px;font-size:12px;background:#e5e7eb;color:#111827;box-shadow:none;" onclick="closeProjectCreate()">关闭</button>
        </div>
        <form method="post">
            <input type="hidden" name="project_action" value="create">
            <div class="form-group">
                <label for="project_create_name">项目名称</label>
                <input type="text" id="project_create_name" name="name" class="input-inline">
            </div>
            <div class="form-group">
                <label for="project_create_desc">详细描述</label>
                <textarea id="project_create_desc" name="description"></textarea>
            </div>
            <div class="form-group">
                <label>合作人</label>
                <div style="display:flex;align-items:center;gap:6px;">
                    <input type="text" id="project_create_collaborators_display" class="input-inline" readonly>
                    <input type="hidden" id="project_create_collaborators" name="collaborators">
                    <button type="button" class="btn" style="padding:4px 10px;font-size:12px;" onclick="openCollaboratorPicker('create')">+</button>
                </div>
            </div>
            <div class="form-group">
                <label>时间设置</label>
                开工日期：
                <input type="date" id="project_create_start" name="start_date" class="input-inline" style="max-width:150px;">
                &nbsp;&nbsp;预计完工日期：
                <input type="date" id="project_create_end" name="end_date" class="input-inline" style="max-width:150px;">
            </div>
            <button type="submit" class="btn">创建项目</button>
        </form>
    </div>
</div>
<div id="project-edit-mask" style="display:none;position:fixed;z-index:50;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.35);align-items:center;justify-content:center;">
    <div class="profile-form" style="width:460px;max-width:94%;max-height:90vh;overflow:auto;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
            <div style="font-size:14px;color:#111827;">编辑项目</div>
            <button type="button" class="btn" style="padding:4px 10px;font-size:12px;background:#e5e7eb;color:#111827;box-shadow:none;" onclick="closeProjectEdit()">关闭</button>
        </div>
        <form method="post">
            <input type="hidden" name="project_action" value="update">
            <input type="hidden" name="project_id" id="project_edit_id">
            <div class="form-group">
                <label for="project_edit_name">项目名称</label>
                <input type="text" id="project_edit_name" name="name" class="input-inline">
            </div>
            <div class="form-group">
                <label for="project_edit_desc">详细描述</label>
                <textarea id="project_edit_desc" name="description"></textarea>
            </div>
            <div class="form-group">
                <label>合作人</label>
                <div style="display:flex;align-items:center;gap:6px;">
                    <input type="text" id="project_edit_collaborators_display" class="input-inline" readonly>
                    <input type="hidden" id="project_edit_collaborators" name="collaborators">
                    <button type="button" class="btn" style="padding:4px 10px;font-size:12px;" onclick="openCollaboratorPicker('edit')">+</button>
                </div>
            </div>
            <div class="form-group">
                <label>时间设置</label>
                开工日期：
                <input type="date" id="project_edit_start" name="start_date" class="input-inline" style="max-width:150px;">
                &nbsp;&nbsp;预计完工日期：
                <input type="date" id="project_edit_end" name="end_date" class="input-inline" style="max-width:150px;">
            </div>
            <div class="form-group">
                <label for="project_edit_status">状态</label>
                <select id="project_edit_status" name="status" class="input-inline" style="width:auto;">
                    <option value="未开始">未开始</option>
                    <option value="进行中">进行中</option>
                    <option value="已结束">已结束</option>
                </select>
            </div>
            <button type="submit" class="btn">保存修改</button>
        </form>
    </div>
</div>
<div id="project-delay-mask" style="display:none;position:fixed;z-index:50;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.35);align-items:center;justify-content:center;">
    <div class="profile-form" style="width:360px;max-width:94%;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
            <div style="font-size:14px;color:#111827;">延期项目</div>
            <button type="button" class="btn" style="padding:4px 10px;font-size:12px;background:#e5e7eb;color:#111827;box-shadow:none;" onclick="closeProjectDelay()">关闭</button>
        </div>
        <form method="post">
            <input type="hidden" name="project_action" value="delay">
            <input type="hidden" name="project_id" id="project_delay_id">
            <div class="form-group">
                <label for="project_delay_end">延期至</label>
                <input type="date" id="project_delay_end" name="end_date" class="input-inline">
            </div>
            <button type="submit" class="btn">确定延期</button>
        </form>
    </div>
</div>
<div id="collaborator-mask" style="display:none;position:fixed;z-index:60;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.35);align-items:center;justify-content:center;">
    <div class="profile-form" style="width:360px;max-width:94%;max-height:80vh;overflow:auto;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
            <div style="font-size:14px;color:#111827;">选择合作人</div>
            <button type="button" class="btn" style="padding:4px 10px;font-size:12px;background:#e5e7eb;color:#111827;box-shadow:none;" onclick="closeCollaboratorPicker()">关闭</button>
        </div>
        <div style="font-size:12px;color:#6b7280;margin-bottom:6px;">点击姓名添加或取消选择</div>
        <div id="collaborator-list">
            <?php
            if ($allUsers) {
                foreach ($allUsers as $u) {
                    if ((int)$u['is_admin'] === 1) {
                        continue;
                    }
                    if ($u['username'] === $user['username']) {
                        continue;
                    }
                    ?>
                    <button type="button" class="collaborator-item" data-username="<?php echo htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8'); ?>" style="display:block;width:100%;text-align:left;border:none;background:#f3f4f6;margin-bottom:4px;padding:6px 8px;border-radius:8px;font-size:13px;cursor:pointer;">
                        <?php echo htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                    <?php
                }
            } else {
                ?>
                <div style="font-size:12px;color:#9ca3af;">当前暂无可选用户</div>
                <?php
            }
            ?>
        </div>
        <div style="margin-top:8px;font-size:12px;color:#6b7280;">
            已选择：<span id="collaborator-selected-text"></span>
        </div>
        <div style="margin-top:10px;text-align:right;">
            <button type="button" class="btn" style="padding:4px 12px;font-size:12px;" onclick="applyCollaboratorSelection()">确定</button>
        </div>
    </div>
</div>
<script>
    (function(){
        var editMask=document.getElementById('project-edit-mask');
        if(editMask){
            editMask.addEventListener('click',function(e){
                if(e.target===editMask){
                    closeProjectEdit();
                }
            });
        }
        var createMask=document.getElementById('project-create-mask');
        if(createMask){
            createMask.addEventListener('click',function(e){
                if(e.target===createMask){
                    closeProjectCreate();
                }
            });
        }
        var delayMask=document.getElementById('project-delay-mask');
        if(delayMask){
            delayMask.addEventListener('click',function(e){
                if(e.target===delayMask){
                    closeProjectDelay();
                }
            });
        }
        var collMask=document.getElementById('collaborator-mask');
        if(collMask){
            collMask.addEventListener('click',function(e){
                if(e.target===collMask){
                    closeCollaboratorPicker();
                }
            });
        }
        document.addEventListener('click',function(e){
            var panels=document.querySelectorAll('.project-menu-panel');
            panels.forEach(function(p){
                if(!p.contains(e.target) && !(p.previousElementSibling && p.previousElementSibling.contains(e.target))){
                    p.style.display='none';
                }
            });
        });
    })();
    function openProjectCreate(){
        var mask=document.getElementById('project-create-mask');
        if(!mask)return;
        mask.style.display='flex';
        var nameInput=document.getElementById('project_create_name');
        var descInput=document.getElementById('project_create_desc');
        var collInput=document.getElementById('project_create_collaborators');
        var collDisplay=document.getElementById('project_create_collaborators_display');
        var startInput=document.getElementById('project_create_start');
        var endInput=document.getElementById('project_create_end');
        if(nameInput)nameInput.value='';
        if(descInput)descInput.value='';
        if(collInput)collInput.value='';
        if(collDisplay)collDisplay.value='';
        if(startInput)startInput.value='';
        if(endInput)endInput.value='';
    }
    function closeProjectCreate(){
        var mask=document.getElementById('project-create-mask');
        if(!mask)return;
        mask.style.display='none';
    }
    function openProjectEditFromMenu(btn){
        var card=btn.closest('.project-card');
        if(!card)return;
        openProjectEdit(card);
        var panel=btn.closest('.project-menu-panel');
        if(panel)panel.style.display='none';
    }
    function openProjectEdit(source){
        var card=source.closest('.project-card');
        if(!card)return;
        var mask=document.getElementById('project-edit-mask');
        if(!mask)return;
        mask.style.display='flex';
        var idInput=document.getElementById('project_edit_id');
        var nameInput=document.getElementById('project_edit_name');
        var descInput=document.getElementById('project_edit_desc');
        var collInput=document.getElementById('project_edit_collaborators');
        var collDisplay=document.getElementById('project_edit_collaborators_display');
        var startInput=document.getElementById('project_edit_start');
        var endInput=document.getElementById('project_edit_end');
        var statusSelect=document.getElementById('project_edit_status');
        var collValue=card.getAttribute('data-project-collaborators')||'';
        if(idInput)idInput.value=card.getAttribute('data-project-id')||'';
        if(nameInput)nameInput.value=card.getAttribute('data-project-name')||'';
        if(descInput)descInput.value=card.getAttribute('data-project-description')||'';
        if(collInput)collInput.value=collValue;
        if(collDisplay)collDisplay.value=collValue;
        if(startInput)startInput.value=card.getAttribute('data-project-start')||'';
        if(endInput)endInput.value=card.getAttribute('data-project-end')||'';
        if(statusSelect){
            var st=card.getAttribute('data-project-status')||'进行中';
            statusSelect.value=st;
        }
    }
    function closeProjectEdit(){
        var mask=document.getElementById('project-edit-mask');
        if(!mask)return;
        mask.style.display='none';
    }
    function toggleProjectMenu(btn){
        var panel=btn.nextElementSibling;
        if(!panel)return;
        panel.style.display=panel.style.display==='none'||panel.style.display===''?'block':'none';
    }
    function openProjectDelay(btn){
        var card=btn.closest('.project-card');
        if(!card)return;
        var mask=document.getElementById('project-delay-mask');
        if(!mask)return;
        mask.style.display='flex';
        var idInput=document.getElementById('project_delay_id');
        var endInput=document.getElementById('project_delay_end');
        if(idInput)idInput.value=card.getAttribute('data-project-id')||'';
        if(endInput)endInput.value=card.getAttribute('data-project-end')||'';
        var panel=btn.closest('.project-menu-panel');
        if(panel)panel.style.display='none';
    }
    function closeProjectDelay(){
        var mask=document.getElementById('project-delay-mask');
        if(!mask)return;
        mask.style.display='none';
    }
    var collaboratorContext=null;
    var collaboratorSelected=[];
    function openCollaboratorPicker(context){
        collaboratorContext=context;
        var mask=document.getElementById('collaborator-mask');
        if(!mask)return;
        var list=document.querySelectorAll('#collaborator-list .collaborator-item');
        collaboratorSelected=[];
        var current='';
        if(context==='create'){
            var hidden=document.getElementById('project_create_collaborators');
            if(hidden)current=hidden.value||'';
        }else if(context==='edit'){
            var hiddenEdit=document.getElementById('project_edit_collaborators');
            if(hiddenEdit)current=hiddenEdit.value||'';
        }
        if(current){
            var parts=current.split(',');
            parts.forEach(function(n){
                var v=n.trim();
                if(v)collaboratorSelected.push(v);
            });
        }
        list.forEach(function(btn){
            var name=btn.getAttribute('data-username')||'';
            if(collaboratorSelected.indexOf(name)>=0){
                btn.style.background='#e0f2fe';
            }else{
                btn.style.background='#f3f4f6';
            }
            btn.onclick=function(){
                toggleCollaborator(name,btn);
            };
        });
        updateCollaboratorSelectedText();
        mask.style.display='flex';
    }
    function closeCollaboratorPicker(){
        var mask=document.getElementById('collaborator-mask');
        if(!mask)return;
        mask.style.display='none';
    }
    function toggleCollaborator(name,btn){
        var idx=collaboratorSelected.indexOf(name);
        if(idx>=0){
            collaboratorSelected.splice(idx,1);
            btn.style.background='#f3f4f6';
        }else{
            collaboratorSelected.push(name);
            btn.style.background='#e0f2fe';
        }
        updateCollaboratorSelectedText();
    }
    function updateCollaboratorSelectedText(){
        var span=document.getElementById('collaborator-selected-text');
        if(!span)return;
        span.textContent=collaboratorSelected.join('、');
    }
    function applyCollaboratorSelection(){
        var value=collaboratorSelected.join(',');
        if(collaboratorContext==='create'){
            var hidden=document.getElementById('project_create_collaborators');
            var display=document.getElementById('project_create_collaborators_display');
            if(hidden)hidden.value=value;
            if(display)display.value=value;
        }else if(collaboratorContext==='edit'){
            var hiddenEdit=document.getElementById('project_edit_collaborators');
            var displayEdit=document.getElementById('project_edit_collaborators_display');
            if(hiddenEdit)hiddenEdit.value=value;
            if(displayEdit)displayEdit.value=value;
        }
        closeCollaboratorPicker();
    }
    function deleteProjectConfirm(btn){
        if(!confirm('确定要删除该项目吗？')){
            return;
        }
        var card=btn.closest('.project-card');
        if(!card)return;
        var form=document.createElement('form');
        form.method='post';
        form.style.display='none';
        var inputAction=document.createElement('input');
        inputAction.type='hidden';
        inputAction.name='project_action';
        inputAction.value='delete';
        form.appendChild(inputAction);
        var inputId=document.createElement('input');
        inputId.type='hidden';
        inputId.name='project_id';
        inputId.value=card.getAttribute('data-project-id')||'';
        form.appendChild(inputId);
        document.body.appendChild(form);
        form.submit();
    }
    function openProjectDetail(btn){
        var card=btn.closest('.project-card');
        if(!card)return;
        var id=card.getAttribute('data-project-id')||'';
        if(id){
            window.location.href='index.php?page=app_projects&pid='+encodeURIComponent(id);
        }
    }
</script>
