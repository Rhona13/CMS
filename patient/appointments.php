<?php
include '../includep/header.php';
$student_id = $_SESSION['student_row_id']; // This is the imported_patients.id

// Use a separate connection for this file to avoid using a closed $conn from header.php
$conn2 = new mysqli('localhost', 'root', '', 'clinic_management_system');
if ($conn2->connect_errno) {
    die('Database connection failed: ' . $conn2->connect_error);
}

// Handle appointment booking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['date'], $_POST['time'], $_POST['reason'], $_POST['email'], $_POST['parent_email'])) {
    $date = $_POST['date'];
    $time = $_POST['time'];
    $reason = $_POST['reason'];
    $email = $_POST['email']; // patient email
    $parent_email = $_POST['parent_email'];
    $insert = $conn2->prepare('INSERT INTO appointments (student_id, date, time, reason, status, email, parent_email) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $status = 'pending';
    $insert->bind_param('issssss', $student_id, $date, $time, $reason, $status, $email, $parent_email);
    $insert->execute();
    $insert->close();

    // --- Notify staff of new appointment ---
    // Fetch patient name for notification
    $patient_name = '';
    $conn3 = new mysqli('localhost', 'root', '', 'clinic_management_system');
    if (!$conn3->connect_errno) {
        $stmt = $conn3->prepare('SELECT name FROM imported_patients WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $student_id);
            $stmt->execute();
            $stmt->bind_result($name);
            if ($stmt->fetch()) {
                $patient_name = $name;
            }
            $stmt->close();
        }
        // Insert notification for staff (student_id = NULL means for staff)
        $notif_msg = "A new appointment has been booked by <b>" . htmlspecialchars($patient_name) . "</b> for <b>" . htmlspecialchars($date) . "</b> at <b>" . htmlspecialchars($time) . "</b> (" . htmlspecialchars($reason) . ").";
        $notif_type = 'appointment';
        $stmt2 = $conn3->prepare('INSERT INTO notifications (student_id, message, type, created_at) VALUES (NULL, ?, ?, NOW())');
        $stmt2->bind_param('ss', $notif_msg, $notif_type);
        $stmt2->execute();
        $stmt2->close();
        $conn3->close();
    }
}

// Fetch appointments for this student
$appointments = [];
$stmt = $conn2->prepare('SELECT date, time, reason, status, email, parent_email FROM appointments WHERE student_id = ? ORDER BY date DESC, time DESC');
if ($stmt) {
    $stmt->bind_param('i', $student_id);
    $stmt->execute();
    $stmt->bind_result($date, $time, $reason, $status, $email, $parent_email);
    while ($stmt->fetch()) {
        $appointments[] = [
            'date' => $date,
            'time' => $time,
            'reason' => $reason,
            'status' => $status,
            'email' => $email, // patient email
            'parent_email' => $parent_email
        ];
    }
    $stmt->close();
}
$conn2->close();
?>

<main class="flex-1 overflow-y-auto bg-gray-50 p-6 ml-16 md:ml-64 mt-[56px]">
    <div class="max-w-6xl mx-auto">
        <h2 class="text-2xl font-bold mb-6 text-gray-800">My Appointments</h2>
        <!-- Doctor's Availability Calendar -->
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
        <!-- Book Appointment Modal -->
        <div id="bookApptModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-40 hidden">
            <div class="bg-white rounded shadow-lg p-8 max-w-xl w-full relative">
                <button id="closeModalBtn" class="absolute top-2 right-2 text-gray-400 hover:text-gray-700 text-2xl">&times;</button>
                <h3 class="text-lg font-semibold mb-4">Book an Appointment</h3>
                <form id="bookApptForm" method="POST" autocomplete="off">
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Date</label>
                        <input type="date" name="date" id="modalDate" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" required readonly />
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Time</label>
                        <select name="time" id="modalTime" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" required>
                            <!-- Options will be set dynamically -->
                        </select>
                    </div>
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Reason</label>
                        <input type="text" name="reason" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="Enter reason" required />
                    </div>
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Your Email Address</label>
                        <input type="email" name="email" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="Enter your email address" required />
                    </div>
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Parent's Email Address</label>
                        <input type="email" name="parent_email" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="Enter your parent's email address" required />
                    </div>
                    <button type="submit" id="bookApptBtn" class="w-full bg-blue-600 text-white py-2 rounded hover:bg-blue-700 transition-colors">Book Appointment</button>
                </form>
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
        <!-- My Appointments Table: Pending -->
        <div class="bg-white rounded shadow p-6 mb-8">
            <h3 class="text-lg font-semibold mb-4">My Pending Appointments</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left font-semibold text-gray-600">Date</th>
                            <th class="px-4 py-2 text-left font-semibold text-gray-600">Time</th>
                            <th class="px-4 py-2 text-left font-semibold text-gray-600">Reason</th>
                            <th class="px-4 py-2 text-left font-semibold text-gray-600">Email</th>
                            <th class="px-4 py-2 text-left font-semibold text-gray-600">Status</th>
                            <th class="px-4 py-2 text-center font-semibold text-gray-600">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($appointments)): ?>
                            <?php foreach ($appointments as $appt): ?>
                                <?php if ($appt['status'] === 'pending'): ?>
                                    <tr>
                                        <td class="px-4 py-2"><?php echo htmlspecialchars($appt['date']); ?></td>
                                        <td class="px-4 py-2"><?php echo htmlspecialchars($appt['time']); ?></td>
                                        <td class="px-4 py-2"><?php echo htmlspecialchars($appt['reason']); ?></td>
                                        <td class="px-4 py-2"><?php echo htmlspecialchars($appt['email']); ?></td>
                                        <td class="px-4 py-2">
                                            <span class="inline-block px-2 py-1 rounded bg-yellow-100 text-yellow-800 text-xs">Pending</span>
                                        </td>
                                        <td class="px-4 py-2 text-center">
                                            <button class="cancelBtn px-2 py-1 text-xs bg-red-500 text-white rounded hover:bg-red-600 mr-1">Cancel</button>
                                            <button class="reschedBtn px-2 py-1 text-xs bg-blue-500 text-white rounded hover:bg-blue-600">Reschedule</button>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="px-4 py-2 text-center text-gray-400">No pending appointments found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <!-- My Appointments Table: Done (Approved/Declined/Rescheduled) -->
        <div class="bg-white rounded shadow p-6">
            <h3 class="text-lg font-semibold mb-4">My Approved Appointments</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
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
                                <?php if ($appt['status'] === 'approved' || $appt['status'] === 'confirmed' || $appt['status'] === 'declined' || $appt['status'] === 'rescheduled'): ?>
                                    <tr>
                                        <td class="px-4 py-2"><?php echo htmlspecialchars($appt['date']); ?></td>
                                        <td class="px-4 py-2"><?php echo htmlspecialchars($appt['time']); ?></td>
                                        <td class="px-4 py-2"><?php echo htmlspecialchars($appt['reason']); ?></td>
                                        <td class="px-4 py-2"><?php echo htmlspecialchars($appt['email']); ?></td>
                                        <td class="px-4 py-2">
                                            <?php if ($appt['status'] === 'approved' || $appt['status'] === 'confirmed'): ?>
                                                <span class="inline-block px-2 py-1 rounded bg-green-100 text-green-800 text-xs">Approved</span>
                                                <span class="block text-xs text-green-700 mt-1">Please wait for this day and go to the clinic.</span>
                                            <?php elseif ($appt['status'] === 'declined'): ?>
                                                <span class="inline-block px-2 py-1 rounded bg-red-100 text-red-800 text-xs">Declined</span>
                                            <?php elseif ($appt['status'] === 'rescheduled'): ?>
                                                <span class="inline-block px-2 py-1 rounded bg-blue-100 text-blue-800 text-xs">Rescheduled</span>
                                                <span class="block text-xs text-blue-700 mt-1">Please wait for this day and go to the clinic.</span>
                                            <?php else: ?>
                                                <span class="inline-block px-2 py-1 rounded bg-gray-100 text-gray-800 text-xs"><?php echo htmlspecialchars(ucfirst($appt['status'])); ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="px-4 py-2 text-center text-gray-400">No done appointments found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<?php
include '../includep/footer.php';
?>

<?php
// DROP TABLE IF EXISTS appointments;
// CREATE TABLE appointments (
//     id INT AUTO_INCREMENT PRIMARY KEY,
//     student_id INT NOT NULL,
//     date DATE NOT NULL,
//     time TIME NOT NULL,
//     reason VARCHAR(255) NOT NULL,
//     status ENUM('pending', 'confirmed', 'canceled') DEFAULT 'pending',
//     created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
//     updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
//     FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
// );
?>

<script>
    function showInfoModal(message, onOk, onCancel) {
        const modal = document.getElementById('infoModal');
        const msg = document.getElementById('infoModalMsg');
        const okBtn = document.getElementById('infoModalOk');
        const cancelBtn = document.getElementById('infoModalCancel');
        msg.textContent = message;
        modal.classList.remove('hidden');
        // Remove previous listeners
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

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.cancelBtn').forEach(function(btn, idx) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                if (btn.disabled) return;
                showInfoModal('Are you sure you want to cancel this appointment?', function() {
                    // Okay pressed: proceed with cancel
                    const row = btn.closest('tr');
                    const date = row.children[0].textContent.trim();
                    const time = row.children[1].textContent.trim();
                    const reason = row.children[2].textContent.trim();
                    fetch('profile_cancel_appointment.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                date,
                                time,
                                reason
                            })
                        })
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                // Update status cell in the table
                                // Find the correct status cell (should be the 5th cell, not 4th)
                                const statusCell = row.querySelector('td:nth-child(5) span');
                                if (statusCell) {
                                    statusCell.textContent = 'Cancelled';
                                    statusCell.className = 'px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-800';
                                }
                                btn.disabled = true;
                                btn.classList.add('opacity-50', 'cursor-not-allowed');
                            } else {
                                showInfoModal('Failed to cancel appointment.');
                            }
                        });
                }, function() {
                    // Cancel pressed: do nothing
                });
            });
        });
    });
</script>
<script>
    const doctor = {
        name: 'Dr. Santos',
        color: 'text-blue-600'
    };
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

    function getTimeOptions(timeSlot) {
        // Only show starting time: 8AM or 1PM
        if (timeSlot === '8:00 AM - 12:00 PM') {
            return [{
                value: '08:00',
                label: '8:00 AM'
            }];
        } else if (timeSlot === '1:00 PM - 5:00 PM') {
            return [{
                value: '13:00',
                label: '1:00 PM'
            }];
        }
        return [];
    }

    function renderCalendar(month, year) {
        const calendarGrid = document.getElementById('calendarGrid');
        calendarGrid.innerHTML = '';
        // Weekday headers
        const weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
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
        const daysInMonth = new Date(year, month + 1, 0).getDate();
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
                // Add click event to open modal and prefill date/time
                div.addEventListener('click', function() {
                    // Prevent booking for past dates
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);
                    const clickedDate = new Date(year, month, d);
                    if (clickedDate < today) {
                        showInfoModal('You cannot book an appointment for a past date.');
                        return;
                    }
                    const modal = document.getElementById('bookApptModal');
                    modal.classList.remove('hidden');
                    // Set date in modal
                    const modalDate = document.getElementById('modalDate');
                    const modalTime = document.getElementById('modalTime');
                    // Format date as yyyy-mm-dd
                    const mm = (month + 1).toString().padStart(2, '0');
                    const dd = d.toString().padStart(2, '0');
                    modalDate.value = `${year}-${mm}-${dd}`;
                    // Set time options
                    modalTime.innerHTML = '';
                    getTimeOptions(doctorTimeSlot).forEach(opt => {
                        const option = document.createElement('option');
                        option.value = opt.value;
                        option.textContent = opt.label;
                        modalTime.appendChild(option);
                    });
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
            div.textContent = i + 1;
            calendarGrid.appendChild(div);
        }
        // Set month label
        document.getElementById('calendarMonth').textContent = monthNames[month] + ' ' + year;
    }
    // Modal open/close logic
    if (document.getElementById('closeModalBtn')) {
        document.getElementById('closeModalBtn').addEventListener('click', function() {
            document.getElementById('bookApptModal').classList.add('hidden');
        });
    }
    // Optional: close modal on outside click
    window.addEventListener('click', function(e) {
        const modal = document.getElementById('bookApptModal');
        if (e.target === modal) {
            modal.classList.add('hidden');
        }
    });
    renderCalendar(currentMonth, currentYear);
</script>