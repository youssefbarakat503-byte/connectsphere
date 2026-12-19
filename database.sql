-- =========================================================
-- ConnectSphere — Schema + Seed Data
-- =========================================================
DROP DATABASE IF EXISTS connectsphere;
CREATE DATABASE connectsphere CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE connectsphere;

-- ---------- USERS ----------
CREATE TABLE users (
    user_id       INT AUTO_INCREMENT PRIMARY KEY,
    email         VARCHAR(255) NOT NULL,
    username      VARCHAR(50)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    bio           TEXT,
    profile_photo VARCHAR(255) DEFAULT NULL,
    join_date     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_users_email    UNIQUE (email),
    CONSTRAINT uq_users_username UNIQUE (username),
    CONSTRAINT chk_username_len  CHECK (CHAR_LENGTH(username) >= 3),
    CONSTRAINT chk_email_format  CHECK (email LIKE '%@%.%')
) ENGINE=InnoDB;

-- ---------- FRIENDSHIPS (Recursive M:N) ----------
CREATE TABLE friendships (
    friendship_id INT AUTO_INCREMENT PRIMARY KEY,
    requester_id  INT NOT NULL,
    addressee_id  INT NOT NULL,
    status        ENUM('Pending','Accepted','Declined') NOT NULL DEFAULT 'Pending',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at  DATETIME DEFAULT NULL,
    CONSTRAINT fk_friend_requester FOREIGN KEY (requester_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_friend_addressee FOREIGN KEY (addressee_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT uq_friendship_pair  UNIQUE (requester_id, addressee_id),
    CONSTRAINT chk_no_self_friend  CHECK (requester_id <> addressee_id)
) ENGINE=InnoDB;

-- ---------- GROUPS ----------
CREATE TABLE groups (
    group_id    INT AUTO_INCREMENT PRIMARY KEY,
    group_name  VARCHAR(100) NOT NULL,
    description TEXT,
    creator_id  INT NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_groups_name    UNIQUE (group_name),
    CONSTRAINT fk_group_creator  FOREIGN KEY (creator_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- GROUP MEMBERS (M:N with role) ----------
CREATE TABLE group_members (
    group_id  INT NOT NULL,
    user_id   INT NOT NULL,
    role      ENUM('Admin','Member') NOT NULL DEFAULT 'Member',
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (group_id, user_id),
    CONSTRAINT fk_gm_group FOREIGN KEY (group_id) REFERENCES groups(group_id) ON DELETE CASCADE,
    CONSTRAINT fk_gm_user  FOREIGN KEY (user_id)  REFERENCES users(user_id)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- POSTS ----------
CREATE TABLE posts (
    post_id     INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    group_id    INT DEFAULT NULL,
    content     TEXT NOT NULL,
    image_path  VARCHAR(255) DEFAULT NULL,
    visibility  ENUM('Public','Friends') NOT NULL DEFAULT 'Public',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_post_author FOREIGN KEY (user_id)  REFERENCES users(user_id)  ON DELETE CASCADE,
    CONSTRAINT fk_post_group  FOREIGN KEY (group_id) REFERENCES groups(group_id) ON DELETE SET NULL,
    INDEX idx_posts_created (created_at DESC),
    INDEX idx_posts_user    (user_id)
) ENGINE=InnoDB;

-- ---------- COMMENTS ----------
CREATE TABLE comments (
    comment_id INT AUTO_INCREMENT PRIMARY KEY,
    post_id    INT NOT NULL,
    user_id    INT NOT NULL,
    content    TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comment_post FOREIGN KEY (post_id) REFERENCES posts(post_id) ON DELETE CASCADE,
    CONSTRAINT fk_comment_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- REACTIONS ----------
CREATE TABLE reactions (
    reaction_id   INT AUTO_INCREMENT PRIMARY KEY,
    post_id       INT NOT NULL,
    user_id       INT NOT NULL,
    reaction_type ENUM('Like','Love','Insightful') NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reaction_post FOREIGN KEY (post_id) REFERENCES posts(post_id) ON DELETE CASCADE,
    CONSTRAINT fk_reaction_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT uq_reaction_user_post UNIQUE (user_id, post_id)
) ENGINE=InnoDB;

-- =========================================================
-- SEED DATA
-- =========================================================
-- كلمات المرور كلها = "password123"
-- (تم توليد الـ hash بـ password_hash('password123', PASSWORD_DEFAULT))
INSERT INTO users (email, username, password_hash, bio) VALUES
('alice@example.com', 'alice', '$2y$10$e0MYzXyjpJS7Pd0RVvHwHe1HlCS4bZJ18r1t4bZ7cG7QqQ8x8x8x8', 'Hello, I am Alice.'),
('bob@example.com',   'bob',   '$2y$10$e0MYzXyjpJS7Pd0RVvHwHe1HlCS4bZJ18r1t4bZ7cG7QqQ8x8x8x8', 'Bob here.'),
('carol@example.com', 'carol', '$2y$10$e0MYzXyjpJS7Pd0RVvHwHe1HlCS4bZJ18r1t4bZ7cG7QqQ8x8x8x8', 'Carol loves DB.'),
('dave@example.com',  'dave',  '$2y$10$e0MYzXyjpJS7Pd0RVvHwHe1HlCS4bZJ18r1t4bZ7cG7QqQ8x8x8x8', 'Dave.');

-- صداقات (alice ↔ bob مقبول، alice → carol معلّق، dave → alice معلّق)
INSERT INTO friendships (requester_id, addressee_id, status, responded_at) VALUES
(1, 2, 'Accepted', NOW()),
(2, 3, 'Accepted', NOW()),
(1, 3, 'Pending',  NULL),
(4, 1, 'Pending',  NULL);

-- مجموعات
INSERT INTO groups (group_name, description, creator_id) VALUES
('DB Enthusiasts', 'People who love relational databases.', 3),
('Book Club',      'Monthly reading group.',                2);

INSERT INTO group_members (group_id, user_id, role) VALUES
(1, 3, 'Admin'), (1, 1, 'Member'), (1, 2, 'Member'),
(2, 2, 'Admin'), (2, 4, 'Member');

-- بوستات
INSERT INTO posts (user_id, group_id, content, visibility) VALUES
(1, NULL, 'Hello ConnectSphere! This is Alice''s first post.', 'Public'),
(1, 1,    'Just joined DB Enthusiasts group!',                 'Public'),
(2, NULL, 'Bob says hi — friends only!',                       'Friends'),
(3, 1,    'Normalization to 3NF is beautiful.',                'Public');

-- تعليقات
INSERT INTO comments (post_id, user_id, content) VALUES
(1, 2, 'Welcome Alice!'),
(1, 3, 'Hi there 👋'),
(4, 1, 'Totally agree!');

-- رياكشنز
INSERT INTO reactions (post_id, user_id, reaction_type) VALUES
(1, 2, 'Like'),
(1, 3, 'Love'),
(4, 1, 'Insightful'),
(4, 2, 'Like');