<?php
include '../includes/header.php';
?>
<main class="flex-1 overflow-y-auto bg-gray-50 p-6 ml-16 md:ml-64 mt-[56px]">
    <div class="max-w-6xl mx-auto">
        <h2 class="text-2xl font-bold text-gray-800 mb-6">Staff Agenda & Messages</h2>
        <!-- Message Form -->
        <div class="bg-white rounded shadow p-6 mb-8">
            <form id="agendaForm" method="post" class="space-y-4">
                <div>
                    <label for="agendaMessage" class="block text-sm font-medium text-gray-700 mb-1">New Agenda / Message</label>
                    <textarea id="agendaMessage" name="agendaMessage" rows="3" class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-primary focus:border-primary" placeholder="Type your agenda or message here..." required></textarea>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="bg-primary text-white px-5 py-2 rounded hover:bg-primary/90 font-semibold flex items-center gap-2">
                        <i class="ri-send-plane-2-line"></i> Send
                    </button>
                </div>
            </form>
        </div>
        <!-- Previous Messages (static example) -->
        <div class="bg-white rounded shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Previous Agendas & Messages</h3>
            <ul class="divide-y divide-gray-200 text-sm" id="messagesList">
                <li class="py-3">
                    <div class="flex items-center justify-between">
                        <span class="font-medium text-gray-700">Dr. Smith</span>
                        <span class="text-xs text-gray-400">2024-06-01 09:15</span>
                    </div>
                    <div class="mt-1 text-gray-600">Reminder: Staff meeting at 10:00 AM in the conference room.</div>
                </li>
                <li class="py-3">
                    <div class="flex items-center justify-between">
                        <span class="font-medium text-gray-700">Nurse Jane</span>
                        <span class="text-xs text-gray-400">2024-05-31 16:45</span>
                    </div>
                    <div class="mt-1 text-gray-600">Please update the inventory records before end of shift.</div>
                </li>
                <!-- More messages can be dynamically loaded here -->
            </ul>
        </div>
    </div>
</main>
<script>
// Placeholder for AJAX form submission (to be implemented)
document.getElementById('agendaForm').addEventListener('submit', function(e) {
    e.preventDefault();
    // You can add AJAX here to submit the message and update the list dynamically
    alert('Message sent! (Demo only)');
    this.reset();
});
</script>
