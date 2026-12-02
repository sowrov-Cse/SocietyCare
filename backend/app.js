const modal = document.getElementById('issueModal');
const openButton = document.getElementById('newIssueBtn');
const toast = document.getElementById('toast');
const issueRows = document.getElementById('issueRows');
const statusFilter = document.getElementById('statusFilter');
const search = document.getElementById('globalSearch');
const exportButton = document.getElementById('exportBtn');
const totalIssues = Number(document.getElementById('totalIssues').textContent);
let toastTimer;
let nextPreview = 1;

function showToast(message) {
    clearTimeout(toastTimer);
    toast.textContent = message;
    toast.classList.add('show');
    toastTimer = setTimeout(() => toast.classList.remove('show'), 3500);
}

openButton.addEventListener('click', () => modal.showModal());
document.getElementById('closeModal').addEventListener('click', () => modal.close());
document.getElementById('cancelModal').addEventListener('click', () => modal.close());
modal.addEventListener('close', () => openButton.focus());

function visibleRows() {
    return Array.from(issueRows.querySelectorAll('tr[data-status]:not([hidden])'));
}

function filterIssues() {
    const query = search.value.trim().toLowerCase();
    const status = statusFilter.value;
    const records = Array.from(issueRows.querySelectorAll('tr[data-status]'));
    const empty = document.getElementById('emptyIssues');

    for (const row of records) {
        const matchesSearch = row.textContent.toLowerCase().includes(query);
        const matchesStatus = status === 'all' || row.dataset.status === status;
        row.hidden = !matchesSearch || !matchesStatus;
    }

    const visible = visibleRows().length;
    document.getElementById('filteredIssues').hidden = !records.length || visible > 0;
    if (empty) empty.hidden = records.length > 0;
    exportButton.disabled = visible === 0;

    const count = document.getElementById('visibleCount');
    if (query || status !== 'all') {
        count.textContent = visible + (visible === 1 ? ' matching issue' : ' matching issues');
    } else {
        const previewCount = records.filter(row => row.classList.contains('preview-row')).length;
        count.textContent = 'Showing ' + (visible - previewCount) + ' of ' + totalIssues + ' issues';
        if (previewCount) count.textContent += ' plus ' + previewCount + (previewCount === 1 ? ' local preview' : ' local previews');
    }
}

statusFilter.addEventListener('change', filterIssues);
search.addEventListener('input', filterIssues);

document.getElementById('issueForm').addEventListener('submit', event => {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const id = 'PREVIEW-' + String(nextPreview++).padStart(3, '0');
    const row = document.createElement('tr');
    row.classList.add('preview-row');
    row.dataset.status = 'Open';

    const titleCell = row.insertCell();
    const title = document.createElement('strong');
    const tracking = document.createElement('small');
    title.textContent = data.get('title');
    tracking.textContent = id + ' / ' + data.get('category');
    titleCell.append(title, tracking);

    row.insertCell().textContent = data.get('block') + ' / ' + data.get('road');
    row.insertCell().textContent = window.SOCIETYCARE_USER.name;
    const priority = document.createElement('span');
    priority.classList.add('priority', String(data.get('priority')).toLowerCase());
    priority.textContent = data.get('priority');
    row.insertCell().append(priority);
    const status = document.createElement('span');
    status.className = 'status open';
    status.textContent = 'Open';
    row.insertCell().append(status);
    row.insertCell().textContent = 'Preview';

    issueRows.prepend(row);
    filterIssues();
    form.reset();
    modal.close();
    showToast(id + ' added to this page.');
});

exportButton.addEventListener('click', () => {
    const rows = [['Issue', 'Location', 'Reporter', 'Priority', 'Status']];
    for (const row of visibleRows()) {
        rows.push(Array.from(row.cells).slice(0, 5).map(cell => cell.innerText.replace(/\s+/g, ' ').trim()));
    }
    const csv = rows.map(row => row.map(value => {
        const safeValue = /^[=+\-@]/.test(value) ? "'" + value : value;
        return '"' + safeValue.replace(/"/g, '""') + '"';
    }).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'societycare-issues.csv';
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    showToast('Visible issues exported.');
});

filterIssues();
