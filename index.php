<?php
declare(strict_types=1);

// All page markup and CSS live in index.html. This file only loads data and
// fills the HTML placeholders before sending the page to the browser.
$html = file_get_contents(__DIR__ . '/index.html');
if ($html === false) exit('Missing index.html');

// The current sign-in page is standalone and uses login.php for authentication.
if (!str_contains($html, '<template data-name="guest">')) {
    header('Location: index.html');
    exit;
}

require __DIR__ . '/db.php';

function template(string $name, array $values = []): string
{
    global $html;
    $pattern = '~<template data-name="' . preg_quote($name, '~') . '">(.*?)</template>~s';
    if (!preg_match($pattern, $html, $match)) return '';
    $result = $match[1];
    foreach ($values as $key => $value) $result = str_replace('{{' . $key . '}}', (string)$value, $result);
    return $result;
}

function page(string $body): never
{
    global $html;
    $output = preg_replace('~\s*<template data-name="[^"]+">.*?</template>~s', '', $html);
    echo str_replace('{{BODY}}', $body, $output ?? $html);
    exit;
}

function label(string $value): string { return ucwords(strtolower(str_replace('_', ' ', $value))); }
function date_label(?string $value): string { return $value ? date('d M Y', strtotime($value)) : '—'; }

$account = user();
$view = (string)($_GET['view'] ?? 'home');
$issueId = (int)($_GET['issue'] ?? 0);
$message = (string)($_SESSION['flash'] ?? '');
$error = (bool)($_SESSION['flash_error'] ?? false);
unset($_SESSION['flash'], $_SESSION['flash_error']);
$flash = $message ? template('flash', ['ERROR' => $error ? 'error' : '', 'MESSAGE' => clean($message)]) : '';
$token = csrf();

if (!$account) {
    $form = template($view === 'register' ? 'register' : 'login', ['CSRF' => $token]);
    page(template('guest', ['FLASH' => $flash, 'FORM' => $form]));
}

$isResident = has_role($account, 'RESIDENT');
$isCommittee = has_role($account, 'COMMITTEE');
$isWorker = has_role($account, 'WORKER');
$userId = (int)$account['user_id'];
$reportButton = $isResident ? template('report_button') : '';
$reportLink = $isResident ? template('report_link', ['NAV_REPORT' => $view === 'report' ? 'active' : '']) : '';
$adminLink = $isCommittee ? template('admin_link', ['NAV_ADMIN' => $view === 'admin' ? 'active' : '']) : '';
$unread = row('SELECT COUNT(*) AS total FROM Notification WHERE recipient_id = ? AND read_at IS NULL', [$userId]);
$unreadCount = (int)$unread['total'];
$content = '';
$breadcrumb = 'Overview';

if ($issueId > 0) {
    $issue = row('SELECT i.*, c.category_name, l.block_name, l.road_name, a.full_name AS reporter_name,
        p.status_code FROM Issue i JOIN Category c ON c.category_id = i.category_id
        JOIN Location l ON l.location_id = i.location_id JOIN Account a ON a.user_id = i.reporter_id
        LEFT JOIN ProgressUpdate p ON p.update_id = (SELECT MAX(update_id) FROM ProgressUpdate WHERE issue_id = i.issue_id)
        WHERE i.issue_id = ?', [$issueId]);
    if ($issue) {
        $breadcrumb = $issue['tracking_no'];
        $assignment = row('SELECT a.*, w.full_name AS worker_name FROM Assignment a JOIN Account w ON w.user_id = a.worker_id
            WHERE a.issue_id = ? AND a.ended_at IS NULL ORDER BY a.assignment_id DESC LIMIT 1', [$issueId]);
        $updates = rows('SELECT p.status_code, p.note, p.created_at, a.full_name FROM ProgressUpdate p
            JOIN Account a ON a.user_id = p.updated_by WHERE p.issue_id = ? ORDER BY p.update_id DESC', [$issueId]);
        $comments = rows('SELECT c.body, c.posted_at, a.full_name FROM Comment c
            JOIN Account a ON a.user_id = c.author_id WHERE c.issue_id = ? ORDER BY c.comment_id', [$issueId]);
        $deadlineChanges = rows('SELECT d.old_due_at, d.new_due_at, d.reason, d.changed_at, a.full_name
            FROM DeadlineChange d JOIN Assignment ass ON ass.assignment_id = d.assignment_id
            JOIN Account a ON a.user_id = d.changed_by WHERE ass.issue_id = ? ORDER BY d.change_id DESC', [$issueId]);
        $escalations = rows('SELECT e.note, e.raised_at, e.due_at_snapshot FROM Escalation e
            JOIN Assignment a ON a.assignment_id = e.assignment_id WHERE a.issue_id = ? ORDER BY e.escalation_id DESC', [$issueId]);
        $updateHtml = '';
        foreach ($updates as $update) $updateHtml .= template('entry', [
            'TITLE' => clean(label($update['status_code'])), 'AUTHOR' => clean($update['full_name']),
            'DATE' => date_label($update['created_at']), 'TEXT' => clean($update['note'] ?? ''),
        ]);
        $commentHtml = '';
        foreach ($comments as $comment) $commentHtml .= template('entry', [
            'TITLE' => clean($comment['full_name']), 'AUTHOR' => 'Resident discussion',
            'DATE' => date_label($comment['posted_at']), 'TEXT' => nl2br(clean($comment['body'])),
        ]);
        if ($commentHtml === '') $commentHtml = template('no_comments');

        $deadlineHtml = '';
        foreach ($deadlineChanges as $change) $deadlineHtml .= template('entry', [
            'TITLE' => 'Deadline extended', 'AUTHOR' => clean($change['full_name']),
            'DATE' => date_label($change['changed_at']),
            'TEXT' => clean($change['reason']) . ' (' . date_label($change['old_due_at']) . ' → ' . date_label($change['new_due_at']) . ')',
        ]);
        $escalationHtml = '';
        foreach ($escalations as $escalation) $escalationHtml .= template('entry', [
            'TITLE' => 'Escalated', 'AUTHOR' => 'Committee', 'DATE' => date_label($escalation['raised_at']),
            'TEXT' => clean($escalation['note'] ?? 'Overdue maintenance work.'),
        ]);

        $estimateHtml = '';
        $estimates = rows('SELECT e.estimate_id, e.purpose, e.submitted_at, e.submitted_by,
            a.full_name, d.outcome, d.reason FROM RepairEstimate e
            JOIN Account a ON a.user_id = e.submitted_by
            LEFT JOIN EstimateDecision d ON d.estimate_id = e.estimate_id
            WHERE e.issue_id = ? ORDER BY e.estimate_id DESC', [$issueId]);
        foreach ($estimates as $estimate) {
            $lineHtml = '';
            $total = 0;
            foreach (rows('SELECT description, quantity, unit_cost FROM EstimateLine WHERE estimate_id = ? ORDER BY line_no', [$estimate['estimate_id']]) as $line) {
                $lineTotal = (float)$line['quantity'] * (float)$line['unit_cost'];
                $total += $lineTotal;
                $lineHtml .= template('cost_row', [
                    'DESCRIPTION' => clean($line['description']), 'QUANTITY' => clean((string)$line['quantity']),
                    'AMOUNT' => number_format($lineTotal, 2),
                ]);
            }
            $expenseHtml = '';
            foreach (rows('SELECT description, amount, spent_on FROM ActualExpense WHERE estimate_id = ? ORDER BY expense_id DESC', [$estimate['estimate_id']]) as $expense) {
                $expenseHtml .= template('expense_row', [
                    'DESCRIPTION' => clean($expense['description']), 'DATE' => date_label($expense['spent_on']),
                    'AMOUNT' => number_format((float)$expense['amount'], 2),
                ]);
            }
            $decisionForm = $isCommittee && !$estimate['outcome'] ? template('estimate_decision_form', [
                'CSRF' => $token, 'ISSUE_ID' => $issueId, 'ESTIMATE_ID' => (int)$estimate['estimate_id'],
            ]) : '';
            $expenseForm = $estimate['outcome'] === 'APPROVED' && ($isCommittee || (int)$estimate['submitted_by'] === $userId)
                ? template('expense_form', ['CSRF' => $token, 'ISSUE_ID' => $issueId, 'ESTIMATE_ID' => (int)$estimate['estimate_id']]) : '';
            $estimateHtml .= template('estimate_card', [
                'PURPOSE' => clean($estimate['purpose']), 'AUTHOR' => clean($estimate['full_name']),
                'DATE' => date_label($estimate['submitted_at']), 'LINE_ROWS' => $lineHtml,
                'TOTAL' => number_format($total, 2), 'OUTCOME' => clean(label($estimate['outcome'] ?? 'PENDING')),
                'REASON' => $estimate['reason'] ? clean($estimate['reason']) : '',
                'EXPENSES' => $expenseHtml, 'DECISION_FORM' => $decisionForm, 'EXPENSE_FORM' => $expenseForm,
            ]);
        }
        if ($estimateHtml === '') $estimateHtml = template('no_estimates');

        $duplicateText = '';
        if ($issue['duplicate_of_id']) {
            $original = row('SELECT tracking_no FROM Issue WHERE issue_id = ?', [$issue['duplicate_of_id']]);
            if ($original) $duplicateText = template('duplicate_info', ['ID' => (int)$issue['duplicate_of_id'], 'TRACKING' => clean($original['tracking_no'])]);
        }

        $actions = '';
        if ($isResident) {
            $support = row('SELECT COUNT(*) AS total FROM IssueSupport WHERE issue_id = ?', [$issueId]);
            $supported = row('SELECT 1 FROM IssueSupport WHERE issue_id = ? AND resident_id = ?', [$issueId, $userId]);
            $actions .= template('support_form', ['CSRF' => $token, 'ID' => $issueId,
                'COUNT' => (int)$support['total'], 'BUTTON' => $supported ? 'Remove support' : 'Support this issue']);
        }
        if ($isCommittee && !in_array($issue['status_code'], ['CLOSED', 'DUPLICATE', 'AWAITING_VERIFICATION'], true)) {
            $workerOptions = '';
            foreach (rows("SELECT a.user_id, a.full_name FROM Account a JOIN AccountRole r ON r.user_id = a.user_id WHERE r.role_code = 'WORKER' AND a.is_active = 1 ORDER BY a.full_name") as $worker) {
                $workerOptions .= template('option', ['VALUE' => (int)$worker['user_id'], 'LABEL' => clean($worker['full_name'])]);
            }
            $actions .= template('assign_form', ['CSRF' => $token, 'ID' => $issueId, 'WORKERS' => $workerOptions]);
        }
        if ($isCommittee && $issue['status_code'] === 'OPEN') {
            $originalOptions = '';
            foreach (rows("SELECT i.issue_id, i.tracking_no, i.title FROM Issue i
                LEFT JOIN ProgressUpdate p ON p.update_id = (SELECT MAX(update_id) FROM ProgressUpdate WHERE issue_id = i.issue_id)
                WHERE i.issue_id <> ? AND p.status_code <> 'DUPLICATE' ORDER BY i.issue_id DESC LIMIT 100", [$issueId]) as $original) {
                $originalOptions .= template('option', ['VALUE' => (int)$original['issue_id'], 'LABEL' => clean($original['tracking_no'] . ' · ' . $original['title'])]);
            }
            if ($originalOptions !== '') $actions .= template('duplicate_form', ['CSRF' => $token, 'ID' => $issueId, 'ORIGINAL_OPTIONS' => $originalOptions]);
        }
        if ($isCommittee && $assignment) {
            $actions .= template('deadline_form', ['CSRF' => $token, 'ID' => $issueId]);
            if (strtotime($assignment['due_at']) < time()) {
                $alreadyEscalated = row('SELECT 1 FROM Escalation WHERE assignment_id = ? AND due_at_snapshot = ?', [$assignment['assignment_id'], $assignment['due_at']]);
                if (!$alreadyEscalated) $actions .= template('escalate_form', ['CSRF' => $token, 'ID' => $issueId]);
            }
        }
        if ($assignment && (int)$assignment['worker_id'] === $userId && in_array($issue['status_code'], ['ASSIGNED', 'IN_PROGRESS'], true)) {
            $actions .= template('estimate_form', ['CSRF' => $token, 'ID' => $issueId]);
        }
        if ($assignment && ($isCommittee || (int)$assignment['worker_id'] === $userId) && in_array($issue['status_code'], ['ASSIGNED', 'IN_PROGRESS', 'REOPENED'], true)) {
            $actions .= template('progress_form', ['CSRF' => $token, 'ID' => $issueId,
                'LABEL' => $issue['status_code'] === 'IN_PROGRESS' ? 'Mark ready for verification' : 'Start work']);
        }
        if ((int)$issue['reporter_id'] === $userId && $issue['status_code'] === 'AWAITING_VERIFICATION') {
            $actions .= template('review_form', ['CSRF' => $token, 'ID' => $issueId]);
        }
        if ($actions === '') $actions = template('no_actions');
        $assignmentText = $assignment ? template('assignment_info', ['WORKER' => clean($assignment['worker_name']), 'DUE' => date_label($assignment['due_at'])]) : '';
        $content = template('detail', [
            'CSRF' => $token, 'ID' => $issueId, 'TRACKING' => clean($issue['tracking_no']),
            'TITLE' => clean($issue['title']), 'STATUS' => clean($issue['status_code'] ?? 'OPEN'),
            'STATUS_LABEL' => clean(label($issue['status_code'] ?? 'OPEN')),
            'PRIORITY' => clean(label($issue['priority'])),
            'DESCRIPTION' => nl2br(clean($issue['description'])), 'CATEGORY' => clean($issue['category_name']),
            'LOCATION' => clean($issue['block_name'] . ', ' . $issue['road_name']),
            'REPORTER' => clean($issue['reporter_name']), 'DATE' => date_label($issue['created_at']),
            'ASSIGNMENT' => $assignmentText, 'DUPLICATE_INFO' => $duplicateText,
            'UPDATES' => $updateHtml, 'DEADLINE_HISTORY' => $deadlineHtml, 'ESCALATIONS' => $escalationHtml,
            'ESTIMATES' => $estimateHtml, 'COMMENTS' => $commentHtml, 'ACTIONS' => $actions,
        ]);
    }
}

if ($content === '' && $view === 'report' && $isResident) {
    $categoryOptions = '';
    foreach (rows('SELECT category_id, category_name FROM Category ORDER BY category_name') as $category) {
        $categoryOptions .= template('option', ['VALUE' => (int)$category['category_id'], 'LABEL' => clean($category['category_name'])]);
    }
    $locationOptions = '';
    foreach (rows('SELECT location_id, block_name, road_name FROM Location ORDER BY block_name') as $location) {
        $locationOptions .= template('option', ['VALUE' => (int)$location['location_id'], 'LABEL' => clean($location['block_name'] . ' · ' . $location['road_name'])]);
    }
    $content = template('report', ['CSRF' => $token, 'CATEGORIES' => $categoryOptions, 'LOCATIONS' => $locationOptions]);
    $breadcrumb = 'Report an issue';
}

if ($content === '' && $view === 'notifications') {
    $breadcrumb = 'Notifications';
    $notificationRows = '';
    foreach (rows('SELECT notification_id, issue_id, message, created_at, read_at FROM Notification
        WHERE recipient_id = ? ORDER BY notification_id DESC LIMIT 50', [$userId]) as $notification) {
        $notificationRows .= template('notification_row', [
            'MESSAGE' => clean($notification['message']), 'DATE' => date_label($notification['created_at']),
            'STATE' => $notification['read_at'] ? 'Read' : 'New',
            'ISSUE_LINK' => $notification['issue_id'] ? template('notification_issue_link', ['ID' => (int)$notification['issue_id']]) : '',
            'READ_BUTTON' => $notification['read_at'] ? '' : template('notification_read_form', ['CSRF' => $token, 'ID' => (int)$notification['notification_id']]),
        ]);
    }
    $content = template('notifications', ['NOTIFICATION_ROWS' => $notificationRows ?: template('no_notifications')]);
}

if ($content === '' && $view === 'admin') {
    $breadcrumb = 'Administrator';
    if (!$isCommittee) {
        http_response_code(403);
        $content = template('access_denied');
    } else {
        $queue = rows("SELECT i.issue_id, i.tracking_no, i.title, i.priority, l.block_name,
            p.status_code, a.due_at, a.ended_at, w.full_name AS worker_name
            FROM Issue i JOIN Location l ON l.location_id = i.location_id
            LEFT JOIN ProgressUpdate p ON p.update_id = (SELECT MAX(update_id) FROM ProgressUpdate WHERE issue_id = i.issue_id)
            LEFT JOIN Assignment a ON a.assignment_id = (SELECT MAX(assignment_id) FROM Assignment WHERE issue_id = i.issue_id)
            LEFT JOIN Account w ON w.user_id = a.worker_id
            WHERE p.status_code NOT IN ('CLOSED', 'DUPLICATE')
            ORDER BY FIELD(i.priority, 'URGENT', 'HIGH', 'MEDIUM', 'LOW'), i.issue_id DESC");
        $adminRows = '';
        $unassigned = 0;
        $overdue = 0;
        foreach ($queue as $item) {
            $activeAssignment = $item['worker_name'] && $item['ended_at'] === null;
            $needsAssignment = in_array($item['status_code'], ['OPEN', 'REOPENED'], true) && !$activeAssignment;
            $isOverdue = $activeAssignment && strtotime($item['due_at']) < time();
            if ($needsAssignment) $unassigned++;
            if ($isOverdue) $overdue++;
            $flag = $isOverdue ? 'Overdue' : ($needsAssignment ? 'Needs assignment' : '');
            $adminRows .= template('admin_row', [
                'ID' => (int)$item['issue_id'], 'TITLE' => clean($item['title']),
                'TRACKING' => clean($item['tracking_no']), 'LOCATION' => clean($item['block_name']),
                'PRIORITY' => clean(label($item['priority'])), 'STATUS' => clean($item['status_code']),
                'STATUS_LABEL' => clean(label($item['status_code'])), 'FLAG' => $flag,
                'WORKER' => $item['worker_name'] ? clean($item['worker_name']) : 'Unassigned',
                'DUE' => $item['due_at'] ? 'Due ' . date_label($item['due_at']) : 'No deadline',
            ]);
        }
        if ($adminRows === '') $adminRows = template('admin_empty');
        $workerCount = row("SELECT COUNT(DISTINCT a.user_id) AS total FROM Account a JOIN AccountRole r ON r.user_id = a.user_id WHERE r.role_code = 'WORKER' AND a.is_active = 1");
        $content = template('admin', [
            'OPEN_COUNT' => count($queue), 'UNASSIGNED_COUNT' => $unassigned,
            'OVERDUE_COUNT' => $overdue, 'WORKER_COUNT' => (int)$workerCount['total'],
            'ADMIN_ROWS' => $adminRows,
        ]);
    }
}

if ($content === '') {
    $search = trim((string)($_GET['search'] ?? ''));
    $status = trim((string)($_GET['status'] ?? ''));
    $conditions = ['1=1'];
    $values = [];
    if ($search !== '') {
        $conditions[] = '(i.title LIKE ? OR i.tracking_no LIKE ?)';
        $values[] = '%' . $search . '%';
        $values[] = '%' . $search . '%';
    }
    if ($status !== '') { $conditions[] = 'p.status_code = ?'; $values[] = $status; }
    if ($view === 'mine') {
        $conditions[] = $isWorker && !$isResident
            ? 'EXISTS (SELECT 1 FROM Assignment aa WHERE aa.issue_id = i.issue_id AND aa.worker_id = ?)'
            : 'i.reporter_id = ?';
        $values[] = $userId;
    }
    $issues = rows('SELECT i.issue_id, i.tracking_no, i.title, i.priority, i.created_at,
        c.category_name, l.block_name, p.status_code,
        (SELECT COUNT(*) FROM IssueSupport s WHERE s.issue_id = i.issue_id) AS supporters
        FROM Issue i JOIN Category c ON c.category_id = i.category_id JOIN Location l ON l.location_id = i.location_id
        LEFT JOIN ProgressUpdate p ON p.update_id = (SELECT MAX(update_id) FROM ProgressUpdate WHERE issue_id = i.issue_id)
        WHERE ' . implode(' AND ', $conditions) . ' ORDER BY i.issue_id DESC LIMIT 100', $values);
    $issueHtml = '';
    foreach ($issues as $issue) $issueHtml .= template('issue_row', [
        'ID' => (int)$issue['issue_id'], 'TITLE' => clean($issue['title']),
        'TRACKING' => clean($issue['tracking_no']), 'BLOCK' => clean($issue['block_name']),
        'DATE' => date_label($issue['created_at']), 'SUPPORTERS' => (int)$issue['supporters'],
        'STATUS' => clean($issue['status_code'] ?? 'OPEN'),
        'STATUS_LABEL' => clean(label($issue['status_code'] ?? 'OPEN')),
    ]);
    if ($issueHtml === '') $issueHtml = template('no_issues');
    $stats = ['total' => 0, 'active' => 0, 'progress' => 0, 'closed' => 0];
    foreach (rows('SELECT p.status_code, COUNT(*) AS total FROM Issue i LEFT JOIN ProgressUpdate p
        ON p.update_id = (SELECT MAX(update_id) FROM ProgressUpdate WHERE issue_id = i.issue_id)
        GROUP BY p.status_code') as $count) {
        $number = (int)$count['total'];
        $stats['total'] += $number;
        if (in_array($count['status_code'], ['OPEN', 'ASSIGNED', 'REOPENED'], true)) $stats['active'] += $number;
        if (in_array($count['status_code'], ['IN_PROGRESS', 'AWAITING_VERIFICATION'], true)) $stats['progress'] += $number;
        if ($count['status_code'] === 'CLOSED') $stats['closed'] += $number;
    }
    $statusOptions = template('status_option', ['VALUE' => '', 'SELECTED' => '', 'LABEL' => 'All statuses']);
    foreach (['OPEN', 'ASSIGNED', 'IN_PROGRESS', 'AWAITING_VERIFICATION', 'CLOSED', 'REOPENED', 'DUPLICATE'] as $choice) {
        $statusOptions .= template('status_option', ['VALUE' => $choice, 'SELECTED' => $status === $choice ? 'selected' : '', 'LABEL' => clean(label($choice))]);
    }
    $breadcrumb = $view === 'mine' ? 'My issues' : 'Overview';
    $content = template('dashboard', [
        'HEADING' => $view === 'mine' ? 'Your work' : 'Good to see you, ' . clean(explode(' ', $account['full_name'])[0]) . '.',
        'REPORT_BUTTON' => $reportButton, 'TOTAL' => $stats['total'], 'ACTIVE' => $stats['active'],
        'PROGRESS' => $stats['progress'], 'CLOSED' => $stats['closed'],
        'LIST_HEADING' => $view === 'mine' ? 'Your issues' : 'Recent issues', 'VIEW' => clean($view),
        'SEARCH' => clean($search), 'STATUS_OPTIONS' => $statusOptions, 'ISSUES' => $issueHtml,
    ]);
}

page(template('app', [
    'MINE_LABEL' => $isWorker && !$isResident ? 'Assigned work' : 'My reports',
    'NAV_OVERVIEW' => $view === 'home' && $issueId === 0 ? 'active' : '',
    'NAV_ALL' => $view === 'all' || $issueId > 0 ? 'active' : '',
    'NAV_MINE' => $view === 'mine' ? 'active' : '',
    'NAV_NOTIFICATIONS' => $view === 'notifications' ? 'active' : '',
    'REPORT_LINK' => $reportLink, 'ADMIN_LINK' => $adminLink, 'USER_NAME' => clean($account['full_name']),
    'ROLE' => clean(implode(' / ', $account['role_names'])),
    'CSRF' => $token, 'BREADCRUMB' => clean($breadcrumb), 'UNREAD_COUNT' => $unreadCount ? '(' . $unreadCount . ')' : '',
    'FLASH' => $flash, 'CONTENT' => $content,
]));
