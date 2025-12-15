<?php
session_start();
require_once 'config/db.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: sections.php');
    exit;
}

if (!isset($_POST['slot_id'])) {
    header('Location: sections.php');
    exit;
}

$slotId = intval($_POST['slot_id']);

$stmt = $pdo->prepare("UPDATE section_slots SET status = 'cancelled' WHERE id = ?");
$stmt->execute([$slotId]);

$stmt2 = $pdo->prepare("UPDATE sessions SET status = 'cancelled' WHERE slot_id = ?");
$stmt2->execute([$slotId]);

$_SESSION['section_message'] = [
    'success' => 'Слот успешно отменён'
];

header('Location: ' . $_SERVER['HTTP_REFERER']);
exit;
