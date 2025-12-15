<?php
session_start();
require_once 'config/db.php';
require_once 'models/UserModel.php';

$userModel = new UserModel($pdo);

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email = htmlspecialchars($_POST['email'], ENT_QUOTES, 'UTF-8');
    $password = $_POST['password'];

    $user = $userModel->getByEmail($email);

    if ($user && password_verify($password, $user['Password'])) {
        $_SESSION['user_id'] = $user['ID'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['username'] = $user['Nickname'];

        header("Location: main.php");
        exit;
    } else {
        $error = "Неверный email или пароль.";
    }
}
?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <title>Вход — ActivePlan</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/login.css">
</head>

<body>
    <?php include 'header.php'; ?>

    <main class="login-page">
        <div class="container">

            <div class="brand-row">
                <div class="brand-mark">🔑</div>
                <h2 class="form-title">Вход в систему</h2>
            </div>

            <form method="post">
                <div class="form-floating">
                    <label for="email">Электронная почта</label>
                    <input type="email" id="email" name="email" maxlength="50" placeholder="youremail@example.com"
                        required
                        value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email'], ENT_QUOTES, 'UTF-8') : '' ?>">
                </div>

                <div class="form-floating">
                    <label for="password">Пароль</label>
                    <input type="password" id="password" name="password" maxlength="255" placeholder="Введите пароль..."
                        required>
                </div>

                <button class="login-btn" type="submit">Войти</button>
            </form>

            <?php if (isset($error)): ?>
                <div class="error-message"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

        </div>
    </main>

</body>

</html>