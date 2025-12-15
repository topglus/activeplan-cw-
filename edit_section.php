<?php
session_start();
require_once 'config/db.php';
require_once 'functions.php';

$isAdmin = isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
$isCoach = isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'coach';

$SLOT_LABEL = 'занятие';

$sectionId = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($sectionId <= 0) {
    header('Location: sections.php');
    exit;
}

if ($isCoach) {
    $coachUserId = intval($_SESSION['user_id']);

    $stmt = $pdo->prepare("
        SELECT s.coachid AS coachId
        FROM sections s
        INNER JOIN coaches c ON s.coachid = c.id
        WHERE s.sectionId = ? AND c.user_id = ?
    ");
    $stmt->execute([$sectionId, $coachUserId]);
    $sectionData = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sectionData) {
        echo '<div class="container"><div class="error-message">Вы можете редактировать только свои секции.</div></div>';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        $pdo->beginTransaction();

        if ($action === 'update_section') {
            if (!$isAdmin) {
                throw new Exception('Только администратор может изменять информацию о секции.');
            }

            $name = trim($_POST['sectionName'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            $coachId = intval($_POST['coachId'] ?? 0);
            $categoryId = intval($_POST['categoryId'] ?? 0);

            if ($name === '')
                throw new Exception('Название секции обязательно.');
            if ($coachId <= 0)
                throw new Exception('Выберите тренера.');
            if ($categoryId <= 0)
                throw new Exception('Выберите категорию.');

            $stmt = $pdo->prepare("UPDATE sections SET sectionName = ?, description = ?, coachId = ?, categoryId = ? WHERE sectionId = ?");
            $stmt->execute([$name, $desc, $coachId, $categoryId, $sectionId]);
            $_SESSION['section_message'] = ['success' => 'Секция обновлена.'];

        } elseif ($action === 'add_slot' || $action === 'update_slot') {
            $date = trim($_POST['date'] ?? '');
            $time_from = trim($_POST['time_from'] ?? '');
            $time_to = trim($_POST['time_to'] ?? '');
            $maxp = intval($_POST['max_participants'] ?? 0);
            $sub_coach = isset($_POST['sub_coach_id']) && $_POST['sub_coach_id'] !== '' ? intval($_POST['sub_coach_id']) : null;
            $comment = trim($_POST['comment'] ?? '');

            if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $time_from))
                $time_from = substr($time_from, 0, 5);
            if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $time_to))
                $time_to = substr($time_to, 0, 5);

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date))
                throw new Exception('Неверная дата.');
            $d = DateTime::createFromFormat('Y-m-d', $date);
            if (!$d)
                throw new Exception('Неверная дата.');
            $today = new DateTime();
            $today->setTime(0, 0, 0);
            $d->setTime(0, 0, 0);
            if ($d < $today)
                throw new Exception('Дата должна быть сегодня или в будущем.');

            if (!preg_match('/^\d{2}:\d{2}$/', $time_from) || !preg_match('/^\d{2}:\d{2}$/', $time_to))
                throw new Exception('Неверный формат времени.');
            if ($time_from >= $time_to)
                throw new Exception('Время начала должно быть раньше окончания.');
            if ($maxp <= 0)
                throw new Exception('Макс. участников должен быть > 0.');

            $stmtCoach = $pdo->prepare("SELECT coachId FROM sections WHERE sectionId = ?");
            $stmtCoach->execute([$sectionId]);
            $coachData = $stmtCoach->fetch(PDO::FETCH_ASSOC);
            $mainCoachId = $coachData['coachId'] ? intval($coachData['coachId']) : null;

            $conductingCoachId = $sub_coach ?? $mainCoachId;

            if ($conductingCoachId) {
                if ($action === 'add_slot') {
                    $stmtConflict = $pdo->prepare("
                        SELECT COUNT(*) FROM section_slots ss
                        JOIN sections s ON s.sectionId = ss.section_id
                        WHERE (s.coachId = ? OR ss.sub_coach_id = ?) AND ss.date = ?
                          AND (ss.time_from < ? AND ss.time_to > ?)
                    ");
                    $stmtConflict->execute([$conductingCoachId, $conductingCoachId, $date, $time_to, $time_from]);
                } else {
                    $slotId = intval($_POST['slot_id'] ?? 0);
                    $stmtConflict = $pdo->prepare("
                        SELECT COUNT(*) FROM section_slots ss
                        JOIN sections s ON s.sectionId = ss.section_id
                        WHERE (s.coachId = ? OR ss.sub_coach_id = ?) AND ss.date = ? AND ss.id != ?
                          AND (ss.time_from < ? AND ss.time_to > ?)
                    ");
                    $stmtConflict->execute([$conductingCoachId, $conductingCoachId, $date, $slotId, $time_to, $time_from]);
                }
                if ((int) $stmtConflict->fetchColumn() > 0)
                    throw new Exception('Проводящий тренер занят в это время в другой секции.');
            }

            if ($action === 'add_slot') {
                $stmt = $pdo->prepare("INSERT INTO section_slots (section_id, date, time_from, time_to, max_participants, sub_coach_id, comment) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$sectionId, $date, $time_from, $time_to, $maxp, $sub_coach, $comment]);
                $_SESSION['section_message'] = ['success' => ucfirst($SLOT_LABEL) . ' добавлено.'];
            } else {
                $slotId = intval($_POST['slot_id'] ?? 0);
                if ($slotId <= 0)
                    throw new Exception('Неверный ' . $SLOT_LABEL . '.');

                $stmt = $pdo->prepare("UPDATE section_slots SET date = ?, time_from = ?, time_to = ?, max_participants = ?, sub_coach_id = ?, comment = ? WHERE id = ? AND section_id = ?");
                $stmt->execute([$date, $time_from, $time_to, $maxp, $sub_coach, $comment, $slotId, $sectionId]);
                $_SESSION['section_message'] = ['success' => ucfirst($SLOT_LABEL) . ' обновлено.'];
            }

        } elseif ($action === 'delete_slot') {
            $slotId = intval($_POST['slot_id'] ?? 0);
            if ($slotId <= 0)
                throw new Exception('Неверный ' . $SLOT_LABEL . '.');

            $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM sessions WHERE slot_id = ? AND status NOT IN ('cancelled','canceled')");
            $stmtCheck->execute([$slotId]);
            if ((int) $stmtCheck->fetchColumn() > 0)
                throw new Exception('Нельзя удалять ' . $SLOT_LABEL . ' с активными записями.');

            $stmt = $pdo->prepare("DELETE FROM section_slots WHERE id = ? AND section_id = ?");
            $stmt->execute([$slotId, $sectionId]);
            $_SESSION['section_message'] = ['success' => ucfirst($SLOT_LABEL) . ' удалено.'];

        } elseif ($action === 'cancel_slot') {
            $slotId = intval($_POST['slot_id'] ?? 0);
            if ($slotId <= 0)
                throw new Exception('Неверный слот.');

            $stmt = $pdo->prepare("UPDATE section_slots SET status = 'cancelled' WHERE id = ? AND section_id = ?");
            $stmt->execute([$slotId, $sectionId]);

            $stmt2 = $pdo->prepare("UPDATE sessions SET status = 'cancelled' WHERE slot_id = ? AND status = 'booked'");
            $stmt2->execute([$slotId]);

            $_SESSION['section_message'] = ['success' => 'Занятие отменено.'];
        } elseif ($action === 'uncancel_slot') {
            $slotId = intval($_POST['slot_id'] ?? 0);
            if ($slotId <= 0)
                throw new Exception('Неверный слот.');

            $stmt = $pdo->prepare("UPDATE section_slots SET status = 'active' WHERE id = ? AND section_id = ?");
            $stmt->execute([$slotId, $sectionId]);
            $_SESSION['section_message'] = ['success' => 'Занятие состоится!'];

        } elseif ($action === 'cancel_participant') {
            $sessionId = intval($_POST['session_id'] ?? 0);
            if ($sessionId <= 0)
                throw new Exception('Неверная запись.');

            $stmt = $pdo->prepare("UPDATE sessions SET status = 'cancelled' WHERE id = ?");
            $stmt->execute([$sessionId]);
            $_SESSION['section_message'] = ['success' => 'Запись пользователя отменена.'];

        } elseif ($action === 'add_participant') {
            $slotId = intval($_POST['slot_id'] ?? 0);
            $userId = intval($_POST['user_id'] ?? 0);

            if ($slotId <= 0 || $userId <= 0)
                throw new Exception('Неверные данные.');

            $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM sessions WHERE slot_id = ? AND participantid = ? AND status <> 'cancelled'");
            $stmtCheck->execute([$slotId, $userId]);
            if ((int) $stmtCheck->fetchColumn() > 0)
                throw new Exception('Пользователь уже записан на это занятие.');

            $stmtSlot = $pdo->prepare("SELECT max_participants FROM section_slots WHERE id = ?");
            $stmtSlot->execute([$slotId]);
            $slotData = $stmtSlot->fetch(PDO::FETCH_ASSOC);

            $stmtOccupied = $pdo->prepare("SELECT COUNT(*) FROM sessions WHERE slot_id = ? AND status <> 'cancelled'");
            $stmtOccupied->execute([$slotId]);
            $occupied = (int) $stmtOccupied->fetchColumn();

            if ($occupied >= $slotData['max_participants'])
                throw new Exception('Нет свободных мест.');

            $stmt = $pdo->prepare("INSERT INTO sessions (slot_id, participantid, status) VALUES (?, ?, 'booked')");
            $stmt->execute([$slotId, $userId]);
            $_SESSION['section_message'] = ['success' => 'Пользователь записан на занятие.'];

        } else {
            throw new Exception('Неизвестное действие.');
        }

        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        $_SESSION['section_message'] = ['error' => $e->getMessage()];
    }
    header('Location: edit_section.php?id=' . $sectionId);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM sections WHERE sectionId = ?");
$stmt->execute([$sectionId]);
$section = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$section) {
    header('Location: sections.php');
    exit;
}

$stmt = $pdo->query("SELECT CategoryID, Category FROM categories ORDER BY Category");
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("SELECT id, name FROM coaches ORDER BY name");
$coaches = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("
    SELECT 
        p.ID AS participant_id,
        u.Nickname
    FROM participants p
    JOIN users u ON u.ID = p.userid
    ORDER BY u.Nickname
");
$allUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT ss.*, (
        SELECT COUNT(*) FROM sessions s WHERE s.slot_id = ss.id AND s.status NOT IN ('cancelled','canceled')
    ) AS occupied
    FROM section_slots ss
    WHERE ss.section_id = ?
    ORDER BY ss.date, ss.time_from
");
$stmt->execute([$sectionId]);
$slots = $stmt->fetchAll(PDO::FETCH_ASSOC);

$slotsByDate = [];
foreach ($slots as $slot) {
    $date = $slot['date'];
    if (!isset($slotsByDate[$date]))
        $slotsByDate[$date] = [];
    $slotsByDate[$date][] = $slot;
}

$msg = $_SESSION['section_message'] ?? null;
unset($_SESSION['section_message']);
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="utf-8">
    <title>Редактировать секцию — ActivePlan</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/sections-edit.css">
</head>

<body>
    <?php include 'header.php'; ?>
    <div class="container">
        <h2>Редактирование секции</h2>
        <?php if (!empty($msg['success'])): ?>
            <div class="alert alert-success"><?= htmlspecialchars($msg['success']) ?></div>
        <?php endif; ?>
        <?php if (!empty($msg['error'])): ?>
            <div class="alert alert-error"><?= htmlspecialchars($msg['error']) ?></div>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
            <form method="post" class="form-card edit-section-form">
                <input type="hidden" name="action" value="update_section">
                <div class="form-group">
                    <label for="sectionName">Название</label>
                    <input type="text" id="sectionName" name="sectionName"
                        value="<?= htmlspecialchars($section['sectionName']) ?>" required>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="categoryId">Категория <span class="required">*</span></label>
                        <select id="categoryId" name="categoryId" required>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= $c['CategoryID'] ?>" <?= $c['CategoryID'] == $section['categoryId'] ? 'selected' : '' ?>><?= htmlspecialchars($c['Category']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="coachId">Тренер <span class="required">*</span></label>
                        <select id="coachId" name="coachId" required>
                            <?php foreach ($coaches as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= $c['id'] == $section['coachId'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="description">Описание</label>
                    <textarea id="description" name="description"
                        rows="4"><?= htmlspecialchars($section['description']) ?></textarea>
                </div>

                <div class="form-actions">
                    <button class="btn-primary" type="submit">Сохранить секцию</button>
                    <a href="sections.php" class="btn-secondary">Отмена</a>
                </div>
            </form>
        <?php else: ?>
            <div class="form-card">
                <h3><?= htmlspecialchars($section['sectionName']) ?></h3>
                <p><?= htmlspecialchars($section['description']) ?></p>
            </div>
        <?php endif; ?>

        <div class="slots-section">
            <h3>Занятия</h3>
            <?php if (empty($slots)): ?>
                <div class="empty-state">Занятий нет</div>
            <?php else: ?>
                <div class="slots-grouped">
                    <?php foreach ($slotsByDate as $date => $dateSlots): ?>
                        <div class="date-group">
                            <div class="date-header">
                                <div class="date-left">
                                    <span class="date-label"><?= htmlspecialchars(date('d.m.Y', strtotime($date))) ?></span>
                                    <span class="date-day"><?= htmlspecialchars(rusWeekDay($date)) ?></span>
                                </div>
                                <div class="date-right">
                                    <button type="button" class="btn-add-slot"
                                        data-date="<?= htmlspecialchars($date) ?>">Добавить <?= $SLOT_LABEL ?> на этот
                                        день</button>
                                </div>
                            </div>

                            <div class="slots-list">
                                <?php foreach ($dateSlots as $sl): ?>
                                    <?php
                                    $isCancelled = ($sl['status'] === 'cancelled');
                                    $slotClass = $isCancelled ? 'slot-item cancelled-slot' : 'slot-item';
                                    ?>
                                    <div class="<?= $slotClass ?>">
                                        <div class="slot-row slot-row-top">
                                            <div class="slot-date"><?= htmlspecialchars(date('d.m.Y', strtotime($sl['date']))) ?>
                                            </div>
                                            <div class="slot-max">Макс: <?= intval($sl['max_participants']) ?></div>
                                        </div>

                                        <div class="slot-row slot-row-bottom">
                                            Время: с <?= htmlspecialchars(substr($sl['time_from'], 0, 5)) ?>, по
                                            <?= htmlspecialchars(substr($sl['time_to'], 0, 5)) ?>
                                            <?php if (!empty($sl['sub_coach_id'])): ?>
                                                <?php
                                                $stmtC = $pdo->prepare("SELECT name FROM coaches WHERE id = ?");
                                                $stmtC->execute([intval($sl['sub_coach_id'])]);
                                                $subName = $stmtC->fetchColumn();
                                                ?>
                                                <?php if ($subName): ?>
                                                    <span class="sub-coach-badge">в этот раз проводит:
                                                        <?= htmlspecialchars($subName) ?></span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <span
                                                class="occupied-badge <?= intval($sl['occupied']) > 0 ? 'occupied' : '' ?>">Занято:
                                                <?= intval($sl['occupied']) ?></span>
                                        </div>

                                        <?php if (!empty($sl['comment'])): ?>
                                            <div class="slot-comment"><?= nl2br(htmlspecialchars($sl['comment'])) ?></div>
                                        <?php endif; ?>

                                        <?php if ($isCancelled): ?>
                                            <div class="slot-cancelled-label">⚠ Занятие отменено</div>
                                        <?php endif; ?>

                                        <div class="slot-actions">
                                            <button type="button" class="btn-edit-slot" data-id="<?= intval($sl['id']) ?>"
                                                data-date="<?= htmlspecialchars($sl['date']) ?>"
                                                data-from="<?= htmlspecialchars(substr($sl['time_from'], 0, 5)) ?>"
                                                data-to="<?= htmlspecialchars(substr($sl['time_to'], 0, 5)) ?>"
                                                data-max="<?= intval($sl['max_participants']) ?>"
                                                data-sub="<?= intval($sl['sub_coach_id']) ?>"
                                                data-comment="<?= htmlspecialchars($sl['comment']) ?>">
                                                Редактировать
                                            </button>

                                            <?php if (!$isCancelled): ?>
                                                <form method="post" style="display:inline"
                                                    onsubmit="return confirm('Отменить <?= $SLOT_LABEL ?>? Занятие будет отменено для ВСЕХ записанных пользователей.');">
                                                    <input type="hidden" name="action" value="cancel_slot">
                                                    <input type="hidden" name="slot_id" value="<?= intval($sl['id']) ?>">
                                                    <button type="submit" class="btn-cancel-slot">Отменить занятие</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" style="display:inline"
                                                    onsubmit="return confirm('Отменить отмену? Записанные ранее пользователи НЕ будут восстановлены.');">
                                                    <input type="hidden" name="action" value="uncancel_slot">
                                                    <input type="hidden" name="slot_id" value="<?= intval($sl['id']) ?>">
                                                    <button type="submit" class="btn-uncancel-slot">Восстановить</button>
                                                </form>
                                            <?php endif; ?>

                                            <button type="button" class="btn-view-participants"
                                                data-slot-id="<?= intval($sl['id']) ?>">
                                                Участники (<?= intval($sl['occupied']) ?>)
                                            </button>

                                            <form method="post" style="display:inline"
                                                onsubmit="return confirm('Удалить <?= $SLOT_LABEL ?>?');">
                                                <input type="hidden" name="action" value="delete_slot">
                                                <input type="hidden" name="slot_id" value="<?= intval($sl['id']) ?>">
                                                <button type="submit" class="btn-delete-slot">Удалить</button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="add-slot-section">
            <h3>Добавить <?= $SLOT_LABEL ?></h3>
            <form method="post" class="form-card add-slot-form" id="addSlotForm">
                <input type="hidden" name="action" value="add_slot">
                <div class="form-row">
                    <div class="form-group">
                        <label for="add_date">Дата</label>
                        <input type="date" id="add_date" name="date" required>
                    </div>
                    <div class="form-group">
                        <label for="add_max">Макс участников</label>
                        <input type="number" id="add_max" name="max_participants" min="1" required>
                    </div>
                    <div class="form-group">
                        <label for="add_time_from">Время с</label>
                        <input type="time" id="add_time_from" name="time_from" required>
                    </div>
                    <div class="form-group">
                        <label for="add_time_to">Время до</label>
                        <input type="time" id="add_time_to" name="time_to" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="add_sub_coach">Заменяющий тренер (опционально)</label>
                        <select id="add_sub_coach" name="sub_coach_id">
                            <option value="">(по умолчанию основной тренер)</option>
                            <?php foreach ($coaches as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="add_comment">Комментарий (опционально)</label>
                        <textarea id="add_comment" name="comment" rows="2"></textarea>
                    </div>
                </div>

                <div class="form-actions">
                    <button class="btn-primary" type="submit">Добавить <?= $SLOT_LABEL ?></button>
                </div>
            </form>
        </div>

        <!-- Edit Slot Modal -->
        <div id="editSlotModal" class="modal-overlay" style="display:none;">
            <div class="modal-content">
                <h3>Редактировать <?= $SLOT_LABEL ?></h3>
                <form method="post" id="editSlotForm" class="form-card">
                    <input type="hidden" name="action" value="update_slot">
                    <input type="hidden" name="slot_id" id="es_slot_id" value="">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="es_date">Дата</label>
                            <input type="date" id="es_date" name="date" required>
                        </div>
                        <div class="form-group">
                            <label for="es_max">Макс участников</label>
                            <input type="number" id="es_max" name="max_participants" min="1" required>
                        </div>
                        <div class="form-group">
                            <label for="es_time_from">Время с</label>
                            <input type="time" id="es_time_from" name="time_from" required>
                        </div>
                        <div class="form-group">
                            <label for="es_time_to">Время до</label>
                            <input type="time" id="es_time_to" name="time_to" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="es_sub_coach">Заменяющий тренер (опционально)</label>
                            <select id="es_sub_coach" name="sub_coach_id">
                                <option value="">(по умолчанию основной тренер)</option>
                                <?php foreach ($coaches as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="es_comment">Комментарий (опционально)</label>
                            <textarea id="es_comment" name="comment" rows="2"></textarea>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button class="btn-primary" type="submit">Сохранить <?= $SLOT_LABEL ?></button>
                        <button class="btn-secondary" type="button" id="es_cancel">Отмена</button>
                    </div>
                </form>
            </div>
        </div>

        <div id="participantsModal" class="modal-overlay" style="display:none;">
            <div class="modal-content">
                <h3>Записанные участники</h3>
                <div id="participantsContent">
                    <div class="loading-spinner">Загрузка...</div>
                </div>

                <div class="add-participant-form"
                    style="margin-top: 20px; padding-top: 20px; border-top: 2px solid rgba(7, 32, 50, 0.1);">
                    <h4>Записать пользователя вручную</h4>
                    <form method="post" id="addParticipantForm">
                        <input type="hidden" name="action" value="add_participant">
                        <input type="hidden" name="slot_id" id="ap_slot_id" value="">
                        <div class="form-group">
                            <label for="ap_user_id">Выберите пользователя</label>
                            <select id="ap_user_id" name="user_id" required>
                                <option value="">-- Выберите --</option>
                                <?php foreach ($allUsers as $u): ?>
                                    <option value="<?= $u['participant_id'] ?>">
                                        <?= htmlspecialchars($u['Nickname']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn-primary">Записать</button>
                        </div>
                    </form>
                </div>

                <div class="form-actions" style="margin-top: 20px;">
                    <button class="btn-secondary" type="button" id="pm_close">Закрыть</button>
                </div>
            </div>
        </div>

    </div>

    <script>
        (function () {
            const SLOT_LABEL = <?= json_encode($SLOT_LABEL) ?>;

            document.addEventListener('click', function (e) {
                if (e.target.matches('.btn-edit-slot')) {
                    const btn = e.target;
                    const id = btn.dataset.id;
                    const date = btn.dataset.date || '';
                    const from = btn.dataset.from || '';
                    const to = btn.dataset.to || '';
                    const maxp = btn.dataset.max || '';
                    const sub = btn.dataset.sub || '';
                    const comment = btn.dataset.comment || '';

                    document.getElementById('es_slot_id').value = id;
                    document.getElementById('es_date').value = date;
                    document.getElementById('es_time_from').value = from;
                    document.getElementById('es_time_to').value = to;
                    document.getElementById('es_max').value = maxp;
                    document.getElementById('es_sub_coach').value = sub;
                    document.getElementById('es_comment').value = comment;
                    document.getElementById('editSlotModal').style.display = 'flex';
                }

                if (e.target.matches('.btn-add-slot')) {
                    const date = e.target.dataset.date;
                    const addDate = document.getElementById('add_date');
                    if (addDate) {
                        addDate.value = date;
                        addDate.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        document.getElementById('add_time_from').focus();
                    }
                }

                if (e.target.matches('.btn-view-participants')) {
                    const slotId = e.target.dataset.slotId;
                    document.getElementById('ap_slot_id').value = slotId;
                    loadParticipants(slotId);
                    document.getElementById('participantsModal').style.display = 'flex';
                }
            });

            document.getElementById('es_cancel').addEventListener('click', function () {
                document.getElementById('editSlotModal').style.display = 'none';
            });

            document.getElementById('pm_close').addEventListener('click', function () {
                document.getElementById('participantsModal').style.display = 'none';
            });

            document.getElementById('editSlotModal').addEventListener('click', function (e) {
                if (e.target === this) document.getElementById('editSlotModal').style.display = 'none';
            });

            document.getElementById('participantsModal').addEventListener('click', function (e) {
                if (e.target === this) document.getElementById('participantsModal').style.display = 'none';
            });

            function loadParticipants(slotId) {
                const content = document.getElementById('participantsContent');
                content.innerHTML = '<div class="loading-spinner">Загрузка...</div>';

                fetch('get_slot_participants.php?slot_id=' + slotId, {
                    credentials: 'same-origin'
                })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            if (data.participants.length === 0) {
                                content.innerHTML = '<p class="empty-state">Нет записавшихся</p>';
                            } else {
                                let html = '<div class="participants-list">';
                                data.participants.forEach(p => {
                                    html += '<div class="participant-item">';
                                    html += '<div class="participant-info">';
                                    html += '<strong>' + escapeHtml(p.name) + '</strong>';
                                    html += '<span class="participant-username">@' + escapeHtml(p.Nickname) + '</span>';
                                    html += '</div>';
                                    html += '<form method="post" style="display:inline" onsubmit="return confirm(\'Отменить запись?\');">';
                                    html += '<input type="hidden" name="action" value="cancel_participant">';
                                    html += '<input type="hidden" name="session_id" value="' + p.session_id + '">';
                                    html += '<button type="submit" class="btn-cancel-participant">Отменить</button>';
                                    html += '</form>';
                                    html += '</div>';
                                });
                                html += '</div>';
                                content.innerHTML = html;
                            }
                        } else {
                            content.innerHTML = '<p class="error-message">' + escapeHtml(data.error || 'Ошибка загрузки') + '</p>';
                        }
                    })
                    .catch(() => {
                        content.innerHTML = '<p class="error-message">Ошибка сети</p>';
                    });
            }

            function escapeHtml(text) {
                const div = document.createElement('div');
                div.textContent = text;
                return div.innerHTML;
            }

            (function () {
                const el = document.getElementById('add_date');
                if (!el) return;
                if (!el.value) {
                    const today = new Date();
                    const yyyy = today.getFullYear();
                    const mm = String(today.getMonth() + 1).padStart(2, '0');
                    const dd = String(today.getDate()).padStart(2, '0');
                    el.value = `${yyyy}-${mm}-${dd}`;
                }
            })();
        })();
    </script>
</body>

</html>