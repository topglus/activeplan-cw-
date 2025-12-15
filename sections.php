<?php
session_start();
require_once 'config/db.php';
require_once 'functions.php';

if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'coach') {
    echo '<div class="container"><div class="error-message">Доступ к этой странице ограничен для тренеров.</div></div>';
    exit;
}

if (!empty($_SESSION['section_message'])) {
    $m = $_SESSION['section_message'];
    if (!empty($m['success']))
        echo '<div class="alert alert-success">' . htmlspecialchars($m['success']) . '</div>';
    if (!empty($m['error']))
        echo '<div class="alert alert-error">' . htmlspecialchars($m['error']) . '</div>';
    unset($_SESSION['section_message']);
}

define('BASE_COACH_PHOTO', '/ActivePlan/images/coaches/base.png');
define('COACH_PHOTO_URL', '/ActivePlan/images/coaches/');
define('COACH_PHOTO_FS', __DIR__ . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'coaches' . DIRECTORY_SEPARATOR);

$categoryId = isset($_GET['category_id']) ? intval($_GET['category_id']) : null;
$searchName = isset($_GET['search']) ? trim($_GET['search']) : '';

$categoryName = "Секции и кружки";
$isAdmin = isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';

$stmt = $pdo->query("SELECT CategoryID, Category FROM categories ORDER BY Category");
$categories_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("SELECT id, name FROM coaches ORDER BY name");
$coaches_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($categoryId) {
    $stmtCat = $pdo->prepare("SELECT Category FROM categories WHERE CategoryID = ?");
    $stmtCat->execute([$categoryId]);
    $rowCat = $stmtCat->fetch(PDO::FETCH_ASSOC);
    if ($rowCat)
        $categoryName = $rowCat['Category'];
}

$params = [];
$sql = "SELECT s.sectionID AS SectionID,
               s.sectionname AS SectionTitle,
               s.coachid AS CoachID,
               s.categoryid AS CategoryID,
               s.description AS Description,
               c.Category AS CategoryName,
               co.name AS CoachName,
               COALESCE(co.photourl, '') AS CoachPhoto
        FROM sections s
        LEFT JOIN categories c ON s.categoryid = c.CategoryID
        LEFT JOIN coaches co ON s.coachid = co.id
        WHERE 1=1";

if ($categoryId) {
    $sql .= " AND s.categoryid = :cat";
    $params[':cat'] = $categoryId;
}

if ($searchName !== '') {
    $sql .= " AND (s.sectionname LIKE :search OR co.name LIKE :search)";
    $params[':search'] = '%' . $searchName . '%';
}

$sql .= " ORDER BY s.sectionname";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sectionIds = array_map(fn($s) => $s['SectionID'], $sections);

$slotsBySection = [];
$slotIds = [];

if (count($sectionIds) > 0) {
    $placeholders = implode(',', array_fill(0, count($sectionIds), '?'));
    $stmtSlots = $pdo->prepare("
        SELECT ss.id,
               ss.section_id,
               ss.date,
               ss.time_from,
               ss.time_to,
               ss.max_participants,
               ss.sub_coach_id,
               COALESCE(csub.name,'') AS sub_coach_name,
               ss.comment,
               ss.status
        FROM section_slots ss
        LEFT JOIN coaches csub ON ss.sub_coach_id = csub.id
        WHERE ss.section_id IN ($placeholders)
          AND ss.date >= CURDATE()
        ORDER BY ss.date, ss.time_from
    ");
    $stmtSlots->execute($sectionIds);
    $allSlots = $stmtSlots->fetchAll(PDO::FETCH_ASSOC);

    foreach ($allSlots as $row) {
        $sid = intval($row['section_id']);
        if (!isset($slotsBySection[$sid]))
            $slotsBySection[$sid] = [];
        $slotsBySection[$sid][] = $row;
        $slotIds[] = intval($row['id']);
    }
}

$occupiedBySlot = [];
if (count($slotIds) > 0) {
    $placeholders = implode(',', array_fill(0, count($slotIds), '?'));
    $stmtOcc = $pdo->prepare("SELECT slot_id, COUNT(*) AS occupied FROM sessions WHERE slot_id IN ($placeholders) AND status <> 'cancelled' GROUP BY slot_id");
    $stmtOcc->execute($slotIds);
    $rowsOcc = $stmtOcc->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rowsOcc as $r) {
        $occupiedBySlot[intval($r['slot_id'])] = intval($r['occupied']);
    }
}

function render_cards(array $sections, array $slotsBySection, array $occupiedBySlot)
{
    if (count($sections) === 0) {
        echo '<p class="no-results">Секции не найдены.</p>';
        return;
    }

    echo '<div class="cards-grid">';
    foreach ($sections as $s) {
        $photoFile = trim($s['CoachPhoto'] ?? '');
        $photo = BASE_COACH_PHOTO;
        if ($photoFile !== '') {
            if (preg_match('#^https?://#i', $photoFile)) {
                $photo = htmlspecialchars($photoFile, ENT_QUOTES);
            } else {
                $photoFileClean = ltrim($photoFile, '/\\');
                $fullPath = COACH_PHOTO_FS . $photoFileClean;
                if (file_exists($fullPath)) {
                    $photo = htmlspecialchars(COACH_PHOTO_URL . $photoFileClean, ENT_QUOTES);
                }
            }
        }

        $slots = $slotsBySection[$s['SectionID']] ?? [];
        usort($slots, function ($a, $b) {
            if ($a['date'] === $b['date']) {
                return strcmp($a['time_from'], $b['time_from']);
            }
            return strcmp($a['date'], $b['date']);
        });

        $maxSlots = 8;
        $slotCount = 0;
        $shortDesc = mb_strlen(trim($s['Description'] ?? '')) > 220
            ? mb_substr(trim($s['Description'] ?? ''), 0, 217) . '...'
            : trim($s['Description'] ?? '');

        $totalUpcomingSeats = 0;
        $totalUpcomingOccupied = 0;
        foreach ($slots as $sl) {
            $totalUpcomingSeats += intval($sl['max_participants']);
            $totalUpcomingOccupied += ($occupiedBySlot[intval($sl['id'])] ?? 0);
        }
        $totalFree = max(0, $totalUpcomingSeats - $totalUpcomingOccupied);

        echo '<article class="card-section">';
        echo '<div class="card-top">';
        echo '<div class="coach-photo" style="background-image: url(\'' . $photo . '\')"></div>';
        echo '<div class="section-head">';
        echo '<h3 class="section-title">' . htmlspecialchars($s['SectionTitle']) . '</h3>';
        echo '<div class="section-coach">' . htmlspecialchars($s['CoachName'] ?? '—') . '</div>';
        echo '</div>';
        echo '</div>';

        echo '<div class="card-body">';
        echo '<p class="section-desc">' . htmlspecialchars($shortDesc) . '</p>';
        echo '<div class="section-schedule">';

        if (empty($slots)) {
            echo '<div class="no-schedule">Расписание отсутствует</div>';
        } else {
            echo '<div class="dates-list">';
            $currentDate = null;
            foreach ($slots as $slot) {
                if ($slotCount >= $maxSlots)
                    break;
                $slotCount++;

                $slotId = intval($slot['id']);
                $occupied = $occupiedBySlot[$slotId] ?? 0;
                $seats = intval($slot['max_participants']);
                $free = max(0, $seats - $occupied);
                $slotDate = $slot['date'];

                if ($slotDate !== $currentDate) {
                    if ($currentDate !== null)
                        echo '</div></div>';
                    $dateLabel = htmlspecialchars(date('d.m.Y', strtotime($slotDate)));
                    $weekday = htmlspecialchars(rusWeekDay($slotDate));
                    echo '<div class="date-block">';
                    echo '<div class="date-label">' . $dateLabel . ' (' . $weekday . ')</div>';
                    echo '<div class="times">';
                    $currentDate = $slotDate;
                }

                $timeFrom = htmlspecialchars(substr($slot['time_from'], 0, 5));
                $timeTo = htmlspecialchars(substr($slot['time_to'], 0, 5));
                $timeLabel = $timeFrom . ' – ' . $timeTo;
                $isCancelled = ($slot['status'] === 'cancelled');

                $timeItemClass = ($slot['status'] === 'cancelled') ? 'time-item cancelled' : 'time-item';
                echo '<div class="' . $timeItemClass . '">';
                echo '<label class="time-label">';

                echo '<div class="time-left">';
                if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'participant') {
                    $disabled = ($free <= 0 || $isCancelled) ? 'disabled' : '';

                    if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'participant') {
                        echo '<input type="radio" name="slot_' . intval($s['SectionID']) . '" 
                                     class="slot-radio-' . intval($s['SectionID']) . '" 
                                     data-slot-id="' . $slotId . '" 
                                     value="' . $slotId . '" ' . $disabled . '>';
                    }
                }
                echo '<span class="time-text">' . $timeLabel . '</span>';
                echo '</div>';

                echo '<div class="time-right">';
                echo '<span class="slot-meta">(мест: ' . $free . ' из ' . $seats . ')</span>';

                if (!empty($slot['sub_coach_name'])) {
                    echo '<span class="sub-coach-badge">Проведёт: ' . htmlspecialchars($slot['sub_coach_name']) . '</span>';
                }
                echo '</div>';

                echo '</label>';

                if (!empty($slot['comment']) && trim($slot['comment']) !== '') {
                    echo '<div class="slot-comment">' . nl2br(htmlspecialchars($slot['comment'])) . '</div>';
                }

                // Removed cancel button - now only in sections-edit
                if ($isCancelled) {
                    echo '<div class="slot-cancelled-user">⚠ Внимание! Занятие отменено!</div>';
                }

                echo '</div>';
            }
            if ($currentDate !== null)
                echo '</div></div>';
            echo '</div>';
        }

        echo '</div>';
        echo '<div class="section-actions">';
        if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') {
            echo '<a href="edit_section.php?id=' . intval($s['SectionID']) . '" class="btn-small">Редактировать</a>';
            echo '<a href="delete_section.php?id=' . intval($s['SectionID']) . '" class="btn-small danger" onclick="return confirm(\'Удалить секцию?\')">Удалить</a>';
        } else {
            if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'participant') {
                $hasActiveSlots = false;
                foreach ($slots as $sl) {
                    if ($sl['status'] !== 'cancelled') {
                        $hasActiveSlots = true;
                        break;
                    }
                }

                $disabledBtn = (!$hasActiveSlots || $totalFree <= 0) ? 'disabled' : '';

                echo '<form method="post" class="book-form" onsubmit="return prepareAndSubmit(event, ' . intval($s['SectionID']) . ');">';
                echo '<input type="hidden" name="section_id" value="' . intval($s['SectionID']) . '">';
                echo '<input type="hidden" name="slot_id" id="slot_input_' . intval($s['SectionID']) . '" value="">';
                echo '<button type="submit" class="btn-small primary" ' . $disabledBtn . '>Записаться</button>';
                echo '</form>';
            } else {
                echo '<a href="login.php" class="btn-small">Войдите, чтобы записаться</a>';
            }
        }
        echo '</div>';
        echo '</article>';
    }
    echo '</div>';
}

if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    render_cards($sections, $slotsBySection, $occupiedBySlot);
    exit;
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="utf-8">
    <title><?= htmlspecialchars($categoryName) ?> — ActivePlan</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/sections.css">
</head>

<body>
    <?php include 'header.php'; ?>
    <div class="container">
        <h2 class="page-title"><?= htmlspecialchars($categoryName) ?></h2>

        <div class="controls-row">

            <form method="get" action="sections.php" class="search-form" id="searchForm">
                <?php if ($categoryId): ?>
                    <input type="hidden" name="category_id" value="<?= $categoryId ?>">
                <?php endif; ?>

                <div class="search-row">
                    <input type="text" id="searchInput" name="search" placeholder="Поиск по названию или тренеру"
                        value="<?= htmlspecialchars($searchName) ?>">
                    <button type="button" id="clearSearch" class="btn-small">Очистить</button>
                </div>
            </form>

            <?php if (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                <div class="add-section-right">
                    <a href="add_section.php?category_id=<?= intval($categoryId) ?>" class="btn-small primary">
                        + Добавить секцию
                    </a>
                </div>
            <?php endif; ?>

        </div>
        <div id="cardsContainer">
            <?php render_cards($sections, $slotsBySection, $occupiedBySlot); ?>
        </div>
        <div id="loader" style="display:none;text-align:center;margin-top:16px;">Загрузка…</div>
    </div>
    <script>
        let searchTimeout;
        const searchInput = document.getElementById('searchInput');
        const cardsContainer = document.getElementById('cardsContainer');
        const loader = document.getElementById('loader');
        const clearBtn = document.getElementById('clearSearch');

        function fetchCards() {
            const params = new URLSearchParams();
            const q = searchInput.value.trim();
            if (q) params.append('search', q);
            <?php if ($categoryId): ?>
                params.append('category_id', '<?= $categoryId ?>');
            <?php endif; ?>
            params.append('ajax', '1');
            loader.style.display = 'block';
            fetch('sections.php?' + params.toString(), { credentials: 'same-origin' })
                .then(r => r.text())
                .then(html => {
                    cardsContainer.innerHTML = html;
                    loader.style.display = 'none';
                    const newUrlParams = new URLSearchParams(window.location.search);
                    if (q) newUrlParams.set('search', q); else newUrlParams.delete('search');
                    <?php if ($categoryId): ?>
                        newUrlParams.set('category_id', '<?= $categoryId ?>');
                    <?php endif; ?>
                    const newUrl = window.location.pathname + '?' + newUrlParams.toString();
                    history.replaceState({}, '', newUrl);
                })
                .catch(() => { loader.style.display = 'none'; });
        }

        function debounceFetch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(fetchCards, 350);
        }

        searchInput.addEventListener('input', debounceFetch);

        clearBtn.addEventListener('click', function () {
            searchInput.value = '';
            fetchCards();
        });

        function prepareAndSubmit(e, sectionId) {
            e.preventDefault();
            const radios = document.querySelectorAll('.slot-radio-' + sectionId);
            let chosen = null;
            radios.forEach(r => { if (r.checked) chosen = r; });
            if (!chosen) { alert('Выберите слот времени'); return false; }
            const slotId = chosen.dataset.slotId;
            const formData = new FormData();
            formData.append('slot_id', slotId);
            formData.append('section_id', sectionId);
            fetch('submit_session.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
                headers: { 'Accept': 'application/json' }
            })
                .then(r => r.json())
                .then(data => {
                    alert(data.message || (data.success ? 'Успешно' : 'Ошибка'));
                    if (data.success) fetchCards();
                })
                .catch(() => { alert('Ошибка сети'); });
            return false;
        }

    </script>
</body>

</html>