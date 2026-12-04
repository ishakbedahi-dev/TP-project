# DSS — Decision Support System for University Specialization Selection

## 1. Project Description

The **Decision Support System for University Specialization Selection (DSS)** is a full-stack web application designed for university Computer Science students and administrators (University of Guelma, 3rd Year ISIL Practical Project). It evaluates and ranks available university specializations using the **Weighted Sum Model (WSM)** based on decision criteria, criterion weights, specialization evaluation scores (1–10 scale), and each student's verified academic grades (0–20 scale).

## 2. Project Objectives

- Provide a centralized, role-secured academic decision-making portal for Administrators and Students.
- Allow Administrators to manage student accounts, academic subjects, grades, specializations, evaluation criteria, weights, and specialization evaluation matrices.
- Implement the **Weighted Sum Model (WSM)** rigorously with benefit/cost normalization, weight normalization, grade-adjusted competency fit, descending ranking, and exact tie detection.
- Protect student privacy through strict PHP session authentication, backend role-based access control, and session-scoped data retrieval.
- Present clear analytical tables, visual charts, and recommendation explanations to students and administrators.

## 3. Technologies Used

- **Frontend**: HTML5, CSS3, JavaScript (ES6+ Fetch API), Bootstrap 5.3, Bootstrap Icons, Chart.js
- **Backend**: PHP 8+ (strict types, modular REST-like JSON endpoints)
- **Database**: MySQL / MariaDB via **PHP PDO** with prepared statements
- **Authentication & Security**: PHP Sessions (`HttpOnly`, `SameSite=Lax`, `use_strict_mode`), `password_hash()` / `password_verify()`, CSRF token verification (`X-CSRF-Token`), XSS HTML escaping
- **Local Environment**: XAMPP (Apache + MySQL + phpMyAdmin)

## 4. System Architecture

The system follows a clean three-tier client-server architecture:

1. **Presentation Layer (`frontend/`)**:
   - Responsive Bootstrap 5 + custom CSS dashboard shell with sidebar navigation, topbar, modals, and Chart.js visualizations.
   - Communicates asynchronously with PHP JSON endpoints using `DSS.apiFetch()` (`frontend/js/api.js`), which automatically attaches CSRF tokens and handles session redirects.
2. **Application & Business Logic Layer (`backend/`)**:
   - `config/`: Database PDO connection (`database.php`) and shared security/validation/academic helpers (`functions.php`).
   - `auth/`: Session inspection (`session.php`), login (`login.php`), logout (`logout.php`), and one-time admin initialization (`setup_admin.php`).
   - `admin/`: Endpoints strictly protected by `requireAdmin()` and `requireCsrf()`.
   - `student/`: Read-only endpoints strictly protected by `requireStudent()` and `getAuthenticatedStudent($pdo)`.
   - `wsm/`: Deterministic Weighted Sum Model computation (`ranking.php`) and calculation/persistence endpoint (`calculate.php`).
3. **Data Layer (`database/`)**:
   - Normalized InnoDB MySQL relational schema (`dss_database.sql`) with foreign keys, unique constraints, and `CHECK` constraints, plus optional reference test data (`test_data.sql`).

## 5. Project Structure

```text
DSS_Project/
├── frontend/
│   ├── index.html                    # Landing page
│   ├── login.html                    # Sign-in portal (no public registration)
│   ├── setup.html                    # One-time Admin initialization UI
│   ├── student/
│   │   ├── dashboard.html            # Student summary & recommendation preview
│   │   ├── profile.html              # Personal academic profile & full transcript
│   │   ├── specializations.html      # Available specializations catalog
│   │   ├── compare.html              # Side-by-side comparison + radar chart
│   │   └── results.html              # Full WSM ranking, chart & criterion breakdown
│   ├── admin/
│   │   ├── dashboard.html            # Admin statistics & distribution chart
│   │   ├── students.html             # Searchable/filterable student directory
│   │   ├── add-student.html          # Transactional student account creation
│   │   ├── edit-student.html         # Edit student info, status & password reset
│   │   ├── subjects.html             # Academic subjects & coefficients CRUD
│   │   ├── grades.html               # Student grade entry & editing (0–20 scale)
│   │   ├── specializations.html      # Specializations & eligibility criteria CRUD
│   │   ├── criteria.html             # WSM criteria & weights management
│   │   ├── evaluations.html          # 1–10 baseline matrix & student overrides
│   │   └── results.html              # All students' WSM results & batch runner
│   ├── css/
│   │   └── style.css                 # Custom dashboard styling
│   ├── js/
│   │   ├── api.js                    # API client, CSRF, session guard, XSS escaping
│   │   ├── auth.js                   # Login & setup page controller
│   │   ├── admin.js                  # Admin portal page controllers
│   │   └── student.js                # Student portal page controllers
│   └── images/
│       └── logo.svg                  # University DSS SVG emblem
├── backend/
│   ├── config/
│   │   ├── database.php              # PDO MySQL configuration
│   │   └── functions.php             # Auth guards, CSRF, validation, GPA summary
│   ├── auth/
│   │   ├── login.php                 # Email + password_verify() authentication
│   │   ├── logout.php                # Session destruction
│   │   ├── session.php               # Session status & CSRF token issuer
│   │   └── setup_admin.php           # One-time initial Admin creator
│   ├── admin/
│   │   ├── dashboard_stats.php       # Dashboard counts & analytics
│   │   ├── add_student.php           # Transactional user + student creation
│   │   ├── get_students.php          # Search/filter students & single lookup
│   │   ├── update_student.php        # Update profile, status & password reset
│   │   ├── delete_student.php        # Cascading student deletion
│   │   ├── manage_subjects.php       # Academic subjects CRUD
│   │   ├── get_grades.php            # Retrieve student grades & academic summary
│   │   ├── add_grade.php             # Record grade (0–20)
│   │   ├── update_grade.php          # Modify grade
│   │   ├── delete_grade.php          # Delete grade
│   │   ├── manage_specializations.php# Specializations CRUD
│   │   ├── manage_criteria.php       # Evaluation criteria & weights CRUD
│   │   ├── manage_evaluations.php    # Baseline & student-override matrices
│   │   └── get_all_results.php       # Retrieve all students' WSM results
│   ├── student/
│   │   ├── get_profile.php           # Session-scoped profile & saved results
│   │   ├── get_grades.php            # Session-scoped read-only grades
│   │   ├── get_specializations.php   # Available specializations & matrix scores
│   │   └── get_results.php           # Session-scoped WSM calculation & results
│   └── wsm/
│       ├── calculate.php             # Trigger single/batch WSM calculation
│       └── ranking.php               # Core WSM algorithm implementation
├── database/
│   ├── dss_database.sql              # Relational database schema
│   └── test_data.sql                 # Optional Guelma ISIL reference dataset
└── README.md
```

## 6. Database Description

The MySQL database (`dss_specialization`) consists of 9 relational tables:

- **`users`**: Stores login credentials (`email`, `password_hash`, `role` ENUM `'admin'|'student'`, `is_active`).
- **`students`**: Linked 1-to-1 with `users.id` (`ON DELETE CASCADE`), storing `student_code`, `full_name`, `academic_year`, and `department`.
- **`subjects`**: Academic modules with `code`, `name`, `coefficient` (> 0), and `category` (e.g., `Programming`, `Mathematics`, `Systems`).
- **`grades`**: Associates `student_id` and `subject_id` with `score` (0.00–20.00), `semester`, and `academic_year`, preventing duplicate entries per `(student_id, subject_id, semester, academic_year)`.
- **`specializations`**: Decision alternatives (`code`, `name`, `description`, `department`, `min_gpa`, `required_background`, `career_prospects`, `is_available`).
- **`criteria`**: Decision criteria with `name`, `type` (`benefit` or `cost`), `weight` (> 0), and optional `linked_category` to integrate real student grades.
- **`specialization_evaluations`**: Baseline 1–10 scores per `(specialization_id, criterion_id)`.
- **`student_evaluations`**: Optional student-specific 1–10 score overrides per `(student_id, specialization_id, criterion_id)` (e.g., for Personal Interest).
- **`dss_results`**: Persisted WSM outputs (`final_score`, `rank_position`, `is_tied`, `is_recommended`, `meets_min_gpa`, `student_gpa`, `breakdown_json`, `explanation`, `calculated_at`).

## 7. User Roles and Permissions

| Capability | Admin | Student |
|---|---|---|
| Initialize first Admin via one-time setup | Yes (when 0 admins exist) | No |
| Create / Edit / Delete student accounts | Yes | No |
| Reset student passwords & toggle status | Yes | No |
| Manage academic subjects & coefficients | Yes | No |
| Add / Edit / Delete student grades (0–20) | Yes | No (Read-Only own grades) |
| Manage specializations, criteria & weights | Yes | No |
| Manage baseline & student evaluation scores | Yes | No |
| Calculate WSM rankings (all or single student) | Yes | Own ranking refresh only |
| View all students' grades & WSM results | Yes | No (Own data only) |
| View specializations & compare side-by-side | Yes | Yes (Available only) |

**Backend Security Enforcement**: Every endpoint calls `requireLogin()`, `requireAdmin()`, or `requireStudent()`, validates CSRF tokens on `POST` requests, uses PDO prepared statements, and retrieves student identity strictly from `$_SESSION['user_id']` (never from URL or request parameters).

## 8. Weighted Sum Model (WSM) Algorithm Explanation

For a student $s$, let $A = \{a_1, \dots, a_m\}$ be the available specializations and $C = \{c_1, \dots, c_n\}$ be the evaluation criteria with positive weights $w_1, \dots, w_n$.

1. **Weight Normalization**:
   $$w'_j = \frac{w_j}{\sum_{k=1}^{n} w_k}, \quad \text{so that } \sum_{j=1}^{n} w'_j = 1$$

2. **Decision Matrix Construction ($x_{i,j}$)**:
   - If a student-specific override exists in `student_evaluations`, $x_{i,j}$ uses that score (1–10).
   - Otherwise, if criterion $c_j$ is linked to an academic subject category (e.g., `Programming` or `Mathematics`), the student's real weighted average in that category ($\bar{g}_{s,j} \in [0, 20]$, scaled to $g_{s,j} = \bar{g}_{s,j}/2 \in [0, 10]$) adjusts the specialization's baseline requirement $E_{i,j}$:
     $$x_{i,j} = \max\left(1,\; E_{i,j} - \max(0,\; E_{i,j} - g_{s,j}) \times 1.5\right)$$
   - Otherwise, $x_{i,j} = E_{i,j}$ from the baseline `specialization_evaluations` matrix.
   - If grades, linked-category grades, criteria, specializations, or evaluation pairs are missing, WSM refuses to invent values and reports the exact missing items.

3. **Linear Max-Min Normalization ($r_{i,j}$)**:
   - **Benefit criterion (Maximize)**:
     $$r_{i,j} = \frac{x_{i,j}}{\max_{k} x_{k,j}}$$
   - **Cost criterion (Minimize, e.g., Difficulty)**:
     $$r_{i,j} = \frac{\min_{k} x_{k,j}}{x_{i,j}}$$

4. **Weighted Aggregation**:
   $$S_i = \sum_{j=1}^{n} w'_j \cdot r_{i,j}$$

5. **Ranking & Tie Detection**:
   - Specializations are sorted in descending order of $S_i$.
   - Exact ties (matching to 6 decimal places) receive identical competition ranks (`#1`, `#1`, `#3`) and are flagged with `is_tied = true` and explicit tie notifications.

## 9. Installation Instructions

1. Install **XAMPP** (Apache + MySQL + PHP 8+) on your computer.
2. Copy the project folder into XAMPP's web root:
   `C:\xampp\htdocs\DSS_Project\`
3. Verify the folder contains `frontend/`, `backend/`, `database/`, and `README.md`.

## 10. XAMPP Configuration

1. Open the **XAMPP Control Panel**.
2. Start **Apache** and **MySQL** services.
3. Ensure PHP `pdo_mysql` extension is enabled (enabled by default in XAMPP).
4. If your MySQL user/password differs from XAMPP defaults (`root` with empty password), update `backend/config/database.php` or set environment variables (`DSS_DB_HOST`, `DSS_DB_PORT`, `DSS_DB_NAME`, `DSS_DB_USER`, `DSS_DB_PASS`).

## 11. Database Import Instructions

1. Open **phpMyAdmin** at `http://localhost/phpmyadmin`.
2. Click **Import** (or **SQL** tab).
3. Select and run `database/dss_database.sql` to create the `dss_specialization` database and all 9 tables.
4. *(Optional)* To load the University of Guelma ISIL sample specializations (`P1`–`P4`), 6 criteria, 6 CS subjects, and baseline evaluation matrix, import `database/test_data.sql` afterward. (No hardcoded user passwords are included in test data.)

## 12. Admin Account Initialization

1. Open your browser and navigate to:
   `http://localhost/DSS_Project/frontend/setup.html`
   *(or click the setup link shown on `login.html` when no admin exists yet)*.
2. Enter your administrator email and a strong password (minimum 8 characters) and submit.
3. The backend (`backend/auth/setup_admin.php`) verifies that zero admin accounts exist, hashes your password using `password_hash(..., PASSWORD_DEFAULT)`, and creates the initial admin account.
4. **Post-Setup Hardening**: Once created, `setup_admin.php` automatically locks itself (`403 Forbidden`). For maximum security in production, delete or move `backend/auth/setup_admin.php` and `frontend/setup.html` outside the web root.

## 13. How to Run the Project

1. Ensure Apache and MySQL are running in XAMPP.
2. Open `http://localhost/DSS_Project/frontend/index.html` (or `login.html`).
3. Log in with the Administrator account you initialized.
4. Configure (or verify from `test_data.sql`):
   - **Academic Subjects** (`admin/subjects.html`)
   - **Specializations** (`admin/specializations.html`)
   - **Criteria & Weights** (`admin/criteria.html`)
   - **Evaluations Matrix** (`admin/evaluations.html`)
5. Create a student account via **Add Student** (`admin/add-student.html`), then add their grades via **Grades** (`admin/grades.html`).
6. Run **Calculate WSM for All Students** from `admin/results.html` or `admin/dashboard.html`.
7. Sign out and sign in as the Student at `frontend/login.html` to view the Student Dashboard, Profile/Transcript, Specializations, Side-by-Side Comparison, and Personal WSM Results.

## 14. Testing Instructions

Verify both functionality and security before presenting:

<<<<<<< HEAD
1. **Admin Workflow Test**:
   - Create two students with different grade profiles (e.g., Student A strong in Programming & Math; Student B strong in Programming & Systems but lower Math).
   - Add grades on the 0–20 scale; verify invalid grades (`< 0` or `> 20`) are rejected.
   - Run WSM calculation and confirm rankings differ logically based on actual grades.
   - Test **Tie Detection** by creating equal evaluation profiles for two specializations and confirming both receive Rank `#1` with a `Tie` badge.
2. **Student Isolation & Security Test**:
   - Sign in as a Student. Confirm there is no UI to edit grades, criteria, or weights.
   - Attempt to call `backend/admin/get_students.php` or `backend/admin/add_grade.php` directly while logged in as a Student: confirm the backend returns `403 Forbidden`.
   - Attempt to append `?student_id=1` to `backend/student/get_grades.php` or `backend/student/get_results.php`: confirm the backend ignores the parameter and returns only the logged-in student's data.
   - Sign out and call any protected endpoint: confirm `401 Unauthorized`.
   - Attempt to visit `frontend/setup.html` after Admin creation: confirm setup is locked.
=======
---

## 🗄️ Database

The application uses a relational database to store and manage:

- Students
- University specializations
- Decision criteria
- Criterion weights
- Evaluation scores

The database supports the storage, retrieval, and management of the information required by the decision support system.
---
## 🧩 Entity-Relationship Diagram (ERD)
![Database Schema](schema.png)
---
## Relationships:

A student has many evaluations (one per specialization and criterion).
A specialization is evaluated on many criteria.
A criterion is used in many evaluations.
The RESULT table stores the final WSM score and rank of each specialization for each student.

## 🧱 UML Use Case Diagram:
UML Use Case Diagram

![UML Use Case Diagram](use-case-diagram.svg)

## 🚀 Installation and Setup

### Prerequisites

Make sure you have installed:

- [XAMPP](https://www.apachefriends.org/)
- [Visual Studio Code](https://code.visualstudio.com/)
- A modern web browser
- Git

### Step 1: Clone the Repository

```bash
git clone YOUR_REPOSITORY_URL
```

### Step 2: Move the Project

Place the project folder inside the XAMPP `htdocs` directory.

Example:
```text
C:\xampp\htdocs\DSS
```

### Step 3: Start XAMPP

Open XAMPP Control Panel and start:

- Apache
- MySQL

### Step 4: Configure the Database

1. Open phpMyAdmin.
2. Create the project database.
3. Import the provided SQL file (if available).
4. Configure the database connection in the PHP configuration file.

### Step 5: Run the Application

Open your browser and navigate to:

```text
http://localhost/DSS/
```

---

## 🎓 Academic Information

**University:** University of Guelma  
**Department:** Computer Science  
**Module:** Decision Support Systems (DSS)  
**Academic Year:** 2026–2027  
**Level:** Third Year – ISIL  
**Project:** Final Practical Project

---

## 👨‍💻 Authors

Developed as part of the Final Practical Project for the Decision Support Systems module by
-ishakbedahi@gmail.com
-bkbadri53@gmail.com
---

## 📄 License

This project was developed for academic and educational purposes.


[def]: schema.png
[def2]: schema.png
>>>>>>> 7b922fc102d9555d9cd242efc972a2d9c5b7a084
