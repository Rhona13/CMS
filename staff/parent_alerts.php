<?php
// staff/parent_alerts.php
// Handle email notification (AJAX POST) before any output or includes
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['parent_email'], $_POST['patient_name'], $_POST['visit_count'])) {
    require_once '../mail.php';
    $to = $_POST['parent_email'];
    $patientName = $_POST['patient_name'];
    $visitCount = $_POST['visit_count'];
    $subject = "Clinic Visit Alert for $patientName";
    $body = "Dear Parent,<br><br>We are writing to inform you that your child, <strong>$patientName</strong>, has visited the clinic <strong>$visitCount</strong> times this week. We recommend that you check up on your child and contact the clinic if you have any concerns.<br><br>Thank you,<br>Clinic Management";
    $sent = sendMail($to, 'Parent/Guardian', $subject, $body, 'jaynujangad03@gmail.com', 'Clinic Management');
    header('Content-Type: application/json');
    echo json_encode(['success' => $sent]);
    exit;
}

include '../includes/header.php';
$db = new PDO('mysql:host=localhost;dbname=clinic_management_system;charset=utf8', 'root', '');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Get start and end of current week (Monday-Sunday)
$startOfWeek = date('Y-m-d', strtotime('monday this week'));
$endOfWeek = date('Y-m-d', strtotime('sunday this week'));

// Count visits for parent alerts based on issued prescriptions (not just appointments)
$sql = "SELECT p.patient_id AS student_id, ip.name AS patient_name, MAX(NULLIF(p.parent_email, '')) AS parent_email, COUNT(*) AS visit_count
        FROM prescriptions p
        JOIN imported_patients ip ON p.patient_id = ip.id
        WHERE p.prescription_date BETWEEN :start AND :end
        GROUP BY p.patient_id
        HAVING visit_count >= 3
        ORDER BY visit_count DESC, patient_name ASC";
$stmt = $db->prepare($sql);
$stmt->execute([':start' => $startOfWeek, ':end' => $endOfWeek]);
$alerts = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<main class="flex-1 overflow-y-auto bg-gray-50 p-6 ml-16 md:ml-64 mt-[56px]">
    <h2 class="text-2xl font-bold mb-6 text-gray-800">Notification Alerts</h2>
    <div class="bg-white rounded shadow p-6">
        <h3 class="text-lg font-semibold mb-4">Patients with 3+ Visits (Any Reason) This Week</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Patient Name</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Visit Count</th>
                        <th class="px-4 py-2 text-left font-semibold text-gray-600">Parent Email</th>
                        <th class="px-4 py-2 text-center font-semibold text-gray-600">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($alerts)): ?>
                    <?php foreach ($alerts as $alert): ?>
                    <tr>
                        <td class="px-4 py-2"><?php echo htmlspecialchars($alert['patient_name']); ?></td>
                        <td class="px-4 py-2 text-center"><?php echo (int)$alert['visit_count']; ?></td>
                        <td class="px-4 py-2"><?php echo htmlspecialchars($alert['parent_email']); ?></td>
                        <td class="px-4 py-2 text-center">
                            <button class="notifyBtn bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700 transition-colors text-xs" 
                                data-parent-email="<?php echo htmlspecialchars($alert['parent_email']); ?>"
                                data-patient-name="<?php echo htmlspecialchars($alert['patient_name']); ?>"
                                data-visit-count="<?php echo (int)$alert['visit_count']; ?>">
                                Notify Parent
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="4" class="px-4 py-2 text-center text-gray-400">No patients meet the criteria this week.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
<script>
document.querySelectorAll('.notifyBtn').forEach(btn => {
    btn.addEventListener('click', function() {
        if (!confirm('Send notification email to parent?')) return;
        btn.disabled = true;
        btn.textContent = 'Sending...';
        fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `parent_email=${encodeURIComponent(btn.dataset.parentEmail)}&patient_name=${encodeURIComponent(btn.dataset.patientName)}&visit_count=${btn.dataset.visitCount}`
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                btn.textContent = 'Notified!';
                btn.classList.remove('bg-blue-600');
                btn.classList.add('bg-green-600');
            } else {
                btn.textContent = 'Failed!';
                btn.classList.remove('bg-blue-600');
                btn.classList.add('bg-red-600');
                btn.disabled = false;
            }
        });
    });
});
</script>
<?php include '../includes/footer.php'; ?>
