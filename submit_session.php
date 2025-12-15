<?php
session_start();
require_once 'config/db.php';
require_once 'functions.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'participant') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Требуется вход']);
    exit;
}

$slotId = filter_input(INPUT_POST, 'slot_id', FILTER_VALIDATE_INT);
$sectionId = filter_input(INPUT_POST, 'section_id', FILTER_VALIDATE_INT);

if (!$slotId || !$sectionId) {
    echo json_encode(['success' => false, 'message' => 'Неверный запрос']);
    exit;
}

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT id, section_id, date, time_from, time_to, max_participants FROM section_slots WHERE id = :slot FOR UPDATE");
    $stmt->execute([':slot' => $slotId]);
    $slot = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$slot) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Слот не найден']);
        exit;
    }

    if ((int) $slot['section_id'] !== $sectionId) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Слот не принадлежит выбранной секции']);
        exit;
    }

    $today = date('Y-m-d');
    if ($slot['date'] < $today) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Нельзя записаться на прошедшую дату']);
        exit;
    }

    $userId = (int) $_SESSION['user_id'];

    $stmt = $pdo->prepare("SELECT ID FROM participants WHERE userid = :uid");
    $stmt->execute([':uid' => $userId]);
    $participant = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$participant) {
        $stmtU = $pdo->prepare("SELECT Nickname FROM users WHERE ID = :uid");
        $stmtU->execute([':uid' => $userId]);
        $u = $stmtU->fetch(PDO::FETCH_ASSOC);
        $nickname = $u['Nickname'] ?? null;
        $stmtIns = $pdo->prepare("INSERT INTO participants (userid, name) VALUES (:uid, :name)");
        $stmtIns->execute([':uid' => $userId, ':name' => $nickname]);
        $participantId = (int) $pdo->lastInsertId();
        if (!$participantId) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Не удалось создать профиль участника']);
            exit;
        }
    } else {
        $participantId = (int) $participant['ID'];
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sessions WHERE slot_id = :slot AND status <> 'cancelled'");
    $stmt->execute([':slot' => $slotId]);
    $occupied = (int) $stmt->fetchColumn();

    if ($occupied >= (int) $slot['max_participants']) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Мест в выбранном слоте больше нет']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sessions WHERE slot_id = :slot AND participantId = :pid AND status <> 'cancelled'");
    $stmt->execute([':slot' => $slotId, ':pid' => $participantId]);
    if ((int) $stmt->fetchColumn() > 0) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Вы уже записаны в этот слот']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT s2.id
        FROM sessions s2
        JOIN section_slots ss ON s2.slot_id = ss.id
        WHERE s2.participantId = :pid
          AND s2.status <> 'cancelled'
          AND ss.date = :date
          AND NOT (ss.time_to <= :start OR ss.time_from >= :end)
        LIMIT 1
    ");
    $stmt->execute([
        ':pid' => $participantId,
        ':date' => $slot['date'],
        ':start' => $slot['time_from'],
        ':end' => $slot['time_to']
    ]);
    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'У вас уже есть запись на пересекающееся время в этот день']);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO sessions (slot_id, participantId, status) VALUES (:slot, :pid, 'booked')");
    $stmt->execute([':slot' => $slotId, ':pid' => $participantId]);

    $pdo->commit();

    echo json_encode(['success' => true, 'message' => 'Запись успешно создана']);
    exit;
} catch (Exception $e) {
    if ($pdo->inTransaction())
        $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Ошибка при записи: ' . $e->getMessage()]);
    exit;
}
?>