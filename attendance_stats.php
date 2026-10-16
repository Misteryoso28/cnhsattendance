<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/db_connection.php';

$result = $conn->query(
    'SELECT
        (SELECT COUNT(*) FROM cnhs_students WHERE active = 1) AS active_students,
        (SELECT COUNT(*) FROM cnhs_attendance_records WHERE attendance_date = CURDATE()) AS present_today,
        (SELECT COUNT(*) FROM cnhs_attendance_records WHERE attendance_date = CURDATE() AND time_out IS NOT NULL) AS completed_today'
);
echo json_encode($result->fetch_assoc());