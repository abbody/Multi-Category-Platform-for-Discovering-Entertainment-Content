# 🛡️ MCDCE - Version 1.1 Safe Baseline Snapshot

This document registers **Version 1.1** as the official stable milestone snapshot for the **MCDCE Media Library**.

---

## 📌 Snapshot Information
* **Version Tag:** `v1.1`
* **Release Name:** Version 1.1 Milestone Release
* **Created On:** 2026-10-19
* **Architecture:** 3-Tier WAMP (Presentation: Vanilla JS / SPA Components, Application: PHP 8.3 REST API, Data: MySQL `mcd_db` with SQLite fallback)
* **Database Snapshot:** [`database/mcd_db_v1.1_snapshot.sql`](file:///c:/wamp64/www/FYP/database/mcd_db_v1.1_snapshot.sql) (869+ catalog entries, schemas & users)
* **Complete Standalone Archive:** [`backups/MCDCE_Version_1.1_Safe_Backup.zip`](file:///c:/wamp64/www/FYP/backups/MCDCE_Version_1.1_Safe_Backup.zip)

---

## 📦 What is Preserved in Version 1.1

### 1. Presentation Tier (`public/`)
* **Dark Theme UI System:** Responsive dark color palette (`#110d0d`, `#1e1818`, `#2d2324`, `#d0c4c1`) with subtle borders and glassmorphism accents.
* **Component-Based Architecture:** Modular JavaScript structure without heavy framework overhead:
  - [`Navbar.js`](file:///c:/wamp64/www/FYP/public/js/components/Navbar.js): Role-aware dynamic navigation (Guest, User, Admin).
  - [`MediaCard.js`](file:///c:/wamp64/www/FYP/public/js/components/MediaCard.js): Standardized catalog display with rating badges, genres, and hover states.
  - [`GenreSelector.js`](file:///c:/wamp64/www/FYP/public/js/components/GenreSelector.js): 40+ worldwide multi-genre and custom subgenre selector.
* **Full Application Pages:**
  - [`HomePage.js`](file:///c:/wamp64/www/FYP/public/js/pages/HomePage.js): Hero showcase, curated sections, and quick category jumps.
  - [`DiscoveryPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/DiscoveryPage.js): Dynamic search, multi-category filters, sorting, and live results.
  - [`DetailPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/DetailPage.js): Rich media breakdown, metadata, relations, and community commentary.
  - [`AdminDashboardPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/AdminDashboardPage.js): Complete administration suite with pending approval queues, refined suggestion processing, external API search & import, and content catalog management.
  - [`SuggestPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/SuggestPage.js): Community suggestion submission with file upload preview, external auto-complete, and metadata tags.
  - [`LibraryPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/LibraryPage.js): User personal watchlist/favorites library.
  - [`LoginPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/LoginPage.js) & [`SignUpPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/SignUpPage.js): Secure credential-based authentication plus Facebook Single Sign-On.

### 2. Application Tier (`backend/`)
* **REST API Endpoints:**
  - `auth.php`: Login, register, logout, session check, CSRF tokens.
  - `facebook_callback.php`: Facebook OAuth verification and account linkage.
  - `search_external.php`: Universal third-party media search integration (TMDb, RAWG, Google Books, Jikan/MyAnimeList).
  - `save_content.php`: Quick-save imported media directly into `Content` catalog.
  - `content.php`: Catalog querying, detail retrieval, and updates.
  - `suggest.php` & `admin_suggestions.php`: Suggestion lifecycle handling (Pending, Approved, Rejected) with modification checks.
  - `library.php`: Bookmark / watchlist toggle and user library data.
  - `upload.php`: File upload security, MIME validation, and unique filename generation.
* **Backend Configuration & Security:**
  - `backend/config/.htaccess`: Complete direct browser denial for configuration files.
  - `backend/config/api_keys.php`: Centralized service API keys with environment variable overrides.
  - `backend/config/api_keys.php.example`: Safe configuration template for version control.

### 3. Data Tier (`database/`)
* **Relational Schema (`mcd_db`):**
  - `Category`: Standardized media types (Video Game, Movie, Novel, Anime, Manga).
  - `User`: Includes `role` ('Admin' | 'User'), `facebook_id`, and `avatar_url`.
  - `Content`: 869 real media entries with ratings, release dates, authors, publishers, and poster images.
  - `Suggestion`: Includes `content_id` for modification requests, `developer_author`, `publisher_studio`, `rating`.
  - `Content_Relations`: Linked relationships between works (adaptations, spiritual successors, universes).
  - `User_Library`: Bookmarked personal collections.
* **Snapshots & Fallback:**
  - Full MySQL dump: [`database/mcd_db_v1.1_snapshot.sql`](file:///c:/wamp64/www/FYP/database/mcd_db_v1.1_snapshot.sql).
  - SQLite local fallback: [`database/mcd_sqlite.db`](file:///c:/wamp64/www/FYP/database/mcd_sqlite.db).

---

## 🔄 How to Restore Version 1.1

### Method 1: Git Restore (Fastest Code Rollback)
```bash
git checkout v1.1 --force
```
Or to hard-reset the current branch to this exact point:
```bash
git reset --hard v1.1
```

### Method 2: Standalone Archive Restore
1. Locate [`backups/MCDCE_Version_1.1_Safe_Backup.zip`](file:///c:/wamp64/www/FYP/backups/MCDCE_Version_1.1_Safe_Backup.zip).
2. Extract the archive contents into `c:\wamp64\www\FYP\`.

### Method 3: Restore Database Snapshot
1. Open phpMyAdmin at [http://localhost/phpmyadmin/](http://localhost/phpmyadmin/).
2. Select or create the database `mcd_db`.
3. Click **Import** > Choose file [`database/mcd_db_v1.1_snapshot.sql`](file:///c:/wamp64/www/FYP/database/mcd_db_v1.1_snapshot.sql) > Click **Import**.
*(Or via MySQL CLI in PowerShell)*:
```powershell
& "C:\wamp64\bin\mysql\mysql9.1.0\bin\mysql.exe" -u root mcd_db < "c:\wamp64\www\FYP\database\mcd_db_v1.1_snapshot.sql"
```
