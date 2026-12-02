<?php
declare(strict_types=1);

// Build the GitHub Pages demo from the site's templates and fictional data.
$root = dirname(__DIR__);
$source = file_get_contents($root . '/views.html');
if ($source === false) throw new RuntimeException('Cannot read views.html.');
$pattern = '~<template data-name="([^"]+)">(.*?)</template>~s';
preg_match_all($pattern, $source, $matches, PREG_SET_ORDER);
$templates = array_column($matches, 2, 1);
$shell = preg_replace('~^\h*<template data-name="[^"]+">.*?</template>\R~ms', '', $source);

function render(string $name, array $values = []): string
{
    global $templates;
    $replacements = [];
    foreach ($values as $key => $value) $replacements["{{{$key}}}"] = (string)$value;
    return strtr($templates[$name], $replacements);
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function statusLabel(string $status): string
{
    return ucwords(strtolower(str_replace('_', ' ', $status)));
}

function option(string $value, string $label): string
{
    return render('option', ['VALUE' => escape($value), 'LABEL' => escape($label)]);
}

function readOnlyForms(string $html): string
{
    $html = preg_replace('~<form\b[^>]*>~', '<form><fieldset disabled>', $html);
    $html = str_replace('</form>', '</fieldset></form>', $html);
    return preg_replace('~<input type="hidden"[^>]*>~', '', $html);
}

function writePage(string $name, string $title, string $body): void
{
    global $root, $shell;
    $paths = [
        'index.php?view=all' => 'issues.html', 'index.php?view=mine' => 'my-reports.html',
        'index.php?view=report' => 'report.html', 'index.php?view=notifications' => 'notifications.html',
        'index.php?view=admin' => 'administrator.html', 'index.php?view=register' => 'register.html',
        'index.php?issue=1' => 'issue-1.html', 'index.php?issue=2' => 'issue-2.html',
        'index.php?issue=3' => 'issue-3.html', 'index.php' => 'community.html',
    ];
    $body = strtr($body, $paths);
    $extraStyles = <<<'CSS'
.demo-banner { border-bottom: 1px solid var(--line); }
.demo-banner p { width: min(100% - 1.5rem, 82rem); margin-inline: auto; padding-block: .65rem; color: var(--accent-deep); font-size: .875rem; }
.demo-banner a, .preview-links a { text-decoration: underline; text-underline-offset: .2em; }
.preview-links { display: flex; flex-wrap: wrap; gap: .8rem; margin: 1rem 0 0; }
.preview-links .btn { text-decoration: none; }
.filters.preview-links { margin: 0; }
.preview-links a[aria-current="page"] { color: var(--accent-deep); font-weight: 750; }
fieldset { min-width: 0; margin: 0; padding: 0; border: 0; }
fieldset:disabled :is(.field,.btn) { opacity: .7; cursor: not-allowed; }
.auth-box > .preview-links { margin-bottom: 1rem; }
CSS;
    $html = strtr($shell, [
        '<title>SocietyCare</title>' => '<title>' . escape($title) . ' | SocietyCare</title>',
        '</style>' => $extraStyles . "\n</style>",
        '{{BODY}}' => $body,
    ]);
    if (preg_match('~\{\{[A-Z_]+\}\}|\.php\b~i', $html, $match)) {
        throw new RuntimeException($name . ' contains an unresolved application reference: ' . $match[0]);
    }
    $html = preg_replace('~\h+$~m', '', str_replace("\r\n", "\n", $html));
    file_put_contents($root . '/docs/' . $name, $html, LOCK_EX);
}

function application(string $active, string $content): string
{
    $banner = '<aside class="demo-banner"><p><strong>Public preview</strong> · Fictional records.</p></aside>';
    [$roleKey, $roleLabel] = match ($active) {
        'admin' => ['committee', 'Committee'],
        'worker' => ['worker', 'Maintenance worker'],
        'mine', 'report' => ['resident', 'Resident'],
        default => ['', 'Guest'],
    };
    $body = render('app', [
        'NAV_OVERVIEW' => $active === 'home' ? 'active' : '',
        'NAV_ALL' => $active === 'all' ? 'active' : '',
        'NAV_MINE' => $active === 'mine' ? 'active' : '',
        'MINE_LABEL' => 'My reports',
        'REPORT_LINK' => render('report_link', ['NAV_REPORT' => $active === 'report' ? 'active' : '']),
        'ADMIN_LINK' => render('admin_link', ['NAV_ADMIN' => $active === 'admin' ? 'active' : '']),
        'NAV_NOTIFICATIONS' => $active === 'notifications' ? 'active' : '',
        'UNREAD_COUNT' => '(1)', 'USER_NAME' => 'Demo role',
        'DEMO_ROLE' => $roleKey, 'ROLE' => $roleLabel,
        'CSRF' => '', 'FLASH' => '', 'CONTENT' => $content,
    ]);
    $body = preg_replace('~<form method="post" action="actions.php">.*?</form>~s',
        '<a class="signout" href="index.html">Choose another role</a>', $body, 1);
    $body = str_replace('class="nav-link active"', 'class="nav-link active" aria-current="location"', $body);
    return str_replace('<main class="main"', $banner . '<main class="main"', $body);
}

@mkdir($root . '/docs/Images/Logo', 0777, true);
copy($root . '/Images/Logo/SocietyCare.svg', $root . '/docs/Images/Logo/SocietyCare.svg');
file_put_contents($root . '/docs/.nojekyll', '');

// The public demo never reads a database, local accounts, or session state.
$issues = [
    3 => ['title' => 'Dark entrance at Block B', 'block' => 'Block B', 'date' => '04 Nov 2026',
        'status' => 'DUPLICATE', 'priority' => 'Low', 'supports' => 0, 'reporter' => 'Amina Rahman',
        'description' => 'The entrance light is not working. This report was linked to an existing issue.'],
    2 => ['title' => 'Entrance light is out', 'block' => 'Block B', 'date' => '03 Nov 2026',
        'status' => 'IN_PROGRESS', 'priority' => 'High', 'supports' => 1, 'reporter' => 'Farhan Karim',
        'description' => 'The Block B entrance light is not working after dark.'],
    1 => ['title' => 'Water leak beside pump room', 'block' => 'Block A', 'date' => '01 Nov 2026',
        'status' => 'CLOSED', 'priority' => 'Medium', 'supports' => 2, 'reporter' => 'Amina Rahman',
        'description' => 'A pipe near the pump room was leaking. The damaged section was replaced.'],
];

$reportButton = render('report_button');
$rows = [];
foreach ($issues as $id => $issue) {
    $rows[$id] = render('issue_row', [
        'ID' => $id, 'TITLE' => escape($issue['title']), 'TRACKING' => sprintf('SC-2026-%03d', $id),
        'BLOCK' => escape($issue['block']), 'DATE' => $issue['date'], 'SUPPORTERS' => $issue['supports'],
        'STATUS' => $issue['status'], 'STATUS_LABEL' => statusLabel($issue['status']),
    ]);
}

$statusNav = [
    'issues.html' => 'All statuses', 'in-progress.html' => 'In progress',
    'resolved.html' => 'Resolved', 'duplicates.html' => 'Duplicates',
];
$lists = [
    ['community.html', 'home', 'Community dashboard', 'Recent issues', $rows, 'issues.html'],
    ['issues.html', 'all', 'All issues', 'All reports', $rows, 'issues.html'],
    ['in-progress.html', 'all', 'Issues in progress', 'In progress', [$rows[2]], 'in-progress.html'],
    ['resolved.html', 'all', 'Resolved issues', 'Resolved reports', [$rows[1]], 'resolved.html'],
    ['duplicates.html', 'all', 'Duplicate issues', 'Linked reports', [$rows[3]], 'duplicates.html'],
    ['my-reports.html', 'mine', 'My reports', 'Reports by the demo resident', [$rows[3], $rows[1]], ''],
];

foreach ($lists as [$file, $active, $title, $listTitle, $visibleRows, $filter]) {
    $links = '';
    foreach ($statusNav as $url => $label) {
        $current = $url === $file ? ' aria-current="page"' : '';
        $links .= '<a href="' . $url . '"' . $current . '>' . $label . '</a>';
    }
    $filters = $filter === '' ? '' : '<nav class="filters preview-links" aria-label="Filter by status">' . $links . '</nav>';
    $dashboard = render('dashboard', [
        'HEADING' => $title, 'REPORT_BUTTON' => $reportButton, 'TOTAL' => count($issues),
        'ACTIVE' => 0, 'PROGRESS' => 1, 'CLOSED' => 1, 'LIST_HEADING' => $listTitle,
        'VIEW' => '', 'SEARCH' => '', 'STATUS_OPTIONS' => '', 'ISSUES' => implode('', $visibleRows),
    ]);
    $dashboard = preg_replace('~<form class="filters".*?</form>~s', $filters, $dashboard);
    writePage($file, $title, application($active, $dashboard));
}

function entry(string $title, string $author, string $date, string $text): string
{
    return render('entry', ['TITLE' => escape($title), 'AUTHOR' => escape($author), 'DATE' => $date, 'TEXT' => escape($text)]);
}

$worker = 'Rafiq Hasan';
foreach ($issues as $id => $issue) {
    $assigned = $id === 2;
    $closed = $id === 1;
    $actions = render('support_form', ['CSRF' => '', 'ID' => $id, 'COUNT' => $issue['supports'], 'BUTTON' => 'Support this issue']);
    if ($assigned) {
        $actions .= render('assign_form', ['CSRF' => '', 'ID' => $id, 'WORKERS' => option('1', $worker)]);
        $actions .= render('progress_form', ['CSRF' => '', 'ID' => $id, 'LABEL' => 'Progress note']);
    }
    $updates = match ($issue['status']) {
        'IN_PROGRESS' => entry('In progress', $worker, '05 Nov 2026', 'Replacement ordered.'),
        'CLOSED' => entry('Repair accepted', $issue['reporter'], '04 Nov 2026', 'The leak has stopped.'),
        default => entry('Linked as duplicate', 'Demo committee', '04 Nov 2026', 'Track repairs on the original issue.'),
    };
    $updates .= entry('Report created', $issue['reporter'], $issue['date'], $issue['description']);
    $estimate = $closed ? render('estimate_card', [
        'PURPOSE' => 'Replace leaking pipe fitting', 'AUTHOR' => $worker, 'DATE' => '02 Nov 2026',
        'LINE_ROWS' => render('cost_row', ['DESCRIPTION' => 'Pipe fitting', 'QUANTITY' => 1, 'AMOUNT' => '450.00']),
        'TOTAL' => '450.00', 'OUTCOME' => 'Approved', 'REASON' => '',
        'EXPENSES' => render('expense_row', ['DESCRIPTION' => 'Replacement fitting', 'DATE' => '03 Nov 2026', 'AMOUNT' => '430.00']),
        'DECISION_FORM' => '', 'EXPENSE_FORM' => '',
    ]) : render('no_estimates');
    $detail = render('detail', [
        'CSRF' => '', 'ID' => $id, 'TITLE' => escape($issue['title']), 'TRACKING' => sprintf('SC-2026-%03d', $id),
        'STATUS' => $issue['status'], 'STATUS_LABEL' => statusLabel($issue['status']), 'PRIORITY' => $issue['priority'],
        'DESCRIPTION' => escape($issue['description']), 'CATEGORY' => $closed ? 'Plumbing' : 'Electrical',
        'LOCATION' => $issue['block'], 'REPORTER' => escape($issue['reporter']), 'DATE' => $issue['date'],
        'ASSIGNMENT' => $assigned ? render('assignment_info', ['WORKER' => $worker, 'DUE' => '08 Nov 2026']) : '',
        'DUPLICATE_INFO' => $id === 3 ? render('duplicate_info', ['ID' => 2, 'TRACKING' => 'SC-2026-002']) : '',
        'UPDATES' => $updates, 'DEADLINE_HISTORY' => '', 'ESCALATIONS' => '',
        'ESTIMATES' => $estimate, 'COMMENTS' => $assigned ? entry('New update', 'Demo committee', '05 Nov 2026', 'The team will check delivery tomorrow.') : render('no_comments'),
        'ACTIONS' => $actions,
    ]);
    writePage("issue-{$id}.html", $issue['title'], application('all', readOnlyForms($detail)));
}

$report = render('report', [
    'CSRF' => '', 'CATEGORIES' => option('electrical', 'Electrical') . option('plumbing', 'Plumbing'),
    'LOCATIONS' => option('a', 'Block A') . option('b', 'Block B'),
]);
$report = preg_replace('~<input type="hidden"[^>]*>~', '', $report);
$report = preg_replace('~\sname="[^"]+"~', '', $report);
$report = str_replace('method="post" action="actions.php"', 'method="get" action="report-preview.html"', $report);
writePage('report.html', 'Report an issue', application('report', $report));
$confirmation = '<section class="panel form-panel"><h2>Demo form complete</h2><p>Your form passed validation. The public demo does not send or save report details.</p><div class="form-footer"><a class="btn" href="issues.html">Browse reports</a><a class="btn light" href="report.html">Try another report</a></div></section>';
writePage('report-preview.html', 'Demo form complete', application('report', $confirmation));

$notice = render('notification_row', [
    'MESSAGE' => 'The entrance light repair is in progress.', 'DATE' => '05 Nov 2026', 'STATE' => 'Unread',
    'ISSUE_LINK' => render('notification_issue_link', ['ID' => 2]),
    'READ_BUTTON' => render('notification_read_form', ['CSRF' => '', 'ID' => 1]),
]);
writePage('notifications.html', 'Notifications', application('notifications', render('notifications', ['NOTIFICATION_ROWS' => readOnlyForms($notice)])));

$adminRow = render('admin_row', [
    'ID' => 2, 'TITLE' => escape($issues[2]['title']), 'TRACKING' => 'SC-2026-002', 'LOCATION' => 'Block B',
    'PRIORITY' => 'High', 'STATUS' => 'IN_PROGRESS', 'STATUS_LABEL' => 'In Progress', 'FLAG' => 'Overdue',
    'WORKER' => $worker, 'DUE' => 'Due 08 Nov 2026',
]);
writePage('administrator.html', 'Administrator', application('admin', render('admin', [
    'OPEN_COUNT' => 1, 'UNASSIGNED_COUNT' => 0, 'OVERDUE_COUNT' => 1, 'WORKER_COUNT' => 2, 'ADMIN_ROWS' => $adminRow,
])));

$maintenance = <<<'HTML'
<header class="page-heading">
  <div><h1>My maintenance assignments</h1><p>Assignments for demo worker Rafiq Hasan.</p></div>
</header>
<section class="stat-grid" aria-label="Assignment summary">
  <article class="stat-card"><span>Total assignments</span><strong>1</strong></article>
  <article class="stat-card"><span>In progress</span><strong>1</strong></article>
</section>
<section class="panel" aria-labelledby="assignments-title">
  <h2 id="assignments-title">Current assignments</h2>
  <div class="issue-list">
    <a class="issue" href="issue-2.html">
      <span class="issue-body">
        <b>Entrance light is out</b>
        <small>SC-2026-002 · Block B · Due 08 Nov 2026</small>
        <small><span class="priority high">High priority</span></small>
      </span>
      <span class="status progress">In progress</span>
    </a>
  </div>
</section>
HTML;
writePage('maintenance.html', 'Maintenance assignments', application('worker', $maintenance));

foreach (['login' => 'sign-in.html', 'register' => 'register.html'] as $template => $filename) {
    $title = $template === 'login' ? 'Sign-in preview' : 'Registration preview';
    $form = render($template, ['CSRF' => '']);
    $form = preg_replace('~<details class="demo">.*?</details>~s', '', $form);
    $links = '<div class="preview-links"><a class="btn" href="index.html">Choose a demo role</a>'
        . '<a href="' . ($template === 'login' ? 'register.html">Registration preview' : 'sign-in.html">Sign-in preview') . '</a></div>';
    $form = preg_replace('~</form>\s*<p>.*?</p>~s', '</form>' . $links, $form);
    $callout = render('flash', ['ERROR' => '', 'MESSAGE' => 'Public preview. Account forms are disabled here.']);
    writePage($filename, $title, render('guest', ['FLASH' => $callout, 'FORM' => readOnlyForms($form)]));
}

echo "GitHub Pages demo built in docs/.\n";
