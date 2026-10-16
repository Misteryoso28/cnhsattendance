<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/auth.php';
requireStaffApi();
require_once __DIR__ . '/db_connection.php';

function respond(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $search = trim($_GET['q'] ?? '');
    $like = '%' . $search . '%';
    $stmt = $conn->prepare(
        'SELECT id, student_code, full_name, grade_level, section, guardian_name, guardian_phone, active
         FROM cnhs_students
         WHERE active = 1 AND (student_code LIKE ? OR full_name LIKE ? OR grade_level LIKE ? OR section LIKE ?)
         ORDER BY full_name
         LIMIT 500'
    );
    $stmt->bind_param('ssss', $like, $like, $like, $like);
    $stmt->execute();
    $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $statsResult = $conn->query(
        'SELECT
            (SELECT COUNT(*) FROM cnhs_students WHERE active = 1) AS active_students,
            (SELECT COUNT(*) FROM cnhs_attendance_records WHERE attendance_date = CURDATE()) AS present_today,
            (SELECT COUNT(*) FROM cnhs_attendance_records WHERE attendance_date = CURDATE() AND time_out IS NOT NULL) AS completed_today'
    );
    respond(200, ['students' => $students, 'stats' => $statsResult->fetch_assoc()]);
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'DELETE'], true)) {
    respond(405, ['error' => 'Method not allowed.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    respond(400, ['error' => 'Invalid request data.']);
}

$studentCode = trim($input['student_code'] ?? '');
$fullName = trim($input['full_name'] ?? '');
$gradeLevel = trim($input['grade_level'] ?? '');
$section = trim($input['section'] ?? '');
$guardianName = trim($input['guardian_name'] ?? '');
$guardianPhone = preg_replace('/[\s()-]/', '', trim($input['guardian_phone'] ?? ''));

if (!preg_match('/^[A-Za-z0-9_-]{2,64}$/', $studentCode)) {
    respond(422, ['error' => 'Student ID must be 2-64 letters, numbers, dashes, or underscores.']);
}

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    try {
        $lookup = $conn->prepare('SELECT id FROM cnhs_students WHERE student_code = ? AND active = 1');
        $lookup->bind_param('s', $studentCode);
        $lookup->execute();
        $student = $lookup->get_result()->fetch_assoc();
        $lookup->close();
        if (!$student) {
            respond(404, ['error' => 'Active student record not found.']);
        }

        $studentId = (int) $student['id'];
        $removedCode = 'REMOVED-' . $studentId . '-' . bin2hex(random_bytes(4));
        $conn->begin_transaction();

        $stmt = $conn->prepare(
            "UPDATE cnhs_students
             SET student_code = ?, full_name = 'Removed student', grade_level = 'Removed', section = 'Removed',
                 guardian_name = NULL, guardian_phone = NULL, active = 0
             WHERE id = ? AND active = 1"
        );
        $stmt->bind_param('si', $removedCode, $studentId);
        $stmt->execute();
        $stmt->close();

        $legacyUser = $conn->prepare(
            "UPDATE users SET user_id = ?, user_name = 'Removed student'
             WHERE user_id = ? AND LOWER(user_type) = 'student'"
        );
        $legacyUser->bind_param('ss', $removedCode, $studentCode);
        $legacyUser->execute();
        $legacyUser->close();

        $legacyAttendance = $conn->prepare('UPDATE attendance SET qr_code = NULL WHERE user_id = ?');
        $legacyAttendance->bind_param('s', $removedCode);
        $legacyAttendance->execute();
        $legacyAttendance->close();

        $redactSms = $conn->prepare(
            "UPDATE cnhs_sms_notifications AS notifications
             INNER JOIN cnhs_attendance_records AS records ON records.id = notifications.attendance_id
             SET notifications.recipient_phone = '',
                 notifications.message = 'Notification content redacted after student removal.',
                 notifications.provider_response = NULL,
                 notifications.status = 'redacted'
             WHERE records.student_id = ?"
        );
        $redactSms->bind_param('i', $studentId);
        $redactSms->execute();
        $redactSms->close();

        $conn->commit();
        respond(200, ['message' => 'Student details and saved SMS content were anonymized. Attendance history was retained.']);
    } catch (mysqli_sql_exception $exception) {
        $conn->rollback();
        respond(500, ['error' => 'Could not remove the student.']);
    } catch (Throwable $exception) {
        $conn->rollback();
        respond(500, ['error' => 'Could not remove the student.']);
    }
}

if ($fullName === '' || mb_strlen($fullName) > 150) {
    respond(422, ['error' => 'Enter a student name (up to 150 characters).']);
}
if ($gradeLevel === '' || mb_strlen($gradeLevel) > 30 || $section === '' || mb_strlen($section) > 80) {
    respond(422, ['error' => 'Enter a valid grade level and section.']);
}
if ($guardianName === '' || mb_strlen($guardianName) > 150) {
    respond(422, ['error' => 'Enter the guardian name (up to 150 characters).']);
}
if (!preg_match('/^\+?[0-9]{10,15}$/', $guardianPhone)) {
    respond(422, ['error' => 'Enter a valid guardian mobile number, including country code if needed.']);
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
        $exists = $conn->prepare('SELECT id FROM cnhs_students WHERE student_code = ? AND active = 1');
        $exists->bind_param('s', $studentCode);
        $exists->execute();
        $record = $exists->get_result()->fetch_assoc();
        $exists->close();
        if (!$record) {
            respond(404, ['error' => 'Student record not found.']);
        }

        $stmt = $conn->prepare(
            'UPDATE cnhs_students
             SET full_name = ?, grade_level = ?, section = ?, guardian_name = ?, guardian_phone = ?
             WHERE student_code = ?'
        );
        $stmt->bind_param('ssssss', $fullName, $gradeLevel, $section, $guardianName, $guardianPhone, $studentCode);
        $stmt->execute();
        $stmt->close();
        respond(200, ['message' => 'Student updated.']);
    }

    $stmt = $conn->prepare(
        'INSERT INTO cnhs_students (student_code, full_name, grade_level, section, guardian_name, guardian_phone)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('ssssss', $studentCode, $fullName, $gradeLevel, $section, $guardianName, $guardianPhone);
    $stmt->execute();
    $studentId = $stmt->insert_id;
    $stmt->close();
    respond(201, ['message' => 'Student added.', 'id' => $studentId]);
} catch (mysqli_sql_exception $exception) {
    if ((int) $exception->getCode() === 1062) {
        respond(409, ['error' => 'That Student ID is already registered.']);
    }
    respond(500, ['error' => 'Could not save the student. Check the database setup.']);
}