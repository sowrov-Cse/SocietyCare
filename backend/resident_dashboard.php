
<?php
session_start();

require_once "db.php";

// Authentication check
if (empty($_SESSION["user_id"])) {
    header("Location: index.html");
    exit;
}

// Resident role check
if (
    !in_array("RESIDENT", $_SESSION["roles"] ?? [], true)
) {
    http_response_code(403);
    exit("Access denied. Resident account required.");
}

$userId = (int) $_SESSION["user_id"];

// Fetch complaint categories
$categories = $conn->query("
    SELECT category_id, category_name
    FROM Category
    ORDER BY category_name
");

// Fetch available locations
$locations = $conn->query("
    SELECT location_id, block_name, road_name
    FROM Location
    ORDER BY block_name, road_name
");

$userName = htmlspecialchars(
    $_SESSION["full_name"],
    ENT_QUOTES,
    "UTF-8"
);

// Count total complaints
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM Issue
    WHERE reporter_id = ?
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$totalIssues = $stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

// Count open complaints
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM Issue i
    INNER JOIN ProgressUpdate p
        ON p.update_id = (
            SELECT MAX(p2.update_id)
            FROM ProgressUpdate p2
            WHERE p2.issue_id = i.issue_id
        )
    WHERE i.reporter_id = ?
    AND p.status_code IN ('OPEN', 'REOPENED')
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$openIssues = $stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

// Count active complaints
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM Issue i
    INNER JOIN ProgressUpdate p
        ON p.update_id = (
            SELECT MAX(p2.update_id)
            FROM ProgressUpdate p2
            WHERE p2.issue_id = i.issue_id
        )
    WHERE i.reporter_id = ?
    AND p.status_code IN (
        'ASSIGNED',
        'IN_PROGRESS',
        'AWAITING_VERIFICATION'
    )
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$activeIssues = $stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

// Count closed complaints
$stmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM Issue i
    INNER JOIN ProgressUpdate p
        ON p.update_id = (
            SELECT MAX(p2.update_id)
            FROM ProgressUpdate p2
            WHERE p2.issue_id = i.issue_id
        )
    WHERE i.reporter_id = ?
    AND p.status_code = 'CLOSED'
");
$stmt->bind_param("i", $userId);
$stmt->execute();
$closedIssues = $stmt->get_result()->fetch_assoc()["total"];
$stmt->close();

// Fetch resident's complaints
$stmt = $conn->prepare("
    SELECT
        i.tracking_no,
        i.title,
        i.priority,
        i.created_at,
        c.category_name,
        l.block_name,
        l.road_name,
        p.status_code
    FROM Issue i

    INNER JOIN Category c
        ON i.category_id = c.category_id

    INNER JOIN Location l
        ON i.location_id = l.location_id

    INNER JOIN ProgressUpdate p
        ON p.update_id = (
            SELECT MAX(p2.update_id)
            FROM ProgressUpdate p2
            WHERE p2.issue_id = i.issue_id
        )

    WHERE i.reporter_id = ?

    ORDER BY i.created_at DESC
");

$stmt->bind_param("i", $userId);
$stmt->execute();
$issues = $stmt->get_result();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function statusLabel($status) {
    $labels = [
        "OPEN" => "Open",
        "REOPENED" => "Reopened",
        "ASSIGNED" => "Assigned",
        "IN_PROGRESS" => "In progress",
        "AWAITING_VERIFICATION" => "Awaiting verification",
        "CLOSED" => "Resolved",
        "DUPLICATE" => "Duplicate"
    ];

    return $labels[$status] ?? $status;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Resident Dashboard | SocietyCare</title>

    <link rel="stylesheet" href="./style.css">
</head>

<body>

<div class="app-shell">
    <a class="skip-link" href="#main-content">Skip to content</a>

    <aside class="sidebar" id="resident-menu">

        <a class="brand" href="resident_dashboard.php"><span class="logo-mark" aria-hidden="true"></span>SocietyCare</a>

        <div class="workspace-label">RESIDENT WORKSPACE</div>

        <nav class="nav" aria-label="Resident navigation">
            <a class="nav-link active" href="#report">Report an issue</a>
            <a class="nav-link" href="#myIssues">My complaints</a>
        </nav>

        <div class="sidebar-bottom">
            <div class="profile">
                <div class="avatar">
                    <?= strtoupper(substr($userName, 0, 1)) ?>
                </div>

                <div class="profile-info">
                    <strong><?= $userName ?></strong>
                    <span>Resident</span>
                </div>
            </div>
        </div>

    </aside>

    <main class="main" id="main-content" tabindex="-1">

        <header class="topbar">
            <button class="mobile-menu" type="button" data-menu-toggle aria-controls="resident-menu" aria-expanded="false">Menu</button>
            <strong>Resident workspace</strong>
            <div class="top-actions"><a href="logout.php">Log out</a></div>
        </header>

        <section class="page-content">

            <div class="page-heading">
                <div><h1>Report an issue</h1><p>Describe the problem so the committee can take action.</p></div>
            </div>

            <!-- Statistics -->

            <div class="stat-grid">

                <article class="stat-card">
                    <div class="stat-top">
                        <span>My complaints</span>
                        <span class="stat-icon orange">▤</span>
                    </div>
                    <strong><?= $totalIssues ?></strong>
                    <div class="stat-foot">Total submitted</div>
                </article>

                <article class="stat-card">
                    <div class="stat-top">
                        <span>Open</span>
                        <span class="stat-icon red">!</span>
                    </div>
                    <strong><?= $openIssues ?></strong>
                    <div class="stat-foot">Awaiting action</div>
                </article>

                <article class="stat-card">
                    <div class="stat-top">
                        <span>In progress</span>
                        <span class="stat-icon blue">◷</span>
                    </div>
                    <strong><?= $activeIssues ?></strong>
                    <div class="stat-foot">Currently being handled</div>
                </article>

                <article class="stat-card">
                    <div class="stat-top">
                        <span>Resolved</span>
                        <span class="stat-icon green">✓</span>
                    </div>
                    <strong><?= $closedIssues ?></strong>
                    <div class="stat-foot">Successfully completed</div>
                </article>

            </div>

            <section class="panel report-panel" id="report" aria-label="Report form">

                <form class="report-form" id="reportIssueForm">

                    <fieldset>
                        <legend>Issue details</legend>
                        <div class="form-group">
                            <label for="issueTitle">Issue title</label>
                            <input
                                type="text"
                                id="issueTitle"
                                name="title"
                                maxlength="160"
                                placeholder="e.g. Water leakage in bathroom"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="issueDescription">Description</label>
                            <textarea
                                id="issueDescription"
                                name="description"
                                rows="4"
                                placeholder="Describe the issue in detail..."
                                required
                            ></textarea>
                        </div>

                        <div class="report-form-details">
                            <div class="form-group">
                                <label for="issueCategory">Category</label>
                                <select id="issueCategory" name="category_id" required>
                                    <option value="">Select category</option>

                                    <?php while ($category = $categories->fetch_assoc()): ?>
                                        <option value="<?= (int)$category['category_id'] ?>">
                                            <?= e($category['category_name']) ?>
                                        </option>
                                    <?php endwhile; ?>

                                </select>
                            </div>
                            <div class="form-group">
                                <label for="issuePriority">Priority</label>
                                <select id="issuePriority" name="priority" required>
                                    <option value="LOW">Low</option>
                                    <option value="MEDIUM" selected>Medium</option>
                                    <option value="HIGH">High</option>
                                    <option value="URGENT">Urgent</option>
                                </select>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>Location</legend>
                        <div class="form-group">
                            <label for="issueLocation">Block and road</label>
                            <select id="issueLocation" name="location_id" required>
                                <option value="">Select location</option>

                                <?php while ($location = $locations->fetch_assoc()): ?>
                                    <option value="<?= (int)$location['location_id'] ?>">
                                        <?= e($location['block_name']) ?>
                                        -
                                        <?= e($location['road_name']) ?>
                                    </option>
                                <?php endwhile; ?>

                            </select>
                        </div>
                    </fieldset>

                    <div class="report-form-actions">
                        <button type="submit" class="btn btn-primary" id="submitIssueBtn">
                            Submit report
                        </button>

                        <p id="issueFormMessage" class="form-message" role="status"></p>
                    </div>

                </form>

            </section>

            <!-- My Complaints -->

            <article class="panel issues-panel" id="myIssues">

                <div class="panel-heading">
                    <div>
                        <h2 id="complaints-heading">My complaints</h2>
                        <p>All complaints submitted by you</p>
                    </div>
                    <div class="search-wrap">
                        <label for="issueSearch">Search my complaints</label>
                        <input id="issueSearch" type="search" placeholder="Title, tracking number, or location">
                    </div>
                </div>

                <div class="table-scroll" tabindex="0" role="region" aria-labelledby="complaints-heading">

                    <table>
                        <thead>
                            <tr>
                                <th>ISSUE</th>
                                <th>LOCATION</th>
                                <th>PRIORITY</th>
                                <th>STATUS</th>
                                <th>DATE</th>
                            </tr>
                        </thead>

                        <tbody id="issueRows">

                        <?php if ($issues->num_rows > 0): ?>

                            <?php while ($issue = $issues->fetch_assoc()): ?>

                                <tr data-complaint>
                                    <td>
                                        <div class="issue-title">
                                            <div>
                                                <strong>
                                                    <?= e($issue["title"]) ?>
                                                </strong>

                                                <small>
                                                    <?= e($issue["tracking_no"]) ?>
                                                    ·
                                                    <?= e($issue["category_name"]) ?>
                                                </small>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <?= e($issue["block_name"]) ?>
                                        ·
                                        <?= e($issue["road_name"]) ?>
                                    </td>

                                    <td>
                                        <span class="priority <?= strtolower(e($issue["priority"])) ?>">
                                            <?= e($issue["priority"]) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="status <?= e($issue["status_code"]) ?>">
                                            <?= e(statusLabel($issue["status_code"])) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= date("d M Y", strtotime($issue["created_at"])) ?>
                                    </td>
                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5">
                                    You have not submitted any complaints yet.
                                </td>
                            </tr>

                        <?php endif; ?>

                            <tr id="noMatches" hidden><td colspan="5">No complaints match your search.</td></tr>
                        </tbody>
                    </table>

                </div>

            </article>

            <footer class="footer">
                <span>© 2026 SocietyCare</span>
            </footer>

        </section>

    </main>

</div>

<script src="navigation.js" defer></script>
<script>
document.getElementById('issueSearch').addEventListener('input', function() {
    const query = this.value.trim().toLowerCase();
    const rows = Array.from(document.querySelectorAll('[data-complaint]'));
    rows.forEach(row => { row.hidden = !row.textContent.toLowerCase().includes(query); });
    document.getElementById('noMatches').hidden = !rows.length || rows.some(row => !row.hidden);
});

// Submit a resident complaint to submit_issue.php
const reportForm = document.getElementById('reportIssueForm');

if (reportForm) {
    reportForm.addEventListener('submit', async function (event) {
        event.preventDefault();

        const submitButton = document.getElementById('submitIssueBtn');
        const message = document.getElementById('issueFormMessage');
        const originalButtonText = submitButton.textContent;
        const formData = new FormData(reportForm);

        const payload = {
            title: String(formData.get('title') || '').trim(),
            description: String(formData.get('description') || '').trim(),
            category_id: Number(formData.get('category_id')),
            location_id: Number(formData.get('location_id')),
            priority: String(formData.get('priority') || 'MEDIUM')
        };

        message.textContent = '';
        message.classList.remove('error');

        if (!payload.title || !payload.description ||
            !payload.category_id || !payload.location_id) {
            message.textContent = 'Please complete all required fields.';
            message.classList.add('error');
            return;
        }

        submitButton.disabled = true;
        submitButton.textContent = 'Submitting...';

        let submitted = false;
        try {
            const response = await fetch('submit_issue.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify(payload)
            });

            let result;
            try {
                result = await response.json();
            } catch (parseError) {
                throw new Error('The server returned an invalid response. Check PHP errors.');
            }

            if (!response.ok || !result.success) {
                message.textContent = result.message || 'Complaint submission failed.';
                message.classList.add('error');
                return;
            }

            message.textContent =
                'Complaint submitted successfully! Tracking ID: ' + result.tracking_no;

            submitted = true;
            reportForm.reset();

            setTimeout(() => {
                window.location.reload();
            }, 1600);

        } catch (error) {
            console.error('Complaint submission error:', error);
            message.textContent = error.message || 'Unable to connect to the server.';
            message.classList.add('error');

        } finally {
            if (!submitted) {
                submitButton.disabled = false;
                submitButton.textContent = originalButtonText;
            }
        }
    });
}

</script>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>
