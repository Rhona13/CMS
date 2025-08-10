<?php
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    (
        ($_POST['action'] === 'reschedule' && isset($_POST['name'], $_POST['oldDate'], $_POST['oldTime'], $_POST['reason'], $_POST['newDate'], $_POST['newTime'])) ||
        (in_array($_POST['action'], ['approve', 'decline']) && isset($_POST['date'], $_POST['time'], $_POST['reason'], $_POST['name']))
    )
) {
    $conn = new mysqli('localhost', 'root', '', 'clinic_management_system');
    if ($conn->connect_errno) {
        echo json_encode(['success' => false, 'error' => 'DB error']);
        exit;
    }
    $action = $_POST['action'];
    if ($action === 'reschedule') {
        $name = $_POST['name'];
        $oldDate = $_POST['oldDate'];
        $oldTime = $_POST['oldTime'];
        $reason = $_POST['reason'];
        $newDate = $_POST['newDate'];
        $newTime = $_POST['newTime'];
        $stmt = $conn->prepare('SELECT a.email, ip.id FROM appointments a JOIN imported_patients ip ON a.student_id = ip.id WHERE ip.name = ? AND a.date = ? AND a.time = ? AND a.reason = ? LIMIT 1');
        $stmt->bind_param('ssss', $name, $oldDate, $oldTime, $reason);
        $stmt->execute();
        $stmt->bind_result($email, $student_id);
        $stmt->fetch();
        $stmt->close();
        if ($student_id && $email) {
            $stmt2 = $conn->prepare('UPDATE appointments SET date = ?, time = ?, status = ? WHERE student_id = ? AND date = ? AND time = ? AND reason = ?');
            $newStatus = 'rescheduled';
            $stmt2->bind_param('sssisss', $newDate, $newTime, $newStatus, $student_id, $oldDate, $oldTime, $reason);
            $success = $stmt2->execute();
            $stmt2->close();
            // Send email notification
            require_once __DIR__ . '/../mail.php';
            $subject = 'Your Appointment Has Been Rescheduled';
            $msg = "Dear $name,<br>Your appointment for '$reason' has been rescheduled to <b>$newDate</b> at <b>$newTime</b>.<br>If you have questions, please contact the clinic.";
            sendMail($email, $name, $subject, $msg);
            // Insert notification for the patient
            $notif_msg = "Your appointment for $reason has been <span class='text-blue-600 font-semibold'>rescheduled</span> to <b>$newDate</b> at <b>$newTime</b>.";
            $notif_type = 'appointment';
            $stmt3 = $conn->prepare('INSERT INTO notifications (student_id, message, type, created_at) VALUES (?, ?, ?, NOW())');
            $stmt3->bind_param('iss', $student_id, $notif_msg, $notif_type);
            $stmt3->execute();
            $stmt3->close();
            echo json_encode(['success' => $success]);
            exit;
        } else {
            echo json_encode(['success' => false, 'error' => 'Patient not found']);
            exit;
        }
    }
    // Approve/Decline logic
    $date = $_POST['date'];
    $time = $_POST['time'];
    $reason = $_POST['reason'];
    $name = $_POST['name'];

    // Get student_id from imported_patients
    $stmt = $conn->prepare('SELECT id FROM imported_patients WHERE name = ? LIMIT 1');
    $stmt->bind_param('s', $name);
    $stmt->execute();
    $stmt->bind_result($student_id);
    $stmt->fetch();
    $stmt->close();

    if ($student_id) {
        if ($action === 'approve' || $action === 'decline') {
            $status = $action === 'approve' ? 'approved' : 'declined';
            $stmt = $conn->prepare('UPDATE appointments SET status = ? WHERE student_id = ? AND date = ? AND time = ? AND reason = ?');
            $stmt->bind_param('sisss', $status, $student_id, $date, $time, $reason);
            $stmt->execute();
            $stmt->close();

            // Insert notification
            $notif_msg = $status === 'approved'
                ? "Your appointment for $date $time has been <span class='text-green-600 font-semibold'>approved</span>."
                : "Your appointment for $date $time has been <span class='text-red-600 font-semibold'>declined</span>.";
            $notif_type = 'appointment';
            $conn->query("INSERT INTO notifications (student_id, message, type, created_at) VALUES ($student_id, '" . $conn->real_escape_string($notif_msg) . "', '$notif_type', NOW())");

            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Student not found']);
    }
    $conn->close();
    exit;
}
?>
<?php
include '../includes/header.php';

$conn = new mysqli('localhost', 'root', '', 'clinic_management_system');
if ($conn->connect_errno) {
    die('Database connection failed: ' . $conn->connect_error);
}

$appointments = [];
// Use only columns that exist in the appointments table
$sql = 'SELECT a.date, a.time, a.reason, a.status, a.email, ip.name FROM appointments a JOIN imported_patients ip ON a.student_id = ip.id ORDER BY a.date DESC, a.time DESC';
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $appointments[] = $row;
    }
    $result->free();
}
$conn->close();
?>
<!-- Dashboard Content -->

<!-- Appointments Content -->
<main class="flex-1 overflow-y-auto bg-gray-50 p-6 ml-16 md:ml-64 mt-[56px]">
    <h2 class="text-2xl font-bold mb-6 text-gray-800">Appointments</h2>
    
    <!-- Calendar View -->
    <div class="bg-white rounded shadow p-4 mb-8">
        <div class="flex items-center justify-between mb-4">
            <button id="prevMonthBtn" class="text-gray-500 hover:text-primary"><i class="ri-arrow-left-s-line ri-lg"></i></button>
            <span id="calendarMonth" class="font-semibold text-lg">May 2025</span>
            <button id="nextMonthBtn" class="text-gray-500 hover:text-primary"><i class="ri-arrow-right-s-line ri-lg"></i></button>
        </div>
        <div id="calendarGrid" class="grid grid-cols-7 gap-2 text-center text-sm">
            <!-- Calendar will be rendered here by JS -->
        </div>
    </div>
    <!-- Appointment Table: Pending -->
    <div class="bg-white rounded shadow p-6 mb-8">
        <h3 class="text-lg font-semibold mb-4">Pending Appointments</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Name</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Date</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Time</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Reason</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Status</th>
                        <th class="px-4 py-2 text-center font-semibold text-gray-600">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($appointments)): ?>
                        <?php foreach ($appointments as $appt): ?>
                            <?php if ($appt['status'] === 'pending'): ?>
                            <tr data-email="<?php echo htmlspecialchars($appt['email']); ?>">
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['name']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['date']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['time']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['reason']); ?></td>
                                <td class="px-4 py-2">
                                    <span class="inline-block px-2 py-1 rounded bg-yellow-100 text-yellow-800 text-xs">Pending</span>
                                </td>
                                <td class="px-4 py-2 text-center">
                                    <button class="approveBtn px-2 py-1 text-xs bg-green-500 text-white rounded hover:bg-green-600 mr-1">Approve</button>
                                    <button class="declineBtn px-2 py-1 text-xs bg-red-500 text-white rounded hover:bg-red-600 mr-1">Decline</button>
                                    <button class="reschedBtn px-2 py-1 text-xs bg-blue-500 text-white rounded hover:bg-blue-600">Reschedule</button>
                                </td>
                            </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="px-4 py-2 text-center text-gray-400">No pending appointments found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <!-- Appointment Table: Done (Approved/Declined) -->
    <div class="bg-white rounded shadow p-6 mb-8">
        <h3 class="text-lg font-semibold mb-4">Done Appointments</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Name</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Date</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Time</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Reason</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Email</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($appointments)): ?>
                        <?php foreach ($appointments as $appt): ?>
                            <?php if ($appt['status'] === 'approved' || $appt['status'] === 'confirmed' || $appt['status'] === 'declined'): ?>
                            <tr>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['name']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['date']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['time']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['reason']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['email']); ?></td>
                                <td class="px-4 py-2">
                                    <?php if ($appt['status'] === 'approved' || $appt['status'] === 'confirmed'): ?>
                                        <span class="inline-block px-2 py-1 rounded bg-green-100 text-green-800 text-xs">Approved</span>
                                    <?php elseif ($appt['status'] === 'declined'): ?>
                                        <span class="inline-block px-2 py-1 rounded bg-red-100 text-red-800 text-xs">Declined</span>
                                    <?php else: ?>
                                        <span class="inline-block px-2 py-1 rounded bg-gray-100 text-gray-800 text-xs"><?php echo htmlspecialchars(ucfirst($appt['status'])); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="px-4 py-2 text-center text-gray-400">No done appointments found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <!-- Appointment Table: Rescheduled -->
    <div class="bg-white rounded shadow p-6 mb-8">
        <h3 class="text-lg font-semibold mb-4">Rescheduled Appointments</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Name</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Date</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Time</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Reason</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Email</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($appointments)): ?>
                        <?php foreach ($appointments as $appt): ?>
                            <?php if ($appt['status'] === 'rescheduled'): ?>
                            <tr>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['name']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['date']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['time']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['reason']); ?></td>
                                <td class="px-4 py-2"><?php echo htmlspecialchars($appt['email']); ?></td>
                                <td class="px-4 py-2">
                                    <span class="inline-block px-2 py-1 rounded bg-blue-100 text-blue-800 text-xs">Rescheduled</span>
                                </td>
                            </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="px-4 py-2 text-center text-gray-400">No rescheduled appointments found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <!-- Modal for alert/info messages -->
    <div id="infoModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-40 hidden">
        <div class="bg-red-600 rounded shadow-lg p-6 max-w-xs w-full text-center relative">
            <div id="infoModalMsg" class="text-lg mb-4 text-white font-semibold"></div>
            <div class="flex justify-center gap-4 mt-4">
                <button id="infoModalOk" class="px-4 py-2 bg-white text-red-600 font-semibold rounded hover:bg-gray-100">Okay</button>
                <button id="infoModalCancel" class="px-4 py-2 bg-white text-red-600 font-semibold rounded hover:bg-gray-100">Cancel</button>
            </div>
        </div>
    </div>
</main>
<script>
function showInfoModal(message, onOk, onCancel) {
    const modal = document.getElementById('infoModal');
    const msg = document.getElementById('infoModalMsg');
    const okBtn = document.getElementById('infoModalOk');
    const cancelBtn = document.getElementById('infoModalCancel');
    msg.textContent = message;
    modal.classList.remove('hidden');
    okBtn.onclick = null;
    cancelBtn.onclick = null;
    okBtn.onclick = function() {
        modal.classList.add('hidden');
        if (typeof onOk === 'function') onOk();
    };
    cancelBtn.onclick = function() {
        modal.classList.add('hidden');
        if (typeof onCancel === 'function') onCancel();
    };
}

// Demo action button logic
const approveBtns = document.querySelectorAll('.approveBtn');
const declineBtns = document.querySelectorAll('.declineBtn');
const reschedBtns = document.querySelectorAll('.reschedBtn');
approveBtns.forEach(btn => btn.addEventListener('click', function() {
    const row = btn.closest('tr');
    const date = row.children[1].textContent.trim();
    const time = row.children[2].textContent.trim();
    const reason = row.children[3].textContent.trim();
    const name = row.children[0].textContent.trim();
    showInfoModal('Are you sure you want to approve this appointment?', function() {
        fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'approve', date, time, reason, name })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const statusCell = row.querySelector('td:nth-child(5) span');
                statusCell.textContent = 'Approved';
                statusCell.className = 'inline-block px-2 py-1 rounded bg-green-100 text-green-800 text-xs';
            } else {
                showInfoModal('Failed to approve appointment.');
            }
        });
    });
}));

declineBtns.forEach(btn => btn.addEventListener('click', function() {
    const row = btn.closest('tr');
    const date = row.children[1].textContent.trim();
    const time = row.children[2].textContent.trim();
    const reason = row.children[3].textContent.trim();
    const name = row.children[0].textContent.trim();
    showInfoModal('Are you sure you want to decline this appointment?', function() {
        fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'decline', date, time, reason, name })
        })
        .then(res => res.json())
        .then (data => {
            if (data.success) {
                const statusCell = row.querySelector('td:nth-child(5) span');
                statusCell.textContent = 'Declined';
                statusCell.className = 'inline-block px-2 py-1 rounded bg-red-100 text-red-800 text-xs';
            } else {
                showInfoModal('Failed to decline appointment.');
            }
        });
    });
}));

reschedBtns.forEach(btn => btn.addEventListener('click', function() {
    const row = btn.closest('tr');
    const name = row.children[0].textContent.trim();
    const oldDate = row.children[1].textContent.trim();
    const oldTime = row.children[2].textContent.trim();
    const reason = row.children[3].textContent.trim();
    const email = row.getAttribute('data-email');
    // Use modal for new date
    const modal = document.getElementById('infoModal');
    const msg = document.getElementById('infoModalMsg');
    const okBtn = document.getElementById('infoModalOk');
    const cancelBtn = document.getElementById('infoModalCancel');
    // Step 1: Ask for new date
    msg.innerHTML = '<label class="block text-white mb-2">New Date</label>' +
        '<input id="modalNewDate" type="date" class="w-full rounded px-2 py-1 mb-4 text-black" value="' + oldDate + '" />';
    modal.classList.remove('hidden');
    okBtn.onclick = function() {
        const newDate = document.getElementById('modalNewDate').value;
        if (!newDate) return;
        // Step 2: Ask for new time
        msg.innerHTML = '<label class="block text-white mb-2">New Time</label>' +
            '<input id="modalNewTime" type="time" class="w-full rounded px-2 py-1 mb-4 text-black" value="' + oldTime + '" />';
        okBtn.onclick = function() {
            const newTime = document.getElementById('modalNewTime').value;
            if (!newTime) return;
            // Step 3: Confirm
            msg.innerHTML = 'Are you sure you want to move this appointment to <b>' + newDate + '</b> <b>' + newTime + '</b>?';
            okBtn.onclick = function() {
                modal.classList.add('hidden');
                fetch('', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({ action: 'reschedule', name, oldDate, oldTime, reason, newDate, newTime })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        row.children[1].textContent = newDate;
                        row.children[2].textContent = newTime;
                        const statusCell = row.querySelector('td:nth-child(5) span');
                        statusCell.textContent = 'Rescheduled';
                        statusCell.className = 'inline-block px-2 py-1 rounded bg-blue-100 text-blue-800 text-xs';
                        showInfoModal('Appointment rescheduled and patient notified.');
                    } else {
                        showInfoModal('Failed to reschedule appointment: ' + (data.error || 'Unknown error'));
                    }
                });
            };
            cancelBtn.onclick = function() { modal.classList.add('hidden'); };
        };
        cancelBtn.onclick = function() { modal.classList.add('hidden'); };
    };
    cancelBtn.onclick = function() { modal.classList.add('hidden'); };
}));

const doctor = { name: 'Dr. Santos', color: 'text-blue-600' };
const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'
];
let today = new Date();
let currentMonth = today.getMonth(); // 0-based
let currentYear = today.getFullYear();

function getWednesdayTimeSlot(weekIndex) {
    // weekIndex: 0-based, 0=first Wednesday, 1=second, etc.
    return (weekIndex % 2 === 0) ? '8:00 AM - 12:00 PM' : '1:00 PM - 5:00 PM';
}

function renderCalendar(month, year) {
    const calendarGrid = document.getElementById('calendarGrid');
    calendarGrid.innerHTML = '';
    // Weekday headers
    const weekdays = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    weekdays.forEach(day => {
        const div = document.createElement('div');
        div.className = 'font-semibold text-gray-600';
        div.textContent = day;
        calendarGrid.appendChild(div);
    });
    // First day of month
    const firstDay = new Date(year, month, 1);
    const startDay = firstDay.getDay();
    // Days in month
    const daysInMonth = new Date(year, month+1, 0).getDate();
    // Days in prev month
    const daysInPrevMonth = new Date(year, month, 0).getDate();
    // Fill prev month
    for (let i = 0; i < startDay; i++) {
        const div = document.createElement('div');
        div.className = 'text-gray-400';
        div.textContent = daysInPrevMonth - startDay + i + 1;
        calendarGrid.appendChild(div);
    }
    // Track which Wednesday in the month
    let wednesdayCount = 0;
    for (let d = 1; d <= daysInMonth; d++) {
        const dateObj = new Date(year, month, d);
        const weekday = dateObj.getDay();
        const isToday = d === new Date().getDate() && month === (new Date().getMonth()) && year === new Date().getFullYear();
        let cellClass = '';
        if (isToday) cellClass += 'bg-primary text-white rounded shadow-lg ring-2 ring-primary ';
        cellClass += 'hover:bg-blue-100 hover:text-black cursor-pointer transition ';
        // Only show doctor on Wednesdays
        const showDoctor = weekday === 3;
        const div = document.createElement('div');
        div.className = cellClass;
        div.textContent = d;
        if (showDoctor) {
            const docDiv = document.createElement('div');
            docDiv.className = 'text-xs mt-1 font-medium ' + doctor.color;
            docDiv.textContent = doctor.name;
            div.appendChild(docDiv);
            // Determine time slot for this Wednesday
            const doctorTimeSlot = getWednesdayTimeSlot(wednesdayCount);
            // Add hover popup for time
            div.addEventListener('mouseenter', function(e) {
                let popup = document.createElement('div');
                popup.className = 'fixed z-50 bg-white border border-blue-300 rounded shadow-lg p-3 text-xs text-left text-gray-800';
                popup.style.top = (e.clientY + 10) + 'px';
                popup.style.left = (e.clientX + 10) + 'px';
                popup.innerHTML = `<b>${doctor.name}</b><br>Available: <span class='text-blue-600'>${doctorTimeSlot}</span>`;
                popup.id = 'doctorPopup';
                document.body.appendChild(popup);
            });
            div.addEventListener('mousemove', function(e) {
                const popup = document.getElementById('doctorPopup');
                if (popup) {
                    popup.style.top = (e.clientY + 10) + 'px';
                    popup.style.left = (e.clientX + 10) + 'px';
                }
            });
            div.addEventListener('mouseleave', function() {
                const popup = document.getElementById('doctorPopup');
                if (popup) popup.remove();
            });
            wednesdayCount++;
        }
        calendarGrid.appendChild(div);
    }
    // Fill next month
    const totalCells = startDay + daysInMonth;
    for (let i = 0; i < (7 - (totalCells % 7)) % 7; i++) {
        const div = document.createElement('div');
        div.className = 'text-gray-400';
        div.textContent = i+1;
        calendarGrid.appendChild(div);
    }
    // Set month label
    document.getElementById('calendarMonth').textContent = monthNames[month] + ' ' + year;
}
document.getElementById('prevMonthBtn').addEventListener('click', function() {
    currentMonth--;
    if (currentMonth < 0) {
        currentMonth = 11;
        currentYear--;
    }
    renderCalendar(currentMonth, currentYear);
});
document.getElementById('nextMonthBtn').addEventListener('click', function() {
    currentMonth++;
    if (currentMonth > 11) {
        currentMonth = 0;
        currentYear++;
    }
    renderCalendar(currentMonth, currentYear);
});
renderCalendar(currentMonth, currentYear);
</script>

<?php
include '../includes/footer.php';
?>