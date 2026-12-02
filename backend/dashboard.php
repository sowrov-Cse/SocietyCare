<?php
session_start();

// 1. Require an authenticated session.
if (empty($_SESSION["user_id"])) {
    header("Location: index.html");
    exit;
}

// 2. Connect to the database before checking permissions.
require_once __DIR__ . "/db.php";

$userId = (int) $_SESSION["user_id"];
$userName = $_SESSION["full_name"] ?? "Committee Admin";

// 3. Read roles from the database. This avoids relying only on an old or
// incomplete PHP session created before the role list was added to login.php.
$roles = [];
$roleStmt = $conn->prepare(
    "SELECT role_code FROM AccountRole WHERE user_id = ?"
);
$roleStmt->bind_param("i", $userId);
$roleStmt->execute();
$roleResult = $roleStmt->get_result();

while ($roleRow = $roleResult->fetch_assoc()) {
    $roles[] = strtoupper(trim($roleRow["role_code"]));
}
$roleStmt->close();

// Refresh role information in the current session.
$_SESSION["roles"] = $roles;

// 4. Only an account with the COMMITTEE role may access this dashboard.
if (!in_array("COMMITTEE", $roles, true)) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>Access denied | SocietyCare</title>
      <link rel="stylesheet" href="./style.css">
    </head>
    <body>
      <main style="max-width:600px;margin:12vh auto;padding:32px;text-align:center;">
        <h1>Committee access required</h1>
        <p>This account does not currently have the COMMITTEE role.</p>
        <p>Ask the database administrator to assign the COMMITTEE role to this account, then log out and log in again.</p>
        <a class="btn btn-primary" href="logout.php">Log out</a>
        <a class="btn btn-ghost" href="resident_dashboard.php">Go to resident dashboard</a>
      </main>
    </body>
    </html>
    <?php
    $conn->close();
    exit;
}

// Keep the session's primary role consistent with this dashboard.
$_SESSION["role"] = "COMMITTEE";

$initials = strtoupper(implode("", array_map(
    fn($part) => substr($part, 0, 1),
    array_slice(preg_split('/\s+/', trim($userName)), 0, 2)
)));

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Total issues
$totalIssues = (int)$conn->query("SELECT COUNT(*) AS total FROM Issue")->fetch_assoc()["total"];

// Latest status for each issue is the row with the highest update_id.
$resolvedIssues = (int)$conn->query("
    SELECT COUNT(*) AS total
    FROM Issue i
    INNER JOIN ProgressUpdate p ON p.update_id = (
        SELECT MAX(p2.update_id) FROM ProgressUpdate p2
        WHERE p2.issue_id = i.issue_id
    )
    WHERE p.status_code = 'CLOSED'
")->fetch_assoc()["total"];

$progressIssues = (int)$conn->query("
    SELECT COUNT(*) AS total
    FROM Issue i
    INNER JOIN ProgressUpdate p ON p.update_id = (
        SELECT MAX(p2.update_id) FROM ProgressUpdate p2
        WHERE p2.issue_id = i.issue_id
    )
    WHERE p.status_code IN ('ASSIGNED','IN_PROGRESS','AWAITING_VERIFICATION')
")->fetch_assoc()["total"];

$overdueIssues = (int)$conn->query("
    SELECT COUNT(DISTINCT a.assignment_id) AS total
    FROM Assignment a
    WHERE a.ended_at IS NULL AND a.due_at < NOW()
")->fetch_assoc()["total"];

// Real recent issues for committee review.
$issueStmt = $conn->prepare("
    SELECT
        i.issue_id, i.tracking_no, i.title, i.priority, i.created_at,
        c.category_name, l.block_name, l.road_name,
        reporter.full_name AS reporter_name,
        COALESCE(latest.status_code, 'OPEN') AS status_code
    FROM Issue i
    INNER JOIN Account reporter ON reporter.user_id = i.reporter_id
    INNER JOIN Category c ON c.category_id = i.category_id
    INNER JOIN Location l ON l.location_id = i.location_id
    LEFT JOIN ProgressUpdate latest ON latest.update_id = (
        SELECT MAX(p2.update_id) FROM ProgressUpdate p2
        WHERE p2.issue_id = i.issue_id
    )
    ORDER BY i.created_at DESC
    LIMIT 20
");
$issueStmt->execute();
$issues = $issueStmt->get_result();

function displayStatus($status) {
    $map = [
        "OPEN" => "Open",
        "REOPENED" => "Reopened",
        "ASSIGNED" => "Assigned",
        "IN_PROGRESS" => "In progress",
        "AWAITING_VERIFICATION" => "Awaiting verification",
        "CLOSED" => "Resolved",
        "DUPLICATE" => "Duplicate"
    ];
    return $map[$status] ?? $status;
}

function statusClass($status) {
    $map = [
        "OPEN" => "open",
        "REOPENED" => "open",
        "ASSIGNED" => "progress",
        "IN_PROGRESS" => "progress",
        "AWAITING_VERIFICATION" => "verify",
        "CLOSED" => "resolved",
        "DUPLICATE" => "resolved"
    ];
    return $map[$status] ?? "open";
}

function categoryClass($category) {
    $v = strtolower($category);
    if (str_contains($v, "plumb")) return "plumbing";
    if (str_contains($v, "elect")) return "electrical";
    if (str_contains($v, "drain")) return "drainage";
    return "waste";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SocietyCare — Community Management</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

  <link rel="stylesheet" href="./style.css">
</head>
<body>
  <div class="app-shell" id="appShell">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <aside class="sidebar" id="sidebar">
      <a class="brand" href="dashboard.php"><span class="logo-mark" aria-hidden="true"></span>SocietyCare</a>
      <div class="workspace-label">Committee workspace</div>
      <nav class="nav" aria-label="Committee navigation">
        <a class="nav-link active" href="#register">Issue register <span class="nav-count"><?= $totalIssues ?></span></a>
        <a class="nav-link" href="#activity">Activity preview</a>
        <a class="nav-link" href="#workload">Maintenance preview</a>
        <a class="nav-link" href="#analytics">Charts preview</a>
      </nav>
      <div class="sidebar-bottom">
        <div class="profile">
          <div class="avatar"><?= h($initials) ?></div>
          <div class="profile-info"><strong><?= h($userName) ?></strong><span>Committee admin</span></div>
        </div>
      </div>
    </aside>

    <main class="main" id="main-content" tabindex="-1">
      <header class="topbar">
        <button class="mobile-menu" type="button" data-menu-toggle aria-controls="sidebar" aria-expanded="false">Menu</button>
        <strong>Committee workspace</strong>
        <div class="top-actions"><a href="logout.php">Log out</a></div>
      </header>

      <section class="page-content">
        <div class="page-heading">
          <div><h1>Community overview</h1><p>Review and prioritize maintenance reports.</p></div>
          <button class="btn btn-primary" id="newIssueBtn">Preview a report</button>
        </div>

        <div class="stat-grid" id="stats">
          <article class="stat-card"><div class="stat-top"><span>Total issues</span><span class="stat-icon orange">▤</span></div><strong id="totalIssues"><?= $totalIssues ?></strong></article>
          <article class="stat-card"><div class="stat-top"><span>Resolved issues</span><span class="stat-icon green">✓</span></div><strong id="resolvedIssues"><?= $resolvedIssues ?></strong></article>
          <article class="stat-card"><div class="stat-top"><span>In progress</span><span class="stat-icon blue">◷</span></div><strong id="progressIssues"><?= $progressIssues ?></strong></article>
          <article class="stat-card"><div class="stat-top"><span>Overdue</span><span class="stat-icon red">!</span></div><strong id="overdueIssues"><?= $overdueIssues ?></strong></article>
        </div>

        <article class="panel issues-panel" id="register">
            <div class="panel-heading"><div><h2 id="register-title">Issue register</h2><p>Latest community reports</p></div>
              <div class="table-actions">
                <div class="search-wrap"><label for="globalSearch">Search issues</label><input id="globalSearch" type="search" placeholder="Title, tracking number, or location"></div>
                <div class="filter-field">
                  <label for="statusFilter">Status</label>
                  <select id="statusFilter">
                    <option value="all">All statuses</option>
                    <option>Open</option>
                    <option>Reopened</option>
                    <option>Assigned</option>
                    <option>In progress</option>
                    <option>Awaiting verification</option>
                    <option>Resolved</option>
                    <option>Duplicate</option>
                  </select>
                </div>
                <button class="btn btn-ghost" id="exportBtn">Export CSV</button>
              </div>
            </div>
            <div class="table-scroll" tabindex="0" role="region" aria-labelledby="register-title"><table><thead><tr><th>ISSUE</th><th>LOCATION</th><th>REPORTED BY</th><th>PRIORITY</th><th>STATUS</th><th>Record</th></tr></thead><tbody id="issueRows">
              <?php if ($issues->num_rows > 0): ?>
                <?php while ($issue = $issues->fetch_assoc()): ?>
                  <?php
                    $status = $issue["status_code"];
                    $category = $issue["category_name"];
                    $priority = strtolower($issue["priority"]);
                  ?>
                  <tr data-status="<?= h(displayStatus($status)) ?>">
                    <td>
                      <div class="issue-title">
                        <span class="issue-symbol <?= h(categoryClass($category)) ?>">•</span>
                        <div>
                          <strong><?= h($issue["title"]) ?></strong>
                          <small><?= h($issue["tracking_no"]) ?> · <?= h($category) ?></small>
                        </div>
                      </div>
                    </td>
                    <td><?= h($issue["block_name"]) ?> · <?= h($issue["road_name"]) ?></td>
                    <td><?= h($issue["reporter_name"]) ?></td>
                    <td><span class="priority <?= h($priority) ?>"><?= h(ucfirst($priority)) ?></span></td>
                    <td><span class="status <?= h(statusClass($status)) ?>"><?= h(displayStatus($status)) ?></span></td>
                    <td>Report</td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr id="emptyIssues"><td colspan="6">No community issues have been submitted yet.</td></tr>
              <?php endif; ?>
              <tr id="filteredIssues" hidden><td colspan="6">No issues match the selected filters.</td></tr>
            </tbody></table></div>
            <div class="table-footer"><span id="visibleCount" role="status">Showing <?= min(20, $totalIssues) ?> of <?= $totalIssues ?> issues</span></div>
          </article>

          <aside class="right-column">
            <article class="panel activity-panel" id="activity"><div class="panel-heading"><div><h2>Activity feed</h2><p>Example updates</p></div></div>
              <div class="activity-list">
                <div class="activity-item"><span class="activity-icon green">✓</span><div><strong>Issue marked as resolved</strong><p>Water leak at Block A was verified by Amina.</p><small>12 minutes ago</small></div></div>
                <div class="activity-item"><span class="activity-icon orange">＋</span><div><strong>New issue reported</strong><p>Streetlight outage reported in Block B.</p><small>48 minutes ago</small></div></div>
                <div class="activity-item"><span class="activity-icon blue">↗</span><div><strong>Worker assigned</strong><p>Rafiq Hasan assigned to SC-2026-002.</p><small>2 hours ago</small></div></div>
              </div>
            </article>
            <article class="panel maintenance-panel" id="workload"><div class="panel-heading"><div><h2>Maintenance team</h2><p>Example workload</p></div></div>
              <div class="worker-row"><div class="worker-avatar orange-bg">RH</div><div class="worker-meta"><strong>Rafiq Hasan</strong><span>Plumber · 3 active tasks</span></div><span class="online-dot"></span></div>
              <div class="worker-row"><div class="worker-avatar blue-bg">SK</div><div class="worker-meta"><strong>Shakil Khan</strong><span>Electrician · 2 active tasks</span></div><span class="online-dot"></span></div>
            </article>
          </aside>
        <div class="dashboard-grid" id="analytics">
          <article class="panel chart-panel">
            <div class="panel-heading"><div><h2>Issue activity</h2><p>Seven months of example data</p></div></div>
            <div class="chart-legend"><span><i class="legend-dot orange-dot"></i> Reported</span><span><i class="legend-dot gray-dot"></i> Resolved</span></div>
            <div class="bar-chart" aria-label="Monthly reported and resolved issue chart">
              <div class="y-labels"><span>20</span><span>15</span><span>10</span><span>5</span><span>0</span></div>
              <div class="bars" id="bars">
                <div class="bar-group"><div class="bar-pair"><i style="height:46%"></i><b style="height:30%"></b></div><span>Jun</span></div>
                <div class="bar-group"><div class="bar-pair"><i style="height:60%"></i><b style="height:42%"></b></div><span>Jul</span></div>
                <div class="bar-group"><div class="bar-pair"><i style="height:78%"></i><b style="height:50%"></b></div><span>Aug</span></div>
                <div class="bar-group"><div class="bar-pair"><i style="height:53%"></i><b style="height:43%"></b></div><span>Sep</span></div>
                <div class="bar-group"><div class="bar-pair"><i style="height:70%"></i><b style="height:55%"></b></div><span>Oct</span></div>
                <div class="bar-group"><div class="bar-pair"><i style="height:87%"></i><b style="height:64%"></b></div><span>Nov</span></div>
                <div class="bar-group"><div class="bar-pair"><i style="height:66%"></i><b style="height:48%"></b></div><span>Dec</span></div>
              </div>
            </div>
          </article>
          <article class="panel distribution-panel">
            <div class="panel-heading"><div><h2>Issue status</h2><p>Example resolution breakdown</p></div></div>
            <div class="donut-wrap"><div class="donut"><div class="donut-center"><strong>48</strong><span>Total issues</span></div></div>
              <div class="donut-legend"><div><i class="legend-dot orange-dot"></i><span>Resolved</span><b>67%</b></div><div><i class="legend-dot gray-dot"></i><span>In progress</span><b>23%</b></div><div><i class="legend-dot pale-dot"></i><span>Open</span><b>10%</b></div></div>
            </div>
          </article>
        </div>

        <footer class="footer"><span>© 2026 SocietyCare · Lakeview Housing Society</span></footer>
      </section>
    </main>
  </div>

  <dialog class="modal" id="issueModal" aria-labelledby="modal-title">
      <div class="modal-head"><div><h2 id="modal-title">Preview a report</h2><p>The example is added to this page until you reload.</p></div><button class="close-modal" id="closeModal" type="button">Close</button></div>
      <form id="issueForm">
        <label>Issue title<input name="title" autofocus required maxlength="100" placeholder="e.g. Broken streetlight near entrance"></label>
        <div class="form-row"><label>Category<select name="category"><option>Plumbing</option><option>Electrical</option><option>Drainage</option><option>Waste collection</option><option>Waterlogging</option><option>Other</option></select></label><label>Priority<select name="priority"><option>Medium</option><option>Low</option><option>High</option><option>Urgent</option></select></label></div>
        <div class="form-row"><label>Block<input name="block" required placeholder="e.g. Block A"></label><label>Road / area<input name="road" required placeholder="e.g. Road 7"></label></div>
        <label>Description<textarea name="description" required rows="3" placeholder="Describe what happened and where..."></textarea></label>
        <div class="modal-actions"><button type="button" class="btn btn-ghost" id="cancelModal">Cancel</button><button class="btn btn-primary" type="submit">Add preview</button></div>
      </form>
  </dialog>
  <div class="toast" id="toast" role="status"></div>
<script>
window.SOCIETYCARE_USER = {
  id: <?php echo (int)($_SESSION["user_id"] ?? 0); ?>,
  name: <?php echo json_encode($_SESSION["full_name"] ?? "Resident"); ?>,
  role: <?php echo json_encode($_SESSION["role"] ?? "RESIDENT"); ?>
};
</script>
<script src="navigation.js" defer></script>
<script src="./app.js" defer></script>
</body>
</html>
<?php $issueStmt->close(); $conn->close(); ?>
