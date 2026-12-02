# SocietyCare Web UI

A responsive frontend prototype for the SocietyCare community problem reporting and resolution system.

## Run locally
Open `index.html` in a browser. No build tools are required.

## Included interactions
- Responsive dark dashboard inspired by the supplied reference
- Sidebar navigation for the project areas
- Search and status filtering for the issue register
- Functional report-issue modal that adds a new issue row
- CSV export of visible issue records
- Sample community activity, worker workload and issue statistics

## GitHub Pages deployment
1. Create a GitHub repository (for example, `societycare-ui`).
2. Upload `index.html`, `style.css`, `app.js`, and this README to the repository root.
3. Open **Settings → Pages**.
4. Under **Build and deployment**, select **Deploy from a branch**.
5. Select `main` and `/ (root)`, then Save.
6. Wait for deployment and open the generated `https://USERNAME.github.io/REPOSITORY/` URL.

## Important
This is a frontend demonstration using sample data in the browser. It does not connect to the PHP/MySQL database. GitHub Pages serves static files and does not execute PHP. Connect a separately hosted PHP API for live database functionality.

All sample names and records are fictional.
