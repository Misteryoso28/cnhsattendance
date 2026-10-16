<?php
header('Content-Type: application/json');
require_once __DIR__ . '/auth.php';
requireStaffApi();
require_once __DIR__ . '/db_connection.php';

$qrCodeData = $_GET['qrCodeData'] ?? '';

$sql = 'SELECT full_name FROM cnhs_students WHERE student_code = ? AND active = 1';
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $qrCodeData);
$stmt->execute();
$result = $stmt->get_result();
$student = $result->fetch_assoc();

if ($student) {
    echo json_encode(['name' => $student['full_name']]);
} else {
    echo json_encode(['name' => 'Unknown Student']);
}

$stmt->close();
$conn->close();
?>
