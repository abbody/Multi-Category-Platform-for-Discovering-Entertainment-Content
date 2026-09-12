# Development Rules: Multi-Category Discovery (MCD) Platform

## 1. Project Overview & Architecture
*   **System Purpose**: A unified web-based platform to centralize discovery and metadata for movies, anime, manga, novels, and video games, solving the issue of fragmented entertainment platforms[cite: 1].
*   **Architecture**: The system strictly adheres to a 3-tier architecture (Presentation, Application, Data) utilizing a WAMP stack[cite: 1].
*   **External Integrations**: 
    *   Facebook OAuth 2.0 for social authentication[cite: 1].
    *   Disqus Embed API v2 for community comment threads on item detail pages[cite: 1].

## 2. Directory Structure & Separation of Concerns
Maintain strict physical separation of files within the WAMP `www` (or `htdocs`) directory to isolate the Presentation and Application tiers.

*   `mcd_project/`
    *   `public/` *(Presentation Tier - HTML/CSS/JS ONLY)*
        *   `css/`: Stylesheets (`style.css`, `layout.css`).
        *   `js/`: Frontend logic for UI and API calls (`app.js`, `auth.js`).
        *   `assets/`: Images, icons, and placeholder covers.
        *   `index.html`, `login.html`, `discovery.html`, etc.: Pure static HTML files.
    *   `backend/` *(Application Tier - PHP ONLY)*
        *   `api/`: Endpoint scripts that process requests (`login.php`, `search.php`, `submit_suggestion.php`).
        *   `models/`: PHP classes/functions managing database queries.
    *   `config/`
        *   `db_connect.php`: Secure database connection initialization (PDO recommended).

## 3. Coding Standards & Data Flow
*   **No HTML in PHP**: Backend PHP files must never output HTML tags. They process requests, query the database, and return raw data.
*   **No PHP in HTML**: Frontend files must remain static `.html`. Do not use `<?php ... ?>` tags in the presentation tier.
*   **Communication Protocol**: The frontend JavaScript (`fetch` or AJAX) will send HTTP requests to the backend. The backend must respond exclusively in JSON format.
    *   *Required PHP Header*: `header('Content-Type: application/json');`
    *   *Standard Response Structure*:
        ```json
        {
          "status": "success", 
          "data": { }, 
          "message": "Operation description."
        }
        ```

## 4. Database Schema (MySQL)
All tables must enforce referential integrity using appropriate primary keys (PK) and foreign keys (FK)[cite: 1].
*   **User**: `user_id` (PK), `email` (UNIQUE), `display_name`, `password_hash`, `role` (Admin/User), `facebook_id` (nullable), `created_at`[cite: 1].
*   **Category**: `category_id` (PK), `category_name` (e.g., Movie, Anime, Manga, Novel, Video Game)[cite: 1].
*   **Content**: `content_id` (PK), `title`, `category_id` (FK), `genre`, `summary`, `rating`, `release_date`, `seasons_volumes`, `cover_image_url`, `created_by` (FK to User)[cite: 1].
*   **Suggestion**: `suggestion_id` (PK), `submitter_id` (FK), `reviewer_id` (FK, nullable), `title`, `category_id` (FK), `genre`, `summary`, `release_date`, `status` (Pending/Approved/Rejected), `submitted_at`, `reviewed_at`, `rejection_reason`[cite: 1].
*   **Content_Relations**: `relation_id` (PK), `content_id_a` (FK to Content), `content_id_b` (FK to Content)[cite: 1].

## 5. Core Features & Business Logic
*   **Authentication**: Support native email/password registration alongside Facebook OAuth login[cite: 1]. Unauthenticated guests have read-only access to the catalog and comments; authenticated users gain access to suggestions, saving to their library, and posting comments[cite: 1].
*   **Search and Filter**: Implement case-insensitive keyword searches matching item titles across all categories, and allow filtering by genre[cite: 1].
*   **Catalog Browsing**: Detail pages must render all metadata, a cover image, cross-category related content links, and an embedded Disqus thread utilizing the `content_id` to isolate the discussion[cite: 1].
*   **User Suggestions**: Authenticated users can submit catalog entries[cite: 1]. Submissions are stored in the `Suggestion` table with a 'Pending' status and do not appear in the public catalog until approved[cite: 1].
*   **Admin Dashboard**: Restricted to users with the Administrator role[cite: 1]. Admins must be able to approve/reject pending suggestions, perform direct CRUD actions on catalog items, and link related content[cite: 1].

## 6. Security & Reliability
*   **Password Storage**: Passwords must be hashed using a strong, salted cryptographic algorithm; never store plaintext passwords[cite: 1].
*   **Input Sanitization**: Validate and sanitize all user input on both the client side (JS) and server side (PHP) to prevent SQL injection and XSS vulnerabilities[cite: 1]. Use prepared statements for all database interactions.
*   **CSRF Protection**: Require CSRF tokens for all state-changing POST requests (e.g., form submissions, account changes)[cite: 1].
*   **Access Control**: Secure all `backend/` and `config/` directories from direct browser access using an Apache `.htaccess` file. Admin dashboard endpoints must verify the user's role server-side before executing any logic[cite: 1].
*   **Database Transactions**: Enforce atomic transactions for multi-step catalog modifications (e.g., approving a suggestion and inserting it into the `Content` table simultaneously) to ensure partial failures are rolled back[cite: 1].
