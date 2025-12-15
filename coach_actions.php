<?php
session_start();
require_once 'config/db.php';

header('Content-Type: application/json');

$coachUserId = intval($_SESSION['user_id']);

$stmt = $pdo->prepare("SELECT id FROM coaches WHERE user_id = ?");
$stmt->execute([$coachUserId]);
$coach = $stmt->fetch(PDO::FETCH_ASSOC);
$coachId = $coach['id'] ?? 0;

$action = $_POST['action'] ?? '';

try {
    $pdo->beginTransaction();

    if ($action === 'add_participant') {
        $slotId = intval($_POST['slot_id'] ?? 0);
        $participantId = intval($_POST['participant_id'] ?? 0);

        if ($slotId <= 0 || $participantId <= 0) {
            throw new Exception('Неверные данные');
        }

        $stmt = $pdo->prepare("
            SELECT s.coachId, ss.sub_coach_id, ss.max_participants
            FROM section_slots ss
            JOIN sections s ON s.sectionId = ss.section_id
            WHERE ss.id = ?
        ");
        $stmt->execute([$slotId]);
        $slotData = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM sessions WHERE slot_id = ? AND participantId = ? AND status <> 'cancelled'");
        $stmt->execute([$slotId, $participantId]);
        if (intval($stmt->fetchColumn()) > 0) {
            throw new Exception('Участник уже записан');
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM sessions WHERE slot_id = ? AND status <> 'cancelled'");
        $stmt->execute([$slotId]);
        $occupied = intval($stmt->fetchColumn());

        if ($occupied >= $slotData['max_participants']) {
            throw new Exception('Нет свободных мест');
        }

        $stmt = $pdo->prepare("INSERT INTO sessions (slot_id, participantId, status) VALUES (?, ?, 'booked')");
        $stmt->execute([$slotId, $participantId]);

        $pdo->commit();
        echo json_encode(['success' => true]);

    } elseif ($action === 'remove_participant') {
        $sessionId = intval($_POST['session_id'] ?? 0);

        if ($sessionId <= 0) {
            throw new Exception('Неверные данные');
        }

        $stmt = $pdo->prepare("
            SELECT s.coachId, ss.sub_coach_id
            FROM sessions ses
            JOIN section_slots ss ON ss.id = ses.slot_id
            JOIN sections s ON s.sectionId = ss.section_id
            WHERE ses.id = ?
        ");
        $stmt->execute([$sessionId]);
        $sessionData = $stmt->fetch(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("UPDATE sessions SET status = 'cancelled' WHERE id = ?");
        $stmt->execute([$sessionId]);

        $pdo->commit();
        echo json_encode(['success' => true]);

    } else {
        throw new Exception('Неизвестное действие');
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
