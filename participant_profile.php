<?php
session_start();
require_once 'config/db.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

if (!isset($_SESSION['profile_messages'])) {
    $_SESSION['profile_messages'] = ['success' => '', 'error' => ''];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name = trim($_POST['name'] ?? '');
    $datebirthRaw = trim($_POST['datebirth'] ?? '');
    if ($datebirthRaw === '') {
        $datebirth = null;
    } else {
        $d = DateTime::createFromFormat('Y-m-d', $datebirthRaw);
        $datebirth = $d && $d->format('Y-m-d') === $datebirthRaw ? $datebirthRaw : null;
    }
    if ($name === '') {
        $_SESSION['profile_messages']['error'] = 'Имя не может быть пустым.';
        header('Location: my_profile.php');
        exit;
    }
    if ($datebirth !== null) {
        $today = new DateTime();
        $dob = new DateTime($datebirth);
        if ($dob > $today) {
            $_SESSION['profile_messages']['error'] = 'Дата рождения не может быть в будущем.';
            header('Location: my_profile.php');
            exit;
        }
        $age = $today->diff($dob)->y;
        if ($age < 6) {
            $_SESSION['profile_messages']['error'] = 'Возраст должен быть не меньше 6 лет.';
            header('Location: my_profile.php');
            exit;
        }
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT ID FROM participants WHERE userid = ?");
        $stmt->execute([$userId]);
        $part = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($part) {
            $pid = (int) $part['ID'];
            $stmtUpd = $pdo->prepare("UPDATE participants SET name = ?, datebirth = ?, updated_at = NOW() WHERE ID = ?");
            $stmtUpd->execute([$name, $datebirth, $pid]);
        } else {
            $stmtIns = $pdo->prepare("INSERT INTO participants (userid, name, datebirth, updated_at) VALUES (?, ?, ?, NOW())");
            $stmtIns->execute([$userId, $name, $datebirth]);
            $pid = (int) $pdo->lastInsertId();
        }
        $pdo->commit();
        $_SESSION['profile_messages']['success'] = 'Данные профиля обновлены.';
        header('Location: my_profile.php');
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        $_SESSION['profile_messages']['error'] = 'Ошибка при обновлении: ' . $e->getMessage();
        header('Location: my_profile.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_session'])) {
    $sessId = filter_input(INPUT_POST, 'session_id', FILTER_VALIDATE_INT);
    if (!$sessId) {
        $_SESSION['profile_messages']['error'] = 'Неверный идентификатор записи.';
        header('Location: my_profile.php');
        exit;
    }
    try {
        $pdo->beginTransaction();
        $stmtP = $pdo->prepare("SELECT ID FROM participants WHERE userid = ?");
        $stmtP->execute([$userId]);
        $part = $stmtP->fetch(PDO::FETCH_ASSOC);
        if (!$part) {
            $pdo->rollBack();
            $_SESSION['profile_messages']['error'] = 'Профиль участника не найден.';
            header('Location: my_profile.php');
            exit;
        }
        $participantId = (int) $part['ID'];
        $stmt = $pdo->prepare("SELECT s.id AS sid, s.slot_id, s.status, ss.date, ss.time_from FROM sessions s JOIN section_slots ss ON s.slot_id = ss.id WHERE s.id = :sid FOR UPDATE");
        $stmt->execute([':sid' => $sessId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $pdo->rollBack();
            $_SESSION['profile_messages']['error'] = 'Запись не найдена.';
            header('Location: my_profile.php');
            exit;
        }
        $stmtCheck = $pdo->prepare("SELECT participantId FROM sessions WHERE id = :id");
        $stmtCheck->execute([':id' => $sessId]);
        $owner = $stmtCheck->fetchColumn();
        if ((int) $owner !== $participantId) {
            $pdo->rollBack();
            $_SESSION['profile_messages']['error'] = 'Эту запись нельзя отменить.';
            header('Location: my_profile.php');
            exit;
        }
        $slotDT = new DateTime($row['date'] . ' ' . $row['time_from']);
        $now = new DateTime();
        if (($slotDT->getTimestamp() - $now->getTimestamp()) <= 7200) {
            $pdo->rollBack();
            $_SESSION['profile_messages']['error'] = 'Отменить запись можно не позднее чем за 2 часа до начала.';
            header('Location: my_profile.php');
            exit;
        }
        if ($row['status'] === 'cancelled') {
            $pdo->rollBack();
            $_SESSION['profile_messages']['error'] = 'Запись уже отменена.';
            header('Location: my_profile.php');
            exit;
        }
        $stmtUpd = $pdo->prepare("UPDATE sessions SET status = 'cancelled' WHERE id = :id");
        $stmtUpd->execute([':id' => $sessId]);
        $pdo->commit();
        $_SESSION['profile_messages']['success'] = 'Запись успешно отменена.';
        header('Location: my_profile.php');
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction())
            $pdo->rollBack();
        $_SESSION['profile_messages']['error'] = 'Ошибка при отмене: ' . $e->getMessage();
        header('Location: my_profile.php');
        exit;
    }
}

$stmt = $pdo->prepare("SELECT * FROM participants WHERE userid = ?");
$stmt->execute([$userId]);
$participant = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$participant) {
    $stmtIns = $pdo->prepare("INSERT INTO participants (userid, name) VALUES (?, '')");
    $stmtIns->execute([$userId]);
    $stmt = $pdo->prepare("SELECT * FROM participants WHERE userid = ?");
    $stmt->execute([$userId]);
    $participant = $stmt->fetch(PDO::FETCH_ASSOC);
}

$successMsg = $_SESSION['profile_messages']['success'] ?? '';
$errorMsg = $_SESSION['profile_messages']['error'] ?? '';
$_SESSION['profile_messages']['success'] = '';
$_SESSION['profile_messages']['error'] = '';

$stmtBookings = $pdo->prepare("
    SELECT s.id AS booking_id,
           s.slot_id,
           s.status,
           ss.date,
           ss.time_from,
           ss.time_to,
           ss.sub_coach_id,
           ss.comment AS slot_comment,
           sec.sectionId,
           sec.sectionName,
           co.name AS coachName,
           rep.name AS replacementName
    FROM sessions s
    JOIN section_slots ss ON s.slot_id = ss.id
    JOIN sections sec ON ss.section_id = sec.sectionId
    LEFT JOIN coaches co ON sec.coachid = co.ID
    LEFT JOIN coaches rep ON ss.sub_coach_id = rep.ID
    WHERE s.participantId = ?
    ORDER BY ss.date ASC, ss.time_from ASC
");
$participantId = (int) $participant['ID'];
$stmtBookings->execute([$participantId]);
$bookings = $stmtBookings->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="utf-8">
    <title>Мой профиль — ActivePlan</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/my-profile.css">
</head>

<body>
    <?php include 'header.php'; ?>
    <div class="container profile-box">
        <h2>Мой профиль</h2>

        <?php if ($successMsg): ?>
            <div class="alert alert-success"><?= htmlspecialchars($successMsg) ?></div>
        <?php endif; ?>

        <?php if ($errorMsg): ?>
            <div class="alert alert-error"><?= htmlspecialchars($errorMsg) ?></div>
        <?php endif; ?>

        <div class="profile-card">
            <form method="post" class="profile-form">
                <div class="field-row">
                    <label>Имя</label>
                    <input type="text" name="name" class="input"
                        value="<?= htmlspecialchars($participant['name'] ?? '') ?>" required>
                </div>
                <div class="field-row">
                    <label>Дата рождения</label>
                    <input type="date" name="datebirth" class="input"
                        value="<?= htmlspecialchars($participant['datebirth'] ?? '') ?>">
                </div>
                <div class="actions-row">
                    <button type="submit" name="update_profile" class="btn-primary">Сохранить</button>
                </div>
            </form>
            <?php if (!empty($participant['updated_at'])): ?>
                <div class="hint">Последнее изменение: <?= htmlspecialchars($participant['updated_at']) ?></div>
            <?php endif; ?>
        </div>

        <h3 class="mt-24">Мои записи</h3>

        <?php if (empty($bookings)): ?>
            <div class="hint">У вас ещё нет записей.</div>
        <?php else: ?>
            <table class="bookings">
                <thead>
                    <tr>
                        <th>Секция</th>
                        <th>Тренер</th>
                        <th>Дата</th>
                        <th>Время</th>
                        <th>Комментарий</th>
                        <th>Статус</th>
                        <th>Действие</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $b): ?>
                        <?php
                        $slotDT = new DateTime($b['date'] . ' ' . $b['time_from']);
                        $now = new DateTime();
                        $canCancel = ($slotDT->getTimestamp() - $now->getTimestamp()) > 7200 && $b['status'] !== 'cancelled';
                        $dateLabel = htmlspecialchars((new DateTime($b['date']))->format('d.m.Y'));
                        $timeLabel = htmlspecialchars(substr($b['time_from'], 0, 5) . '–' . substr($b['time_to'], 0, 5));
                        $commentRaw = $b['slot_comment'] ?? '';
                        $hasComment = is_string($commentRaw) && trim($commentRaw) !== '';
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($b['sectionName']) ?></td>

                            <td>
                                <?php if (!empty($b['replacementName'])): ?>
                                    <div class="coach-replacement">В этот раз проводит:
                                        <strong><?= htmlspecialchars($b['replacementName']) ?></strong>
                                    </div>
                                <?php else: ?>
                                    <?= htmlspecialchars($b['coachName'] ?? '—') ?>
                                <?php endif; ?>
                            </td>

                            <td><?= $dateLabel ?></td>
                            <td><?= $timeLabel ?></td>

                            <td>
                                <?php if ($hasComment): ?>
                                    <div class="slot-comment"><?= nl2br(htmlspecialchars($commentRaw)) ?></div>
                                <?php else: ?>
                                    <span class="hint"></span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php if ($b['status'] === 'cancelled'): ?>
                                    <span class="status-cancelled">Отменена</span>
                                <?php else: ?>
                                    <span class="status-booked">Подтверждена</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($canCancel): ?>
                                    <form method="post" onsubmit="return confirm('Отменить эту запись?');">
                                        <input type="hidden" name="session_id" value="<?= intval($b['booking_id']) ?>">
                                        <button type="submit" name="cancel_session" class="btn-control">Отменить</button>
                                    </form>
                                <?php else: ?>
                                    <span class="hint"><?php if ($b['status'] === 'cancelled')
                                        echo '';
                                    else
                                        echo 'Отмена недоступна'; ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

    </div>
</body>

</html>