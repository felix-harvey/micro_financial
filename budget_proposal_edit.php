<?php
// FILE: budget_proposal_edit.php
session_start();
require_once __DIR__ . '/database.php';

// Check auth
if (empty($_SESSION['user_id'])) {
    echo '<div class="p-4 text-red-500">Session expired. Please login again.</div>';
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$proposal_id = isset($_GET['proposal_id']) ? (int)$_GET['proposal_id'] : 0;

if ($proposal_id <= 0) {
    echo '<div class="p-4 text-red-500">Invalid Proposal ID.</div>';
    exit;
}

try {
    $database = new Database();
    $db = $database->getConnection();

    // 1. Get Proposal Details (Join with Departments to get the name)
    $stmt = $db->prepare("
        SELECT bp.*, d.name as department_name 
        FROM budget_proposals bp
        LEFT JOIN departments d ON bp.department = d.id
        WHERE bp.id = ? AND bp.submitted_by = ?
    ");
    $stmt->execute([$proposal_id, $user_id]);
    $proposal = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$proposal) {
        echo '<div class="p-4 text-red-500">Proposal not found or access denied.</div>';
        exit;
    }

} catch (Exception $e) {
    echo '<div class="p-4 text-red-500">Database Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    exit;
}
?>

<form method="POST" action="budget_proposal.php" class="p-2">
    <input type="hidden" name="update_proposal" value="1">
    <input type="hidden" name="proposal_id" value="<?= $proposal['id'] ?>">
    
    <input type="hidden" name="department" value="<?= $proposal['department'] ?>">
    <input type="hidden" name="fiscal_year" value="<?= $proposal['fiscal_year'] ?>">
    <input type="hidden" name="total_amount" value="<?= $proposal['total_amount'] ?>">

    <div class="space-y-5">
        
        <div>
            <label class="block text-sm font-bold text-gray-800 mb-2">Budget Title</label>
            <input type="text" name="title" 
                   value="<?= htmlspecialchars($proposal['title']) ?>"
                   class="w-full px-4 py-2 border border-brand-primary rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent text-gray-900 font-semibold bg-white" 
                   placeholder="Enter budget title..."
                   required>
            <p class="text-xs text-brand-primary mt-1"><i class="fas fa-pen"></i> You can edit this field.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-500 mb-2">Department</label>
                <div class="w-full px-4 py-2 border border-gray-200 rounded-lg bg-gray-100 text-gray-600 cursor-not-allowed">
                    <?= htmlspecialchars($proposal['department_name'] ?? 'Unknown Dept') ?>
                    <i class="fas fa-lock float-right text-gray-400 mt-1"></i>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-500 mb-2">Fiscal Year</label>
                <div class="w-full px-4 py-2 border border-gray-200 rounded-lg bg-gray-100 text-gray-600 cursor-not-allowed">
                    <?= htmlspecialchars($proposal['fiscal_year']) ?>
                    <i class="fas fa-lock float-right text-gray-400 mt-1"></i>
                </div>
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-500 mb-2">Allocated Amount</label>
            <div class="w-full px-4 py-2 border border-gray-200 rounded-lg bg-gray-100 text-gray-600 font-mono cursor-not-allowed">
                ₱<?= number_format((float)$proposal['total_amount'], 2) ?>
                <i class="fas fa-lock float-right text-gray-400 mt-1"></i>
            </div>
            <p class="text-xs text-gray-400 mt-1">Amount cannot be changed once allocated.</p>
        </div>

        <div class="flex justify-end gap-3 pt-6 border-t border-gray-100 mt-4">
            <button type="button" 
                    onclick="document.getElementById('edit-proposal-modal').style.display='none'; document.body.style.overflow='auto';"
                    class="px-5 py-2.5 bg-gray-100 text-gray-700 font-medium rounded-lg hover:bg-gray-200 transition">
                Cancel
            </button>
            
            <button type="submit" class="px-5 py-2.5 bg-brand-primary text-white font-medium rounded-lg hover:bg-brand-primary-hover transition shadow-sm">
                <i class="fas fa-save mr-2"></i> Save Changes
            </button>
        </div>
    </div>
</form>

<script>
    // Re-initialize any close buttons inside the modal content (redundancy check)
    document.querySelectorAll('#edit-proposal-modal .close-modal').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('edit-proposal-modal').style.display = 'none';
            document.body.style.overflow = 'auto';
        });
    });
</script>