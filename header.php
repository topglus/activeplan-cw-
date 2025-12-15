<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

$userRole = $_SESSION['user_role'] ?? null;

if ($userRole === 'coach' && basename($_SERVER['PHP_SELF']) === 'main.php') {
    header("Location: coach_schedule.php");
    exit;
}

switch ($userRole) {
    case 'coach':
        $redirectPage = 'coach_schedule.php';
        break;
    case 'admin':
        $redirectPage = 'main.php';
        break;
    default:
        $redirectPage = 'main.php';
}
?>
<header class="header-container">
    <div class="site-identity">
        <a href="<?= $redirectPage ?>" class="logo">ActivePlan</a>
    </div>

    <div class="user-section">
        <?php if (isset($_SESSION['user_id']) && !empty($_SESSION['username'])): ?>
            <p class="welcome">Рады видеть Вас снова, <?= htmlspecialchars($_SESSION['username']) ?>!</p>

            <?php if ($userRole === 'coach'): ?>
                <a href="coach_profile.php" class="btn-header login-btn">Профиль</a>
                <a href="logout.php" class="btn-header logout-btn">Выйти</a>

            <?php elseif ($userRole === 'participant'): ?>
                <a href="participant_profile.php" class="btn-header login-btn">Профиль</a>
                <a href="logout.php" class="btn-header logout-btn">Выйти</a>

            <?php elseif ($userRole === 'admin'): ?>
                <a href="users.php" class="btn-header login-btn">Пользователи</a>
                <a href="logout.php" class="btn-header logout-btn">Выйти</a>
            <?php endif; ?>

        <?php else: ?>
            <a href="login.php" class="btn-header login-btn">Вход</a>
            <a href="signup.php" class="btn-header signup-btn">Регистрация</a>
        <?php endif; ?>
    </div>
</header>