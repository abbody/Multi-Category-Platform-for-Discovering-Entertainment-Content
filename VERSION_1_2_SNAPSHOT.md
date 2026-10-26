# 🛡️ MCD Platform - Version 1.2 Milestone Snapshot

This document registers **Version 1.2** as the official stable milestone release for the **Multi-Category Discovery (MCD) Platform**.

---

## 📌 Snapshot Information
* **Version Tag:** `v1.2`
* **Release Name:** Version 1.2 Feature & Integration Milestone
* **Created On:** 2026-10-27
* **Architecture:** 3-Tier WAMP Architecture
  * **Presentation Tier:** Static Single-Page Application (SPA) with React 18, Babel standalone, TailwindCSS, Manrope/Inter typography, and Vanilla CSS enhancements.
  * **Application Tier:** PHP 8.3 Modular REST API with PDO prepared statements, CSRF protection, and OAuth 2.0.
  * **Data Tier:** MySQL `mcd_db` with comprehensive relational integrity and SQLite local fallback.
* **Database Snapshot:** [`database/mcd_db_v1.2_snapshot.sql`](file:///c:/wamp64/www/FYP/database/mcd_db_v1.2_snapshot.sql) (Complete schemas, active admin/user accounts, relationships, and metadata)
* **Standalone Backup Archive:** [`backups/MCD_Version_1.2_Safe_Backup.zip`](file:///c:/wamp64/www/FYP/backups/MCD_Version_1.2_Safe_Backup.zip)

---

## 📦 What is Preserved in Version 1.2

### 1. Presentation Tier (`public/`)
* **Disqus Universal Code & Comment Counts (mcd-2):**
  * Integrated official Disqus embed script (`https://mcd-2.disqus.com/embed.js`) with isolated thread configurations.
  * Canonical URL variables and identifiers dynamically mapped per item (`mcd_content_{id}`) and community home page (`mcd_community_general`).
  * Live comment count script (`//mcd-2.disqus.com/count.js`) with `#disqus_thread` anchor links and dynamic SPA count refresh widgets.
* **Component-Based UI Architecture:**
  * [`Navbar.js`](file:///c:/wamp64/www/FYP/public/js/components/Navbar.js): Role-aware dynamic navigation (Guest, User, Admin).
  * [`MediaCard.js`](file:///c:/wamp64/www/FYP/public/js/components/MediaCard.js): Standardized media cards with rating badges, category tags, hover zoom, and live Disqus comment counter links.
  * [`GenreSelector.js`](file:///c:/wamp64/www/FYP/public/js/components/GenreSelector.js): 40+ worldwide multi-genre selection and custom subgenres tag support.
  * [`ExternalImportPanel.js`](file:///c:/wamp64/www/FYP/public/js/components/ExternalImportPanel.js): Multi-provider catalog importer for administrators.
* **Core Application Screens:**
  * [`HomePage.js`](file:///c:/wamp64/www/FYP/public/js/pages/HomePage.js): Hero showcase, curated sections, approved user suggestions, and community discussion thread.
  * [`DiscoveryPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/DiscoveryPage.js): Case-insensitive keyword search, multi-category filters, sorting, and responsive pagination.
  * [`DetailPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/DetailPage.js): Full metadata display, synopsis, creator details, cross-media adaptations/relations, jump-to-comments badge, and isolated Disqus discussion thread.
  * [`AdminDashboardPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/AdminDashboardPage.js): Management dashboard with pending suggestion approval queues, catalog item CRUD, and external provider import controls.
  * [`SuggestPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/SuggestPage.js): User submission form with image upload preview and metadata tags.
  * [`LibraryPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/LibraryPage.js): Personal bookmark watchlist.
  * [`LoginPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/LoginPage.js) & [`SignUpPage.js`](file:///c:/wamp64/www/FYP/public/js/pages/SignUpPage.js): Native authentication & Facebook OAuth login.

### 2. Application Tier (`backend/`)
* **REST API Endpoints:**
  * `auth.php`: Login, register, logout, CSRF token generation, session verification.
  * `facebook_callback.php`: Facebook OAuth verification and account linkage.
  * `content.php`: Catalog querying, item metadata detail retrieval, and updates.
  * `save_content.php`: Quick-save imported media directly into `Content` catalog.
  * `search.php`: Search querying across categories and genres.
  * `search_external.php`: Universal third-party media search integration (TMDb, RAWG, Google Books, Jikan/MyAnimeList).
  * `sync_catalog.php`: Automated background catalog synchronization across all external APIs.
  * `suggest.php` & `admin_suggestions.php`: Suggestion approval lifecycle (Pending, Approved, Rejected) with atomic transactions.
  * `library.php`: Bookmark / watchlist management.
  * `upload.php`: Secure image upload handling with MIME validation and unique filename hashing.
* **Models & Automation:**
  * `backend/models/AutoCatalogSync.php`: Multi-category external API sync runner with rate limiting and state tracking.
  * `backend/scripts/sync_all.php`: CLI script for cron/scheduled synchronization.
  * `backend/config/sync_state.json`: Synchronization timestamp and progress log.

### 3. Data Tier (`database/`)
* **Relational Schema (`mcd_db`):**
  * `Category`: Standardized media types (Video Game, Movie, Novel, Anime, Manga).
  * `User`: Role-based access ('Admin' | 'User'), `facebook_id`, password hash, avatar.
  * `Content`: Centralized metadata records with ratings, release dates, seasons/volumes, authors, publishers, and cover images.
  * `Suggestion`: Community submissions and refined review modifications.
  * `Content_Relations`: Bidirectional cross-media linkages.
  * `User_Library`: Personal user saved collections.
* **Snapshots & Local Fallback:**
  * MySQL Full Dump: [`database/mcd_db_v1.2_snapshot.sql`](file:///c:/wamp64/www/FYP/database/mcd_db_v1.2_snapshot.sql).
  * SQLite Local Fallback: [`database/mcd_sqlite.db`](file:///c:/wamp64/www/FYP/database/mcd_sqlite.db).

---

## 🔄 How to Restore Version 1.2

### Method 1: Git Restore (Fastest Code Rollback)
```bash
git checkout v1.2 --force
```
Or to hard-reset the current branch to this exact point:
```bash
git reset --hard v1.2
```

### Method 2: Standalone Archive Restore
1. Locate [`backups/MCD_Version_1.2_Safe_Backup.zip`](file:///c:/wamp64/www/FYP/backups/MCD_Version_1.2_Safe_Backup.zip).
2. Extract the archive contents into `c:\wamp64\www\FYP\`.

### Method 3: Restore Database Snapshot
1. Open phpMyAdmin at [http://localhost/phpmyadmin/](http://localhost/phpmyadmin/).
2. Select or create the database `mcd_db`.
3. Click **Import** > Choose file [`database/mcd_db_v1.2_snapshot.sql`](file:///c:/wamp64/www/FYP/database/mcd_db_v1.2_snapshot.sql) > Click **Import**.
*(Or via MySQL CLI in PowerShell)*:
```powershell
& "C:\wamp64\bin\mysql\mysql9.1.0\bin\mysql.exe" -u root mcd_db < "c:\wamp64\www\FYP\database\mcd_db_v1.2_snapshot.sql"
```
