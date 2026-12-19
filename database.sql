-- =====================================================================
-- ConnectSphere — database.sql  (MySQL 8 / MariaDB on XAMPP)
-- Import: phpMyAdmin → Import → database.sql   (or: mysql -u root < database.sql)
-- Re-runnable: it drops and re-creates the schema.
--
-- Business rules enforced by this script (full list: docs/business_rules.md):
--   BR1  users.email and users.username are unique (UNIQUE).
--   BR2  Passwords are stored as a hash (column length CHECK; hashing in PHP).
--   BR3  A post has exactly one author (FK posts.user_id NOT NULL, ON DELETE CASCADE).
--   BR4  Post content cannot be blank (CHECK CHAR_LENGTH(TRIM(content)) > 0).
--   BR5  posts.visibility domain is ('Public','Friends').
--   BR6  A post belongs to at most one group (group_id NULLABLE).
--   BR7  A comment belongs to exactly one post and one author (FKs NOT NULL, CASCADE).
--   BR8  One reaction per (user, post) — UNIQUE(user_id, post_id).
--   BR9  A user cannot befriend themselves — CHECK requester_id <> addressee_id.
--   BR10 No duplicate friendship pair in either direction — generated
--        user_low_id/user_high_id (LEAST/GREATEST) + UNIQUE.
--   BR11 Group creator is stored on the group; membership roles are Admin/Member;
--        membership is unique per (group, user) via the composite PK.
--   BR12 Deleting a user cascades their posts, comments, reactions, memberships.
--   BR13 Deleting a post cascades its comments and reactions.
--   BR14 Deleting a group cascades its posts and memberships (posts never leak
--        into the public feed as personal posts).
--   BR15 Username format / group name length enforced by CHECK constraints.
--
-- Seed passwords: bcrypt hashes cannot be written by hand. The seed rows use a
-- valid bcrypt hash of "password" (so the demo works right after import);
-- run tools/set_demo_passwords.php once to switch them to "password123".
-- =====================================================================

DROP DATABASE IF EXISTS connectsphere;
CREATE DATABASE connectsphere CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE connectsphere;

-- ---------------------------------------------------------------- USERS
CREATE TABLE users (
    user_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email         VARCHAR(190) NOT NULL,
    username      VARCHAR(30)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    bio           VARCHAR(500) DEFAULT NULL,
    profile_photo VARCHAR(255) DEFAULT NULL,
    join_date     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_users_email      UNIQUE (email),
    CONSTRAINT uq_users_username   UNIQUE (username),
    CONSTRAINT chk_users_username  CHECK (username REGEXP '^[A-Za-z0-9_.]{3,30}$'),
    CONSTRAINT chk_users_email     CHECK (email LIKE '%@%.%'),
    CONSTRAINT chk_users_hash_len  CHECK (CHAR_LENGTH(password_hash) >= 50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- FRIENDSHIPS
-- Recursive M:N on users. requester_id/addressee_id keep the "who asked whom"
-- meaning. user_low_id/user_high_id are generated from LEAST/GREATEST so the
-- pair is stored unordered; the UNIQUE key on them rejects any reverse duplicate
-- (B→A when A→B already exists) inside MySQL, not only in PHP.
-- Generated columns are supported on MySQL 5.7+/8 and MariaDB 10.2+ (STORED).
CREATE TABLE friendships (
    friendship_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_id  INT UNSIGNED NOT NULL,
    addressee_id  INT UNSIGNED NOT NULL,
    status        ENUM('Pending','Accepted','Declined') NOT NULL DEFAULT 'Pending',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at  DATETIME DEFAULT NULL,
    user_low_id   INT UNSIGNED AS (LEAST(requester_id, addressee_id)) STORED,
    user_high_id  INT UNSIGNED AS (GREATEST(requester_id, addressee_id)) STORED,
    CONSTRAINT fk_friendships_requester FOREIGN KEY (requester_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_friendships_addressee FOREIGN KEY (addressee_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT uq_friendships_pair      UNIQUE (user_low_id, user_high_id),
    CONSTRAINT chk_friendships_not_self CHECK (requester_id <> addressee_id),
    -- Indexes used by: "pending requests for me" and "my sent requests".
    INDEX idx_friendships_addressee (addressee_id, status),
    INDEX idx_friendships_requester (requester_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- INTEREST GROUPS
-- Renamed from `groups` (reserved word in MySQL 8).
CREATE TABLE interest_groups (
    group_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_name  VARCHAR(60) NOT NULL,
    description VARCHAR(500) DEFAULT NULL,
    is_private  TINYINT(1) NOT NULL DEFAULT 0,
    creator_id  INT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_groups_name       UNIQUE (group_name),
    CONSTRAINT chk_groups_name_len  CHECK (CHAR_LENGTH(TRIM(group_name)) BETWEEN 3 AND 60),
    CONSTRAINT chk_groups_private   CHECK (is_private IN (0, 1)),
    CONSTRAINT fk_groups_creator    FOREIGN KEY (creator_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_groups_creator (creator_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- GROUP MEMBERS
-- M:N associative entity with a role. PK(group_id, user_id) = "join at most once".
CREATE TABLE group_members (
    group_id  INT UNSIGNED NOT NULL,
    user_id   INT UNSIGNED NOT NULL,
    role      ENUM('Admin','Member') NOT NULL DEFAULT 'Member',
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (group_id, user_id),
    CONSTRAINT fk_gm_group FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
    CONSTRAINT fk_gm_user  FOREIGN KEY (user_id)  REFERENCES users(user_id)           ON DELETE CASCADE,
    -- Index for "my groups" lookups by user_id.
    INDEX idx_gm_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- POSTS
CREATE TABLE posts (
    post_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    group_id   INT UNSIGNED DEFAULT NULL,
    content    TEXT NOT NULL,
    image_path VARCHAR(255) DEFAULT NULL,
    visibility ENUM('Public','Friends') NOT NULL DEFAULT 'Public',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_posts_author FOREIGN KEY (user_id)  REFERENCES users(user_id)           ON DELETE CASCADE,
    -- CASCADE: deleting a group deletes its posts; they must never become personal posts.
    CONSTRAINT fk_posts_group  FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
    CONSTRAINT chk_posts_content CHECK (CHAR_LENGTH(TRIM(content)) > 0),
    -- Feed / group feed: WHERE group_id [IS NULL|= ?] ORDER BY created_at DESC, post_id DESC.
    -- Ascending index columns are enough: InnoDB scans an index backwards for DESC ordering.
    INDEX idx_posts_feed (group_id, created_at, post_id),
    -- Profile page and "posts by author" lookups.
    INDEX idx_posts_user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- COMMENTS
CREATE TABLE comments (
    comment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id    INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    content    VARCHAR(1000) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comments_post FOREIGN KEY (post_id) REFERENCES posts(post_id) ON DELETE CASCADE,
    CONSTRAINT fk_comments_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT chk_comments_content CHECK (CHAR_LENGTH(TRIM(content)) > 0),
    -- Comments of one post, oldest first (the comment thread query).
    INDEX idx_comments_post (post_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- REACTIONS
CREATE TABLE reactions (
    reaction_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id       INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    reaction_type ENUM('Like','Love','Insightful') NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reactions_post FOREIGN KEY (post_id) REFERENCES posts(post_id) ON DELETE CASCADE,
    CONSTRAINT fk_reactions_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    -- One active reaction per user per post (BR8).
    CONSTRAINT uq_reactions_user_post UNIQUE (user_id, post_id),
    -- Per-post aggregation (reaction counts per type) and my_reaction lookup by post.
    INDEX idx_reactions_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- SEED DATA (realistic + varied timestamps)
-- Demo password right after import: "password"
-- After running tools/set_demo_passwords.php: "password123"
-- =====================================================================

-- Password hash below is a valid bcrypt hash of "password".
INSERT INTO users (email, username, password_hash, bio, join_date) VALUES
('alice@example.com', 'alice', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Loves databases and long hikes.', DATE_SUB(NOW(), INTERVAL 70 DAY)),
('bob@example.com',   'bob',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Backend dev. Coffee first, code later.', DATE_SUB(NOW(), INTERVAL 60 DAY)),
('carol@example.com', 'carol', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Normalization enthusiast.', DATE_SUB(NOW(), INTERVAL 55 DAY)),
('dave@example.com',  'dave',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'SQL, guitars and coffee.', DATE_SUB(NOW(), INTERVAL 50 DAY)),
('erin@example.com',  'erin',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Frontend designer. Teal fan.', DATE_SUB(NOW(), INTERVAL 45 DAY)),
('frank@example.com', 'frank', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Math student.', DATE_SUB(NOW(), INTERVAL 40 DAY)),
('grace@example.com', 'grace', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Photographer. Photo walks on Sundays.', DATE_SUB(NOW(), INTERVAL 35 DAY)),
('heidi@example.com', 'heidi', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Hiking guide.', DATE_SUB(NOW(), INTERVAL 30 DAY)),
('ivan@example.com',  'ivan',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Just here for the memes.', DATE_SUB(NOW(), INTERVAL 20 DAY));

-- Friendships: accepted, pending (both directions) and declined.
INSERT INTO friendships (requester_id, addressee_id, status, created_at, responded_at) VALUES
(1, 2, 'Accepted', DATE_SUB(NOW(), INTERVAL 40 DAY), DATE_SUB(NOW(), INTERVAL 39 DAY)),
(2, 3, 'Accepted', DATE_SUB(NOW(), INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 29 DAY)),
(1, 3, 'Accepted', DATE_SUB(NOW(), INTERVAL 25 DAY), DATE_SUB(NOW(), INTERVAL 24 DAY)),
(4, 1, 'Pending',  DATE_SUB(NOW(), INTERVAL 2 DAY),  NULL),
(5, 1, 'Pending',  DATE_SUB(NOW(), INTERVAL 1 DAY),  NULL),
(1, 6, 'Pending',  DATE_SUB(NOW(), INTERVAL 3 HOUR), NULL),
(7, 2, 'Declined', DATE_SUB(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 9 DAY)),
(8, 9, 'Accepted', DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_SUB(NOW(), INTERVAL 19 DAY)),
(4, 5, 'Accepted', DATE_SUB(NOW(), INTERVAL 15 DAY), DATE_SUB(NOW(), INTERVAL 14 DAY)),
(6, 7, 'Accepted', DATE_SUB(NOW(), INTERVAL 12 DAY), DATE_SUB(NOW(), INTERVAL 11 DAY));

-- Two groups: one public, one private.
INSERT INTO interest_groups (group_name, description, is_private, creator_id, created_at) VALUES
('Database Design', 'Relational modelling, normalization and query tuning.', 0, 3, DATE_SUB(NOW(), INTERVAL 50 DAY)),
('Weekend Hikers',  'Trails, maps and carpooling. Members only.',           1, 2, DATE_SUB(NOW(), INTERVAL 35 DAY));

-- Memberships with Admin / Member roles.
INSERT INTO group_members (group_id, user_id, role, joined_at) VALUES
(1, 3, 'Admin',  DATE_SUB(NOW(), INTERVAL 50 DAY)),
(1, 1, 'Member', DATE_SUB(NOW(), INTERVAL 49 DAY)),
(1, 2, 'Member', DATE_SUB(NOW(), INTERVAL 48 DAY)),
(1, 4, 'Member', DATE_SUB(NOW(), INTERVAL 40 DAY)),
(1, 6, 'Member', DATE_SUB(NOW(), INTERVAL 30 DAY)),
(2, 2, 'Admin',  DATE_SUB(NOW(), INTERVAL 35 DAY)),
(2, 8, 'Member', DATE_SUB(NOW(), INTERVAL 34 DAY)),
(2, 9, 'Member', DATE_SUB(NOW(), INTERVAL 33 DAY)),
(2, 1, 'Member', DATE_SUB(NOW(), INTERVAL 20 DAY));

-- Posts: personal (Public + Friends) and group posts, varied timestamps.
INSERT INTO posts (user_id, group_id, content, image_path, visibility, created_at) VALUES
(1, NULL, 'Just set up my ConnectSphere profile. Say hi!', NULL, 'Public',  DATE_SUB(NOW(), INTERVAL 6 DAY)),
(2, NULL, 'Hello world — Bob here. Coffee first, code later.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(3, 1,    'Reminder: 3NF removes transitive dependencies. Ask me anything.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(1, NULL, 'Friends-only: movie night this Friday — message me for the address.', NULL, 'Friends', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(5, NULL, 'Working on a new colour palette for the app. Teal is underrated.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(4, 1,    'Composite key in group_members: does role violate 2NF? No — it depends on the whole key.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(2, NULL, 'Friends-only: trail recommendations for Saturday?', NULL, 'Friends', DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(8, 2,    'Trail map for Saturday is pinned in the group.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 8 HOUR)),
(6, NULL, 'Public post: the exam was easier than expected.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(7, NULL, 'Friends-only: photo walk on Sunday, anyone in?', NULL, 'Friends', DATE_SUB(NOW(), INTERVAL 45 MINUTE)),
(1, 1,    'Feed query uses pre-aggregated derived tables + LEFT JOIN so counts never multiply rows.', NULL, 'Public', DATE_SUB(NOW(), INTERVAL 25 MINUTE));

-- Comments.
INSERT INTO comments (post_id, user_id, content, created_at) VALUES
(1, 2, 'Welcome aboard, Alice!', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(1, 3, 'Hi Alice!', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(2, 1, 'Hey Bob!', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(3, 1, 'Does 3NF also remove partial dependencies?', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 3, 'That is 2NF — 3NF builds on top of it.', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(4, 2, 'Count me in!', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(5, 6, 'Teal plus a warm amber accent works well.', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 3, 'Correct — no partial dependency.', DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(8, 2, 'Perfect, thanks!', DATE_SUB(NOW(), INTERVAL 6 HOUR)),
(9, 5, 'Nice!', DATE_SUB(NOW(), INTERVAL 2 HOUR));

-- Reactions of all three types (one row per user per post).
INSERT INTO reactions (post_id, user_id, reaction_type, created_at) VALUES
(1, 2, 'Like', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(1, 3, 'Love', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(1, 4, 'Like', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(1, 5, 'Like', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 1, 'Like', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(2, 3, 'Insightful', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 1, 'Insightful', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 2, 'Like', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 4, 'Love', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(4, 2, 'Love', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(5, 1, 'Like', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(5, 3, 'Like', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(5, 6, 'Insightful', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(6, 1, 'Insightful', DATE_SUB(NOW(), INTERVAL 20 HOUR)),
(6, 2, 'Like', DATE_SUB(NOW(), INTERVAL 18 HOUR)),
(7, 3, 'Like', DATE_SUB(NOW(), INTERVAL 15 HOUR)),
(8, 1, 'Love', DATE_SUB(NOW(), INTERVAL 7 HOUR)),
(8, 2, 'Like', DATE_SUB(NOW(), INTERVAL 7 HOUR)),
(8, 9, 'Like', DATE_SUB(NOW(), INTERVAL 6 HOUR)),
(9, 1, 'Like', DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(9, 5, 'Love', DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(10, 2, 'Love', DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(11, 3, 'Like', DATE_SUB(NOW(), INTERVAL 20 MINUTE)),
(11, 4, 'Insightful', DATE_SUB(NOW(), INTERVAL 15 MINUTE));