const video = document.getElementById('video');
const cameraButton = document.getElementById('camera-toggle');
const cameraStatus = document.getElementById('camera-status');
const attendanceForm = document.getElementById('attendance-form');
const attendanceMessage = document.getElementById('attendance-message');

let cameraStream = null;
let scanning = false;
let submittingAttendance = false;
let armedCode = null;
let lastCodeSeenAt = 0;

function showMessage(element, text, state = 'info') {
    element.textContent = text;
    element.dataset.state = state;
    element.hidden = false;
}

async function requestJson(url, options = {}) {
    const response = await fetch(url, options);
    const data = await response.json().catch(() => null);
    if (!data) {
        throw new Error('The server returned an invalid response. Check that the database is running.');
    }
    if (!response.ok) {
        throw new Error(data.message || data.error || 'The request could not be completed.');
    }
    return data;
}

function updateClock() {
    const now = new Date();
    document.getElementById('current-time').textContent = new Intl.DateTimeFormat('en-PH', {
        timeZone: 'Asia/Manila',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true
    }).format(now);
    document.getElementById('current-date').textContent = new Intl.DateTimeFormat('en-PH', {
        timeZone: 'Asia/Manila',
        weekday: 'long',
        month: 'long',
        day: 'numeric',
        year: 'numeric'
    }).format(now);
}

async function submitAttendance(studentCode) {
    if (submittingAttendance) {
        return;
    }

    submittingAttendance = true;
    showMessage(attendanceMessage, 'Recording attendance...', 'info');
    try {
        const data = await requestJson(`log_attendance.php?qrCodeData=${encodeURIComponent(studentCode)}`);
        let smsText = 'Guardian SMS delivery failed. Check the SMS log.';
        if (data.sms_status === 'sent') {
            smsText = 'Guardian SMS sent.';
        } else if (data.sms_status === 'not_configured') {
            smsText = 'Attendance saved. SMS gateway is not configured yet.';
        } else if (data.sms_status === 'no_guardian') {
            smsText = 'No guardian mobile number is on file; SMS was not sent.';
        }
        showMessage(attendanceMessage, `${data.message} ${smsText}`, data.sms_status === 'failed' ? 'warning' : 'success');
        attendanceForm.reset();
        await loadAttendanceStats();
    } catch (error) {
        showMessage(attendanceMessage, error.message, 'error');
    } finally {
        submittingAttendance = false;
    }
}

function scanFrame() {
    if (!scanning) {
        return;
    }

    if (video.readyState === video.HAVE_ENOUGH_DATA) {
        const canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const context = canvas.getContext('2d', { willReadFrequently: true });
        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        const image = context.getImageData(0, 0, canvas.width, canvas.height);
        const code = jsQR(image.data, image.width, image.height);

        if (code) {
            const now = Date.now();
            lastCodeSeenAt = now;
            if (code.data !== armedCode) {
                armedCode = code.data;
                submitAttendance(code.data);
            }
        } else if (armedCode && Date.now() - lastCodeSeenAt > 1500) {
            armedCode = null;
        }
    }

    requestAnimationFrame(scanFrame);
}

async function toggleCamera() {
    if (cameraStream) {
        stopCamera();
        return;
    }

    if (!navigator.mediaDevices?.getUserMedia) {
        cameraStatus.textContent = 'Camera access is unavailable in this browser.';
        return;
    }

    try {
        cameraStream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' } },
            audio: false
        });
        video.srcObject = cameraStream;
        await video.play();
        scanning = true;
        document.getElementById('camera-placeholder').hidden = true;
        cameraButton.textContent = 'Stop camera';
        cameraStatus.textContent = 'Camera active. Hold a student QR code in view.';
        requestAnimationFrame(scanFrame);
    } catch (error) {
        cameraStatus.textContent = 'Camera permission was denied or no camera was found.';
    }
}

function stopCamera() {
    scanning = false;
    if (cameraStream) {
        cameraStream.getTracks().forEach(track => track.stop());
        cameraStream = null;
    }
    video.srcObject = null;
    document.getElementById('camera-placeholder').hidden = false;
    cameraButton.textContent = 'Start camera';
    cameraStatus.textContent = 'Camera is off.';
    armedCode = null;
}

async function loadAttendanceStats() {
    try {
        const stats = await requestJson('attendance_stats.php');
        document.getElementById('stat-students').textContent = Number(stats.active_students || 0).toLocaleString();
        document.getElementById('stat-present').textContent = Number(stats.present_today || 0).toLocaleString();
        document.getElementById('stat-complete').textContent = Number(stats.completed_today || 0).toLocaleString();
    } catch (error) {
        showMessage(attendanceMessage, error.message, 'error');
    }
}

cameraButton.addEventListener('click', toggleCamera);

attendanceForm.addEventListener('submit', event => {
    event.preventDefault();
    const studentCode = document.getElementById('attendance-code').value.trim();
    if (studentCode) {
        submitAttendance(studentCode);
    }
});

cameraStatus.textContent = 'Camera is off.';
updateClock();
setInterval(updateClock, 1000);
loadAttendanceStats();