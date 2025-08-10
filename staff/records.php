<?php
include '../includes/header.php';
try {
    $db = new PDO('mysql:host=localhost;dbname=clinic_management_system;charset=utf8', 'root', '');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Create prescriptions table if not exists
    $db->exec("CREATE TABLE IF NOT EXISTS prescriptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT,
        patient_name VARCHAR(255),
        prescribed_by VARCHAR(255),
        prescription_date DATETIME DEFAULT CURRENT_TIMESTAMP,
        medicines TEXT,
        notes TEXT
    )");
    // Create pending_prescriptions table if not exists
    $db->exec("CREATE TABLE IF NOT EXISTS pending_prescriptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT,
        patient_name VARCHAR(255),
        prescribed_by VARCHAR(255),
        prescription_date DATETIME DEFAULT CURRENT_TIMESTAMP,
        medicines TEXT,
        notes TEXT
    )");
    
    // Create vital_signs table if not exists
    $db->exec("CREATE TABLE IF NOT EXISTS vital_signs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT,
        patient_name VARCHAR(255),
        vital_date DATE,
        weight DECIMAL(5,2),
        height DECIMAL(5,2),
        body_temp DECIMAL(4,2),
        resp_rate INT,
        pulse INT,
        blood_pressure VARCHAR(20),
        oxygen_sat DECIMAL(5,2),
        remarks TEXT,
        recorded_by VARCHAR(255),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_patient_date (patient_id, vital_date)
    )");
    
    // Add blood_pressure column if it doesn't exist
    try {
        $db->exec("ALTER TABLE vital_signs ADD COLUMN blood_pressure VARCHAR(20) AFTER pulse");
    } catch (Exception $e) { 
        // Ignore if column already exists
    }
    
    // Create medication_referrals table if not exists
    $db->exec("CREATE TABLE IF NOT EXISTS medication_referrals (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT,
        patient_name VARCHAR(255),
        subjective TEXT,
        objective TEXT,
        assessment TEXT,
        plan TEXT,
        intervention TEXT,
        evaluation TEXT,
        recorded_by VARCHAR(255),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    
    // Add patient_email and parent_email columns to prescriptions and pending_prescriptions if not exist
    $db->exec("ALTER TABLE prescriptions ADD COLUMN IF NOT EXISTS patient_email VARCHAR(255) AFTER patient_name");
    $db->exec("ALTER TABLE prescriptions ADD COLUMN IF NOT EXISTS parent_email VARCHAR(255) AFTER patient_email");
    $db->exec("ALTER TABLE pending_prescriptions ADD COLUMN IF NOT EXISTS patient_email VARCHAR(255) AFTER patient_name");
    $db->exec("ALTER TABLE pending_prescriptions ADD COLUMN IF NOT EXISTS parent_email VARCHAR(255) AFTER patient_email");
    
    // Add unique constraint to vital_signs table if not exists
    try {
        $db->exec("ALTER TABLE vital_signs ADD UNIQUE KEY unique_patient_date (patient_id, vital_date)");
    } catch (Exception $e) { 
        // Ignore if constraint already exists
    }
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
} catch (Exception $e) { /* Ignore if columns already exist */ }

// Fetch medicines from DB for dropdown
$medicines = [];
try {
    $medStmt = $db->query('SELECT name, quantity FROM medicines ORDER BY name ASC');
    $medicines = $medStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $medicines = [];
}
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<main class="flex-1 overflow-y-auto bg-gray-50 p-6 ml-16 md:ml-64 mt-[56px]">
    <div class="max-w-6xl mx-auto">
        <h2 class="text-2xl font-bold text-gray-800 mb-6">Patient Records</h2>
        <!-- Search Bar -->
        <div class="mb-4 flex items-center gap-2">
            <input id="searchInput" type="text" class="w-full max-w-xs border border-gray-300 rounded px-3 py-2 text-sm" placeholder="Search patients...">
        </div>
        <!-- Patient Table -->
        <div class="bg-white rounded shadow p-6">
            <div class="overflow-x-auto">
                <table id="importedPatientsTable" class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left font-semibold text-gray-600">ID</th>
                            <th class="px-4 py-2 text-left font-semibold text-gray-600">Student ID</th>
                            <th class="px-4 py-2 text-left font-semibold text-gray-600">Name</th>
                            <th class="px-4 py-2 text-center font-semibold text-gray-600">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $stmt = $db->query('SELECT id, student_id, name, dob, gender, address, civil_status, year_level, MAX(dob) as last_visit FROM imported_patients GROUP BY id, student_id, name ORDER BY id DESC');
                        foreach ($stmt as $row): ?>
                        <tr>
                            <td class="px-4 py-2"><?php echo htmlspecialchars($row['id']); ?></td>
                            <td class="px-4 py-2"><?php echo htmlspecialchars($row['student_id']); ?></td>
                            <td class="px-4 py-2"><?php echo htmlspecialchars($row['name']); ?></td>
                            <td class="px-4 py-2 text-center">
                                <button class="viewBtn px-3 py-1 text-xs bg-primary text-white rounded hover:bg-primary/90" data-name="<?php echo htmlspecialchars($row['name']); ?>" data-id="<?php echo htmlspecialchars($row['id']); ?>" data-student_id="<?php echo htmlspecialchars($row['student_id']); ?>" data-gender="<?php echo htmlspecialchars($row['gender']); ?>" data-year="<?php echo htmlspecialchars($row['year_level']); ?>" data-address="<?php echo htmlspecialchars($row['address']); ?>" data-civil="<?php echo htmlspecialchars($row['civil_status']); ?>">View</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <!-- Profile Modal -->
    <div id="profileModal" class="fixed inset-0 bg-black bg-opacity-30 flex items-center justify-center z-50 hidden">
        <div class="bg-white rounded-lg shadow-lg w-full max-w-md p-6 relative">
            <!-- Navigation Tabs -->
            <div class="flex justify-start space-x-2 mb-4" id="profileModalTabs">
                <button class="tabBtn px-3 py-1 text-xs rounded font-semibold text-gray-700 bg-gray-200 hover:bg-primary/10" data-tab="infoTab">Information</button>
                <button class="tabBtn px-3 py-1 text-xs rounded font-semibold text-gray-700 bg-gray-200 hover:bg-primary/10" data-tab="vitalsTab">Vital Signs</button>
                <button class="tabBtn px-3 py-1 text-xs rounded font-semibold text-gray-700 bg-gray-200 hover:bg-primary/10" data-tab="medReferralTab">Medication Referral</button>
            </div>
            <button id="closeProfileModal" class="absolute top-2 right-2 text-gray-400 hover:text-gray-700">
                <i class="ri-close-line ri-2x"></i>
            </button>
            <h3 class="text-lg font-semibold text-gray-800 mb-4" id="modalPatientName">Patient Profile</h3>
            <!-- Tab Contents -->
            <div id="infoTab" class="tabContent">
                <div id="modalPatientDetails" class="text-sm text-gray-700 mb-4">
                    <!-- Patient details will be shown here -->
                </div>
                <button id="prescribeMedBtn" class="w-full bg-primary text-white py-2 rounded hover:bg-primary/90 flex items-center justify-center mb-2"><i class="ri-capsule-line mr-2"></i>Prescribe Medicine</button>
            </div>
            <div id="vitalsTab" class="tabContent hidden modal-scroll-area">
                <h4 class="text-sm font-semibold text-gray-800 mb-2">Patient Vital Signs</h4>
                <form id="vitalsForm" class="space-y-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-700">Date</label>
                        <input type="date" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="vital_date" required />
                    </div>
                    <div class="flex gap-2">
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-gray-700">Weight (kg)</label>
                            <input type="number" step="0.01" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="weight" />
                        </div>
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-gray-700">Height (cm)</label>
                            <input type="number" step="0.01" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="height" />
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-gray-700">Body Temp (°C)</label>
                            <input type="number" step="0.01" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="body_temp" />
                        </div>
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-gray-700">Respiratory Rate</label>
                            <input type="number" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="resp_rate" />
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-gray-700">Pulse</label>
                            <input type="number" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="pulse" />
                        </div>
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-gray-700">Blood Pressure</label>
                            <input type="text" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="blood_pressure" />
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-gray-700">Oxygen Saturation (%)</label>
                            <input type="number" step="0.01" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="oxygen_sat" />
                        </div>
                        <div class="flex-1"></div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700">Remarks</label>
                        <textarea class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="remarks" rows="2"></textarea>
                    </div>
                    <button type="submit" class="w-full bg-primary text-white py-2 rounded hover:bg-primary/90">Save Vital Signs</button>
                </form>
            </div>
            <div id="medReferralTab" class="tabContent hidden modal-scroll-area">
                <!-- Patient's Medication Referral History -->
                <div id="medReferralHistory" class="mb-4">
                    <h4 class="text-sm font-semibold text-gray-800 mb-2">Previous Medication Referrals</h4>
                    <div id="medReferralHistoryContent" class="text-xs text-gray-600 mb-4">
                        <p class="text-center text-gray-400">Loading medication referral history...</p>
                    </div>
                </div>
                
                <h4 class="text-sm font-semibold text-gray-800 mb-2">Record New Medication Referral</h4>
                <form id="medReferralForm" class="space-y-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-700">Subjective</label>
                        <textarea class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="subjective" rows="2" placeholder="Patient's complaints and symptoms"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700">Objective</label>
                        <textarea class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="objective" rows="2" placeholder="Observable signs and measurements"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700">Assessment</label>
                        <textarea class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="assessment" rows="2" placeholder="Clinical judgment and diagnosis"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700">Plan</label>
                        <textarea class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="plan" rows="2" placeholder="Treatment plan and recommendations"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700">Intervention</label>
                        <textarea class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="intervention" rows="2" placeholder="Actions taken during the visit"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700">Evaluation</label>
                        <textarea class="w-full border border-gray-300 rounded px-3 py-2 text-sm" name="evaluation" rows="2" placeholder="Outcome assessment and follow-up needed"></textarea>
                    </div>
                    <button type="submit" class="w-full bg-primary text-white py-2 rounded hover:bg-primary/90">Save Medication Referral</button>
                </form>
            </div>
        </div>
    </div>
    <!-- Prescribe Medicine Modal -->
    <div id="prescribeMedModal" class="fixed inset-0 bg-black bg-opacity-30 flex items-center justify-center z-50 hidden">
        <div class="bg-white rounded-lg shadow-lg w-full max-w-lg p-6 relative prescribe-modal-scroll">
            <button id="closePrescribeMedModal" class="absolute top-2 right-2 text-gray-400 hover:text-gray-700">
                <i class="ri-close-line ri-2x"></i>
            </button>
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Prescribe Medicine</h3>
            <form id="prescribeMedForm">
                <div id="medsList">
                    <div class="medRow mb-4 border-b pb-4">
                        <div class="mb-2">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Medicine</label>
                            <select class="medicineSelect w-full border border-gray-300 rounded px-3 py-2 text-sm">
                                <option value="">Select medicine</option>
                                <?php foreach ($medicines as $med): ?>
                                    <option value="<?php echo htmlspecialchars($med['name']); ?>" data-stock="<?php echo htmlspecialchars($med['quantity']); ?>">
                                        <?php echo htmlspecialchars($med['name']); ?> (<?php echo htmlspecialchars($med['quantity']); ?> in stock)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="flex gap-2 mb-2">
                            <div class="flex-1">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Dosage</label>
                                <input type="text" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="e.g. 500mg" />
                            </div>
                            <div class="flex-1">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Quantity</label>
                                <input type="number" class="w-full border border-gray-300 rounded px-3 py-2 text-sm qtyInput" min="1" />
                                <span class="text-xs text-gray-500 stockMsg"></span>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Frequency</label>
                            <input type="text" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="e.g. 3x a day" />
                        </div>
                        <div class="mb-2">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Instructions</label>
                            <input type="text" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="e.g. After meals" />
                        </div>
                        <button type="button" class="removeMedBtn text-xs text-red-500 hover:underline mt-1">Remove</button>
                    </div>
                </div>
                <button type="button" id="addMedRowBtn" class="mb-4 px-3 py-1 bg-blue-500 text-white rounded hover:bg-blue-600">+ Add Another Medicine</button>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
                    <textarea class="w-full border border-gray-300 rounded px-3 py-2 text-sm" rows="2" placeholder="Additional info..."></textarea>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Patient Email Address</label>
                    <input type="email" name="patient_email" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="Enter patient's email address" required />
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Parent's Email Address</label>
                    <input type="email" name="parent_email" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="Enter parent's email address" required />
                </div>
                <button type="submit" class="w-full bg-primary text-white py-2 rounded hover:bg-primary/90">Submit Prescription</button>
            </form>
        </div>
    </div>
    <!-- Weekly Alert Section -->
    <div class="max-w-6xl mx-auto mb-6">
        <?php
        // Calculate start and end of current week (Monday-Sunday)
        $startOfWeek = date('Y-m-d', strtotime('monday this week'));
        $endOfWeek = date('Y-m-d', strtotime('sunday this week'));
        // Count visits for each patient in the current week
        $db = new PDO('mysql:host=localhost;dbname=clinic_management_system;charset=utf8', 'root', '');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $prescStmt = $db->query('SELECT prescription_date, patient_name FROM prescriptions ORDER BY prescription_date DESC');
        $prescriptionHistory = $prescStmt->fetchAll(PDO::FETCH_ASSOC);
        $patientVisitCounts = [];
        foreach ($prescriptionHistory as $row) {
            $date = $row['prescription_date'];
            $patient = $row['patient_name'];
            if ($date >= $startOfWeek && $date <= $endOfWeek) {
                if (!isset($patientVisitCounts[$patient])) $patientVisitCounts[$patient] = 0;
                $patientVisitCounts[$patient]++;
            }
        }
        $alertPatients = array_filter($patientVisitCounts, function($count) { return $count >= 3; });
        if (!empty($alertPatients)) {
            echo '<div class="mb-6 p-4 bg-yellow-100 border-l-4 border-yellow-500 text-yellow-800 rounded">';
            echo '<strong>Alert:</strong> The following patient(s) have 3 or more medication issues this week:';
            echo '<table class="min-w-full mt-2 mb-2 text-sm"><thead><tr><th class="px-4 py-2 text-left">Patient Name</th><th class="px-4 py-2 text-left">Visit Count</th><th class="px-4 py-2"></th></tr></thead><tbody>';
            foreach ($alertPatients as $name => $count) {
                echo '<tr>';
                echo '<td class="px-4 py-2">' . htmlspecialchars($name) . '</td>';
                echo '<td class="px-4 py-2">' . $count . '</td>';
                echo '<td class="px-4 py-2"><form method="get" action="records.php" style="display:inline;"><input type="hidden" name="search" value="' . htmlspecialchars($name) . '"><button type="submit" class="bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700 text-xs">Proceed</button></form></td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
            echo '</div>';
        }
        ?>
    </div>
</main>

<script>
$(document).ready(function() {
    var table = $('#importedPatientsTable').DataTable({
        "pageLength": 10,
        "lengthChange": false,
        "ordering": true,
        "info": true,
        "autoWidth": false,
        "language": {
            "paginate": {
                "previous": "Prev",
                "next": "Next"
            }
        },
        "dom": 'lrtip'
    });
    // Connect the custom search bar to the table: filter by Name only (case-insensitive, trimmed)
    $('#searchInput').on('input', function() {
        var val = this.value ? this.value.trim() : '';
        // Remove any previous custom search
        $.fn.dataTable.ext.search = $.fn.dataTable.ext.search.filter(function(fn) {
            return !fn._isNameSearch;
        });
        if (val) {
            $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
                // Name is column index 2 in the DataTable (ID, Student ID, Name, Actions)
                var name = (data[2] || '').toLowerCase();
                return name.indexOf(val.toLowerCase()) !== -1;
            });
            $.fn.dataTable.ext.search[$.fn.dataTable.ext.search.length-1]._isNameSearch = true;
        }
        table.draw();
    });
    // Remove default DataTables search effect (fix infinite loop)
    // table.on('search.dt', function() {
    //     table.search('').draw(false);
    // });
    // Custom filtering for Year Level and Gender
    $.fn.dataTable.ext.search = $.fn.dataTable.ext.search.filter(function(fn) {
        return !fn._isYearGenderFilter;
    });
    $.fn.dataTable.ext.search.push(
        function(settings, data, dataIndex) {
            var yearLevel = $('#yearLevelFilter').val();
            var gender = $('#genderFilter').val();
            // year_level is column 8, gender is column 4 in the DB, but in the table only a subset is shown
            // Table columns: 0:ID, 1:Student ID, 2:Name, 3:Actions
            // If you want to filter by year_level and gender, you must add those columns to the table or fetch them from data attributes
            return true;
        }
    );
    $('#yearLevelFilter, #genderFilter').on('change', function() {
        table.draw();
    });
    // View button logic
    $(document).on('click', '.viewBtn', function() {
        const name = $(this).data('name');
        const id = $(this).data('id');
        const gender = $(this).data('gender');
        const year = $(this).data('year');
        const address = $(this).data('address');
        const civil = $(this).data('civil');
        $('#modalPatientName').text(name + ' (' + id + ')');
        $('#modalPatientDetails').html(
            `<p>Year Level: ${year}</p><p>Gender: ${gender}</p><p>Address: ${address}</p><p>Civil Status: ${civil}</p>`
        );
        $('#profileModal').removeClass('hidden');
    });
    $('#closeProfileModal').on('click', function() {
        $('#profileModal').addClass('hidden');
    });
    $(window).on('click', function(e) {
        if (e.target === document.getElementById('profileModal')) $('#profileModal').addClass('hidden');
    });
    // Prescribe Medicine Modal logic
    let currentPatientName = '';
    $(document).on('click', '.viewBtn', function() {
        const name = $(this).data('name');
        const id = $(this).data('id');
        const gender = $(this).data('gender');
        const year = $(this).data('year');
        const address = $(this).data('address');
        const civil = $(this).data('civil');
        $('#modalPatientName').text(name + ' (' + id + ')');
        $('#modalPatientDetails').html(
            `<p>Year Level: ${year}</p><p>Gender: ${gender}</p><p>Address: ${address}</p><p>Civil Status: ${civil}</p>`
        );
        $('#profileModal').removeClass('hidden');
        currentPatientName = name;
    });
    // --- PRESCRIBE MODAL: Show med history, then Notes, then a 'Next' button, then medicine fields ---
    $('#prescribeMedBtn').on('click', function() {
        $('#prescribeMedModal').removeClass('hidden');
        $('#prescribeMedModal h3').text('Prescribe Medicine for ' + currentPatientName);
        // Fetch and display medication history for this patient
        const patientName = currentPatientName;
        $.ajax({
            url: 'get_patient_med_history.php',
            type: 'POST',
            data: { patient_name: patientName },
            success: function(response) {
                let historyHtml = '<div class="mb-4"><strong>Medication History:</strong>';
                historyHtml += '<table class="min-w-full text-xs mb-2 border border-gray-200"><thead><tr class="bg-gray-100"><th class="px-2 py-1 text-left">Date</th><th class="px-2 py-1 text-left">Medicine</th><th class="px-2 py-1 text-left">Dosage</th><th class="px-2 py-1 text-left">Qty</th></tr></thead><tbody>';
                if (response && response.length > 0) {
                    response.forEach(function(item) {
                        historyHtml += `<tr><td class='px-2 py-1 border-t'>${item.prescription_date}</td><td class='px-2 py-1 border-t'>${item.medicine}</td><td class='px-2 py-1 border-t'>${item.dosage}</td><td class='px-2 py-1 border-t'>${item.quantity}</td></tr>`;
                    });
                } else {
                    historyHtml += '<tr><td colspan="4" class="px-2 py-1 text-gray-400 border-t">No medication history found.</td></tr>';
                }
                historyHtml += '</tbody></table></div>';
                // Place med history at the very top of the modal
                $('#prescribeMedForm .med-history').remove();
                // Use a table design for medication history instead of a bulleted list
                let tableHtml = '<div class="mb-4"><strong>Medication History:</strong>';
                tableHtml += '<table class="min-w-full text-xs mb-2 border border-gray-200"><thead><tr class="bg-gray-100"><th class="px-2 py-1 text-left">Date</th><th class="px-2 py-1 text-left">Medicine</th><th class="px-2 py-1 text-left">Dosage</th><th class="px-2 py-1 text-left">Qty</th></tr></thead><tbody>';
                if (response && response.length > 0) {
                    response.forEach(function(item) {
                        tableHtml += `<tr><td class='px-2 py-1 border-t'>${item.prescription_date}</td><td class='px-2 py-1 border-t'>${item.medicine}</td><td class='px-2 py-1 border-t'>${item.dosage}</td><td class='px-2 py-1 border-t'>${item.quantity}</td></tr>`;
                    });
                } else {
                    tableHtml += '<tr><td colspan="4" class="px-2 py-1 text-gray-400 border-t">No medication history found.</td></tr>';
                }
                tableHtml += '</tbody></table></div>';
                $('#prescribeMedForm').prepend(`<div class='med-history'>${tableHtml}</div>`);
                // Move Notes field just below med history
                const notesDiv = $('#prescribeMedForm textarea').closest('.mb-4');
                notesDiv.insertAfter($('#prescribeMedForm .med-history'));
                // Insert Next button after Notes if not present
                if ($('#prescribeMedForm #nextToMedsBtn').length === 0) {
                    notesDiv.after('<button type="button" id="nextToMedsBtn" class="w-full bg-primary text-white py-2 rounded hover:bg-primary/90 mb-4">Prescribe Meds</button>');
                }
                // Hide medsList and addMedRowBtn initially
                $('#medsList, #addMedRowBtn').hide();
            },
            error: function() {
                $('#prescribeMedForm .med-history').remove();
                $('#prescribeMedForm').prepend('<div class="med-history mb-4 text-red-500">Unable to load medication history.</div>');
                const notesDiv = $('#prescribeMedForm textarea').closest('.mb-4');
                notesDiv.insertAfter($('#prescribeMedForm .med-history'));
                if ($('#prescribeMedForm #nextToMedsBtn').length === 0) {
                    notesDiv.after('<button type="button" id="nextToMedsBtn" class="w-full bg-primary text-white py-2 rounded hover:bg-primary/90 mb-4">Prescribe Meds</button>');
                }
                $('#medsList, #addMedRowBtn').hide();
            }
        });
    });
    // Next button logic: show medicine fields
    $(document).on('click', '#nextToMedsBtn', function() {
        // Remove 'required' from all hidden fields before showing
        $('#medsList .medicineSelect, #medsList input, #medsList textarea').removeAttr('required');
        $('#medsList, #addMedRowBtn').show();
        // Restore 'required' attributes only after showing
        setTimeout(function() {
            $('#medsList .medicineSelect, #medsList input[placeholder], #medsList input.qtyInput').each(function() {
                // Only add required to visible fields
                if ($(this).is(':visible')) {
                    if ($(this).attr('placeholder') === 'e.g. 500mg' || $(this).hasClass('qtyInput') || $(this).is('select')) {
                        $(this).attr('required', 'required');
                    }
                }
            });
        }, 10);
        $(this).hide();
    });
    $('#closePrescribeMedModal').on('click', function() {
        $('#prescribeMedModal').addClass('hidden');
        // Reset modal title
        $('#prescribeMedModal h3').text('Prescribe Medicine');
    });
    $(window).on('click', function(e) {
        if (e.target === document.getElementById('prescribeMedModal')) $('#prescribeMedModal').addClass('hidden');
    });
    // Add Medicine Row (no required attributes)
    $('#addMedRowBtn').on('click', function() {
        var newRow = `<div class="medRow mb-4 border-b pb-4">
                            <div class="mb-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Medicine</label>
                                <select class="medicineSelect w-full border border-gray-300 rounded px-3 py-2 text-sm">
                                    <option value="">Select medicine</option>
                                    <?php foreach ($medicines as $med): ?>
                                        <option value="<?php echo htmlspecialchars($med['name']); ?>" data-stock="<?php echo htmlspecialchars($med['quantity']); ?>">
                                            <?php echo htmlspecialchars($med['name']); ?> (<?php echo htmlspecialchars($med['quantity']); ?> in stock)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="flex gap-2 mb-2">
                                <div class="flex-1">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Dosage</label>
                                    <input type="text" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="e.g. 500mg" />
                                </div>
                                <div class="flex-1">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Quantity</label>
                                    <input type="number" class="w-full border border-gray-300 rounded px-3 py-2 text-sm qtyInput" min="1" />
                                    <span class="text-xs text-gray-500 stockMsg"></span>
                                </div>
                            </div>
                            <div class="mb-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Frequency</label>
                                <input type="text" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="e.g. 3x a day" />
                            </div>
                            <div class="mb-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Instructions</label>
                                <input type="text" class="w-full border border-gray-300 rounded px-3 py-2 text-sm" placeholder="e.g. After meals" />
                            </div>
                            <button type="button" class="removeMedBtn text-xs text-red-500 hover:underline mt-1">Remove</button>
                        </div>`;
        $('#medsList').append($(newRow));
    });
    // Remove Medicine Row
    $(document).on('click', '.removeMedBtn', function() {
        $(this).closest('.medRow').remove();
    });
    // Submit Prescription Form
    $('#prescribeMedForm').on('submit', function(e) {
        e.preventDefault();
        // Clear previous errors and success
        $('#prescribeMedForm .error-msg, #prescribeMedForm .success-msg').remove();
        // Do NOT require any fields in .medRow (all optional)
        var medsData = [];
        $('.medRow').each(function() {
            var row = $(this);
            var med = {
                medicine: row.find('.medicineSelect').val(),
                dosage: row.find('input[placeholder="e.g. 500mg"]').val(),
                quantity: row.find('input.qtyInput').val(),
                frequency: row.find('input[placeholder="e.g. 3x a day"]').val(),
                instructions: row.find('input[placeholder="e.g. After meals"]').val()
            };
            // Add row even if all fields are blank (or skip if you want only non-empty rows)
            if (med.medicine || med.dosage || med.quantity || med.frequency || med.instructions) {
                medsData.push(med);
            }
        });
        var notes = $('#prescribeMedForm textarea').val();
        var patientId = $('#profileModal').find('#modalPatientName').text().match(/\(([^)]+)\)$/);
        var patientName = $('#profileModal').find('#modalPatientName').text().replace(/\s*\([^)]*\)$/, '');
        var patientEmail = $('#prescribeMedForm input[name="patient_email"]').val();
        var parentEmail = $('#prescribeMedForm input[name="parent_email"]').val();
        $.ajax({
            url: 'submit_prescription.php',
            type: 'POST',
            data: {
                patient_id: patientId ? patientId[1] : '',
                patient_name: patientName,
                medicines: JSON.stringify(medsData),
                notes: notes,
                patient_email: patientEmail,
                parent_email: parentEmail
            },
            success: function(response) {
                // Show success message in the form
                $('#prescribeMedForm').prepend('<div class="success-msg bg-green-100 text-green-700 px-3 py-2 rounded text-center text-sm mb-4 animate-fade-in">Prescription added successfully!</div>');
                setTimeout(function() {
                    $('#prescribeMedModal').addClass('hidden');
                    $('#profileModal').addClass('hidden');
                    window.location.href = 'records.php';
                }, 1200);
            },
            error: function(xhr, status, error) {
                console.error(error);
                alert('An error occurred while submitting the prescription. Please try again.');
            }
        });
    });

    // Tab switching logic for profile modal
    function showProfileTab(tabId) {
        $('#profileModal .tabContent').addClass('hidden');
        $('#' + tabId).removeClass('hidden');
        $('#profileModalTabs .tabBtn').removeClass('bg-primary text-white').addClass('bg-gray-200 text-gray-700');
        $('#profileModalTabs .tabBtn[data-tab="' + tabId + '"]').addClass('bg-primary text-white').removeClass('bg-gray-200 text-gray-700');
    }
    // Default to Information tab when modal opens
    $(document).on('click', '.viewBtn', function() {
        showProfileTab('infoTab');
        // Clear vital signs form when new patient is selected
        $('#vitalsForm input[name="weight"]').val('');
        $('#vitalsForm input[name="height"]').val('');
        $('#vitalsForm input[name="body_temp"]').val('');
        $('#vitalsForm input[name="resp_rate"]').val('');
        $('#vitalsForm input[name="pulse"]').val('');
        $('#vitalsForm input[name="blood_pressure"]').val('');
        $('#vitalsForm input[name="oxygen_sat"]').val('');
        $('#vitalsForm textarea[name="remarks"]').val('');
        $('#vitalsForm input[name="vital_date"]').val(new Date().toISOString().split('T')[0]);
        // Clear medication referral form
        $('#medReferralForm')[0].reset();
        $('#medReferralHistoryContent').html('<p class="text-center text-gray-400">Click on Medication Referral tab to load history...</p>');
    });
    // Tab button click
    $('#profileModalTabs .tabBtn').on('click', function() {
        const tabId = $(this).data('tab');
        showProfileTab(tabId);
        
        // Load patient history when switching to vitals or med referral tabs
        if (tabId === 'vitalsTab') {
            loadPatientHistory(); // This will auto-populate vital signs form
        } else if (tabId === 'medReferralTab') {
            loadPatientHistory(); // This will show medication referral history
        }
    });

    // Function to load patient history and populate forms
    function loadPatientHistory() {
        var patientInfo = $('#modalPatientName').text();
        var patientId = patientInfo.match(/\(([^)]+)\)$/);
        var patientName = patientInfo.replace(/\s*\([^)]*\)$/, '');
        
        // Clear all vital signs form fields first
        $('#vitalsForm input[name="weight"]').val('');
        $('#vitalsForm input[name="height"]').val('');
        $('#vitalsForm input[name="body_temp"]').val('');
        $('#vitalsForm input[name="resp_rate"]').val('');
        $('#vitalsForm input[name="pulse"]').val('');
        $('#vitalsForm input[name="blood_pressure"]').val('');
        $('#vitalsForm input[name="oxygen_sat"]').val('');
        $('#vitalsForm textarea[name="remarks"]').val('');
        $('#vitalsForm input[name="vital_date"]').val(new Date().toISOString().split('T')[0]);
        
        $.ajax({
            url: 'get_patient_records.php',
            type: 'POST',
            data: {
                patient_id: patientId ? patientId[1] : '',
                patient_name: patientName
            },
            dataType: 'json',
            success: function(response) {
                // Only populate vital signs form if this specific patient has records
                if (response.vital_signs && response.vital_signs.length > 0) {
                    const latestVitals = response.vital_signs[0]; // First item is the most recent
                    
                    // Populate form fields with latest vital signs for THIS patient only
                    if (latestVitals.weight) $('#vitalsForm input[name="weight"]').val(latestVitals.weight);
                    if (latestVitals.height) $('#vitalsForm input[name="height"]').val(latestVitals.height);
                    if (latestVitals.body_temp) $('#vitalsForm input[name="body_temp"]').val(latestVitals.body_temp);
                    if (latestVitals.resp_rate) $('#vitalsForm input[name="resp_rate"]').val(latestVitals.resp_rate);
                    if (latestVitals.pulse) $('#vitalsForm input[name="pulse"]').val(latestVitals.pulse);
                    if (latestVitals.blood_pressure) $('#vitalsForm input[name="blood_pressure"]').val(latestVitals.blood_pressure);
                    if (latestVitals.oxygen_sat) $('#vitalsForm input[name="oxygen_sat"]').val(latestVitals.oxygen_sat);
                    if (latestVitals.remarks) $('#vitalsForm textarea[name="remarks"]').val(latestVitals.remarks);
                    if (latestVitals.vital_date) $('#vitalsForm input[name="vital_date"]').val(latestVitals.vital_date);
                }
                // If no previous data for this patient, fields remain blank (already cleared above)
                
                // Display medication referral history for this specific patient
                if (response.medication_referrals && response.medication_referrals.length > 0) {
                    let referralHtml = '<div class="space-y-2 max-h-32 overflow-y-auto">';
                    response.medication_referrals.forEach(function(referral) {
                        referralHtml += `<div class="bg-gray-50 p-2 rounded text-xs">
                            <div class="font-semibold">${referral.created_at ? new Date(referral.created_at).toLocaleDateString() : 'No date'}</div>
                            ${referral.assessment ? `<div class="text-xs text-gray-600"><strong>Assessment:</strong> ${referral.assessment}</div>` : ''}
                            ${referral.plan ? `<div class="text-xs text-gray-600"><strong>Plan:</strong> ${referral.plan}</div>` : ''}
                            <div class="text-xs text-gray-500 mt-1">Recorded by: ${referral.recorded_by || 'Staff'}</div>
                        </div>`;
                    });
                    referralHtml += '</div>';
                    $('#medReferralHistoryContent').html(referralHtml);
                } else {
                    $('#medReferralHistoryContent').html('<p class="text-center text-gray-400 text-xs">No medication referrals recorded yet.</p>');
                }
            },
            error: function(xhr, status, error) {
                // If error, keep fields blank and just set today's date
                $('#vitalsForm input[name="vital_date"]').val(new Date().toISOString().split('T')[0]);
                $('#medReferralHistoryContent').html('<p class="text-center text-red-400 text-xs">Error loading medication referral history.</p>');
            }
        });
    }

    // Vital Signs Form Submission
    $('#vitalsForm').on('submit', function(e) {
        e.preventDefault();
        
        // Clear previous messages
        $('#vitalsForm .error-msg, #vitalsForm .success-msg').remove();
        
        // Get patient info from modal
        var patientInfo = $('#modalPatientName').text();
        var patientId = patientInfo.match(/\(([^)]+)\)$/);
        var patientName = patientInfo.replace(/\s*\([^)]*\)$/, '');
        
        // Get form data
        var formData = {
            patient_id: patientId ? patientId[1] : '',
            patient_name: patientName,
            vital_date: $(this).find('input[name="vital_date"]').val(),
            weight: $(this).find('input[name="weight"]').val(),
            height: $(this).find('input[name="height"]').val(),
            body_temp: $(this).find('input[name="body_temp"]').val(),
            resp_rate: $(this).find('input[name="resp_rate"]').val(),
            pulse: $(this).find('input[name="pulse"]').val(),
            blood_pressure: $(this).find('input[name="blood_pressure"]').val(),
            oxygen_sat: $(this).find('input[name="oxygen_sat"]').val(),
            remarks: $(this).find('textarea[name="remarks"]').val()
        };
        
        $.ajax({
            url: 'save_vital_signs.php',
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#vitalsForm').prepend('<div class="success-msg bg-green-100 text-green-700 px-3 py-2 rounded text-center text-sm mb-4 animate-fade-in">Vital signs saved successfully!</div>');
                    // Don't reset form - keep the data in the fields
                    setTimeout(function() {
                        $('#vitalsForm .success-msg').remove();
                    }, 3000);
                } else {
                    $('#vitalsForm').prepend('<div class="error-msg bg-red-100 text-red-700 px-3 py-2 rounded text-center text-sm mb-4 animate-fade-in">Error: ' + response.message + '</div>');
                }
            },
            error: function(xhr, status, error) {
                $('#vitalsForm').prepend('<div class="error-msg bg-red-100 text-red-700 px-3 py-2 rounded text-center text-sm mb-4 animate-fade-in">An error occurred while saving vital signs. Please try again.</div>');
            }
        });
    });

    // Medication Referral Form Submission
    $('#medReferralForm').on('submit', function(e) {
        e.preventDefault();
        
        // Clear previous messages
        $('#medReferralForm .error-msg, #medReferralForm .success-msg').remove();
        
        // Get patient info from modal
        var patientInfo = $('#modalPatientName').text();
        var patientId = patientInfo.match(/\(([^)]+)\)$/);
        var patientName = patientInfo.replace(/\s*\([^)]*\)$/, '');
        
        // Get form data
        var formData = {
            patient_id: patientId ? patientId[1] : '',
            patient_name: patientName,
            subjective: $(this).find('textarea[name="subjective"]').val(),
            objective: $(this).find('textarea[name="objective"]').val(),
            assessment: $(this).find('textarea[name="assessment"]').val(),
            plan: $(this).find('textarea[name="plan"]').val(),
            intervention: $(this).find('textarea[name="intervention"]').val(),
            evaluation: $(this).find('textarea[name="evaluation"]').val()
        };
        
        $.ajax({
            url: 'save_medication_referral.php',
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $('#medReferralForm').prepend('<div class="success-msg bg-green-100 text-green-700 px-3 py-2 rounded text-center text-sm mb-4 animate-fade-in">Medication referral saved successfully!</div>');
                    // Reset form
                    $('#medReferralForm')[0].reset();
                    setTimeout(function() {
                        $('#medReferralForm .success-msg').remove();
                    }, 3000);
                } else {
                    $('#medReferralForm').prepend('<div class="error-msg bg-red-100 text-red-700 px-3 py-2 rounded text-center text-sm mb-4 animate-fade-in">Error: ' + response.message + '</div>');
                }
            },
            error: function(xhr, status, error) {
                $('#medReferralForm').prepend('<div class="error-msg bg-red-100 text-red-700 px-3 py-2 rounded text-center text-sm mb-4 animate-fade-in">An error occurred while saving medication referral. Please try again.</div>');
            }
        });
    });
});
</script>

<style>
@keyframes fade-in {
  from { opacity: 0; transform: translateY(-4px); }
  to { opacity: 1; transform: translateY(0); }
}
.animate-fade-in {
  animation: fade-in 0.3s ease;
}
.prescribe-modal-scroll {
  max-height: 80vh;
  overflow-y: scroll;
  border-radius: 0.75rem; /* Match modal's rounded-lg */
  /* Always reserve space for scrollbar, so content never shifts */
  scrollbar-gutter: stable both-edges;
}
.prescribe-modal-scroll::-webkit-scrollbar {
  width: 10px;
  border-radius: 0.75rem;
  background: transparent;
}
.prescribe-modal-scroll::-webkit-scrollbar-thumb {
  border-radius: 0.75rem;
  background: #c1c1c1; /* Use a neutral default, but let browser override */
  border: 2px solid transparent;
  background-clip: padding-box;
}
.prescribe-modal-scroll::-webkit-scrollbar-thumb:hover {
  background: #a0a0a0;
}
/* For Firefox */
.prescribe-modal-scroll {
  scrollbar-width: auto;
  scrollbar-color: auto;
}
/* Consistent scroll area for modal tab content */
.modal-scroll-area {
    max-height: 350px;
    overflow-y: auto;
    padding-right: 4px;
}
.modal-scroll-area::-webkit-scrollbar {
    width: 8px;
}
.modal-scroll-area::-webkit-scrollbar-thumb {
    background: #e5e7eb;
    border-radius: 4px;
}
.modal-scroll-area::-webkit-scrollbar-thumb:hover {
    background: #cbd5e1;
}
</style>