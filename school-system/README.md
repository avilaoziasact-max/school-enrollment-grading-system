# School Enrollment and Grading System

A plain PHP and SQLite web app. No Composer, no database server, no setup.

## Features
- Full CRUD for Students, Subjects and Enrollments (create, list, edit, delete)
- Search on every list
- Validation: required fields, valid email, no duplicate enrollment
- Grades per quarter (Q1 to Q4) with auto-computed final grade and remarks
- Printable report card with general average
- Dashboard: totals, average grade, pass rate, enrollment per subject
- CSRF protection and prepared statements

## Requirements
PHP 8.1 or newer with the `pdo_sqlite` extension (enabled by default in XAMPP).

## Run it
**Option A: built-in server**
```
cd school-system
php -S localhost:8000
```
Open http://localhost:8000

**Option B: XAMPP**
Copy this folder into `htdocs`, start Apache, open http://localhost/school-system

The database (`data/school.db`) and the demo records are created automatically on first run.
To reset, delete the `data` folder.

## Files
- `index.php`: routing, CRUD, grades, dashboard
- `db.php`: connection, tables (migration), demo data (seeder), helpers
- `style.css`: styling
