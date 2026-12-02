# Remediated University Portal — seven reported findings

This is a **separate copy** of the user's original project. The original ZIP and PDF evidence were not edited or replaced. Changes address the seven findings in `Report1.zip`, whose reports have separate remediation appendices in `Remediated_Reports_7.zip`.

## Compatibility update: same original UI and demo data

- All original HTML, CSS, visual assets, pages, and uploaded files are retained **unchanged**. The demo data values remain the same; only demo password storage changes from plaintext to secure hashes (the corresponding demo passwords still work).
- The secured student API now supports **both** original imported `students` tables (which lack the optional `photo` column) **and** tables created by `api/setup.php` (which have that column). Dashboard, Profile, and Admin student details no longer fail just because the original database has no `photo` field.
- The original student/admin profile-page redirects are preserved, but now use the authenticated PHP session instead of a role supplied by browser storage.
- Some security-related behavior intentionally changes: a student cannot access other students' private data or admin actions; admin-created student accounts require an initial password, which is hashed before storage.
- **Existing installation:** Replace the code files in `student-management-system-fixed` with this release. Do **not** re-import SQL or run `api/setup.php`; existing `student_system_fixed` records can remain untouched. Force-refresh the browser with `Ctrl+Shift+R` after updating.

## Ready for the isolated fixed database (Ubuntu/XAMPP)

This release is already configured to connect to **`student_system_fixed`** in `api/db.php`. It is packaged under the separate folder **`student-management-system-fixed`**, so it does not need to replace the original application. The user has already imported the modified `student_system.sql` into the fixed database; do not import it again or run `api/setup.php` on that database.

After extracting the ZIP, place the `student-management-system-fixed` directory inside XAMPP's `/opt/lampp/htdocs/`. Open `http://localhost/student-management-system-fixed/` after Apache and MySQL are running. No code-editor changes are required. Filesystem permissions may require administrator authorization for copying into XAMPP's directory.

## Modified application files

| File | Changes |
|---|---|
| `js/main.js` | Encode search text (DOM XSS), verify authenticated role before building protected pages (forced browsing and role manipulation), perform server logout. |
| `js/student.js` | Encode saved announcement title/body (stored XSS). |
| `js/api.js` | Stop trusting browser Session Storage for identity, call `/auth/me`, use server logout. |
| `js/auth.js` | Authenticate then let the destination page query the server for the verified identity. |
| `js/admin.js` | Require a chosen initial password when creating a student, so it can be hashed instead of storing a predictable plaintext default. |
| `api/index.php` | Use prepared SQL login/search queries, password verification, limited response fields, admin/ownership authorization, hardened PHP session cookie, no insecure bearer token fallback. |
| `api/jwt.php` | Retired the legacy JWT issuer/verifier and removed unsafe algorithm-selection behavior (the portal now uses PHP sessions). |
| `api/setup.php` | Hash passwords for freshly seeded test data. **This script drops and recreates tables. Do not run on an existing database unless you intentionally want to erase its data and have a backup.** |
| `api/migrate_passwords.php` | One-time CLI-only migration for **existing** databases imported from the original `student_system.sql`, converting plaintext passwords into PHP salted password hashes. |
| `student_system.sql` | The copied SQL dump's demo password column values are replaced with bcrypt hashes so **fresh imports of the modified dump** work with password_verify(). |

## Important: existing database password migration

The **original ZIP's** `student_system.sql` contains plaintext demo passwords, but **this modified copy's SQL dump now contains bcrypt password hashes**. The modified login requires proper password hashes. Therefore, **back up your current database before doing anything**, then (for a database previously imported from the original, unpatched SQL dump) run the following once with XAMPP's PHP CLI from the project root:

```bash
php api/migrate_passwords.php
```

On Windows XAMPP, use its PHP executable (often `C:\xampp\php\php.exe`) from a terminal. Run the command against the **same database** your modified `api/db.php` connects to. This script updates credentials but does not drop tables.

For a fresh **disposable** local database only, import the **modified** `student_system.sql` or use `api/setup.php?confirm=yes` to seed hashed demo passwords. The setup script is destructive and must never be used to preserve existing records. If you imported the original ZIP's unpatched SQL dump earlier, use the migration before testing logins.

## Local source-level regression checks

With Node.js installed:

```bash
node tests/role_guard_test.js
node --check js/main.js
node --check js/api.js
node --check js/auth.js
```

The regression script checks simulated UI role decisions, reflected and stored XSS markup encoding, and important PHP source authorization patterns. It is **not a PHP/MySQL or browser security test**.

## Live retesting (owner to complete)

Start XAMPP Apache and MySQL on a local, isolated test environment. Use the **modified project** as the served code and a disposable/backed-up database. Perform the T1–Tn steps in each report's appended section, capture your real browser and Network/Burp screenshots, and only then update `PENDING RETESTING` / `NOT TESTED` with actual results. This package contains no fabricated test screenshots.

Checks include:

- Student cannot open admin pages or perform any admin API operation (403).
- Student cannot read or edit another student's profile/grades (403), but can access their own.
- SQLi identifier strings return 401 and reveal no credentials.
- XSS payloads render as literal text without executing.
- A real administrator can still access approved management functions.
- PHP session cookie is HttpOnly/SameSite after a fresh login.

## Scope and limitation

This work targets **the seven supplied reports**. The originally supplied project is an intentionally vulnerable lab and still contains other security-sensitive features (such as file-upload/document/URL-preview endpoints) that were **not the subject of these seven reports and have not been comprehensively audited or remediated**. Do **not** deploy this project to the public internet or claim it is free of all vulnerabilities based solely on these edits.
