# Cadaratan National High School Attendance System

Student attendance with QR/manual entry, guardian contact records, and SMS notifications.

## Requirements

- XAMPP PHP 8.2 or newer with `mysqli`, `curl`, and `json` enabled
- XAMPP MariaDB/MySQL
- A Semaphore account and API key for SMS delivery
- Separate private password hashes for Administrator, Principal, and Authorized Staff

## Database setup

Start MySQL in the XAMPP Control Panel. From PowerShell, run the setup script:

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "source C:/xampp/htdocs/cnhsattendance/database.sql"
```

The script creates the student, attendance, and SMS notification tables. It also imports legacy `Student` rows from `users` and copies attendance rows with valid dates. Existing `users` and `attendance` tables are left in place. Review imported records in the staff portal and add guardian contact information before expecting SMS alerts.

The app defaults to database `cnhs_attendance`, host `localhost`, user `root`, and an empty password. Set `DB_HOST`, `DB_USER`, `DB_PASSWORD`, and `DB_NAME` in the PHP process environment to override these defaults.

## Run locally

From the project directory:

```powershell
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t .
```

Open <http://127.0.0.1:8000>.

The root page is the attendance kiosk. Student details are managed separately at <http://127.0.0.1:8000/admin.html> and require selecting an authorized role and entering its password. All three roles currently have the same student-management permissions. The `students.php` API also checks the server-side session and CSRF token, so loading the admin page alone does not grant access.

Before starting PHP, set three separate password hashes in a private PowerShell session. Each password is read without echoing and is not saved in command history. Passwords are case-sensitive. The passwords supplied in chat should be treated as exposed; choose new ones before deploying.

```powershell
function Set-CnhsRolePasswordHash {
	param([string]$EnvironmentVariable, [string]$Prompt)
	$securePassword = Read-Host $Prompt -AsSecureString
	$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
	try {
		$env:CNHS_PASSWORD_INPUT = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
		$hash = (& 'C:\xampp\php\php.exe' -r "echo password_hash(getenv('CNHS_PASSWORD_INPUT'), PASSWORD_DEFAULT);").Trim()
		[Environment]::SetEnvironmentVariable($EnvironmentVariable, $hash, 'Process')
	} finally {
		Remove-Item Env:CNHS_PASSWORD_INPUT -ErrorAction SilentlyContinue
		[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
	}
}

Set-CnhsRolePasswordHash 'CNHS_ADMIN_PASSWORD_HASH' 'New Administrator password'
Set-CnhsRolePasswordHash 'CNHS_PRINCIPAL_PASSWORD_HASH' 'New Principal password'
Set-CnhsRolePasswordHash 'CNHS_STAFF_PASSWORD_HASH' 'New Authorized Staff password'
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t .
```

If a role hash is not configured, that role cannot sign in. The login uses `password_verify()` without trimming or changing password case. Sign out when finished. The public attendance endpoint remains available to the kiosk.

## SMS configuration

The app uses Semaphore's message API. Set the API key in the same PowerShell session used to start PHP; never put the key in browser code or commit it to the repository.

```powershell
$env:SEMAPHORE_API_KEY = 'your-semaphore-api-key'
$env:SEMAPHORE_SENDER_NAME = 'CNHS'
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t .
```

`SEMAPHORE_SENDER_NAME` is optional and must be approved by Semaphore. Each time-in/time-out attempt is saved in `cnhs_sms_notifications`; its status is `sent`, `failed`, `not_configured`, or `no_guardian`. Attendance is saved even if SMS delivery fails. No live SMS can be delivered until a valid key, approved sender, and guardian number are configured.

The notification text is:

> Good Day! This is to inform you that [student name] has [Timed in/Timed out] at [time]. May you have a Good Day. Thank you!!
>
> - Cadaratan National HighSchool Student Attendance System. This is an Automated SMS Notification Please do not reply

Removing a student anonymizes the student ID/name and guardian contacts in both current and legacy student records, redacts saved SMS contents, and retains attendance rows for historical totals. The student directory contains personal information; use HTTPS and a trusted school network before making the staff portal available beyond the local machine.
