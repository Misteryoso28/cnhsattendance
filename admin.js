const loginView = document.getElementById('login-view');
const loginForm = document.getElementById('login-form');
const loginMessage = document.getElementById('login-message');
const loginButton = document.getElementById('login-button');
const adminWorkspace = document.getElementById('admin-workspace');
const logoutButton = document.getElementById('logout-button');
const roleBadge = document.getElementById('staff-role');
const studentForm = document.getElementById('student-form');
const studentMessage = document.getElementById('student-message');
const studentRows = document.getElementById('student-rows');
const studentSearch = document.getElementById('student-search');
const studentCodeInput = document.getElementById('student-code');
const studentSubmitButton = document.getElementById('student-submit');
const cancelStudentEditButton = document.getElementById('cancel-student-edit');

let csrfToken = '';
let editingStudentCode = null;
let studentRecords = new Map();
let searchTimer = null;

function showMessage(element, text, state = 'info') {
    element.textContent = text;
    element.dataset.state = state;
    element.hidden = false;
}

async function requestJson(url, options = {}) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options
    });
    const data = await response.json().catch(() => null);
    if (!data) {
        throw new Error('The server returned an invalid response.');
    }
    if (!response.ok) {
        const error = new Error(data.error || data.message || 'The request could not be completed.');
        error.status = response.status;
        throw error;
    }
    return data;
}

function setAuthenticated(authenticated, role = '') {
    loginView.hidden = authenticated;
    adminWorkspace.hidden = !authenticated;
    logoutButton.hidden = !authenticated;
    roleBadge.hidden = !authenticated;
    roleBadge.textContent = authenticated ? role : '';
    if (!authenticated) {
        csrfToken = '';
        studentRows.replaceChildren();
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 6;
        cell.className = 'empty-row';
        cell.textContent = 'Sign in to view records.';
        row.appendChild(cell);
        studentRows.appendChild(row);
        document.getElementById('directory-count').textContent = '';
    }
}

function addCell(row, value, className = '') {
    const cell = document.createElement('td');
    cell.textContent = value;
    if (className) {
        cell.className = className;
    }
    row.appendChild(cell);
}

function renderStudents(students) {
    studentRecords = new Map(students.map(student => [student.student_code, student]));
    studentRows.replaceChildren();
    if (!students.length) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 6;
        cell.className = 'empty-row';
        cell.textContent = 'No students found.';
        row.appendChild(cell);
        studentRows.appendChild(row);
        return;
    }

    students.forEach(student => {
        const row = document.createElement('tr');
        addCell(row, student.student_code, 'student-code');
        addCell(row, student.full_name);
        addCell(row, `${student.grade_level} / ${student.section}`);
        addCell(row, student.guardian_name || 'Not on file');
        addCell(row, student.guardian_phone || 'Not on file', 'phone-cell');

        const actionCell = document.createElement('td');
        const editButton = document.createElement('button');
        editButton.type = 'button';
        editButton.className = 'table-action';
        editButton.dataset.editStudent = student.student_code;
        editButton.textContent = 'Edit';
        const removeButton = document.createElement('button');
        removeButton.type = 'button';
        removeButton.className = 'table-action danger-button';
        removeButton.dataset.removeStudent = student.student_code;
        removeButton.textContent = 'Remove';
        actionCell.append(editButton, removeButton);
        row.appendChild(actionCell);
        studentRows.appendChild(row);
    });
}

async function loadStudents(search = '') {
    try {
        const data = await requestJson(`students.php?q=${encodeURIComponent(search)}`);
        renderStudents(data.students || []);
        document.getElementById('directory-count').textContent = `${data.students.length} shown`;
    } catch (error) {
        if (error.status === 401) {
            setAuthenticated(false);
            showMessage(loginMessage, 'Your staff session expired. Sign in again.', 'error');
        } else {
            showMessage(studentMessage, error.message, 'error');
        }
    }
}

function resetStudentEditor() {
    studentForm.reset();
    editingStudentCode = null;
    studentCodeInput.readOnly = false;
    studentSubmitButton.textContent = 'Add student';
    cancelStudentEditButton.hidden = true;
    document.getElementById('student-form-title').textContent = 'Register a student';
}

loginForm.addEventListener('submit', async event => {
    event.preventDefault();
    loginButton.disabled = true;
    try {
        const formData = new FormData(loginForm);
        const data = await requestJson('admin_auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'login',
                role: formData.get('role'),
                password: formData.get('password')
            })
        });
        csrfToken = data.csrf_token;
        loginForm.reset();
        loginMessage.hidden = true;
        setAuthenticated(true, data.role);
        await loadStudents();
    } catch (error) {
        showMessage(loginMessage, error.message, 'error');
    } finally {
        loginButton.disabled = false;
    }
});

logoutButton.addEventListener('click', async () => {
    try {
        await requestJson('admin_auth.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({ action: 'logout' })
        });
        setAuthenticated(false);
        loginForm.reset();
        showMessage(loginMessage, 'You have signed out.', 'success');
    } catch (error) {
        showMessage(studentMessage, error.message, 'error');
    }
});

studentForm.addEventListener('submit', async event => {
    event.preventDefault();
    const student = Object.fromEntries(new FormData(studentForm).entries());
    studentSubmitButton.disabled = true;
    try {
        const data = await requestJson('students.php', {
            method: editingStudentCode ? 'PUT' : 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify(student)
        });
        const action = editingStudentCode ? 'updated' : 'added';
        showMessage(studentMessage, `${student.full_name} was ${action}.`, 'success');
        resetStudentEditor();
        await loadStudents(studentSearch.value.trim());
    } catch (error) {
        showMessage(studentMessage, error.message, 'error');
    } finally {
        studentSubmitButton.disabled = false;
    }
});

studentRows.addEventListener('click', async event => {
    const editButton = event.target.closest('[data-edit-student]');
    if (editButton) {
        const student = studentRecords.get(editButton.dataset.editStudent);
        if (!student) {
            return;
        }

        editingStudentCode = student.student_code;
        studentCodeInput.value = student.student_code;
        studentCodeInput.readOnly = true;
        studentForm.elements.full_name.value = student.full_name;
        studentForm.elements.grade_level.value = student.grade_level === 'Not set' ? '' : student.grade_level;
        studentForm.elements.section.value = student.section === 'Not set' ? '' : student.section;
        studentForm.elements.guardian_name.value = student.guardian_name || '';
        studentForm.elements.guardian_phone.value = student.guardian_phone || '';
        studentSubmitButton.textContent = 'Save changes';
        cancelStudentEditButton.hidden = false;
        document.getElementById('student-form-title').textContent = 'Update student record';
        showMessage(studentMessage, 'Update the student and guardian details, then save changes.', 'info');
        studentForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
    }

    const removeButton = event.target.closest('[data-remove-student]');
    if (!removeButton) {
        return;
    }
    const student = studentRecords.get(removeButton.dataset.removeStudent);
    if (!student || !window.confirm(`Remove ${student.full_name}? Student identifiers and contact details will be anonymized, SMS text redacted, and attendance history retained.`)) {
        return;
    }

    removeButton.disabled = true;
    try {
        const data = await requestJson('students.php', {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({ student_code: student.student_code })
        });
        if (editingStudentCode === student.student_code) {
            resetStudentEditor();
        }
        showMessage(studentMessage, data.message, 'success');
        await loadStudents(studentSearch.value.trim());
    } catch (error) {
        showMessage(studentMessage, error.message, 'error');
    } finally {
        removeButton.disabled = false;
    }
});

cancelStudentEditButton.addEventListener('click', () => {
    resetStudentEditor();
    studentMessage.hidden = true;
});

studentSearch.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadStudents(studentSearch.value.trim()), 250);
});

async function restoreSession() {
    try {
        const data = await requestJson('admin_auth.php');
        csrfToken = data.csrf_token || '';
        setAuthenticated(data.authenticated, data.role || '');
        if (data.authenticated) {
            await loadStudents();
        }
    } catch (error) {
        showMessage(loginMessage, error.message, 'error');
    }
}

restoreSession();