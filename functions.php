<?php
function rusWeekDay($date) {
    $days = ['Вс','Пн','Вт','Ср','Чт','Пт','Сб'];
    return $days[date('w', strtotime($date))];
}
