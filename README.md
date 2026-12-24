# MCD – Multi-Category Discovery Platform

MCD is a web platform for discovering media across **six categories** in one place:
video games, movies, TV series, anime, manga and novels.

It imports real data from public APIs every day, shows what is trending this week,
links related titles across categories (for example *The Walking Dead* TV series and its
video games), and lets users save items, suggest new titles, report problems and discuss
everything in the comments.

> Final Year Project · *[university / course name]* · 2026

<!-- Screenshots: add 3–4 images here, e.g. Home, Discover, an item's page and the Admin page
![Home page](docs/screenshots/home.png)
-->

---

## Features

**Discover**
- Catalog of six categories, filled automatically from TMDB, RAWG, AniList and Google Books
- Search by title, filter by category and several genres at once, with server-side paging
- **Trending Now**, based on each source's real popularity this week
- **Related Content** across categories, linked by franchise with Google Gemini
- Detail pages with real facts per category: runtime and director for movies, seasons,
  episodes and network for TV series, studio for anime, author for books

**Users**
- Sign up with email, or sign in with **Facebook**
- Personal **Library** of saved items and **Recommended For You** based on saved genres
- **Suggest** a missing title (with cover image upload) for an administrator to review
- **Report** an item that is wrong or inappropriate
- **Comments** on every item with Disqus

**Administrators**
- Review queue to approve, reject or delete suggestions
- Reported-content panel: keep or remove reported items
- Remove any item from the catalog; removed titles are never re-imported
- One-click catalog sync per category

**Automatic**
- Daily sync (Windows Task Scheduler) adds new releases, re-ranks Trending Now and fills in
  ratings that were missing when an item was first imported
- Adult-content filter on every import, search and suggestion

---

## Tech stack

| Layer    | Technology |
|----------|------------|
| Frontend | React 18 (in-browser Babel), Tailwind CSS, dark theme |
| Backend  | PHP 8.3, JSON REST API |
| Database | MySQL (SQLite fallback when MySQL is not running) |
| Server   | Apache, tested on WAMP (Windows) |
| Services | TMDB, RAWG, AniList, Google Books, Google Gemini, Facebook Login, Disqus |

---

## Getting started

### 1. Requirements
- **WAMP** (or any Apache + PHP 8.3 + MySQL setup)
- PHP extensions: `curl`, `pdo_mysql`, `mbstring`, `fileinfo`
- Free accounts and API keys for the services below (see step 4)

### 2. Get the code
Clone or download this repository into your web folder, for example:
```
C:\wamp64\www\FYP
```

### 3. Create the database
1. In phpMyAdmin (or the MySQL console), create an empty database named **`mcd_db`**.
2. Import **`database/schema.sql`**. It creates every table and the six categories, with no user data.

The connection settings are in `config/db_connect.php` (default: user `root`, no password).

### 4. Add your API keys
Open **`backend/config/api_keys.php`** and replace each placeholder with your own key:

| Key            | Used for                         | Where to get it |
|----------------|----------------------------------|-----------------|
| `TMDB`         | Movies and TV series             | themoviedb.org → Settings → API |
| `RAWG`         | Video games                      | rawg.io/apidocs |
| `GOOGLE_BOOKS` | Novels                           | console.cloud.google.com → APIs & Services → Credentials |
| `GEMINI`       | Related content across categories | aistudio.google.com/apikey |
| `FB_APP_ID`    | Facebook Login (App ID)          | developers.facebook.com → your app → App settings → Basic |
| `FB`           | Facebook Login (App Secret)      | same page as above |

> **Never commit real keys.** Instead of editing the file you can set environment variables,
> which are read first: `TMDB_API_KEY`, `RAWG_API_KEY`, `GOOGLE_BOOKS_API_KEY`,
> `GEMINI_API_KEY`, `FB_APP_ID`, `FB_APP_SECRET`.

For Facebook Login, add `http://localhost/FYP/backend/api/facebook_callback.php` as a valid
OAuth redirect URI in your Facebook app settings.

### 5. Open the site
Go to **http://localhost/FYP/** and create an account.

To make yourself an administrator, run this in phpMyAdmin (with your own email):
```sql
UPDATE User SET role = 'Admin' WHERE email = 'you@example.com';
```
Sign in again, open **Admin Queue** and click **Auto-sync all categories** to fill the catalog.

### 6. Daily sync (optional)
Schedule this command to run once a day, for example with Windows Task Scheduler at 3:00 AM:
```
C:\wamp64\bin\php\php8.3.14\php.exe C:\wamp64\www\FYP\backend\cron\daily_sync.php
```
MySQL must be running when it runs. If the scheduled task does not run for 36 hours,
the next page visit runs the sync instead.

---

## Project structure

```
public/                 Frontend
  index.html            Loads React, Tailwind and every script; theme colours
  js/api.js             Every call from the browser to the backend
  js/App.js             Page routing (#/discover, #/detail/105, ...)
  js/context/           Login state shared by all pages
  js/pages/             Home, Discover, Detail, Library, Suggest, Login, Sign-up, Admin
  js/components/        Navbar, media cards, genre picker, admin sync panel
  css/style.css         Dark cinema theme
backend/api/            JSON endpoints: auth, content, search, library, suggest,
                        admin_suggestions, reports, upload, sync_catalog, facebook_callback
backend/models/         Database logic: Content, User, Library, Suggestion, Report,
                        ContentGuard (adult filter), AutoCatalogSync (imports from the APIs)
backend/cron/           daily_sync.php for Task Scheduler
backend/config/         API keys (placeholders) and sync state; blocked from the browser
config/db_connect.php   Database connection (MySQL with SQLite fallback)
database/               schema.sql and migrations
```

---

## Security
- Passwords hashed with **bcrypt**
- **Prepared statements** for every query (no SQL injection)
- **CSRF token** required on every request that changes data
- Login limited to 5 failed attempts per 15 minutes; new session ID after sign-in
- Every input validated on the server (type, length, format)
- Admin-only actions checked on the server
- `.htaccess` blocks the configuration folder; API keys are only used on the server
- Uploads checked by real file type and size (images only, 10 MB maximum)

---

## Data sources and credits
- This product uses the TMDB API but is not endorsed or certified by TMDB. – [themoviedb.org](https://www.themoviedb.org)
- Video game data from [RAWG](https://rawg.io)
- Anime and manga data from [AniList](https://anilist.co)
- Book data from [Google Books](https://books.google.com)
- Franchise linking with [Google Gemini](https://ai.google.dev)
- Comments by [Disqus](https://disqus.com)

All titles, images and descriptions belong to their respective owners.

---

## Author
*[Your name]* – *[GitHub profile or contact you are happy to make public]*
