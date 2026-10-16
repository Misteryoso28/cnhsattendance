<?php
header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/sms_service.php';

function attendanceResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

$studentCode = trim($_GET['qrCodeData'] ?? '');
if ($studentCode === '') {
    attendanceResponse(400, ['status' => 'error', 'message' => 'Enter or scan a Student ID.']);
}

$studentQuery = $conn->prepare(
    'SELECT id, full_name, guardian_phone FROM cnhs_students WHERE student_code = ? AND active = 1 LIMIT 1'
);
$studentQuery->bind_param('s', $studentCode);
$studentQuery->execute();
$student = $studentQuery->get_result()->fetch_assoc();
$studentQuery->close();

if (!$student) {
    attendanceResponse(404, ['status' => 'error', 'message' => 'Student ID not found. Register the student first.']);
}

$studentId = (int) $student['id'];
$attendanceDate = date('Y-m-d');
$now = date('Y-m-d H:i:s');
$displayTime = date('h:i A');
$action = '';

try {
    $conn->begin_transaction();
    $attendanceQuery = $conn->prepare(
        'SELECT id, time_in, time_out FROM cnhs_attendance_records
         WHERE student_id = ? AND attendance_date = ? FOR UPDATE'
    );
    $attendanceQuery->bind_param('is', $studentId, $attendanceDate);
    $attendanceQuery->execute();
    $attendance = $attendanceQuery->get_result()->fetch_assoc();
    $attendanceQuery->close();

    if (!$attendance) {
        $insert = $conn->prepare(
            'INSERT INTO cnhs_attendance_records (student_id, attendance_date, time_in) VALUES (?, ?, ?)'
        );
        $insert->bind_param('iss', $studentId, $attendanceDate, $now);
        $insert->execute();
        $attendanceId = (int) $insert->insert_id;
        $insert->close();
        $action = 'check-in';
    } elseif ($attendance['time_out'] === null) {
        $attendanceId = (int) $attendance['id'];
        $update = $conn->prepare(
            'UPDATE cnhs_attendance_records
             SET time_out = ?, hours_worked = TIMESTAMPDIFF(SECOND, time_in, ?) / 3600
             WHERE id = ?'
        );
        $update->bind_param('ssi', $now, $now, $attendanceId);
        $update->execute();
        $update->close();
        $action = 'check-out';
    } else {
        $conn->rollback();
        attendanceResponse(409, [
            'status' => 'error',
            'message' => 'This student has already timed out today.'
        ]);
    }

    $conn->commit();
} catch (Throwable $exception) {
    $conn->rollback();
    attendanceResponse(500, ['status' => 'error', 'message' => 'Could not save attendance.']);
}

$smsStatus = sendGuardianAttendanceSms(
    $conn,
    $attendanceId,
    $student['guardian_phone'] ?? '',
    $student['full_name'],
    $action,
    $displayTime
);

$eventText = $action === 'check-in' ? 'timed in' : 'timed out';
attendanceResponse(200, [
    'status' => 'success',
    'action' => $action,
    'time' => $displayTime,
    'message' => 'Time ' . ($action === 'check-in' ? 'in' : 'out') . ' recorded at ' . $displayTime . '.',
    'sms_status' => $smsStatus
]);