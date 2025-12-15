<?php
session_start();
require_once 'config/db.php';
require_once 'functions.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

if (!isset($_SESSION['users_messages']))
    $_SESSION['users_messages'] = ['success' => '', 'error' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['change_role']) && isset($_POST['user_id']) && isset($_POST['new_role'])) {
        $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
        $newRole = $_POST['new_role'];
        $allowed = ['participant', 'coach', 'admin'];

        if ($userId && in_array($newRole, $allowed, true)) {
            if ($userId === (int) ($_SESSION['user_id'] ?? 0)) {
                $_SESSION['users_messages']['error'] = 'Нельзя изменить роль самого себя.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare("SELECT Nickname FROM users WHERE ID = ?");
                    $stmt->execute([$userId]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);
                    if (!$user)
                        throw new Exception("Пользователь не найден.");

                    $nickname = $user['Nickname'];

                    if (!$nickname || trim($nickname) === '') {
                        if ($newRole === 'participant') {
                            $nickname = 'Новый пользователь ' . rand(1000, 9999);
                        } elseif ($newRole === 'coach') {
                            $nickname = 'Новый тренер ' . rand(1000, 9999);
                        } else {
                            $nickname = 'User_' . rand(1000, 9999);
                        }
                        $pdo->prepare("UPDATE users SET Nickname = ? WHERE ID = ?")->execute([$nickname, $userId]);
                    }

                    $pdo->prepare("UPDATE users SET role = ? WHERE ID = ?")->execute([$newRole, $userId]);

                    if ($newRole === 'participant') {
                        $pdo->prepare("DELETE FROM coaches WHERE user_id = ?")->execute([$userId]);

                        $pdo->prepare("
                            INSERT INTO participants (userid, name, updated_at)
                            SELECT ?, ?, NOW()
                            FROM DUAL
                            WHERE NOT EXISTS (SELECT 1 FROM participants WHERE userid = ?)
                        ")->execute([$userId, $nickname, $userId]);
                    }

                    if ($newRole === 'coach') {
                        $pdo->prepare("DELETE FROM participants WHERE userid = ?")->execute([$userId]);

                        $pdo->prepare("
                            INSERT INTO coaches (user_id, name)
                            SELECT ?, ?
                            FROM DUAL
                            WHERE NOT EXISTS (SELECT 1 FROM coaches WHERE user_id = ?)
                        ")->execute([$userId, $nickname, $userId]);
                    }

                    if ($newRole === 'admin') {
                        $pdo->prepare("DELETE FROM participants WHERE userid = ?")->execute([$userId]);
                        $pdo->prepare("DELETE FROM coaches WHERE user_id = ?")->execute([$userId]);
                    }

                    $pdo->commit();
                    $_SESSION['users_messages']['success'] = 'Роль обновлена.';

                } catch (Exception $e) {
                    if ($pdo->inTransaction())
                        $pdo->rollBack();
                    $_SESSION['users_messages']['error'] = 'Ошибка: ' . $e->getMessage();
                }
            }
        } else {
            $_SESSION['users_messages']['error'] = 'Неверные данные.';
        }

        header('Location: users.php');
        exit;
    }

    if (isset($_POST['delete_user']) && isset($_POST['user_id'])) {
        $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

        if ($userId) {
            if ($userId === (int) ($_SESSION['user_id'] ?? 0)) {
                $_SESSION['users_messages']['error'] = 'Нельзя удалить себя.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $pdo->prepare("DELETE FROM participants WHERE userid = ?")->execute([$userId]);
                    $pdo->prepare("DELETE FROM coaches WHERE user_id = ?")->execute([$userId]);
                    $pdo->prepare("DELETE FROM users WHERE ID = ?")->execute([$userId]);

                    $pdo->commit();
                    $_SESSION['users_messages']['success'] = 'Пользователь удалён.';

                } catch (Exception $e) {
                    if ($pdo->inTransaction())
                        $pdo->rollBack();
                    $_SESSION['users_messages']['error'] = 'Ошибка: ' . $e->getMessage();
                }
            }
        } else {
            $_SESSION['users_messages']['error'] = 'Неверный ID.';
        }

        header('Location: users.php');
        exit;
    }
}

$successMsg = $_SESSION['users_messages']['success'] ?? '';
$errorMsg = $_SESSION['users_messages']['error'] ?? '';
$_SESSION['users_messages']['success'] = '';
$_SESSION['users_messages']['error'] = '';

$stmt = $pdo->query("SELECT ID, Email, Nickname, role FROM users ORDER BY ID ASC");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="utf-8">
    <title>Пользователи — ActivePlan</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/users.css">
</head>

<body>
    <?php include 'header.php'; ?>
    <div class="container users-page">
        <h2>Пользователи</h2>
        <?php if ($successMsg): ?>
            <div class="alert alert-success"><?= htmlspecialchars($successMsg) ?></div>
        <?php endif; ?>
        <?php if ($errorMsg): ?>
            <div class="alert alert-error"><?= htmlspecialchars($errorMsg) ?></div>
        <?php endif; ?>
        <div class="users-table-wrap">
            <table class="users-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Email</th>
                        <th>Ник</th>
                        <th>Роль</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><?= intval($u['ID']) ?></td>
                            <td><?= htmlspecialchars($u['Email']) ?></td>
                            <td><?= htmlspecialchars($u['Nickname'] ?? '') ?></td>
                            <td>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="user_id" value="<?= intval($u['ID']) ?>">
                                    <select name="new_role" class="role-select">
                                        <option value="participant" <?= $u['role'] === 'participant' ? 'selected' : '' ?>>
                                            participant</option>
                                        <option value="coach" <?= $u['role'] === 'coach' ? 'selected' : '' ?>>coach</option>
                                        <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
                                    </select>
                                    <button type="submit" name="change_role" class="btn-control btn-save">Сменить</button>
                                </form>
                            </td>
                            <td>
                                <form method="post" onsubmit="return confirm('Удалить пользователя?');" class="inline-form">
                                    <input type="hidden" name="user_id" value="<?= intval($u['ID']) ?>">
                                    <button type="submit" name="delete_user" class="btn-control btn-delete">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>

</html>