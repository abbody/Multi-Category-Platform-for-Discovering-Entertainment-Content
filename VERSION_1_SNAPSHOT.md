# 🛡️ MCDCE - Version 1.0 Safe Baseline Snapshot

This document registers **Version 1.0** as the stable baseline snapshot for **The Obsidian Library (MCDCE)**.

---

## 📌 Snapshot Information
* **Version Tag:** `v1.0`
* **Git Commit Hash:** `99c48bd`
* **Created On:** 2026-09-12
* **Architecture:** 3-Tier WAMP (Presentation: React SPA, Application: PHP 8.3 REST API, Data: MySQL `mcd_db`)

---

## 📦 What is Preserved in Version 1.0
1. **Presentation Tier (`public/`)**:
   - Clean Obsidian Dark Theme (`#110d0d`, `#1e1818`, `#2d2324`, `#d0c4c1`).
   - 9 Full Screens: Home, Login, Sign Up, Discover, Detail with Relations & Disqus, Submit Suggestion, Library, Admin Queue & Refined Queue.
   - 40+ Worldwide Multi-Genre Selector with custom subgenres tag support.
   - Direct Device Photo Upload (Browse & Drag-and-Drop with live preview).
   - Removed Web URL toggles and removed demo quick-access buttons.
2. **Application Tier (`backend/`)**:
   - Pure JSON REST APIs: `auth.php`, `suggest.php`, `admin_suggestions.php`, `admin_content.php`, `content.php`, `search.php`, `library.php`, `upload.php`.
   - CSRF protection, secure sessions, role-based access control (Admin & User).
   - Author / Developer, Publisher / Studio, and Rating support throughout Suggestion and Approval workflows.
3. **Data Tier (`database/`)**:
   - Complete relational schema: `Category`, `User`, `Content`, `Suggestion`, `Content_Relations`, `User_Library`.
   - Seeded with core categories and the single active Administrator account:
     - **Email:** `Dev@gmail.com`
     - **Password:** `123456`
     - **Role:** `Admin`
   - Clean initial catalog state (0 mock content items, ready for real entries).
   - Database snapshot file: [`database/mcd_db_v1.0_snapshot.sql`](file:///c:/wamp64/www/FYP/database/mcd_db_v1.0_snapshot.sql).

---

## 🔄 How to Restore Version 1.0

If any major error occurs in future edits, you can restore to this exact version anytime:

### Method 1: Via Git (Fastest Code Restore)
Open terminal in `c:\wamp64\www\FYP` and run:
```bash
git checkout v1.0 --force
```
*(Or to reset entire branch back to v1.0)*:
```bash
git reset --hard v1.0
```

### Method 2: Restore Database Snapshot
1. Open phpMyAdmin at [http://localhost/phpmyadmin/](http://localhost/phpmyadmin/).
2. Select database `mcd_db`.
3. Click **Import** > Choose file [`database/mcd_db_v1.0_snapshot.sql`](file:///c:/wamp64/www/FYP/database/mcd_db_v1.0_snapshot.sql) > Click **Import**.
*(Alternatively via command line)*:
```bash
mysql -u root -p mcd_db < c:\wamp64\www\FYP\database\mcd_db_v1.0_snapshot.sql
```
