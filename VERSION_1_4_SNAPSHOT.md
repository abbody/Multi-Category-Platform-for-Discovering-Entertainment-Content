# 🛡️ MCD Platform - Version 1.4 Milestone Snapshot

This document registers **Version 1.4** as the official stable milestone release for the **Multi-Category Discovery (MCD) Platform**.

---

## 📌 Snapshot Information
* **Version Tag:** `v1.4`
* **Release Name:** Version 1.4 - Deep Catalog Sync Pagination, Gemini AI Model Modernization & Platform Stability
* **Created On:** 2026-11-15
* **Architecture:** 3-Tier WAMP Architecture
  * **Presentation Tier:** Single-Page Application (SPA) built with React 18, Babel standalone, TailwindCSS, Manrope/Inter typography, responsive carousels, and standalone PHP detail viewing.
  * **Application Tier:** PHP 8.3 Modular REST API with pure cURL integrations (no Composer SDK dependencies), Google Gemini API franchise resolving, parallel provider cascade, and CSRF protection.
  * **Data Tier:** MySQL `mcd_db` with relational integrity, `franchise_key` indexing, `items` compatibility view, and SQLite local fallback.
* **Database Snapshot:** `database/mcd_db_v1.4_snapshot.sql` (removed from the working tree later; restore it with `git show be65329:database/mcd_db_v1.4_snapshot.sql`). Complete schemas, active admin/user accounts, relationships, and 2,680+ verified catalog records.
* **Standalone Backup Archive:** [`backups/MCD_Version_1.4_Safe_Backup.zip`](file:///c:/wamp64/www/FYP/backups/MCD_Version_1.4_Safe_Backup.zip)

---

## 🚀 What's New in Version 1.4

### 1. Catalog Synchronization Engine Overhaul (`backend/models/AutoCatalogSync.php`)
* **Target-Added Deep Pagination**:
  * Replaced the previous `while ($added + $skipped < $limit)` condition with target-based pagination (`while ($added < $targetAdded && $page <= $maxPages)`).
  * Removed the premature 20-consecutive-duplicate abort (`break 2`) that was causing sync routines to terminate on Page 1 with 0 items added whenever existing catalog entries were encountered.
* **Multi-Endpoint & Multi-Query Cascading Discovery**:
  * **TMDB Movies**: Dynamically cascades through `movie/now_playing`, `movie/popular`, and `movie/top_rated`.
  * **RAWG Video Games**: Cascades through multiple ordering filters (`-released`, `-rating`, `-added`).
  * **Google Books Novels**: Seamlessly queries across diverse literary bestsellers (`fiction bestseller`, `fantasy bestseller`, `mystery thriller novel`, `science fiction bestseller`, `historical fiction novel`).
  * **AniList Anime & Manga**: Deep pagination across GraphQL pages with trending and popularity sort clauses.
* **Verified Live Growth**:
  * Automated synchronization reliably ingests new entries into the database across all 5 categories, pushing total catalog coverage to **2,680+ verified items** (Anime: 522, Manga: 807, Movie: 396, Video Game: 190, Novel: 631).

### 2. Gemini AI Model Resolution Modernization (`backend/api/ai_resolver.php`)
* **Active Model Prioritization**:
  * Reordered `GEMINI_MODELS` to lead with `gemini-3.8-flash` and `gemini-3.5-flash`, followed by `gemini-2.5-flash-lite`.
  * Resolves upstream HTTP 404 "models/gemini-2.5-flash is not found" errors when resolving franchise mappings.
  * Fully preserves pure cURL architecture adhering to no-Composer strict MCDE guidelines.

### 3. UI Refinements & User Experience
* **Always-Visible Admin Sync Interface**:
  * Catalog coverage metrics and sync triggers remain directly accessible on the Admin Suggestions Review queue without requiring toggling.
* **Multi-Genre Filter & Clutter Reduction**:
  * Preserved full multi-genre tag filtering across discovery and search.
  * Streamlined header and subheader typography across detail and discovery views by eliminating redundant marketing and placeholder text.
* **Disqus Discussion Integration**:
  * The SPA (`DetailPage.js`) maintains page-specific thread identifiers to isolate user comments per title. (The standalone `item_details.php` page was removed later.)

---

## 📊 Live System Verification Metrics

| Category | Provider | Sync Mechanism | Live DB Count |
| :--- | :--- | :--- | :---: |
| **Video Game** | RAWG API | REST API / Multi-Ordering | **190** |
| **Movie** | TMDB API | REST API / Multi-Endpoint Cascade | **396** |
| **Novel** | Google Books API | REST API / Query Rotation | **631** |
| **Anime** | AniList API | GraphQL / Direct Post | **522** |
| **Manga** | AniList API | GraphQL / Direct Post | **807** |
| **Total Media Items** | — | **All 5 Integrated Services** | **2,680+** |
