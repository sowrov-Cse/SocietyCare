<?php
session_start();

require_once "db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: index.html");
    exit;
}

$roles = $_SESSION["roles"] ?? [$_SESSION["role"] ?? ""];

if (!in_array("WORKER", $roles, true)) {
    http_response_code(403);
    exit("Access denied. Maintenance worker account required.");
}

$userId = (int) $_SESSION["user_id"];
$userName = htmlspecialchars($_SESSION["full_name"] ?? "Worker");

$message = "";
$messageType = "success";

// Handle task progress updates
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $assignmentId = filter_input(INPUT_POST, "assignment_id", FILTER_VALIDATE_INT);
    $newStatus = $_POST["status"] ?? "";
    $note = $_POST["note"] ?? "";

    $allowedTransitions = [
        "IN_PROGRESS" => "ASSIGNED",
        "AWAITING_VERIFICATION" => "IN_PROGRESS"
    ];

    if (
        !is_string($newStatus) || !isset($allowedTransitions[$newStatus]) ||
        !is_int($assignmentId) || $assignmentId <= 0 ||
        !is_string($note)
    ) {
        $message = "Invalid task update.";
        $messageType = "error";

    } else {

        $note = trim($note);

        try {
            $conn->begin_transaction();

            // Verify task ownership and current status
            $check = $conn->prepare("
                SELECT
                    a.issue_id,
                    a.assignment_id,
                    pu.status_code
                FROM Assignment a
                INNER JOIN ProgressUpdate pu
                    ON pu.update_id = (
                        SELECT MAX(p2.update_id)
                        FROM ProgressUpdate p2
                        WHERE p2.issue_id = a.issue_id
                    )
                WHERE a.assignment_id = ?
                  AND a.worker_id = ?
                  AND a.ended_at IS NULL
                FOR UPDATE
            ");

            $check->bind_param("ii", $assignmentId, $userId);
            $check->execute();

            $task = $check->get_result()->fetch_assoc();
            $check->close();

            if (!$task) {
                throw new Exception("Task not found or not assigned to you.");
            }

            $expectedStatus = $allowedTransitions[$newStatus];

            if ($task["status_code"] !== $expectedStatus) {
                throw new Exception("This task status has already changed. Refresh and try again.");
            }

            // Add progress update
            $stmt = $conn->prepare("
                INSERT INTO ProgressUpdate
                (issue_id, updated_by, status_code, note)
                VALUES (?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "iiss",
                $task["issue_id"],
                $userId,
                $newStatus,
                $note
            );

            $stmt->execute();
            $stmt->close();

            // Notify the resident who reported the issue
            $notify = $conn->prepare("
                INSERT INTO Notification
                (recipient_id, issue_id, message)
                SELECT reporter_id, issue_id, ?
                FROM Issue
                WHERE issue_id = ?
            ");

            $notification = "Your issue has been updated to " .
                str_replace("_", " ", $newStatus) . ".";

            $notify->bind_param(
                "si",
                $notification,
                $task["issue_id"]
            );

            $notify->execute();
            $notify->close();

            $conn->commit();

            $message = "Task progress updated successfully.";

        } catch (Throwable $e) {

            $conn->rollback();

            error_log("Worker dashboard: " . $e->getMessage());

            $message = $e->getMessage();
            $messageType = "error";
        }
    }
}

// Get worker task statistics
$statsQuery = $conn->prepare("
    SELECT
        COUNT(*) AS total_tasks,
        SUM(CASE WHEN latest.status_code = 'ASSIGNED'
            THEN 1 ELSE 0 END) AS assigned_tasks,
        SUM(CASE WHEN latest.status_code = 'IN_PROGRESS'
            THEN 1 ELSE 0 END) AS progress_tasks,
        SUM(CASE WHEN latest.status_code = 'AWAITING_VERIFICATION'
            THEN 1 ELSE 0 END) AS verification_tasks,
        SUM(CASE WHEN latest.status_code = 'CLOSED'
            THEN 1 ELSE 0 END) AS completed_tasks
    FROM Assignment a
    INNER JOIN (
        SELECT p.issue_id, p.status_code
        FROM ProgressUpdate p
        INNER JOIN (
            SELECT issue_id, MAX(update_id) AS latest_id
            FROM ProgressUpdate
            GROUP BY issue_id
        ) recent ON recent.latest_id = p.update_id
    ) latest ON latest.issue_id = a.issue_id
    WHERE a.worker_id = ?
");

$statsQuery->bind_param("i", $userId);
$statsQuery->execute();

$stats = $statsQuery->get_result()->fetch_assoc();
$statsQuery->close();

// Get assigned tasks
$taskQuery = $conn->prepare("
    SELECT
        a.assignment_id,
        a.issue_id,
        a.assigned_at,
        a.due_at,
        a.ended_at,
        i.tracking_no,
        i.title,
        i.description,
        i.priority,
        c.category_name,
        l.block_name,
        l.road_name,
        latest.status_code
    FROM Assignment a
    INNER JOIN Issue i ON i.issue_id = a.issue_id
    INNER JOIN Category c ON c.category_id = i.category_id
    INNER JOIN Location l ON l.location_id = i.location_id
    INNER JOIN (
        SELECT p.issue_id, p.status_code
        FROM ProgressUpdate p
        INNER JOIN (
            SELECT issue_id, MAX(update_id) AS latest_id
            FROM ProgressUpdate
            GROUP BY issue_id
        ) recent ON recent.latest_id = p.update_id
    ) latest ON latest.issue_id = a.issue_id
    WHERE a.worker_id = ?
    ORDER BY a.ended_at IS NULL DESC, a.due_at ASC
");

$taskQuery->bind_param("i", $userId);
$taskQuery->execute();

$tasks = $taskQuery->get_result()->fetch_all(MYSQLI_ASSOC);
$taskQuery->close();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function statusLabel($status) {
    return ucwords(strtolower(str_replace("_", " ", $status)));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Maintenance Workspace | SocietyCare</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --bg: #111213;
    --panel: #1b1d1f;
    --panel2: #222426;
    --border: #303235;
    --text: #f5f5f5;
    --muted: #929ba5;
    --orange: #ff7043;
    --green: #36c98a;
    --blue: #63a9ff;
    --red: #ff6868;
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    background: var(--bg);
    color: var(--text);
    font-family: 'DM Sans', sans-serif;
    min-height: 100vh;
}

button, input, textarea, select {
    font: inherit;
}

.layout {
    display: flex;
    min-height: 100vh;
}

.sidebar {
    width: 255px;
    background: #181a1c;
    border-right: 1px solid var(--border);
    padding: 30px 19px;
    display: flex;
    flex-direction: column;
    position: fixed;
    inset: 0 auto 0 0;
}

.brand {
    font-family: Manrope, sans-serif;
    font-size: 24px;
    font-weight: 800;
    padding: 0 13px;
    margin-bottom: 55px;
}

.brand span {
    color: var(--orange);
}

.nav-label {
    color: var(--muted);
    font-size: 11px;
    letter-spacing: 1.5px;
    padding: 0 13px;
    margin-bottom: 14px;
}

.nav-link {
    color: #c7cbd0;
    text-decoration: none;
    padding: 14px;
    border-radius: 9px;
    margin-bottom: 7px;
    font-size: 14px;
}

.nav-link.active,
.nav-link:hover {
    background: #292c2e;
    color: white;
    border-left: 3px solid var(--orange);
}

.profile {
    margin-top: auto;
    border-top: 1px solid var(--border);
    padding: 22px 8px 0;
    display: flex;
    align-items: center;
    gap: 12px;
}

.avatar {
    width: 43px;
    height: 43px;
    border-radius: 50%;
    background: #61483c;
    display: grid;
    place-items: center;
    font-weight: 700;
}

.profile small {
    display: block;
    color: var(--muted);
    margin-top: 4px;
}

.main {
    margin-left: 255px;
    padding: 38px;
    width: calc(100% - 255px);
}

.topbar {
    background: var(--panel);
    border: 1px solid var(--border);
    padding: 15px 20px;
    border-radius: 12px;
    margin-bottom: 35px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logout-link {
    color: #ffac8f;
    font-size: 13px;
    white-space: nowrap;
}

.logout-link:hover,
.logout-link:focus-visible {
    color: var(--text);
}

.eyebrow {
    color: var(--orange);
    letter-spacing: 1.5px;
    font-size: 11px;
    font-weight: 700;
}

h1 {
    font-family: Manrope, sans-serif;
    font-size: 30px;
    margin-top: 10px;
}

.subtitle {
    color: var(--muted);
    margin-top: 7px;
    font-size: 14px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin: 30px 0;
}

.stat {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 23px;
}

.stat p {
    color: var(--muted);
    font-size: 13px;
}

.stat h2 {
    font-size: 30px;
    margin: 13px 0 5px;
}

.stat small {
    color: var(--muted);
}

.section {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 13px;
    margin-bottom: 23px;
    overflow: hidden;
}

.section-head {
    padding: 23px;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.section-head p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 5px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 760px;
}

th {
    text-align: left;
    color: var(--muted);
    background: #222426;
    font-size: 11px;
    letter-spacing: 1px;
    padding: 15px;
}

td {
    padding: 17px 15px;
    border-top: 1px solid var(--border);
    font-size: 13px;
    vertical-align: middle;
}

td small {
    display: block;
    color: var(--muted);
    margin-top: 5px;
}

.priority, .status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 700;
}

.priority.HIGH, .priority.URGENT {
    background: #482b2b;
    color: #ff8585;
}

.priority.MEDIUM {
    background: #483b24;
    color: #f6c56d;
}

.priority.LOW {
    background: #244235;
    color: #73dba7;
}

.status.ASSIGNED {
    background: #263c55;
    color: #82bdff;
}

.status.IN_PROGRESS {
    background: #493c25;
    color: #ffd078;
}

.status.AWAITING_VERIFICATION {
    background: #3d3055;
    color: #c4a0ff;
}

.status.CLOSED {
    background: #214637;
    color: #6fe0a7;
}

.action {
    background: var(--orange);
    color: white;
    border: none;
    border-radius: 7px;
    padding: 9px 13px;
    cursor: pointer;
    font-weight: 700;
}

.action:hover {
    background: #f45c31;
}

.action:disabled {
    opacity: .5;
    cursor: not-allowed;
}

.note-input {
    width: 180px;
    background: #111315;
    border: 1px solid var(--border);
    color: white;
    border-radius: 7px;
    padding: 9px;
    margin-bottom: 7px;
}

.notice {
    padding: 14px 18px;
    margin-bottom: 20px;
    border-radius: 9px;
    background: #204333;
    color: #8be1b5;
}

.notice.error {
    background: #482b2b;
    color: #ffaaaa;
}

.empty {
    text-align: center;
    padding: 45px;
    color: var(--muted);
}

.footer {
    color: var(--muted);
    font-size: 11px;
    display: flex;
    justify-content: space-between;
    padding: 15px 0;
}

@media(max-width:1000px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width:700px) {
    .sidebar {
        width: 75px;
        padding: 20px 8px;
    }

    .brand {
        font-size: 0;
        padding: 5px;
    }

    .brand span {
        font-size: 20px;
    }

    .nav-label, .nav-link span, .profile div:not(.avatar) {
        display: none;
    }

    .nav-link {
        text-align: center;
        font-size: 18px;
    }

    .main {
        margin-left: 75px;
        width: calc(100% - 75px);
        padding: 18px 12px;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
        gap: 9px;
    }

    .stat {
        padding: 15px;
    }

    .stat h2 {
        font-size: 24px;
    }

    h1 {
        font-size: 23px;
    }

    .topbar {
        gap: 8px;
    }
}
</style>
</head>

<body>

<div class="layout">

<aside class="sidebar">

    <div class="brand">Society<span>Care</span></div>

    <div class="nav-label">WORKER WORKSPACE</div>

    <a href="#overview" class="nav-link active">⌂ &nbsp; Overview</a>

    <a href="#tasks" class="nav-link">▤ &nbsp; My assignments</a>

    <a href="#tasks" class="nav-link">◷ &nbsp; Task progress</a>

    <div class="profile">

        <div class="avatar">
            <?= strtoupper(substr($userName, 0, 1)) ?>
        </div>

        <div>
            <strong><?= $userName ?></strong>
            <small>Maintenance Worker</small>
        </div>

    </div>

</aside>


<main class="main">

    <div class="topbar">
        <strong>Maintenance Workspace</strong>
        <a class="logout-link" href="logout.php">Log out</a>
    </div>


    <section id="overview">

        <span class="eyebrow">WORKER WORKSPACE</span>

        <h1>Welcome, <?= $userName ?></h1>

        <p class="subtitle">
            Manage your assigned maintenance tasks and update repair progress.
        </p>

    </section>


    <?php if ($message): ?>
        <div class="notice <?= $messageType === 'error' ? 'error' : '' ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>


    <section class="stats">

        <div class="stat">
            <p>Total assignments</p>
            <h2><?= (int)($stats["total_tasks"] ?? 0) ?></h2>
            <small>All assigned tasks</small>
        </div>

        <div class="stat">
            <p>Assigned</p>
            <h2><?= (int)($stats["assigned_tasks"] ?? 0) ?></h2>
            <small>Waiting to start</small>
        </div>

        <div class="stat">
            <p>In progress</p>
            <h2><?= (int)($stats["progress_tasks"] ?? 0) ?></h2>
            <small>Currently being handled</small>
        </div>

        <div class="stat">
            <p>Awaiting verification</p>
            <h2><?= (int)($stats["verification_tasks"] ?? 0) ?></h2>
            <small>Work submitted for review</small>
        </div>

    </section>


    <section class="section" id="tasks">

        <div class="section-head">

            <div>
                <h3>My Maintenance Assignments</h3>

                <p>
                    Tasks assigned to your worker account.
                </p>
            </div>

            <span class="eyebrow">
                <?= count($tasks) ?> TASKS
            </span>

        </div>


        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>ISSUE</th>
                        <th>LOCATION</th>
                        <th>PRIORITY</th>
                        <th>DEADLINE</th>
                        <th>STATUS</th>
                        <th>ACTION</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($tasks)): ?>

                    <tr>
                        <td colspan="6" class="empty">
                            No maintenance assignments have been assigned to you yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($tasks as $task): ?>

                        <tr>

                            <td>
                                <strong><?= e($task["title"]) ?></strong>

                                <small>
                                    <?= e($task["tracking_no"]) ?>
                                    · <?= e($task["category_name"]) ?>
                                </small>

                                <small>
                                    <?= e($task["description"]) ?>
                                </small>
                            </td>

                            <td>
                                <?= e($task["block_name"]) ?>
                                <small><?= e($task["road_name"]) ?></small>
                            </td>

                            <td>
                                <span class="priority <?= e($task["priority"]) ?>">
                                    <?= e($task["priority"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= date("d M Y", strtotime($task["due_at"])) ?>

                                <small>
                                    <?= date("h:i A", strtotime($task["due_at"])) ?>
                                </small>
                            </td>

                            <td>
                                <span class="status <?= e($task["status_code"]) ?>">
                                    <?= e(statusLabel($task["status_code"])) ?>
                                </span>
                            </td>

                            <td>

                                <?php if (
                                    !$task["ended_at"] &&
                                    $task["status_code"] === "ASSIGNED"
                                ): ?>

                                    <form method="POST">

                                        <input type="hidden"
                                            name="assignment_id"
                                            value="<?= (int)$task["assignment_id"] ?>">

                                        <input type="hidden"
                                            name="status"
                                            value="IN_PROGRESS">

                                        <input class="note-input"
                                            name="note"
                                            placeholder="Starting work...">

                                        <button class="action" type="submit">
                                            Start task
                                        </button>

                                    </form>

                                <?php elseif (
                                    !$task["ended_at"] &&
                                    $task["status_code"] === "IN_PROGRESS"
                                ): ?>

                                    <form method="POST">

                                        <input type="hidden"
                                            name="assignment_id"
                                            value="<?= (int)$task["assignment_id"] ?>">

                                        <input type="hidden"
                                            name="status"
                                            value="AWAITING_VERIFICATION">

                                        <input class="note-input"
                                            name="note"
                                            placeholder="Describe completed work">

                                        <button class="action" type="submit">
                                            Submit work
                                        </button>

                                    </form>

                                <?php elseif (
                                    $task["status_code"] === "AWAITING_VERIFICATION"
                                ): ?>

                                    <small>Waiting for resident verification</small>

                                <?php elseif ($task["ended_at"]): ?>

                                    <small>Assignment ended</small>

                                <?php else: ?>

                                    <small><?= e(statusLabel($task["status_code"])) ?></small>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <div class="footer">

        <span>© 2026 SocietyCare</span>

        <span>Maintenance · Community · Connected</span>

    </div>

</main>

</div>

</body>
</html>
