<?php
function sendGuardianAttendanceSms(
    mysqli $conn,
    int $attendanceId,
    string $phone,
    string $studentName,
    string $action,
    string $time
): string {
    $event = $action === 'check-in' ? 'Timed in' : 'Timed out';
    $message = sprintf(
        'Good Day! This is to inform you that %s has %s at %s. May you have a Good Day. Thank you!!' .
        "\n\n- Cadaratan National HighSchool Student Attendance System. This is an Automated SMS Notification Please do not reply",
        $studentName,
        $event,
        $time
    );

    $insert = $conn->prepare(
        'INSERT INTO cnhs_sms_notifications (attendance_id, recipient_phone, message, status) VALUES (?, ?, ?, ?)'
    );
    $status = 'pending';
    $insert->bind_param('isss', $attendanceId, $phone, $message, $status);
    if (!$insert->execute()) {
        $insert->close();
        return 'failed';
    }
    $notificationId = $insert->insert_id;
    $insert->close();

    $apiKey = getenv('SEMAPHORE_API_KEY');
    if (trim($phone) === '') {
        $status = 'no_guardian';
        $responseText = 'No guardian mobile number is on file.';
    } elseif (!$apiKey) {
        $status = 'not_configured';
        $responseText = 'Set SEMAPHORE_API_KEY to enable SMS delivery.';
    } else {
        $payload = [
            'apikey' => $apiKey,
            'number' => $phone,
            'message' => $message
        ];
        $senderName = getenv('SEMAPHORE_SENDER_NAME');
        if ($senderName) {
            $payload['sendername'] = $senderName;
        }

        $curl = curl_init('https://api.semaphore.co/api/v4/messages');
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15
        ]);
        $providerResponse = curl_exec($curl);
        $httpStatus = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        if ($providerResponse !== false && $httpStatus >= 200 && $httpStatus < 300) {
            $status = 'sent';
            $responseText = $providerResponse;
        } else {
            $status = 'failed';
            $responseText = $curlError !== '' ? $curlError : (string) $providerResponse;
        }
    }

    $update = $conn->prepare(
        'UPDATE cnhs_sms_notifications SET status = ?, provider_response = ?, sent_at = IF(? = "sent", NOW(), NULL) WHERE id = ?'
    );
    $update->bind_param('sssi', $status, $responseText, $status, $notificationId);
    $update->execute();
    $update->close();

    return $status;
}
?>