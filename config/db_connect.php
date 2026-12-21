<?php
/**
 * Database Connection Helper (PDO)
 * Adheres to 3-tier architecture data tier standards.
 */

// Define database credentials
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'mcd_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

class DB {
    private static ?PDO $instance = null;
    private static bool $isSqlite = false;

    public static function getConnection(): PDO {  // MySQL, or SQLite if MySQL is down
        if (self::$instance === null) {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            try {
                // Attempt MySQL connection
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // Fallback to local SQLite database if MySQL server isn't running
                $sqlitePath = dirname(__DIR__) . '/database/mcd_sqlite.db';
                $sqliteDsn = "sqlite:" . $sqlitePath;
                try {
                    $needInit = !file_exists($sqlitePath);
                    self::$instance = new PDO($sqliteDsn, null, null, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    ]);
                    self::$isSqlite = true;

                    if ($needInit) {
                        self::initSqliteDatabase(self::$instance);
                    }
                } catch (PDOException $sqle) {
                    http_response_code(500);
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'Database connection failed: ' . $e->getMessage() . ' (SQLite fallback error: ' . $sqle->getMessage() . ')',
                        'data' => null
                    ]);
                    exit;
                }
            }
        }
        return self::$instance;
    }

    private static function initSqliteDatabase(PDO $pdo): void {  // Create SQLite tables + sample data
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS Category (
                category_id INTEGER PRIMARY KEY AUTOINCREMENT,
                category_name TEXT NOT NULL UNIQUE,
                description TEXT
            );

            CREATE TABLE IF NOT EXISTS User (
                user_id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                display_name TEXT NOT NULL,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT 'User',
                facebook_id TEXT UNIQUE,
                avatar_url TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS Content (
                content_id INTEGER PRIMARY KEY AUTOINCREMENT,
                title TEXT NOT NULL,
                category_id INTEGER NOT NULL,
                genre TEXT NOT NULL,
                summary TEXT NOT NULL,
                rating REAL DEFAULT 0.0,
                release_date TEXT NOT NULL,
                seasons_volumes TEXT,
                cover_image_url TEXT NOT NULL,
                banner_image_url TEXT,
                developer_author TEXT,
                publisher_studio TEXT,
                is_trending INTEGER DEFAULT 0,
                is_featured INTEGER DEFAULT 0,
                franchise_key TEXT,
                created_by INTEGER NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (category_id) REFERENCES Category (category_id),
                FOREIGN KEY (created_by) REFERENCES User (user_id)
            );

            CREATE TABLE IF NOT EXISTS Suggestion (
                suggestion_id INTEGER PRIMARY KEY AUTOINCREMENT,
                submitter_id INTEGER NOT NULL,
                reviewer_id INTEGER,
                content_id INTEGER,
                title TEXT NOT NULL,
                category_id INTEGER NOT NULL,
                genre TEXT NOT NULL,
                summary TEXT NOT NULL,
                release_date TEXT NOT NULL,
                seasons_volumes TEXT,
                cover_image_url TEXT,
                status TEXT NOT NULL DEFAULT 'Pending',
                submitted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                reviewed_at DATETIME,
                rejection_reason TEXT,
                FOREIGN KEY (submitter_id) REFERENCES User (user_id),
                FOREIGN KEY (reviewer_id) REFERENCES User (user_id),
                FOREIGN KEY (content_id) REFERENCES Content (content_id),
                FOREIGN KEY (category_id) REFERENCES Category (category_id)
            );

            CREATE TABLE IF NOT EXISTS Content_Relations (
                relation_id INTEGER PRIMARY KEY AUTOINCREMENT,
                content_id_a INTEGER NOT NULL,
                content_id_b INTEGER NOT NULL,
                relation_type TEXT DEFAULT 'Adapted From',
                FOREIGN KEY (content_id_a) REFERENCES Content (content_id),
                FOREIGN KEY (content_id_b) REFERENCES Content (content_id),
                UNIQUE(content_id_a, content_id_b)
            );

            CREATE TABLE IF NOT EXISTS User_Library (
                library_id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                content_id INTEGER NOT NULL,
                saved_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES User (user_id),
                FOREIGN KEY (content_id) REFERENCES Content (content_id),
                UNIQUE(user_id, content_id)
            );
        ");

        // Seed Categories
        $pdo->exec("
            INSERT OR IGNORE INTO Category (category_id, category_name, description) VALUES
            (1, 'Video Game', 'Interactive electronic games across PC, console, and mobile platforms.'),
            (2, 'Movie', 'Feature-length cinematic films and cinema releases.'),
            (3, 'Novel', 'Literary fiction, light novels, and serialized web fiction.'),
            (4, 'Anime', 'Japanese animated productions and theatrical anime films.'),
            (5, 'Manga', 'Japanese comics, manhwa, and illustrated serials.');
        ");

        // Seed Users
        $adminPass = password_hash('Admin@123', PASSWORD_BCRYPT);
        $userPass = password_hash('User@123', PASSWORD_BCRYPT);

        $stmt = $pdo->prepare("INSERT OR IGNORE INTO User (user_id, email, display_name, password_hash, role) VALUES 
            (1, 'admin@mcd.local', 'Admin', ?, 'Admin'),
            (2, 'user@mcd.local', 'Elias Thorne', ?, 'User'),
            (3, 'sarah@mcd.local', 'Sarah Vane', ?, 'User'),
            (4, 'marcus@mcd.local', 'Marcus Chen', ?, 'User')");
        $stmt->execute([$adminPass, $userPass, $userPass, $userPass]);

        // Seed Content
        $pdo->exec("
            INSERT OR IGNORE INTO Content (content_id, title, category_id, genre, summary, rating, release_date, seasons_volumes, cover_image_url, banner_image_url, developer_author, publisher_studio, is_trending, is_featured, created_by) VALUES
            (1, 'Elden Ring', 1, 'Action RPG / Dark Fantasy', 'Rise, Tarnished, and be guided by grace to brandish the power of the Elden Ring and become an Elden Lord in the Lands Between. An expansive dark fantasy open world crafted by Hidetaka Miyazaki and George R. R. Martin.', 9.8, '2022-02-25', 'Shadow of the Erdtree DLC', 'https://lh3.googleusercontent.com/aida-public/AB6AXuAAbUAU0FVeUBNCCe_JMhFg-u04Ld2zSPDSflNXH81J_U1HYnrQSc6yW08kQfGjAj8dSMaTeOjiOckeGMe5h8KTnreAypOVJt8mMTArz9JD3kAnqO4RSpVjVHKvJ_0_1nwZkdM2zdcsHVcBINwhbmDC5TmwwzDNNN-D7MsQSGFLnV3hsOJEZimwN1p70t41XD8aTx6h9sdP_becCGwKqhsFb9_UUpjJiXyGJOIP43pxp7WQ-U2xv5h-ixcbF9hdl5GCn7HaIz9jxvyU', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=1600&q=80', 'FromSoftware Inc.', 'Bandai Namco Entertainment', 1, 1, 1),
            (2, 'The Dark Knight', 2, 'Crime / Action / Thriller', 'When the menace known as the Joker wreaks havoc and chaos on the people of Gotham, Batman must accept one of the greatest psychological and physical tests of his ability to fight injustice.', 9.4, '2008-07-18', '152 minutes', 'https://lh3.googleusercontent.com/aida-public/AB6AXuAFJWdEqcwmSRa9wFUDhHU6rDoG17fHaIODXBKxK107cbXlcra1-JepStsfPvcLw7f_1CvCSaBB38inRt5IBkUPL9OBEAojz6g5IrVgYYvUVAICf6OurKk_Ilhs8pwlfWdDtgUf9HxmcNSefnTuMEfA__MoF8NMaBgg4fhK1BJHpZ1HoOBHqV4BnJMbmCY5gezizmaziVsuyn8P439FVqSc4OveGrUXz96g3bo6gPeUPN2sFZ215EDNLL6bdWmP2RQtzHZOZkM1o97D', 'https://images.unsplash.com/photo-1509198397868-475647b2a1e5?auto=format&fit=crop&w=1600&q=80', 'Christopher Nolan', 'Warner Bros. Pictures', 1, 0, 1),
            (3, 'Lord of Mysteries', 3, 'Steampunk / Mystery / Supernatural', 'With the rising tide of steam power and machinery, who can come close to being a Beyonder? Shrouded in the fog of history and darkness, who is the whisperer? Awake from the mystery, Klein Moretti opens his eyes as a student in a Victorian-esque world.', 9.6, '2018-04-01', '8 Volumes (1432 Chapters)', 'https://lh3.googleusercontent.com/aida-public/AB6AXuBrTybh9h71mKAOKafR4GpfaPgPqwJdtpLVdnMgJjHZDFSrUEhT-qYppjGWH7W8J-4-TaiSDibyriDKAQTCy0FwWVxT_BzNgZILlosLu32ODhghBn1EbTg46qpzlcC_As5zh8My2wqb2CfAT_8C9S0ZvLqRafDmFs1SkCa04bdfKwGNO9UAyQ9fN79ilgKfNJ5LFMXJOvu2gjGH0kghKBtZAhawsN4kX-BMj9RGa7pT_oUPViYs5FUp8xUQW70Fc1cLEkUObOusYrHe', 'https://images.unsplash.com/photo-1578632767115-351597cf2477?auto=format&fit=crop&w=1600&q=80', 'Cuttlefish That Loves Diving', 'Qidian / Webnovel', 1, 0, 1),
            (4, 'Neuromancer', 3, 'Cyberpunk / Sci-Fi', 'Case was the sharpest data-thief in the matrix until he crossed the wrong people. Now a mysterious new employer recruits him for a run at a cosmic corporate intelligence beyond anything cyberspace has ever known.', 9.5, '1984-07-01', 'Standalone Novel (Sprawl Trilogy)', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=1600&q=80', 'William Gibson', 'Ace Books', 0, 1, 1),
            (5, 'Princess Mononoke', 4, 'Fantasy / Epic Animation / Ecological', 'On a journey to find the cure for a Tatarigami curse, Ashitaka finds himself in the middle of a war between the forest gods and Tatara, a mining colony.', 9.7, '1997-07-12', '134 minutes', 'https://images.unsplash.com/photo-1578632767115-351597cf2477?auto=format&fit=crop&w=800&q=80', 'https://images.unsplash.com/photo-1578632767115-351597cf2477?auto=format&fit=crop&w=1600&q=80', 'Hayao Miyazaki', 'Studio Ghibli', 0, 1, 1),
            (6, 'Dune: Part Two', 2, 'Sci-Fi / Space Opera / Adventure', 'Paul Atreides unites with Chani and the Fremen while seeking revenge against the conspirators who destroyed his family, facing a choice between love and the fate of the known universe.', 9.2, '2024-03-01', '166 minutes', 'https://images.unsplash.com/photo-1506744038136-46273834b3fb?auto=format&fit=crop&w=800&q=80', 'https://images.unsplash.com/photo-1506744038136-46273834b3fb?auto=format&fit=crop&w=1600&q=80', 'Denis Villeneuve', 'Warner Bros. Pictures / Legendary', 0, 0, 1),
            (7, 'Berserk', 5, 'Dark Fantasy / Psychological / Action', 'A dark fantasy epic following Guts, a lone mercenary born from a hanged corpse, as he joins the Band of the Hawk led by the ambitious Griffith and embarks on a brutal journey through medieval warfare and cosmic horror.', 9.4, '1989-08-25', '41 Volumes (Ongoing)', 'https://images.unsplash.com/photo-1579783902614-a3fb3927b675?auto=format&fit=crop&w=800&q=80', 'https://images.unsplash.com/photo-1579783902614-a3fb3927b675?auto=format&fit=crop&w=1600&q=80', 'Kentaro Miura', 'Hakusensha (Young Animal)', 0, 1, 1),
            (8, 'Hollow Knight', 1, 'Metroidvania / Soulslike / Indie', 'Descend into the hauntingly beautiful underground kingdom of Hallownest, teeming with forgotten secrets, insect warriors, and ancient gods.', 9.6, '2017-02-24', 'Voidheart Edition', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=1600&q=80', 'Team Cherry', 'Team Cherry', 0, 0, 1),
            (9, 'Blade Runner 2049', 2, 'Cyberpunk / Neo-Noir / Sci-Fi', 'Thirty years after the events of the first film, a new blade runner, LAPD Officer K, unearths a long-buried secret that has the potential to plunge what is left of society into chaos.', 9.3, '2017-10-06', '164 minutes', 'https://images.unsplash.com/photo-1509198397868-475647b2a1e5?auto=format&fit=crop&w=800&q=80', 'https://images.unsplash.com/photo-1509198397868-475647b2a1e5?auto=format&fit=crop&w=1600&q=80', 'Denis Villeneuve', 'Sony Pictures / Warner Bros.', 0, 0, 1),
            (10, 'Neon Genesis Evangelion', 4, 'Mecha / Psychological / Sci-Fi', 'In 2015, the world stands on the brink of apocalypse. Humanity’s last hope rests in the hands of Nerv, a special United Nations agency, and their Evangelions.', 9.1, '1995-10-04', '26 Episodes + End of Evangelion', 'https://images.unsplash.com/photo-1578632767115-351597cf2477?auto=format&fit=crop&w=800&q=80', 'https://images.unsplash.com/photo-1578632767115-351597cf2477?auto=format&fit=crop&w=1600&q=80', 'Hideaki Anno', 'Gainax / Tatsunoko Production', 0, 0, 1),
            (11, 'Bloodborne', 1, 'Action RPG / Gothic Horror', 'A hunter awakens in the plague-ridden city of Yharnam, whose inhabitants are afflicted with an abnormal blood-borne disease, hunting beasts while uncovering cosmic truth.', 9.7, '2015-03-24', 'The Old Hunters DLC', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=1600&q=80', 'FromSoftware Inc.', 'Sony Computer Entertainment', 0, 0, 1),
            (12, 'Chainsaw Man', 5, 'Action / Dark Fantasy / Supernatural', 'Denji is a teenage boy living with a Chainsaw Devil named Pochita. Due to the debt his father left behind, he has been living a rock-bottom life while harvesting devil corpses.', 9.0, '2018-12-03', 'Part 1 (11 Vols) & Part 2', 'https://images.unsplash.com/photo-1579783902614-a3fb3927b675?auto=format&fit=crop&w=800&q=80', 'https://images.unsplash.com/photo-1579783902614-a3fb3927b675?auto=format&fit=crop&w=1600&q=80', 'Tatsuki Fujimoto', 'Shueisha (Weekly Shonen Jump)', 0, 0, 1);
        ");

        // Seed Relations
        $pdo->exec("
            INSERT OR IGNORE INTO Content_Relations (content_id_a, content_id_b, relation_type) VALUES
            (1, 7, 'Thematic Inspiration (Dark Fantasy)'),
            (1, 11, 'FromSoftware Spiritual Kinship'),
            (4, 9, 'Cyberpunk Literary Predecessor'),
            (2, 9, 'Atmospheric Neo-Noir Cinema'),
            (7, 12, 'Dark Fantasy Supernatural Lineage'),
            (5, 10, 'Visionary Japanese Animation Masterpiece');
        ");

        // Seed Suggestions
        $pdo->exec("
            INSERT OR IGNORE INTO Suggestion (suggestion_id, submitter_id, reviewer_id, title, category_id, genre, summary, release_date, seasons_volumes, cover_image_url, status, submitted_at, reviewed_at, rejection_reason) VALUES
            (1, 2, NULL, 'Cyberpunk: Edgerunners', 4, 'Cyberpunk / Action / Tragedy', 'A street kid trying to survive in a technology and body modification-obsessed city of the future. Having everything to lose, he chooses to stay alive by becoming an edgerunner.', '2022-09-13', '10 Episodes', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?auto=format&fit=crop&w=800&q=80', 'Pending', '2026-09-10 14:22:00', NULL, NULL),
            (2, 3, NULL, 'Shadow of the Colossus', 1, 'Action-Adventure / Mythic Fantasy', 'A young man named Wander who enters a forbidden land in order to restore the life of a girl named Mono by defeating sixteen colossal entities.', '2005-10-18', 'Remake Available', 'https://images.unsplash.com/photo-1506744038136-46273834b3fb?auto=format&fit=crop&w=800&q=80', 'Pending', '2026-09-11 09:15:00', NULL, NULL),
            (3, 4, NULL, 'The Way of Kings', 3, 'Epic High Fantasy', 'Roshar is a world of stone and storms. Uncanny tempests of incredible power sweep across the rocky terrain. Centuries have passed since the fall of the ten consecrated orders known as the Knights Radiant.', '2010-08-31', 'The Stormlight Archive Book 1', 'https://images.unsplash.com/photo-1578632767115-351597cf2477?auto=format&fit=crop&w=800&q=80', 'Pending', '2026-09-11 16:40:00', NULL, NULL),
            (4, 2, 1, 'Berserk', 5, 'Dark Fantasy', 'A dark fantasy epic following the journey of Guts, a lone mercenary traversing a perilous world.', '1989-08-25', '41 Volumes', 'https://images.unsplash.com/photo-1579783902614-a3fb3927b675?auto=format&fit=crop&w=800&q=80', 'Approved', '2026-09-01 10:00:00', '2026-09-01 11:30:00', NULL);
        ");

        // Seed Library
        $pdo->exec("
            INSERT OR IGNORE INTO User_Library (user_id, content_id, saved_at) VALUES
            (2, 1, '2026-09-10 12:00:00'),
            (2, 2, '2026-09-10 12:05:00'),
            (2, 7, '2026-09-11 14:20:00');
        ");
    }
}
