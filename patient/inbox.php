<?php
include '../includep/header.php';
?>
<main class="flex-1 overflow-y-auto bg-gray-50 p-6 ml-16 md:ml-64 mt-[56px]">
    <div class="max-w-6xl mx-auto">
        <h2 class="text-2xl font-bold mb-6 text-gray-800">Inbox</h2>
        <div class="bg-white rounded shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">Messages from Staff</h3>
            <ul class="divide-y divide-gray-200 text-sm" id="messagesList">
                <!-- If there are no messages, show a clean empty state or a 'No messages' note -->
                <li class="py-6 text-center text-gray-400">No messages</li>
            </ul>
        </div>
    </div>
</main>
<?php
include '../includep/footer.php';
?>
