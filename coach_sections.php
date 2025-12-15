<?php
session_start();
require_once 'config/db.php';
require_once 'functions.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coach') {
    header('Location: login.php');
    exit;
}

$coachUserId = intval($_SESSION['user_id']);

$stmt = $pdo->prepare("
    SELECT s.sectionID AS SectionID,
           s.sectionname AS SectionTitle,
           s.categoryid AS CategoryID,
           s.description AS Description,
           c.Category AS CategoryName
    FROM sections s
    INNER JOIN coaches co ON s.coachid = co.id
    LEFT JOIN categories c ON s.categoryid = c.CategoryID
    WHERE co.user_id = ?
    ORDER BY s.sectionname
");
$stmt->execute([$coachUserId]);
$sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="utf-8">
    <title>Мои секции — ActivePlan</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/sections.css">
</head>

<body>
    <?php include 'header.php'; ?>
    <div class="container">

        <?php if (empty($sections)): ?>
            <p class="no-results">У вас пока нет секций</p>
        <?php else: ?>
            <div class="cards-grid">
                <?php foreach ($sections as $s): ?>
                    <article class="card-section">
                        <div class="card-body">
                            <h3 class="section-title"><?= htmlspecialchars($s['SectionTitle']) ?></h3>
                            <div class="section-meta">Категория: <?= htmlspecialchars($s['CategoryName']) ?></div>
                            <p class="section-desc"><?= htmlspecialchars($s['Description']) ?></p>
                            <div class="section-actions">
                                <a href="edit_section.php?id=<?= intval($s['SectionID']) ?>" class="btn-small primary">
                                    Управление занятиями
                                </a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>

</html>
