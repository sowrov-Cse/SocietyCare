<?php
declare(strict_types=1);
require __DIR__ . '/db.php';

// The standalone dashboard pages use their own endpoints.
if (!function_exists('csrf')) {
    http_response_code(410);
    exit('Use the current SocietyCare sign-in page.');
}

function back(string $message, bool $error = false, int $issueId = 0): never
{
    $_SESSION['flash'] = $message;
    $_SESSION['flash_error'] = $error;
    header('Location: index.php' . ($issueId ? '?issue=' . $issueId : ''));
    exit;
}

function required(string $name, int $limit = 500): string
{
    $value = trim((string)($_POST[$name] ?? ''));
    if ($value === '' || mb_strlen($value) > $limit) back('Please enter a valid ' . str_replace('_', ' ', $name) . '.', true);
    return $value;
}

function notify_account(int $recipient, int $issueId, string $message): void
{
    execute_sql('INSERT INTO Notification (recipient_id, issue_id, message) VALUES (?, ?, ?)', [$recipient, $issueId, $message]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) {
    back('Invalid request. Please try again.', true);
}

$action = (string)($_POST['action'] ?? '');

try {
    if ($action === 'login') {
        $phone = required('phone', 20);
        $password = required('password', 255);
        $account = row('SELECT user_id, password_hash FROM Account WHERE phone = ? AND is_active = 1', [$phone]);
        if (!$account || !password_verify($password, $account['password_hash'])) back('Incorrect phone or password.', true);
        session_regenerate_id(true);
        $_SESSION['user_id'] = $account['user_id'];
        back('Welcome back!');
    }

    if ($action === 'register') {
        $name = required('full_name', 100);
        $phone = required('phone', 20);
        $flat = required('house_flat', 80);
        $password = required('password', 255);
        if (mb_strlen($password) < 8) back('Password must have at least 8 characters.', true);
        if (row('SELECT user_id FROM Account WHERE phone = ?', [$phone])) back('That phone number is already registered.', true);
        $db->beginTransaction();
        execute_sql('INSERT INTO Account (full_name, phone, house_flat, password_hash) VALUES (?, ?, ?, ?)', [$name, $phone, $flat, password_hash($password, PASSWORD_DEFAULT)]);
        $id = (int)$db->lastInsertId();
        execute_sql("INSERT INTO AccountRole (user_id, role_code) VALUES (?, 'RESIDENT')", [$id]);
        $db->commit();
        session_regenerate_id(true);
        $_SESSION['user_id'] = $id;
        back('Account created. Welcome to SocietyCare!');
    }

    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        header('Location: index.php');
        exit;
    }

    $account = user();
    if (!$account) back('Please sign in first.', true);
    $userId = (int)$account['user_id'];

    if ($action === 'notification_read') {
        $notificationId = (int)($_POST['notification_id'] ?? 0);
        execute_sql('UPDATE Notification SET read_at = NOW() WHERE notification_id = ? AND recipient_id = ? AND read_at IS NULL', [$notificationId, $userId]);
        back('Notification marked as read.');
    }

    if ($action === 'report') {
        if (!has_role($account, 'RESIDENT')) back('Only residents can report issues.', true);
        $title = required('title', 160);
        $description = required('description', 5000);
        $location = (int)($_POST['location_id'] ?? 0);
        $category = (int)($_POST['category_id'] ?? 0);
        $priority = (string)($_POST['priority'] ?? 'MEDIUM');
        if (!$location || !$category || !in_array($priority, ['LOW', 'MEDIUM', 'HIGH', 'URGENT'], true)) back('Choose a valid category, location, and priority.', true);
        if (!row('SELECT 1 FROM Location WHERE location_id = ?', [$location]) || !row('SELECT 1 FROM Category WHERE category_id = ?', [$category])) back('Choose a valid category and location.', true);
        $tracking = 'SC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $db->beginTransaction();
        execute_sql('INSERT INTO Issue (tracking_no, title, description, reporter_id, location_id, category_id, priority) VALUES (?, ?, ?, ?, ?, ?, ?)', [$tracking, $title, $description, $userId, $location, $category, $priority]);
        $issueId = (int)$db->lastInsertId();
        execute_sql("INSERT INTO ProgressUpdate (issue_id, updated_by, status_code, note) VALUES (?, ?, 'OPEN', 'Issue reported')", [$issueId, $userId]);
        $db->commit();
        back('Issue ' . $tracking . ' reported.', false, $issueId);
    }

    $issueId = (int)($_POST['issue_id'] ?? 0);
    $issue = row('SELECT i.*, p.status_code FROM Issue i LEFT JOIN ProgressUpdate p ON p.update_id =
        (SELECT MAX(update_id) FROM ProgressUpdate WHERE issue_id = i.issue_id) WHERE i.issue_id = ?', [$issueId]);
    if (!$issue) back('Issue not found.', true);

    if ($action === 'support') {
        if (!has_role($account, 'RESIDENT')) back('Only residents can support issues.', true, $issueId);
        if (row('SELECT 1 FROM IssueSupport WHERE issue_id = ? AND resident_id = ?', [$issueId, $userId])) {
            execute_sql('DELETE FROM IssueSupport WHERE issue_id = ? AND resident_id = ?', [$issueId, $userId]);
        } else {
            execute_sql('INSERT INTO IssueSupport (issue_id, resident_id) VALUES (?, ?)', [$issueId, $userId]);
        }
        back('Support updated.', false, $issueId);
    }

    if ($action === 'comment') {
        $comment = required('comment', 3000);
        $db->beginTransaction();
        execute_sql('INSERT INTO Comment (issue_id, author_id, body) VALUES (?, ?, ?)', [$issueId, $userId, $comment]);
        if ((int)$issue['reporter_id'] !== $userId) notify_account((int)$issue['reporter_id'], $issueId, 'New comment on ' . $issue['tracking_no'] . '.');
        $db->commit();
        back('Comment added.', false, $issueId);
    }

    if ($action === 'assign') {
        if (!has_role($account, 'COMMITTEE')) back('Only committee members can assign work.', true, $issueId);
        $worker = (int)($_POST['worker_id'] ?? 0);
        $due = required('due_at', 30);
        if (!row("SELECT 1 FROM AccountRole WHERE user_id = ? AND role_code = 'WORKER'", [$worker]) || !strtotime($due) || strtotime($due) <= time()) back('Choose a worker and future due date.', true, $issueId);
        if (in_array($issue['status_code'], ['CLOSED', 'DUPLICATE', 'AWAITING_VERIFICATION'], true)) back('This issue cannot be assigned.', true, $issueId);
        $db->beginTransaction();
        execute_sql('UPDATE Assignment SET ended_at = NOW() WHERE issue_id = ? AND ended_at IS NULL', [$issueId]);
        execute_sql('INSERT INTO Assignment (issue_id, worker_id, assigned_by, due_at) VALUES (?, ?, ?, ?)', [$issueId, $worker, $userId, date('Y-m-d H:i:s', strtotime($due))]);
        execute_sql("INSERT INTO ProgressUpdate (issue_id, updated_by, status_code, note) VALUES (?, ?, 'ASSIGNED', 'Worker assigned')", [$issueId, $userId]);
        notify_account($worker, $issueId, 'You were assigned ' . $issue['tracking_no'] . '.');
        $db->commit();
        back('Worker assigned.', false, $issueId);
    }

    if ($action === 'progress') {
        $assignment = row('SELECT * FROM Assignment WHERE issue_id = ? AND ended_at IS NULL ORDER BY assignment_id DESC LIMIT 1', [$issueId]);
        if (!$assignment || (!has_role($account, 'COMMITTEE') && (int)$assignment['worker_id'] !== $userId)) back('Only the assigned worker or committee can update progress.', true, $issueId);
        $next = $issue['status_code'] === 'IN_PROGRESS' ? 'AWAITING_VERIFICATION' : 'IN_PROGRESS';
        if (!in_array($issue['status_code'], ['ASSIGNED', 'IN_PROGRESS', 'REOPENED'], true)) back('This issue cannot be updated now.', true, $issueId);
        $note = required('note', 3000);
        $db->beginTransaction();
        execute_sql('INSERT INTO ProgressUpdate (issue_id, updated_by, status_code, note) VALUES (?, ?, ?, ?)', [$issueId, $userId, $next, $note]);
        if ($next === 'AWAITING_VERIFICATION') execute_sql('UPDATE Assignment SET ended_at = NOW() WHERE assignment_id = ?', [$assignment['assignment_id']]);
        notify_account((int)$issue['reporter_id'], $issueId, $issue['tracking_no'] . ' is now ' . strtolower(str_replace('_', ' ', $next)) . '.');
        $db->commit();
        back('Progress updated.', false, $issueId);
    }

    if ($action === 'review') {
        if ((int)$issue['reporter_id'] !== $userId || $issue['status_code'] !== 'AWAITING_VERIFICATION') back('Only the reporter can verify completed work.', true, $issueId);
        $decision = (string)($_POST['decision'] ?? '');
        $reason = trim((string)($_POST['reason'] ?? ''));
        if (!in_array($decision, ['ACCEPT', 'REOPEN'], true) || ($decision === 'REOPEN' && $reason === '') || mb_strlen($reason) > 500) back('Enter a valid review and reason.', true, $issueId);
        $completion = row('SELECT update_id FROM ProgressUpdate WHERE issue_id = ? ORDER BY update_id DESC LIMIT 1', [$issueId]);
        $db->beginTransaction();
        execute_sql('INSERT INTO ResolutionReview (completion_update_id, reporter_id, decision, reason) VALUES (?, ?, ?, ?)', [$completion['update_id'], $userId, $decision, $reason ?: null]);
        execute_sql('INSERT INTO ProgressUpdate (issue_id, updated_by, status_code, note) VALUES (?, ?, ?, ?)', [$issueId, $userId, $decision === 'ACCEPT' ? 'CLOSED' : 'REOPENED', $reason ?: 'Repair accepted']);
        $db->commit();
        back('Review saved.', false, $issueId);
    }

    if ($action === 'duplicate') {
        if (!has_role($account, 'COMMITTEE') || $issue['status_code'] !== 'OPEN') back('Only an open issue can be linked by a committee member.', true, $issueId);
        $originalId = (int)($_POST['original_id'] ?? 0);
        $original = row('SELECT i.issue_id, i.tracking_no, p.status_code FROM Issue i
            LEFT JOIN ProgressUpdate p ON p.update_id = (SELECT MAX(update_id) FROM ProgressUpdate WHERE issue_id = i.issue_id)
            WHERE i.issue_id = ?', [$originalId]);
        if (!$original || $originalId === $issueId || $original['status_code'] === 'DUPLICATE') back('Choose a different, original issue.', true, $issueId);
        $db->beginTransaction();
        execute_sql('UPDATE Issue SET duplicate_of_id = ?, duplicate_linked_by = ?, duplicate_linked_at = NOW() WHERE issue_id = ?', [$originalId, $userId, $issueId]);
        execute_sql("INSERT INTO ProgressUpdate (issue_id, updated_by, status_code, note) VALUES (?, ?, 'DUPLICATE', ?)", [$issueId, $userId, 'Linked to ' . $original['tracking_no']]);
        notify_account((int)$issue['reporter_id'], $issueId, $issue['tracking_no'] . ' was linked to ' . $original['tracking_no'] . '.');
        $db->commit();
        back('Duplicate linked.', false, $issueId);
    }

    if ($action === 'deadline') {
        if (!has_role($account, 'COMMITTEE')) back('Only committee members can extend deadlines.', true, $issueId);
        $assignment = row('SELECT * FROM Assignment WHERE issue_id = ? AND ended_at IS NULL ORDER BY assignment_id DESC LIMIT 1', [$issueId]);
        if (!$assignment) back('No active assignment found.', true, $issueId);
        $newDue = required('new_due_at', 30);
        $reason = required('reason', 500);
        $newTime = strtotime($newDue);
        if (!$newTime || $newTime <= strtotime($assignment['due_at']) || $newTime <= time()) back('Choose a later future deadline.', true, $issueId);
        $db->beginTransaction();
        execute_sql('INSERT INTO DeadlineChange (assignment_id, changed_by, old_due_at, new_due_at, reason) VALUES (?, ?, ?, ?, ?)', [$assignment['assignment_id'], $userId, $assignment['due_at'], date('Y-m-d H:i:s', $newTime), $reason]);
        execute_sql('UPDATE Assignment SET due_at = ? WHERE assignment_id = ?', [date('Y-m-d H:i:s', $newTime), $assignment['assignment_id']]);
        notify_account((int)$assignment['worker_id'], $issueId, 'Deadline extended for ' . $issue['tracking_no'] . '.');
        $db->commit();
        back('Deadline extended.', false, $issueId);
    }

    if ($action === 'escalate') {
        if (!has_role($account, 'COMMITTEE')) back('Only committee members can escalate work.', true, $issueId);
        $assignment = row('SELECT * FROM Assignment WHERE issue_id = ? AND ended_at IS NULL ORDER BY assignment_id DESC LIMIT 1', [$issueId]);
        if (!$assignment || strtotime($assignment['due_at']) >= time()) back('Only overdue active work can be escalated.', true, $issueId);
        if (row('SELECT 1 FROM Escalation WHERE assignment_id = ? AND due_at_snapshot = ?', [$assignment['assignment_id'], $assignment['due_at']])) back('This deadline was already escalated.', true, $issueId);
        $note = required('note', 500);
        $db->beginTransaction();
        execute_sql('INSERT INTO Escalation (assignment_id, due_at_snapshot, note) VALUES (?, ?, ?)', [$assignment['assignment_id'], $assignment['due_at'], $note]);
        notify_account((int)$assignment['worker_id'], $issueId, 'Overdue work on ' . $issue['tracking_no'] . ' was escalated.');
        $db->commit();
        back('Overdue work escalated.', false, $issueId);
    }

    if ($action === 'estimate') {
        $assignment = row('SELECT * FROM Assignment WHERE issue_id = ? AND ended_at IS NULL ORDER BY assignment_id DESC LIMIT 1', [$issueId]);
        if (!$assignment || (int)$assignment['worker_id'] !== $userId || !in_array($issue['status_code'], ['ASSIGNED', 'IN_PROGRESS'], true)) back('Only the assigned worker can submit an estimate.', true, $issueId);
        $purpose = required('purpose', 255);
        $descriptions = $_POST['line_description'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        $unitCosts = $_POST['unit_cost'] ?? [];
        if (!is_array($descriptions) || !is_array($quantities) || !is_array($unitCosts)) back('Invalid estimate lines.', true, $issueId);
        $lines = [];
        foreach ($descriptions as $index => $description) {
            $description = trim((string)$description);
            if ($description === '') continue;
            $quantity = filter_var($quantities[$index] ?? null, FILTER_VALIDATE_FLOAT);
            $unitCost = filter_var($unitCosts[$index] ?? null, FILTER_VALIDATE_FLOAT);
            if (mb_strlen($description) > 255 || $quantity === false || $quantity <= 0 || $unitCost === false || $unitCost < 0) back('Enter valid item descriptions, quantities, and costs.', true, $issueId);
            $lines[] = [$description, $quantity, $unitCost];
        }
        if (!$lines || count($lines) > 5) back('Add between 1 and 5 estimate lines.', true, $issueId);
        $db->beginTransaction();
        execute_sql('INSERT INTO RepairEstimate (issue_id, submitted_by, purpose) VALUES (?, ?, ?)', [$issueId, $userId, $purpose]);
        $estimateId = (int)$db->lastInsertId();
        foreach ($lines as $index => $line) execute_sql('INSERT INTO EstimateLine (estimate_id, line_no, description, quantity, unit_cost) VALUES (?, ?, ?, ?, ?)', [$estimateId, $index + 1, ...$line]);
        foreach (rows("SELECT user_id FROM AccountRole WHERE role_code = 'COMMITTEE'") as $member) notify_account((int)$member['user_id'], $issueId, 'Estimate for ' . $issue['tracking_no'] . ' needs review.');
        $db->commit();
        back('Estimate submitted.', false, $issueId);
    }

    if ($action === 'estimate_decision') {
        if (!has_role($account, 'COMMITTEE')) back('Only committee members can review estimates.', true, $issueId);
        $estimateId = (int)($_POST['estimate_id'] ?? 0);
        $estimate = row('SELECT e.submitted_by, d.outcome FROM RepairEstimate e LEFT JOIN EstimateDecision d ON d.estimate_id = e.estimate_id WHERE e.estimate_id = ? AND e.issue_id = ?', [$estimateId, $issueId]);
        if (!$estimate || $estimate['outcome']) back('Estimate not found or already reviewed.', true, $issueId);
        $outcome = (string)($_POST['outcome'] ?? '');
        $reason = trim((string)($_POST['reason'] ?? ''));
        if (!in_array($outcome, ['APPROVED', 'REJECTED'], true) || ($outcome === 'REJECTED' && $reason === '') || mb_strlen($reason) > 500) back('Enter a valid decision and reason.', true, $issueId);
        $db->beginTransaction();
        execute_sql('INSERT INTO EstimateDecision (estimate_id, reviewed_by, outcome, reason) VALUES (?, ?, ?, ?)', [$estimateId, $userId, $outcome, $reason ?: null]);
        notify_account((int)$estimate['submitted_by'], $issueId, 'Your estimate for ' . $issue['tracking_no'] . ' was ' . strtolower($outcome) . '.');
        $db->commit();
        back('Estimate decision saved.', false, $issueId);
    }

    if ($action === 'expense') {
        $estimateId = (int)($_POST['estimate_id'] ?? 0);
        $estimate = row('SELECT e.submitted_by, d.outcome FROM RepairEstimate e JOIN EstimateDecision d ON d.estimate_id = e.estimate_id WHERE e.estimate_id = ? AND e.issue_id = ?', [$estimateId, $issueId]);
        if (!$estimate || $estimate['outcome'] !== 'APPROVED') back('Choose an approved estimate.', true, $issueId);
        if (!has_role($account, 'COMMITTEE') && (int)$estimate['submitted_by'] !== $userId) back('You cannot record this expense.', true, $issueId);
        $description = required('description', 255);
        $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $spentOn = required('spent_on', 10);
        $date = DateTime::createFromFormat('!Y-m-d', $spentOn);
        if ($amount === false || $amount <= 0 || !$date || $date->format('Y-m-d') !== $spentOn) back('Enter a valid amount and date.', true, $issueId);
        execute_sql('INSERT INTO ActualExpense (estimate_id, recorded_by, description, amount, spent_on) VALUES (?, ?, ?, ?, ?)', [$estimateId, $userId, $description, $amount, $spentOn]);
        back('Expense recorded.', false, $issueId);
    }

    back('Unknown action.', true, $issueId);
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    error_log($error->getMessage());
    back('Could not save your changes. Please check the details and try again.', true);
}
