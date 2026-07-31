<?php
$calendarError = '';
$calendarSuccess = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['calendar_action'])) {
    $user = current_user();
    if ($_POST['calendar_action'] === 'create') {
        $title = isset($_POST['title']) ? trim($_POST['title']) : '';
        $date = isset($_POST['date']) ? trim($_POST['date']) : '';
        $startTime = isset($_POST['start_time']) ? trim($_POST['start_time']) : '';
        $endTime = isset($_POST['end_time']) ? trim($_POST['end_time']) : '';
        $location = isset($_POST['location']) ? trim($_POST['location']) : '';
        $description = isset($_POST['description']) ? trim($_POST['description']) : '';
        $visibility = isset($_POST['visibility']) && $_POST['visibility'] === 'public' ? 1 : 0;
        if ($title === '' || $date === '') {
            $calendarError = '请填写标题和日期';
        } else {
            $startDateTime = $date . ' ' . ($startTime !== '' ? $startTime : '09:00:00');
            $endDateTime = null;
            if ($endTime !== '') {
                $endDateTime = $date . ' ' . $endTime;
            }
            try {
                $stmt = $pdo->prepare('INSERT INTO `' . $DB_PREFIX . 'calendar_events` (`user_id`,`title`,`start_time`,`end_time`,`location`,`description`,`visibility`,`created_at`) VALUES (?,?,?,?,?,?,?,?)');
                $stmt->execute([$user['id'], $title, $startDateTime, $endDateTime, $location, $description, $visibility, date('Y-m-d H:i:s')]);
                $calendarSuccess = '日程已创建';
                app_log('calendar', 'create', '创建日程:' . $title);
            } catch (Exception $e) {
                $calendarError = '创建日程失败';
            }
        }
    } elseif ($_POST['calendar_action'] === 'delete') {
        $eventId = isset($_POST['event_id']) ? (int)$_POST['event_id'] : 0;
        if ($eventId > 0) {
            try {
                $stmt = $pdo->prepare('SELECT `user_id`,`title` FROM `' . $DB_PREFIX . 'calendar_events` WHERE `id` = ?');
                $stmt->execute([$eventId]);
                $row = $stmt->fetch();
                if ($row && (int)$row['user_id'] === (int)$user['id']) {
                    $stmtDel = $pdo->prepare('DELETE FROM `' . $DB_PREFIX . 'calendar_events` WHERE `id` = ?');
                    $stmtDel->execute([$eventId]);
                    $calendarSuccess = '日程已删除';
                    app_log('calendar', 'delete', '删除日程ID:' . $eventId);
                } else {
                    $calendarError = '无权删除该日程';
                }
            } catch (Exception $e) {
                $calendarError = '删除日程失败';
            }
        }
    }
}
$view = isset($_GET['view']) ? $_GET['view'] : 'month';
if ($view !== 'month' && $view !== 'week' && $view !== 'day') {
    $view = 'month';
}
$dateParam = isset($_GET['d']) ? $_GET['d'] : date('Y-m-d');
$baseDate = DateTime::createFromFormat('Y-m-d', $dateParam);
if (!$baseDate) {
    $baseDate = new DateTime();
}
$selectedParam = isset($_GET['selected']) ? $_GET['selected'] : $baseDate->format('Y-m-d');
$selectedDate = DateTime::createFromFormat('Y-m-d', $selectedParam);
if (!$selectedDate) {
    $selectedDate = clone $baseDate;
}
$selectedDateStr = $selectedDate->format('Y-m-d');
$rangeStart = clone $baseDate;
$rangeEnd = clone $baseDate;
if ($view === 'month') {
    $rangeStart->modify('first day of this month')->setTime(0, 0, 0);
    $rangeEnd->modify('last day of this month')->setTime(23, 59, 59);
} elseif ($view === 'week' || $view === 'day') {
    $rangeStart->modify('monday this week')->setTime(0, 0, 0);
    $rangeEnd = clone $rangeStart;
    $rangeEnd->modify('+6 days')->setTime(23, 59, 59);
}
$user = current_user();
$events = [];
try {
    $stmt = $pdo->prepare('SELECT `id`,`user_id`,`title`,`start_time`,`end_time`,`location`,`description`,`visibility` FROM `' . $DB_PREFIX . 'calendar_events` WHERE (`user_id` = ? OR `visibility` = 1) AND `start_time` >= ? AND `start_time` <= ? ORDER BY `start_time` ASC');
    $stmt->execute([$user['id'], $rangeStart->format('Y-m-d H:i:s'), $rangeEnd->format('Y-m-d H:i:s')]);
    $events = $stmt->fetchAll();
} catch (Exception $e) {
}
$eventsByDate = [];
foreach ($events as $ev) {
    if (empty($ev['start_time'])) {
        continue;
    }
    $dateKey = substr($ev['start_time'], 0, 10);
    if (!isset($eventsByDate[$dateKey])) {
        $eventsByDate[$dateKey] = [];
    }
    $eventsByDate[$dateKey][] = $ev;
}
$selectedEvents = isset($eventsByDate[$selectedDateStr]) ? $eventsByDate[$selectedDateStr] : [];
$prevDate = clone $baseDate;
$nextDate = clone $baseDate;
if ($view === 'month') {
    $prevDate->modify('-1 month');
    $nextDate->modify('+1 month');
} elseif ($view === 'week') {
    $prevDate->modify('-7 days');
    $nextDate->modify('+7 days');
} else {
    $prevDate->modify('-1 day');
    $nextDate->modify('+1 day');
}
?>
<div class="section-title">日程表</div>
<div class="home-actions" style="margin-bottom:10px;">
    <a href="index.php?page=apps" onclick="if(document.referrer){history.back();return false;}">返回</a>
</div>
<?php if ($calendarError !== ''): ?>
    <div class="msg error"><?php echo htmlspecialchars($calendarError, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>
<?php if ($calendarSuccess !== ''): ?>
    <div class="msg success"><?php echo htmlspecialchars($calendarSuccess, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>
<div class="home-actions" style="margin-bottom:12px;justify-content:flex-end;">
    <a href="javascript:void(0)" onclick="openCalendarModal('<?php echo htmlspecialchars($selectedDateStr, ENT_QUOTES, 'UTF-8'); ?>')">新建日程</a>
</div>
<div class="log-toolbar" style="justify-content:space-between;margin-bottom:12px;">
    <div>
        <a href="index.php?page=app_calendar&amp;view=month&amp;d=<?php echo htmlspecialchars($baseDate->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" class="btn" style="background:<?php echo $view === 'month' ? '#1e80ff' : '#f0f3fa'; ?>;color:<?php echo $view === 'month' ? '#fff' : '#1e80ff'; ?>;padding:6px 12px;font-size:13px;">月视图</a>
        <a href="index.php?page=app_calendar&amp;view=week&amp;d=<?php echo htmlspecialchars($baseDate->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" class="btn" style="background:<?php echo $view === 'week' ? '#1e80ff' : '#f0f3fa'; ?>;color:<?php echo $view === 'week' ? '#fff' : '#1e80ff'; ?>;padding:6px 12px;font-size:13px;">周视图</a>
        <a href="index.php?page=app_calendar&amp;view=day&amp;d=<?php echo htmlspecialchars($baseDate->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" class="btn" style="background:<?php echo $view === 'day' ? '#1e80ff' : '#f0f3fa'; ?>;color:<?php echo $view === 'day' ? '#fff' : '#1e80ff'; ?>;padding:6px 12px;font-size:13px;">日视图</a>
    </div>
    <div>
        <a href="index.php?page=app_calendar&amp;view=<?php echo htmlspecialchars($view, ENT_QUOTES, 'UTF-8'); ?>&amp;d=<?php echo htmlspecialchars($prevDate->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>&amp;selected=<?php echo htmlspecialchars($prevDate->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" style="font-size:13px;margin-right:8px;">上一段</a>
        <a href="index.php?page=app_calendar&amp;view=<?php echo htmlspecialchars($view, ENT_QUOTES, 'UTF-8'); ?>&amp;d=<?php echo htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>&amp;selected=<?php echo htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" style="font-size:13px;margin-right:8px;">今天</a>
        <a href="index.php?page=app_calendar&amp;view=<?php echo htmlspecialchars($view, ENT_QUOTES, 'UTF-8'); ?>&amp;d=<?php echo htmlspecialchars($nextDate->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>&amp;selected=<?php echo htmlspecialchars($nextDate->format('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" style="font-size:13px;">下一段</a>
    </div>
</div>
<div class="profile-form" style="margin-bottom:16px;">
    <div style="font-size:13px;color:#4b5563;margin-bottom:8px;">
        <?php echo htmlspecialchars($selectedDate->format('Y年m月d日'), ENT_QUOTES, 'UTF-8'); ?> 日程概览
    </div>
    <div style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;font-size:12px;">
            <thead>
            <tr>
                <?php
                $weekdays = ['一', '二', '三', '四', '五', '六', '日'];
                foreach ($weekdays as $wd):
                ?>
                    <th style="padding:4px 0;border-bottom:1px solid #e5e7eb;color:#6b7280;font-weight:500;">周<?php echo $wd; ?></th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php if ($view === 'month'): ?>
                <?php
                $monthStart = clone $baseDate;
                $monthStart->modify('first day of this month');
                $firstWeekday = (int)$monthStart->format('N');
                $cellDate = clone $monthStart;
                $cellDate->modify('-' . ($firstWeekday - 1) . ' days');
                for ($row = 0; $row < 6; $row++):
                ?>
                    <tr>
                        <?php for ($col = 0; $col < 7; $col++): ?>
                            <?php
                            $cellDateStr = $cellDate->format('Y-m-d');
                            $isToday = $cellDateStr === date('Y-m-d');
                            $isCurrentMonth = $cellDate->format('m') === $baseDate->format('m');
                            $isSelected = $cellDateStr === $selectedDateStr;
                            $hasEvents = isset($eventsByDate[$cellDateStr]);
                            $bg = '#ffffff';
                            $color = $isCurrentMonth ? '#111827' : '#9ca3af';
                            $borderColor = '#e5e7eb';
                            if ($isToday) {
                                $bg = '#eff6ff';
                            }
                            if ($isSelected) {
                                $bg = '#1e40af';
                                $color = '#f9fafb';
                                $borderColor = '#1e3a8a';
                            }
                            ?>
                            <td style="border:1px solid <?php echo $borderColor; ?>;padding:6px 4px;min-width:36px;height:44px;vertical-align:top;text-align:center;background:<?php echo $bg; ?>;">
                                <a href="index.php?page=app_calendar&amp;view=<?php echo htmlspecialchars($view, ENT_QUOTES, 'UTF-8'); ?>&amp;d=<?php echo htmlspecialchars($cellDateStr, ENT_QUOTES, 'UTF-8'); ?>&amp;selected=<?php echo htmlspecialchars($cellDateStr, ENT_QUOTES, 'UTF-8'); ?>" style="display:block;width:100%;height:100%;color:<?php echo $color; ?>;">
                                    <div style="font-size:13px;"><?php echo (int)$cellDate->format('d'); ?></div>
                                    <?php if ($hasEvents): ?>
                                        <div style="margin-top:2px;">
                                            <span style="display:inline-block;width:6px;height:6px;border-radius:999px;background:#22c55e;"></span>
                                        </div>
                                    <?php endif; ?>
                                </a>
                            </td>
                            <?php $cellDate->modify('+1 day'); ?>
                        <?php endfor; ?>
                    </tr>
                <?php endfor; ?>
            <?php else: ?>
                <?php
                $weekStart = clone $rangeStart;
                ?>
                <tr>
                    <?php for ($col = 0; $col < 7; $col++): ?>
                        <?php
                        $cellDateStr = $weekStart->format('Y-m-d');
                        $isToday = $cellDateStr === date('Y-m-d');
                        $isSelected = $cellDateStr === $selectedDateStr;
                        $hasEvents = isset($eventsByDate[$cellDateStr]);
                        $bg = '#ffffff';
                        $color = '#111827';
                        $borderColor = '#e5e7eb';
                        if ($isToday) {
                            $bg = '#eff6ff';
                        }
                        if ($isSelected) {
                            $bg = '#1e40af';
                            $color = '#f9fafb';
                            $borderColor = '#1e3a8a';
                        }
                        ?>
                        <td style="border:1px solid <?php echo $borderColor; ?>;padding:6px 4px;min-width:36px;height:44px;vertical-align:top;text-align:center;background:<?php echo $bg; ?>;">
                            <a href="index.php?page=app_calendar&amp;view=<?php echo htmlspecialchars($view, ENT_QUOTES, 'UTF-8'); ?>&amp;d=<?php echo htmlspecialchars($cellDateStr, ENT_QUOTES, 'UTF-8'); ?>&amp;selected=<?php echo htmlspecialchars($cellDateStr, ENT_QUOTES, 'UTF-8'); ?>" style="display:block;width:100%;height:100%;color:<?php echo $color; ?>;">
                                <div style="font-size:13px;"><?php echo (int)$weekStart->format('d'); ?></div>
                                <?php if ($hasEvents): ?>
                                    <div style="margin-top:2px;">
                                        <span style="display:inline-block;width:6px;height:6px;border-radius:999px;background:#22c55e;"></span>
                                    </div>
                                <?php endif; ?>
                            </a>
                        </td>
                        <?php $weekStart->modify('+1 day'); ?>
                    <?php endfor; ?>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php if (!$selectedEvents): ?>
    <div class="log-card">
        <div class="log-meta">所选日期暂无日程</div>
    </div>
<?php else: ?>
    <?php foreach ($selectedEvents as $ev): ?>
        <?php
        $isPublic = (int)$ev['visibility'] === 1;
        $bg = $isPublic ? '#e8f5e9' : '#ffffff';
        $border = $isPublic ? '#a5d6a7' : '#eef0f3';
        ?>
        <div class="log-card" style="background:<?php echo $bg; ?>;border-color:<?php echo $border; ?>;">
            <div class="log-meta">
                <?php echo htmlspecialchars($ev['title'], ENT_QUOTES, 'UTF-8'); ?>
                &nbsp;&nbsp;
                <?php if (!empty($ev['start_time'])): ?>
                    时间：<?php echo htmlspecialchars($ev['start_time'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php if (!empty($ev['end_time'])): ?>
                        - <?php echo htmlspecialchars($ev['end_time'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                <?php endif; ?>
                &nbsp;&nbsp;
                <?php if ($isPublic): ?>
                    <span style="color:#2e7d32;">公开</span>
                <?php else: ?>
                    <span style="color:#888;">私密</span>
                <?php endif; ?>
                <?php if (!empty($ev['location'])): ?>
                    &nbsp;&nbsp;地点：<?php echo htmlspecialchars($ev['location'], ENT_QUOTES, 'UTF-8'); ?>
                <?php endif; ?>
            </div>
            <?php if (!empty($ev['description'])): ?>
                <div class="log-content">
                    <?php echo nl2br(htmlspecialchars($ev['description'], ENT_QUOTES, 'UTF-8')); ?>
                </div>
            <?php endif; ?>
            <?php if ((int)$ev['user_id'] === (int)$user['id']): ?>
                <div class="home-actions" style="margin-top:8px;">
                    <form method="post" style="display:inline-block;">
                        <input type="hidden" name="calendar_action" value="delete">
                        <input type="hidden" name="event_id" value="<?php echo (int)$ev['id']; ?>">
                        <button type="submit" class="btn" style="background:#e74c3c;">删除</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<div id="calendar-modal-mask" style="display:none;position:fixed;z-index:50;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.35);align-items:center;justify-content:center;">
    <div class="profile-form" style="width:420px;max-width:94%;max-height:90vh;overflow:auto;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
            <div style="font-size:14px;color:#111827;">新建日程</div>
            <button type="button" class="btn" style="padding:4px 10px;font-size:12px;background:#e5e7eb;color:#111827;box-shadow:none;" onclick="closeCalendarModal()">关闭</button>
        </div>
        <form method="post">
            <input type="hidden" name="calendar_action" value="create">
            <div class="form-group">
                <label for="calendar_title">标题</label>
                <input type="text" id="calendar_title" name="title" class="input-inline">
            </div>
            <div class="form-group">
                <label for="calendar_date">日期</label>
                <input type="date" id="calendar_date" name="date" class="input-inline" value="<?php echo htmlspecialchars($selectedDateStr, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="form-group">
                <label>时间</label>
                <input type="time" name="start_time" class="input-inline" style="max-width:140px;"> 到
                <input type="time" name="end_time" class="input-inline" style="max-width:140px;">
            </div>
            <div class="form-group">
                <label for="calendar_location">地点</label>
                <input type="text" id="calendar_location" name="location" class="input-inline">
            </div>
            <div class="form-group">
                <label for="calendar_desc">备注</label>
                <textarea id="calendar_desc" name="description"></textarea>
            </div>
            <div class="form-group">
                <label>可见范围</label>
                <label><input type="radio" name="visibility" value="private" checked> 私密</label>
                &nbsp;&nbsp;
                <label><input type="radio" name="visibility" value="public"> 公开</label>
            </div>
            <button type="submit" class="btn">添加日程</button>
        </form>
    </div>
</div>
<script>
    (function(){
        var mask=document.getElementById('calendar-modal-mask');
        if(mask){
            mask.addEventListener('click',function(e){
                if(e.target===mask){
                    closeCalendarModal();
                }
            });
        }
    })();
    function openCalendarModal(dateStr){
        var mask=document.getElementById('calendar-modal-mask');
        if(!mask)return;
        mask.style.display='flex';
        var dateInput=document.getElementById('calendar_date');
        if(dateInput&&dateStr){
            dateInput.value=dateStr;
        }
    }
    function closeCalendarModal(){
        var mask=document.getElementById('calendar-modal-mask');
        if(!mask)return;
        mask.style.display='none';
    }
</script>
