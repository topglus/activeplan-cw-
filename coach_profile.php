<?php
session_start();
require_once 'config/db.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coach') {
    header('Location: login.php');
    exit;
}

$coachUserId = intval($_SESSION['user_id']);

$stmt = $pdo->prepare("
    SELECT c.id, c.name, c.photourl, u.Nickname 
    FROM coaches c
    JOIN users u ON u.ID = c.user_id
    WHERE c.user_id = ?
");
$stmt->execute([$coachUserId]);
$coach = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$coach) {
    echo '<div class="container"><div class="error-message">Профиль тренера не найден</div></div>';
    exit;
}

$msg = $_SESSION['profile_message'] ?? null;
unset($_SESSION['profile_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'update_name') {
            $newName = trim($_POST['name'] ?? '');
            if (empty($newName)) {
                throw new Exception('Имя не может быть пустым');
            }

            $stmt = $pdo->prepare("UPDATE coaches SET name = ? WHERE user_id = ?");
            $stmt->execute([$newName, $coachUserId]);
            $_SESSION['profile_message'] = ['success' => 'Имя успешно обновлено'];
            header('Location: coach_profile.php');
            exit;

        } elseif ($action === 'upload_photo') {
            if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('Ошибка загрузки файла');
            }

            $file = $_FILES['photo'];
            $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
            $maxSize = 5 * 1024 * 1024;

            if (!in_array($file['type'], $allowedTypes)) {
                throw new Exception('Разрешены только JPG и PNG файлы');
            }

            if ($file['size'] > $maxSize) {
                throw new Exception('Файл слишком большой (максимум 5МБ)');
            }

            $uploadDir = __DIR__ . '/images/coaches/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'coach_' . $coachUserId . '_' . time() . '.' . $ext;
            $filepath = $uploadDir . $filename;


            if (!empty($coach['photourl']) && file_exists($uploadDir . $coach['photourl'])) {
                unlink($uploadDir . $coach['photourl']);
            }

            if (!move_uploaded_file($file['tmp_name'], $filepath)) {
                throw new Exception('Ошибка при сохранении файла');
            }

            $stmt = $pdo->prepare("UPDATE coaches SET photourl = ? WHERE user_id = ?");
            $stmt->execute([$filename, $coachUserId]);

            $_SESSION['profile_message'] = ['success' => 'Фото успешно загружено'];
            header('Location: coach_profile.php');
            exit;

        } elseif ($action === 'delete_photo') {
            if (!empty($coach['photourl'])) {
                $filepath = __DIR__ . '/images/coaches/' . $coach['photourl'];
                if (file_exists($filepath)) {
                    unlink($filepath);
                }

                $stmt = $pdo->prepare("UPDATE coaches SET photourl = NULL WHERE user_id = ?");
                $stmt->execute([$coachUserId]);

                $_SESSION['profile_message'] = ['success' => 'Фото удалено'];
            }
            header('Location: coach_profile.php');
            exit;
        }

    } catch (Exception $e) {
        $_SESSION['profile_message'] = ['error' => $e->getMessage()];
        header('Location: coach_profile.php');
        exit;
    }
}

$photoExists = !empty($coach['photourl']) && file_exists(__DIR__ . '/images/coaches/' . $coach['photourl']);
$photoPath = $photoExists ? 'images/coaches/' . $coach['photourl'] : null;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title>Мой профиль — ActivePlan</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/coach_profile.css">
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="container">
        <div class="profile-header">
            <h1>Мой профиль</h1>
            <a href="coach_schedule.php" class="btn-back">← К расписанию</a>
        </div>

        <?php if ($msg): ?>
            <div class="message <?= isset($msg['success']) ? 'success' : 'error' ?>">
                <?= htmlspecialchars($msg['success'] ?? $msg['error']) ?>
            </div>
        <?php endif; ?>

        <div class="profile-grid">
            <div class="profile-card">
                <h2 class="card-title">Фотография</h2>
                <div class="photo-container">
                    <?php if ($photoPath): ?>
                        <img src="<?= htmlspecialchars($photoPath) ?>" alt="Фото тренера" class="profile-photo">
                    <?php else: ?>
                        <div class="photo-placeholder">
                            <span class="placeholder-icon">👤</span>
                            <p>Нет фото</p>
                        </div>
                    <?php endif; ?>
                </div>

                <form method="POST" enctype="multipart/form-data" class="photo-form">
                    <input type="hidden" name="action" value="upload_photo">
                    <div class="file-input-wrapper">
                        <input type="file" name="photo" id="photoInput" accept="image/jpeg,image/png,image/jpg" required>
                        <label for="photoInput" class="file-label">Выбрать фото</label>
                    </div>
                    <button type="submit" class="btn-primary">Загрузить</button>
                </form>

                <?php if ($photoPath): ?>
                    <form method="POST" class="delete-form">
                        <input type="hidden" name="action" value="delete_photo">
                        <button type="submit" class="btn-danger" onclick="return confirm('Удалить фото?')">
                            Удалить фото
                        </button>
                    </form>
                <?php endif; ?>

                <div class="photo-hint">
                    Разрешены JPG и PNG. Максимум 5МБ.
                </div>
            </div>

            <div class="profile-card">
                <h2 class="card-title">Основная информация</h2>
                
                <div class="info-group">
                    <label class="info-label">Логин</label>
                    <div class="info-value"><?= htmlspecialchars($coach['Nickname']) ?></div>
                </div>

                <form method="POST" class="name-form">
                    <input type="hidden" name="action" value="update_name">
                    <div class="info-group">
                        <label for="nameInput" class="info-label">Имя тренера</label>
                        <input 
                            type="text" 
                            name="name" 
                            id="nameInput" 
                            value="<?= htmlspecialchars($coach['name']) ?>" 
                            class="form-input"
                            required
                        >
                    </div>
                    <button type="submit" class="btn-primary">Сохранить имя</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('photoInput').addEventListener('change', function(e) {
            const fileName = e.target.files[0]?.name;
            if (fileName) {
                const label = document.querySelector('.file-label');
                label.textContent = fileName;
            }
        });
    </script>
</body>
</html>
