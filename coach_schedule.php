<?php
session_start();
require_once 'config/db.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coach') {
    header('Location: login.php');
    exit;
}

$coachUserId = intval($_SESSION['user_id']);

$stmt = $pdo->prepare("SELECT id FROM coaches WHERE user_id = ?");
$stmt->execute([$coachUserId]);
$coach = $stmt->fetch(PDO::FETCH_ASSOC);
$coachId = $coach['id'] ?? 0;

$weekOffset = isset($_GET['week']) ? intval($_GET['week']) : 0;
$startDate = new DateTime();
$startDate->modify('monday this week');
$startDate->modify(($weekOffset > 0 ? '+' : '') . $weekOffset . ' weeks');

$endDate = clone $startDate;
$endDate->modify('+6 days');

$stmt = $pdo->prepare("
    SELECT 
        ss.id AS slot_id,
        ss.date,
        ss.time_from,
        ss.time_to,
        ss.max_participants,
        ss.comment,
        ss.status AS slot_status,
        ss.sub_coach_id,
        s.sectionId,
        s.sectionName,
        c.Category AS categoryName,
        (SELECT COUNT(*) FROM sessions ses WHERE ses.slot_id = ss.id AND ses.status NOT IN ('cancelled','canceled')) AS occupied,
        CASE 
            WHEN ss.sub_coach_id = ? THEN 'substitute'
            ELSE 'main'
        END AS coach_role
    FROM section_slots ss
    JOIN sections s ON s.sectionId = ss.section_id
    LEFT JOIN categories c ON s.categoryId = c.CategoryID
    WHERE ss.date BETWEEN ? AND ?
      AND (s.coachId = ? OR ss.sub_coach_id = ?)
    ORDER BY ss.date, ss.time_from
");
$stmt->execute([$coachId, $startDate->format('Y-m-d'), $endDate->format('Y-m-d'), $coachId, $coachId]);
$allSlots = $stmt->fetchAll(PDO::FETCH_ASSOC);

$slotsByDate = [];
$currentDate = clone $startDate;
for ($i = 0; $i < 7; $i++) {
    $dateKey = $currentDate->format('Y-m-d');
    $slotsByDate[$dateKey] = [];
    $currentDate->modify('+1 day');
}

foreach ($allSlots as $slot) {
    $slotsByDate[$slot['date']][] = $slot;
}

$msg = $_SESSION['schedule_message'] ?? null;
unset($_SESSION['schedule_message']);

$daysOfWeek = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'];
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="utf-8">
    <title>Моё расписание — ActivePlan</title>
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/header.css">
    <link rel="stylesheet" href="css/coach_schedule.css">
</head>

<body>
    <?php include 'header.php'; ?>

    <div class="container">
        <div class="schedule-header">
            <div class="week-navigation">
                <a href="?week=<?= $weekOffset - 1 ?>" class="btn-nav">← Предыдущая неделя</a>
                <span class="current-week">
                    <?= $startDate->format('d.m.Y') ?> - <?= $endDate->format('d.m.Y') ?>
                </span>
                <a href="?week=<?= $weekOffset + 1 ?>" class="btn-nav">Следующая неделя →</a>
            </div>
        </div>

        <?php if ($msg): ?>
            <div class="message <?= isset($msg['success']) ? 'success' : 'error' ?>">
                <?= htmlspecialchars($msg['success'] ?? $msg['error']) ?>
            </div>
        <?php endif; ?>

        <div class="calendar-grid">
            <?php
            $currentDate = clone $startDate;
            for ($dayIdx = 0; $dayIdx < 7; $dayIdx++):
                $dateKey = $currentDate->format('Y-m-d');
                $isToday = $currentDate->format('Y-m-d') === (new DateTime())->format('Y-m-d');
                $slots = $slotsByDate[$dateKey] ?? [];
                ?>
                <div class="day-column <?= $isToday ? 'today' : '' ?>">
                    <div class="day-header">
                        <div class="day-name"><?= $daysOfWeek[$dayIdx] ?></div>
                        <div class="day-date"><?= $currentDate->format('d.m') ?></div>
                    </div>

                    <div class="slots-container">
                        <?php if (empty($slots)): ?>
                            <div class="no-slots">Нет занятий</div>
                        <?php else: ?>
                            <?php foreach ($slots as $slot): ?>
                                <div class="slot-card <?= $slot['slot_status'] === 'cancelled' ? 'cancelled' : '' ?>"
                                    data-slot-id="<?= $slot['slot_id'] ?>">
                                    <div class="slot-time">
                                        <?= substr($slot['time_from'], 0, 5) ?> - <?= substr($slot['time_to'], 0, 5) ?>
                                    </div>
                                    <div class="slot-title"><?= htmlspecialchars($slot['sectionName']) ?></div>
                                    <div class="slot-category"><?= htmlspecialchars($slot['categoryName']) ?></div>

                                    <?php if ($slot['coach_role'] === 'substitute'): ?>
                                        <div class="slot-badge substitute">Замена</div>
                                    <?php endif; ?>

                                    <div class="slot-capacity">
                                        <span
                                            class="capacity-count">Занято мест <?= $slot['occupied'] ?>/<?= $slot['max_participants'] ?></span>
                                        <?php if ($slot['slot_status'] === 'cancelled'): ?>
                                            <span class="status-badge cancelled">Отменено</span>
                                        <?php elseif ($slot['occupied'] >= $slot['max_participants']): ?>
                                            <span class="status-badge full">Заполнено</span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($slot['comment']): ?>
                                        <div class="slot-comment"><?= htmlspecialchars($slot['comment']) ?></div>
                                    <?php endif; ?>

                                    <div class="slot-actions">
                                        <button class="btn-action view" onclick="viewParticipants(<?= $slot['slot_id'] ?>)">
                                            Участники
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php
                $currentDate->modify('+1 day');
            endfor;
            ?>
        </div>
    </div>

    <div id="participantsModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Участники занятия</h2>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div id="participantsList"></div>
                <div class="add-participant-form">
                    <h3>Записать участника</h3>
                    <select id="newParticipantSelect" class="form-select">
                        <option value="">Выберите участника...</option>
                        <?php
                        $stmtUsers = $pdo->query("
                            SELECT p.ID, u.Nickname, p.name
                            FROM participants p
                            JOIN users u ON u.ID = p.userid
                            ORDER BY u.Nickname
                        ");
                        $users = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($users as $user):
                            ?>
                            <option value="<?= $user['ID'] ?>"><?= htmlspecialchars($user['Nickname']) ?>
                                (<?= htmlspecialchars($user['name']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn-add" onclick="addParticipant()">Записать</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentSlotId = null;

        function viewParticipants(slotId) {
            currentSlotId = slotId;
            document.getElementById('participantsModal').style.display = 'flex';
            loadParticipants(slotId);
        }

        function closeModal() {
            document.getElementById('participantsModal').style.display = 'none';
            currentSlotId = null;
        }

        function loadParticipants(slotId) {
            fetch(`get_slot_participants.php?slot_id=${slotId}`)
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        displayParticipants(data.participants);
                    } else {
                        alert('Ошибка: ' + data.error);
                    }
                })
                .catch(err => alert('Ошибка загрузки участников'));
        }

        function displayParticipants(participants) {
            const list = document.getElementById('participantsList');
            if (participants.length === 0) {
                list.innerHTML = '<p class="no-participants">Пока никто не записан</p>';
                return;
            }

            let html = '<div class="participants-list">';
            participants.forEach(p => {
                html += `
                    <div class="participant-item">
                        <div class="participant-info">
                            <div class="participant-name">${escapeHtml(p.name)}</div>
                            <div class="participant-nickname">@${escapeHtml(p.Nickname)}</div>
                        </div>
                        <button class="btn-remove" onclick="removeParticipant(${p.session_id})">Удалить</button>
                    </div>
                `;
            });
            html += '</div>';
            list.innerHTML = html;
        }

        function addParticipant() {
            const select = document.getElementById('newParticipantSelect');
            const participantId = select.value;

            if (!participantId) {
                alert('Выберите участника');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'add_participant');
            formData.append('slot_id', currentSlotId);
            formData.append('participant_id', participantId);

            fetch('coach_actions.php', {
                method: 'POST',
                body: formData
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        loadParticipants(currentSlotId);
                        select.value = '';
                        location.reload();
                    } else {
                        alert('Ошибка: ' + data.error);
                    }
                })
                .catch(err => alert('Ошибка при записи участника'));
        }

        function removeParticipant(sessionId) {
            if (!confirm('Удалить участника из записи?')) return;

            const formData = new FormData();
            formData.append('action', 'remove_participant');
            formData.append('session_id', sessionId);

            fetch('coach_actions.php', {
                method: 'POST',
                body: formData
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        loadParticipants(currentSlotId);
                        location.reload();
                    } else {
                        alert('Ошибка: ' + data.error);
                    }
                })
                .catch(err => alert('Ошибка при удалении'));
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        window.onclick = function (event) {
            const modal = document.getElementById('participantsModal');
            if (event.target === modal) {
                closeModal();
            }
        }
    </script>
</body>

</html>