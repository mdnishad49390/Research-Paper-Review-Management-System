# RPRMS — Research Paper Review Management System

A vanilla HTML/CSS/JavaScript front end with a procedural PHP + Oracle (`oci8`) back end. It supports three roles:

- **Author** — register/sign in, submit a paper with a PDF/DOCX file, list papers, and see status.
- **Reviewer** — sign in, see assigned papers, and submit a score/recommendation/comments.
- **Editor** — sign in, see dashboard metrics, browse papers and reviewers, assign reviewers, and record final decisions.
- **Admin** — manage accounts, papers, tracks, and reviewers; review system-wide activity and final decisions.

---

## 1. Requirements

- PHP 8.0+ with the **oci8** extension enabled.
- Oracle Database XE (11gR2, 18c, or 21c) and Oracle Instant Client available to PHP.
- Apache (XAMPP/WampServer) or PHP's built-in server for local testing.
- Write access to the `uploads/` directory by the PHP/Apache user.

> The front end uses no build step and no external JavaScript framework.

---

## 2. Database setup

Run the scripts in order with SQL*Plus, SQL Developer, or another Oracle client:

```text
database/schema.sql
database/seed.sql
```

`database/schema.sql` **drops and recreates** the RPRMS tables and sequences. Do not run it against a database whose data you need to keep.

The schema creates:

| Object | Purpose |
| --- | --- |
| `TRACK` | Conference tracks |
| `AUTHOR` | Author profiles |
| `REVIEWER` | Reviewer directory |
| `PAPER` | Submitted papers, including `DOCUMENT_PATH` / `DOCUMENT_NAME` |
| `AUTHOR_PAPER` | Many-to-many author/paper link, including `IS_PRIMARY` |
| `REVIEW_ASSIGNMENT` | Editor-to-reviewer assignments |
| `REVIEW` | Reviewer score, recommendation, and comments |
| `APP_USER` | Login accounts, roles, and links to author/reviewer profiles |
| `DECISION` | Final editor decision and remarks |

Sequences: `SEQ_AUTHOR`, `SEQ_PAPER`, `SEQ_REVIEW`, `SEQ_ASSIGNMENT`, `SEQ_DECISION`, `SEQ_USER`.

The seed creates tracks, four authors, four reviewers, five papers, assignments, reviews, decisions, and login accounts.

### Seeded logins

All seeded accounts use the password **`password123`**.

| Username | Role | Profile |
| --- | --- | --- |
| `editor` | Editor | Prof. Junaed Ahmed |
| `admin` | Admin | System Administrator |
| `rahim` | Author | Rahim Ahmed |
| `ayesha` | Author | Ayesha Karim |
| `imran` | Author | Imran Hossain |
| `farhana` | Reviewer | Dr. Farhana Islam |
| `rezwan` | Reviewer | Dr. Rezwan Ahmed |
| `samiul` | Reviewer | Dr. Samiul Haque |
| `tanvir` | Reviewer | Dr. Tanvir Malik |

New authors can self-register from the sign-in page; registration creates both an `AUTHOR` profile and an `APP_USER` login account.

---

## 3. Application configuration

Database credentials are no longer hard-coded in `api/db.php`. They are read by `api/config.php` from environment variables:

```text
RPRMS_DB_USER        default: rpms
RPRMS_DB_PASSWORD    required: set via environment or api/config.local.php
RPRMS_DB_CONNECTION  default: Nishad:1521/XE
RPRMS_DB_CHARSET     default: AL32UTF8
```

For local development you can instead copy:

```text
api/config.local.php.example  ->  api/config.local.php
```

and edit the values. `api/config.local.php` is ignored by git.

Example (PowerShell):

```powershell
$env:RPRMS_DB_USER = "rpms"
$env:RPRMS_DB_PASSWORD = "your-password"
$env:RPRMS_DB_CONNECTION = "Nishad:1521/XE"
```

For production, set these in the web-server/PHP-FPM environment. The repository intentionally contains no real database password.

---

## 4. Running locally

With XAMPP/Apache, place the project under `htdocs` and open:

```text
http://localhost/Research-Paper-Review-Management-System/
```

Or use PHP's built-in server from the project root:

```powershell
php -S localhost:8000
```

Then open `http://localhost:8000/`.

Make sure `uploads/` exists and is writable. Uploaded files are saved with random names; the original filename is stored separately in Oracle. The included `uploads/.htaccess` disables directory listing and blocks PHP execution in that directory.

---

## 5. Authentication and access control

- Passwords are hashed with `password_hash()` and checked with `password_verify()`.
- Login accepts a username or email.
- Successful login regenerates the PHP session ID and stores the role, display name, and linked author/reviewer ID in `$_SESSION`.
- `api/author.php` requires `AUTHOR`; `api/reviewer.php` requires `REVIEWER`; `api/editor.php` requires `EDITOR` or `ADMIN`.
- `api/admin.php` requires `ADMIN`; state-changing requests require the session CSRF token.
- Dashboard pages call `RPRMS.guardPage()` on load and redirect unauthenticated or wrong-role users.
- State-changing requests require an `X-CSRF-Token` header that matches the session token.
- API responses never expose raw Oracle error text; details are written to the PHP error log.
- Diagnostic scripts (`api/phpinfo.php`, `api/test_*.php`) were removed.

The session cookie is `HttpOnly`, `SameSite=Lax`, and uses `Secure` when the request is HTTPS.

---

## 6. API reference

All endpoints return JSON. `success: false` responses include an `error` message.

### `api/auth.php`

| Method | Action | Description |
| --- | --- | --- |
| GET | `?action=session` | Current session, role, and CSRF token |
| POST | `?action=login` | Body: `{ "username": "...", "password": "..." }` |
| POST | `?action=register` | Body: name, email, affiliation, username, password, password2 |
| POST | `?action=logout` | Destroys the session |

### `api/author.php` (AUTHOR only)

| Method | Action | Description |
| --- | --- | --- |
| GET | `?action=tracks` | Dynamic track list |
| GET | `?action=my_papers` | Papers linked to the signed-in author |
| POST | `?action=submit_paper` | `multipart/form-data`: title, abstract, track_id, page_count, coauthors, paper_document |

`submit_paper` validates PDF/DOCX extension, MIME type, and a 10 MB limit, moves the file into `uploads/`, inserts the paper and primary `AUTHOR_PAPER` row, and inserts co-author rows in the same transaction. If the transaction fails, the uploaded file is removed.

### `api/reviewer.php` (REVIEWER only)

| Method | Action | Description |
| --- | --- | --- |
| GET | `?action=my_assignments` | Assignments for the signed-in reviewer |
| POST | `?action=submit_review` | Body: assignment_id, score (1–10), recommendation, comments |

A review can only be submitted for an assignment owned by the current reviewer, and only once. Completion updates `REVIEW_ASSIGNMENT.ASSIGNMENT_STATUS`.

### `api/editor.php` (EDITOR / ADMIN only)

| Method | Action | Description |
| --- | --- | --- |
| GET | `?action=dashboard` | Paper/decision/reviewer/track counters |
| GET | `?action=papers` | All papers with review count and average score |
| GET | `?action=reviewers` | Reviewer directory with active/total workloads |
| GET | `?action=pending_decisions` | Papers without a decision, with average score and recommendations |
| POST | `?action=assign_reviewer` | Body: paper_id, reviewer_id, assignment_date |
| POST | `?action=record_decision` | Body: paper_id, final_status, decision_date, remarks |

`assign_reviewer` prevents duplicate reviewer/paper assignments, rejects papers with a final decision, creates the assignment, and moves the paper to `Under Review` when appropriate.

`record_decision` inserts or updates `DECISION`, stores the editor's `APP_USER` ID, and updates `PAPER.PAPER_STATUS` to `Accepted`, `Rejected`, or `Revision Required`.

### `api/admin.php` (ADMIN only)

The Admin portal at `admin.html` provides system-wide statistics, account management, paper and track management, reviewer management, and review/decision history. Admin accounts are seeded by `database/seed.sql`; creating Author or Reviewer accounts also creates or links the corresponding profile.

---

## 7. Status transitions

```text
Author submits          -> Submitted
Editor assigns reviewer -> Under Review
Reviewer submits review -> Under Review (assignment becomes Completed)
Editor records decision -> Accepted / Rejected / Revision Required
```

A paper with `Accepted` or `Rejected` can no longer receive new reviewer assignments.

---

## 8. Key files

| File | Responsibility |
| --- | --- |
| `api/bootstrap.php` | Session bootstrap, JSON helpers, auth/CSRF helpers, Oracle exception helpers |
| `api/config.php` | Environment/config.local.php settings |
| `api/db.php` | Oracle connection |
| `api/auth.php` | Registration, login, session, logout |
| `api/author.php` | Tracks, author papers, multipart submission |
| `api/reviewer.php` | Reviewer assignments and review submission |
| `api/editor.php` | Editor dashboard, papers, reviewers, assignments, decisions |
| `js/api.js` | Shared session/CSRF fetch helpers, HTML escaping, page guards |
| `js/auth.js` | Login/register UI |
| `js/dashboard.js` | Author and reviewer dashboards, navigation, sign-out |
| `js/editor.js` | Live editor tables, dropdowns, assignment, decision flow |
| `database/schema.sql` | Oracle DDL |
| `database/seed.sql` | Demo data and login accounts |
| `uploads/.htaccess` | Blocks PHP execution and directory listing for uploads |

---

## 9. Security notes

- All dynamic values rendered through `innerHTML` in the editor and dashboard scripts are escaped with `RPRMS.escapeHtml()`.
- SQL uses Oracle bind variables.
- State-changing APIs require an authenticated session and CSRF token.
- Uploaded files are stored outside the database using generated names; the original name is only metadata.
- Error details go to the server log, not the HTTP response.
- For production, use HTTPS, set strong Oracle credentials via environment variables, and keep `api/config.local.php` out of version control.

---

## 10. Upgrading an existing database

`database/schema.sql` is the canonical schema for this version and **recreates** the RPRMS tables. If your current `rpms` schema predates this version, it may not contain:

- `PAPER.DOCUMENT_PATH` / `PAPER.DOCUMENT_NAME`
- `AUTHOR_PAPER.IS_PRIMARY`
- `APP_USER.DISPLAY_NAME` / `APP_USER.AUTHOR_ID` / `APP_USER.REVIEWER_ID`
- `DECISION.DECIDED_BY`

Back up any data first, then run `database/schema.sql` and `database/seed.sql`. If you must preserve existing production data, create a migration that adds those columns, maps `APP_USER` rows to `AUTHOR` / `REVIEWER` by email, and creates `SEQ_USER` above the current maximum `USER_ID` instead of dropping the tables.
