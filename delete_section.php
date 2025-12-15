<?php
session_start();
require_once 'config/db.php';
require_once 'functions.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    header('Location: sections.php');
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT ss.id FROM section_slots ss JOIN sessions s ON s.slot_id = ss.id WHERE ss.section_id = ? AND s.status NOT IN ('cancelled','canceled') AND ss.date >= CURDATE() LIMIT 1");
    $stmt->execute([$id]);
    if ($stmt->fetch()) {
        $pdo->rollBack();
        $_SESSION['section_message'] = ['error' => 'Нельзя удалить секцию: есть активные брони на будущие слоты.'];
        header('Location: sections.php');
        exit;
    }

    $stmtSlots = $pdo->prepare("SELECT id FROM section_slots WHERE section_id = ?");
    $stmtSlots->execute([$id]);
    $slotIds = $stmtSlots->fetchAll(PDO::FETCH_COLUMN, 0);

    if (!empty($slotIds)) {
        $placeholders = implode(',', array_fill(0, count($slotIds), '?'));
        $stmtDelSessions = $pdo->prepare("DELETE FROM sessions WHERE slot_id IN ($placeholders)");
        $stmtDelSessions->execute($slotIds);
    }

    $stmtDelSlots = $pdo->prepare("DELETE FROM section_slots WHERE section_id = ?");
    $stmtDelSlots->execute([$id]);

    $stmtDelSection = $pdo->prepare("DELETE FROM sections WHERE sectionId = ?");
    $stmtDelSection->execute([$id]);

    $pdo->commit();
    $_SESSION['section_message'] = ['success' => 'Секция успешно удалена.'];
    header('Location: sections.php');
    exit;
} catch (Exception $e) {
    if ($pdo->inTransaction())
        $pdo->rollBack();
    $_SESSION['section_message'] = ['error' => 'Ошибка при удалении секции: ' . $e->getMessage()];
    header('Location: sections.php');
    exit;
}
