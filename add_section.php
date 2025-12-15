<?php
session_start();
require_once 'config/db.php';
require_once 'functions.php';

$categoryId = isset($_GET['category_id']) ? intval($_GET['category_id']) : 0;

$stmt = $pdo->query("SELECT CategoryID, Category FROM categories ORDER BY Category");
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("SELECT id, name FROM coaches ORDER BY name");
$coaches = $stmt->fetchAll(PDO::FETCH_ASSOC);

$msg = $_SESSION['section_message'] ?? null;
unset($_SESSION['section_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['sectionName'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $coachId = intval($_POST['coachId'] ?? 0);
    $catId = intval($_POST['categoryId'] ?? 0);

    if ($name === '') {
        $_SESSION['section_message'] = ['error' => 'Название обязательно.'];
        header("Location: add_section.php?category_id=$categoryId");
        exit;
    }
    if ($coachId <= 0) {
        $_SESSION['section_message'] = ['error' => 'Выберите тренера.'];
        header("Location: add_section.php?category_id=$categoryId");
        exit;
    }
    if ($catId <= 0) {
        $_SESSION['section_message'] = ['error' => 'Выберите категорию.'];
        header("Location: add_section.php?category_id=$categoryId");
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO sections (sectionName, description, coachId, categoryId) VALUES (?, ?, ?, ?)");
    $stmt->execute([$name, $desc, $coachId, $catId]);

    $_SESSION['section_message'] = ['success' => 'Секция добавлена.'];
    header("Location: sections.php?category_id=$catId");
    exit;
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="utf-8">
    <title>Добавить секцию — ActivePlan</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/sections-edit.css">
</head>

<body>
    <?php include 'header.php'; ?>
    <div class="container">

        <h2>Добавить секцию</h2>

        <?php if (!empty($msg['success'])): ?>
            <div class="alert alert-success"><?= htmlspecialchars($msg['success']) ?></div>
        <?php endif; ?>
        <?php if (!empty($msg['error'])): ?>
            <div class="alert alert-error"><?= htmlspecialchars($msg['error']) ?></div>
        <?php endif; ?>

        <form method="post" class="form-card edit-section-form">
            <div class="form-group">
                <label for="sectionName">Название</label>
                <input type="text" id="sectionName" name="sectionName" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="categoryId">Категория</label>
                    <select id="categoryId" name="categoryId" required>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['CategoryID'] ?>" <?= $c['CategoryID'] == $categoryId ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['Category']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="coachId">Тренер</label>
                    <select id="coachId" name="coachId" required>
                        <?php foreach ($coaches as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="description">Описание</label>
                <textarea id="description" name="description" rows="4"></textarea>
            </div>

            <div class="form-actions">
                <button class="btn-primary" type="submit">Добавить</button>
                <a href="sections.php?category_id=<?= $categoryId ?>" class="btn-secondary">Отмена</a>
            </div>
        </form>

    </div>
</body>

</html>