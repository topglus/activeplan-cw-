<?php
session_start();
include 'config/db.php';
require_once 'functions.php';
require_once 'Models/CategoryModel.php';

?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Категории</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/main.css">
</head>

<body>
    <?php include 'header.php'; ?>
    <?php
    $userID = $_SESSION['user_id'] ?? null;
    $isAdmin = isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';

    $categoryModel = new CategoryModel($pdo);

    $error_message = '';

    if ($isAdmin && isset($_POST['add_category'])) {
        try {
            $categoryModel->addCategory($_POST['category_name']);
            header("Location: main.php");
            exit;
        } catch (Exception $e) {
            $error_message = $e->getMessage();
        }
    }

    if ($isAdmin && isset($_POST['edit_category'])) {
        try {
            $categoryModel->updateCategory($_POST['category_id'], $_POST['category_name']);
            header("Location: main.php");
            exit;
        } catch (Exception $e) {
            $error_message = $e->getMessage();
        }
    }

    if ($isAdmin && isset($_GET['delete_category'])) {
        $categoryModel->deleteCategory($_GET['delete_category']);
        header("Location: main.php");
        exit;
    }

    $editingCategoryId = isset($_POST['edit_mode']) ? $_POST['edit_mode'] : null;

    if ($userID && !$isAdmin) {
        $stmt = $pdo->prepare("SELECT ID FROM participants WHERE UserID = ?");
        $stmt->execute([$userID]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $participantID = $row['ID'];
            $sql = "
                SELECT 
                    c.CategoryID,
                    c.Category,
                    COUNT(*) AS UserSectionCount
                FROM sessions ss
                JOIN section_slots sl ON sl.id = ss.slot_id
                JOIN sections s ON s.sectionId = sl.section_id
                JOIN categories c ON c.CategoryID = s.CategoryID
                WHERE ss.participantId = ?
                AND ss.status NOT IN ('cancelled','canceled')
                GROUP BY c.CategoryID, c.Category
                ORDER BY UserSectionCount DESC
                LIMIT 3
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([$participantID]);
            $frequent_categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $frequent_categories = [];
        }
    } else {
        $frequent_categories = [];
    }

    $stmt_all = $pdo->query("SELECT CategoryID, Category FROM categories");
    $all_categories = $stmt_all->fetchAll(PDO::FETCH_ASSOC);

    $emojiList = [
        '⚽',
        '🏀',
        '🏈',
        '⚾',
        '🎾',
        '🏐',
        '🏉',
        '🥏',
        '🏓',
        '🏸',
        '⛳',
        '🥅',
        '🥊',
        '🥋',
        '🛹',
        '⛸️',
        '🤺',
        '🤼',
        '🤸‍♂️',
        '🤾',
        '🏋️‍♀️',
        '🏋️‍♂️',
        '🏃‍♀️',
        '🏃‍♂️',
        '🚴‍♂️',
        '🚴‍♀️',
        '🚣‍♂️',
        '🚣‍♀️',
        '🏊‍♂️',
        '🏊‍♀️',
        '🧘‍♂️',
        '🧘‍♀️',
        '🤽',
        '🤿',
        '🏂',
        '⛷️',
        '🧗‍♂️',
        '🧗‍♀️',
        '🎯',
        '🎳',
        '🛶',
        '🤹',
        '🤝',
        '🎽',
        '🩰',
        '💃',
        '🕺',
        '🎼',
        '🎤',
        '🎸'
    ];
    ?>

    <div class="container">

        <?php if (!empty($frequent_categories)): ?>
            <h2 class="centered">Рекомендации для Вас</h2>
            <div class="cards-row">
                <?php foreach ($frequent_categories as $category): ?>
                    <?php
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sections WHERE CategoryID = ?");
                    $stmt->execute([$category['CategoryID']]);
                    $sectionCount = $stmt->fetchColumn();
                    $emoji = '🏆';
                    ?>
                    <div class="card-category-wrapper">
                        <a href="sections.php?category_id=<?= $category['CategoryID'] ?>" class="card-category">
                            <div class="card-accent"></div>
                            <div class="card-body">
                                <div class="card-icon"><?= $emoji ?></div>
                                <div class="card-title"><?= htmlspecialchars($category['Category']) ?></div>
                                <div class="card-meta">Секций: <?= $sectionCount ?></div>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h2 class="centered">Все направления</h2>

        <?php if ($error_message): ?>
            <div class="error-message">
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <div class="cards-row">
            <?php if ($isAdmin): ?>
                <div class="card-category-wrapper">
                    <div class="card-category card-add-category">
                        <div class="card-accent"></div>
                        <form method="POST" class="card-body card-add-form">
                            <div class="card-icon card-add-icon">➕</div>
                            <input type="text" name="category_name" class="add-category-input" required
                                placeholder="Новая категория">
                            <button type="submit" name="add_category" class="btn-add-category">Добавить</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <?php foreach ($all_categories as $category): ?>
                <?php
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM sections WHERE CategoryID = ?");
                $stmt->execute([$category['CategoryID']]);
                $sectionCount = $stmt->fetchColumn();
                $emoji = $emojiList[array_rand($emojiList)];
                $isEditing = $editingCategoryId == $category['CategoryID'];
                ?>

                <div class="card-category-wrapper" data-category-id="<?= $category['CategoryID'] ?>">
                    <?php if ($isEditing && $isAdmin): ?>
                        <form method="POST" class="card-category card-edit-mode">
                            <div class="card-accent"></div>
                            <div class="card-body card-edit-form">
                                <div class="card-icon"><?= $emoji ?></div>
                                <input type="hidden" name="category_id" value="<?= $category['CategoryID'] ?>">
                                <input type="text" name="category_name" class="edit-category-input"
                                    value="<?= htmlspecialchars($category['Category']) ?>" required autofocus>
                                <div class="edit-buttons">
                                    <button type="submit" name="edit_category" class="btn-save">Сохранить</button>
                                    <button type="button" class="btn-cancel"
                                        onclick="location.href = window.location.pathname">Отмена</button>

                                </div>
                            </div>
                        </form>
                    <?php else: ?>
                        <a href="sections.php?category_id=<?= $category['CategoryID'] ?>" class="card-category">
                            <div class="card-accent"></div>
                            <div class="card-body">
                                <div class="card-icon"><?= $emoji ?></div>
                                <div class="card-title"><?= htmlspecialchars($category['Category']) ?></div>
                                <div class="card-meta">Секций: <?= $sectionCount ?></div>
                            </div>
                        </a>

                        <?php if ($isAdmin): ?>
                            <div class="category-admin-controls">
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="edit_mode" value="<?= $category['CategoryID'] ?>">
                                    <button type="submit" class="btn-control btn-edit">Редактировать</button>
                                </form>
                                <a href="main.php?delete_category=<?= $category['CategoryID'] ?>" class="btn-control btn-delete"
                                    onclick="return confirm('Вы уверены, что хотите удалить категорию &quot;<?= htmlspecialchars($category['Category']) ?>&quot;?')">Удалить</a>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <script>
        function cancelEdit(categoryId) {
            const wrapper = document.querySelector(`[data-category-id="${categoryId}"]`);
            const form = wrapper.querySelector('.card-edit-mode');
            if (form) {
                form.style.display = 'none';
            }
            const link = wrapper.querySelector('.card-category');
            if (link) {
                link.style.display = 'block';
            }
        }
    </script>

</body>

</html>