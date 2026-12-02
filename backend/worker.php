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


<link rel="stylesheet" href="style.css">
<script src="navigation.js" defer></script>
</head>

<body>

<div class="app-shell">
<a class="skip-link" href="#main-content">Skip to content</a>

<aside class="sidebar" id="worker-menu">
    <a class="brand" href="worker.php"><span class="logo-mark" aria-hidden="true"></span>SocietyCare</a>
    <div class="workspace-label">Maintenance workspace</div>
    <nav class="nav" aria-label="Maintenance navigation">
        <a href="#tasks" class="nav-link active">My assignments</a>
    </nav>
    <div class="sidebar-bottom profile">
        <div class="avatar"><?= strtoupper(substr($userName, 0, 1)) ?></div>
        <div class="profile-info"><strong><?= $userName ?></strong><span>Maintenance worker</span></div>
    </div>
</aside>


<main class="main" id="main-content" tabindex="-1">

    <header class="topbar">
        <button class="mobile-menu" type="button" data-menu-toggle aria-controls="worker-menu" aria-expanded="false">Menu</button>
        <strong>Maintenance workspace</strong>
        <div class="top-actions"><a href="logout.php">Log out</a></div>
    </header>

    <div class="page-content">
    <header class="page-heading">
        <div><h1>My maintenance assignments</h1><p>Review your due dates and update repair progress.</p></div>
    </header>

    <?php if ($message): ?>
        <div role="status" class="notice <?= $messageType === 'error' ? 'error' : '' ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>


    <section class="stat-grid" aria-label="Assignment summary">

        <div class="stat-card">
            <p>Total assignments</p>
            <strong><?= (int)($stats["total_tasks"] ?? 0) ?></strong>
            <small>All assigned tasks</small>
        </div>

        <div class="stat-card">
            <p>Assigned</p>
            <strong><?= (int)($stats["assigned_tasks"] ?? 0) ?></strong>
            <small>Waiting to start</small>
        </div>

        <div class="stat-card">
            <p>In progress</p>
            <strong><?= (int)($stats["progress_tasks"] ?? 0) ?></strong>
            <small>Currently being handled</small>
        </div>

        <div class="stat-card">
            <p>Awaiting verification</p>
            <strong><?= (int)($stats["verification_tasks"] ?? 0) ?></strong>
            <small>Work submitted for review</small>
        </div>

    </section>


    <section class="panel" id="tasks">

        <div class="panel-heading">

            <div>
                <h2 id="tasks-title">Assignment list</h2>
            </div>

            <span class="eyebrow">
                <?= count($tasks) ?> TASKS
            </span>

        </div>


        <div class="table-wrap" tabindex="0" role="region" aria-labelledby="tasks-title">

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

                                <details class="task-description">
                                    <summary>Description</summary>
                                    <p><?= e($task["description"]) ?></p>
                                </details>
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

                            <td class="worker-actions">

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

                                        <label for="note-<?= (int)$task["assignment_id"] ?>">Work note</label>
                                        <input class="note-input" id="note-<?= (int)$task["assignment_id"] ?>"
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

                                        <label for="note-<?= (int)$task["assignment_id"] ?>">Work note</label>
                                        <input class="note-input" id="note-<?= (int)$task["assignment_id"] ?>"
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


    <footer class="footer">? 2026 SocietyCare</footer>
    </div>
</main>

</div>

</body>
</html>
