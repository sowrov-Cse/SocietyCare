const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];
const modal = $('#issueModal'), toast = $('#toast');
const currentUser = window.SOCIETYCARE_USER || {};
function showToast(message) {
  toast.textContent = message; toast.classList.add('show');
  setTimeout(() => toast.classList.remove('show'), 2600);
}
function openModal() { modal.classList.add('show'); modal.setAttribute('aria-hidden', 'false'); }
function closeModal() { modal.classList.remove('show'); modal.setAttribute('aria-hidden', 'true'); }
$('#newIssueBtn').addEventListener('click', openModal);
$('#closeModal').addEventListener('click', closeModal);
$('#cancelModal').addEventListener('click', closeModal);
modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });

const name = currentUser.name || 'Resident';
const labels = { RESIDENT: 'Resident', COMMITTEE: 'Committee Admin', WORKER: 'Maintenance Worker' };
$('.profile-info strong').textContent = name;
$('.profile-info span').textContent = labels[currentUser.role] || currentUser.role || 'Resident';
const initials = name.split(/\s+/).map(x => x[0]).slice(0, 2).join('').toUpperCase();
$('.avatar').textContent = initials; $('.top-avatar').textContent = initials;

// This issue form is still a front-end demo; database integration is a later step.
let nextIssue = 6;
$('#issueForm').addEventListener('submit', e => {
  e.preventDefault();
  const data = new FormData(e.currentTarget);
  const id = `SC-2026-${String(nextIssue++).padStart(3, '0')}`;
  const title = String(data.get('title') || '').replace(/[<>]/g, '');
  const category = String(data.get('category') || '');
  const block = String(data.get('block') || '').replace(/[<>]/g, '');
  const road = String(data.get('road') || '').replace(/[<>]/g, '');
  const priority = String(data.get('priority') || 'Medium');
  const symbol = category === 'Electrical' ? 'ϟ' : category === 'Plumbing' ? '⌁' : category === 'Drainage' ? '≋' : '♲';
  const type = category === 'Electrical' ? 'electrical' : category === 'Plumbing' ? 'plumbing' : category === 'Drainage' ? 'drainage' : 'waste';
  const row = document.createElement('tr'); row.dataset.status = 'Open';
  row.innerHTML = `<td><div class="issue-title"><span class="issue-symbol ${type}">${symbol}</span><div><strong></strong><small>${id} · ${category}</small></div></div></td><td></td><td></td><td><span class="priority ${priority.toLowerCase()}">${priority}</span></td><td><span class="status open">Open</span></td><td><button class="row-menu" aria-label="Open issue">↗</button></td>`;
  $('strong', row).textContent = title; const cells = $$('td', row);
  cells[1].textContent = `${block} · ${road}`; cells[2].textContent = name;
  $('#issueRows').prepend(row);
  $('#totalIssues').textContent = Number($('#totalIssues').textContent) + 1;
  $('#visibleCount').textContent = `Showing ${Math.min(4, $$('#issueRows tr').length)} issues`;
  e.currentTarget.reset(); closeModal(); showToast(`Issue ${id} submitted in demo mode.`);
});
$('#statusFilter').addEventListener('change', e => {
  let visible = 0;
  $$('#issueRows tr').forEach(row => {
    const show = e.target.value === 'all' || row.dataset.status === e.target.value;
    row.style.display = show ? '' : 'none'; if (show) visible++;
  });
  $('#visibleCount').textContent = `Showing ${visible} issue${visible === 1 ? '' : 's'} in this view`;
});
$('#globalSearch').addEventListener('input', e => {
  const q = e.target.value.toLowerCase(); let visible = 0;
  $$('#issueRows tr').forEach(row => {
    const show = row.textContent.toLowerCase().includes(q);
    row.style.display = show ? '' : 'none'; if (show) visible++;
  });
  $('#visibleCount').textContent = `Showing ${visible} matching issue${visible === 1 ? '' : 's'}`;
});
$('#exportBtn').addEventListener('click', () => {
  const rows = [['Issue','Location','Reporter','Priority','Status'],
    ...$$('#issueRows tr').map(r => $$('td', r).slice(0,5).map(c => c.innerText.replace(/\n/g,' ')))];
  const csv = rows.map(r => r.map(v => '"' + String(v).replace(/"/g,'""') + '"').join(',')).join('\n');
  const url = URL.createObjectURL(new Blob([csv], {type:'text/csv'}));
  const a = document.createElement('a'); a.href = url; a.download = 'societycare-issues.csv'; a.click();
  URL.revokeObjectURL(url); showToast('Issue report exported.');
});
function setPage(page) {
  const titles = {
    overview:['Community overview',"Here’s what’s happening across your community today."],
    issues:['Issue register','Review, filter and manage community reports.'],
    report:['Report a problem','Submit a new maintenance or community issue.'],
    assignments:['Assignments','Monitor workers, due dates and repair progress.'],
    residents:['Residents','Manage residents in your housing society.'],
    workers:['Maintenance team','View your maintenance staff and active workload.'],
    analytics:['Analytics','Understand recurring issues and resolution performance.'],
    settings:['Settings','Manage your SocietyCare workspace preferences.']
  };
  const [title, sub] = titles[page] || titles.overview;
  $('#pageTitle').textContent = title; $('#pageSubtitle').textContent = sub;
  $$('.nav-link[data-page]').forEach(b => b.classList.toggle('active', b.dataset.page === page));
  if (page === 'report') openModal(); else if (page !== 'overview') showToast(`${title} view selected — demo interface`);
  $('#sidebar').classList.remove('open');
}
$$('[data-page]').forEach(b => b.addEventListener('click', () => setPage(b.dataset.page)));
$('#mobileMenu').addEventListener('click', () => $('#sidebar').classList.toggle('open'));
$('#chartRange').addEventListener('change', e => showToast(`Chart range: ${e.target.value}`));
$$('.row-menu').forEach(b => b.addEventListener('click', () => showToast('Issue details selected.')));
