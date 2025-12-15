<?php
session_start();
require_once 'config/db.php';

header('Content-Type: application/json');

$isAdmin = isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
$isCoach = isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'coach';

$slotId = isset($_GET['slot_id']) ? intval($_GET['slot_id']) : 0;

if ($slotId <= 0) {
    echo json_encode(['success' => false, 'error' => 'Неверный слот']);
    exit;
}

if ($isCoach) {
    $stmt = $pdo->prepare("
        SELECT s.coachId, u.id
        FROM section_slots ss
        JOIN sections s ON s.sectionId = ss.section_id
        JOIN users u on u.id = s.coachId
        WHERE ss.id = ?
    ");
    $stmt->execute([$slotId]);
    $slotData = $stmt->fetch(PDO::FETCH_ASSOC);
}

try {
    $stmt = $pdo->prepare("
        SELECT 
            ses.id as session_id,
            p.ID as participantId,
            p.name,
            u.Nickname
        FROM sessions ses
        JOIN participants p ON p.ID = ses.participantId
        JOIN users u ON u.ID = p.userid
        WHERE ses.slot_id = ? AND ses.status <> 'cancelled'
        ORDER BY p.name
    ");
    $stmt->execute([$slotId]);
    $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'participants' => $participants
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
