# ConnectSphere — Business Rules

Format: **BRn — rule** → where it is enforced.
Participation: *total* = every instance must participate; *partial* = optional.

## Users
- **BR1** A user has a unique internal id, a unique email and a unique username.
  → `users.user_id PK`, `uq_users_email`, `uq_users_username`. Participation: total.
- **BR2** A username is 3–30 characters of `[A-Za-z0-9_.]`; an email contains `@` and `.`.
  → `chk_users_username`, `chk_users_email` (+ `auth/register.php`).
- **BR3** A password is never stored in plain text; it is stored as a bcrypt hash.
  → `password_hash()` in `auth/register.php`; `chk_users_hash_len` (>= 50 chars).
- **BR4** Every user has a join date (defaults to now) and optional bio (≤ 500 chars) and avatar path.
  → `join_date DEFAULT CURRENT_TIMESTAMP`, `bio VARCHAR(500)`.

## Posts (Users 1 —— 0..N Posts)
- **BR5** A user can publish **zero or many** posts; each post belongs to **exactly one** author.
  Cardinality 1:N, total participation of POSTS, partial participation of USERS.
  → `posts.user_id NOT NULL`, `fk_posts_author ... ON DELETE CASCADE`.
- **BR6** A post has non-blank text (≤ 2000 chars in the app) and optional image path.
  → `chk_posts_content`, validation in `index.php`.
- **BR7** Visibility is exactly one of `Public` or `Friends` (default `Public`).
  → `ENUM('Public','Friends') NOT NULL`.
- **BR8** A post may belong to **zero or one** group (partial participation); a group has **zero or many** posts.
  → `posts.group_id NULL`, `fk_posts_group ... ON DELETE CASCADE`.
- **BR9** Deleting a post deletes its comments and reactions; deleting a user deletes their posts.
  → `fk_comments_post`, `fk_reactions_post`, `fk_posts_author` (CASCADE).
- **BR10** Users can edit/delete only their **own** posts.
  → `UPDATE/DELETE ... WHERE post_id = ? AND user_id = ?` in `post.php`.

## Comments (Posts 1 —— 0..N Comments; Users 1 —— 0..N Comments)
- **BR11** A comment belongs to exactly one post and exactly one author; text non-blank, ≤ 1000 chars.
  → `fk_comments_post`, `fk_comments_user` NOT NULL, `chk_comments_content`.
- **BR12** Users can edit/delete only their own comments.
  → `WHERE comment_id = ? AND user_id = ?` in `post.php`.

## Reactions (Users M —— N Posts, associative entity)
- **BR13** A user applies **at most one** reaction to a given post; types are `Like`, `Love`, `Insightful`.
  → `uq_reactions_user_post UNIQUE(user_id, post_id)`, `ENUM`, PHP whitelist `REACTION_TYPES`.
- **BR14** Reacting again with the same type removes the reaction; a different type switches it.
  → transaction in `post.php` (SELECT ... FOR UPDATE → DELETE/UPDATE/INSERT).

## Friendships (recursive M:N on Users)
- **BR15** Friendship is a recursive many-to-many relationship between two users, with `requester_id` and `addressee_id`.
  Cardinality: a user may send 0..N requests and receive 0..N requests (partial on both sides).
  → `friendships`, `fk_friendships_requester/addressee`.
- **BR16** A user cannot befriend themselves.
  → `chk_friendships_not_self CHECK (requester_id <> addressee_id)`.
- **BR17** There is at most **one** friendship row per unordered pair of users; a reverse duplicate (B→A while A→B exists) is rejected by the database.
  → generated `user_low_id = LEAST(...)`, `user_high_id = GREATEST(...)`, `uq_friendships_pair`.
- **BR18** Status is `Pending` (default), `Accepted` or `Declined`; `responded_at` is set when answered.
  → `ENUM`, `DEFAULT 'Pending'`.
- **BR19** Only the addressee can accept or decline; only the requester can cancel.
  → `UPDATE ... WHERE requester_id = ? AND addressee_id = ? AND status='Pending'` (`respond_friend_request`), `DELETE ... WHERE requester_id = ?` (`cancel_friend_request`).
- **BR20** A declined request may be **re-sent**: the same row is flipped back to `Pending` (requester/addressee possibly swapped, `responded_at = NULL`). No new row is created, so BR17 still holds. (Simplest correct approach; no cooldown.)
  → `send_friend_request()`.
- **BR21** Unfriend deletes the accepted row from either side.
  → `unfriend()`.

## Privacy
- **BR22** A `Public` post is readable by any logged-in user; a `Friends` post is readable by the author and accepted friends only; group posts follow the group rule.
  → single helper `can_view_post()` used by `post.php` (view, react, comment), `profile.php`, and the feed author list (`index.php`).
- **BR23** Commenting or reacting requires that the viewer can view the post.
  → `can_view_post()` checks before INSERT/DELETE in `post.php`.

## Groups (Users M —— N Groups via group_members)
- **BR24** A group has a unique name (3–60 chars), optional description (≤ 500), creator and an `is_private` flag.
  → `interest_groups`, `uq_groups_name`, `chk_groups_name_len`, `chk_groups_private`.
- **BR25** A user can join a group at most once; role is `Admin` or `Member`.
  → `PRIMARY KEY (group_id, user_id)`, `ENUM('Admin','Member')`.
- **BR26** The creator becomes `Admin` automatically (same transaction as the group insert).
  → `groups.php` transaction (BR18 of code comments).
- **BR27** The **last Admin cannot leave**; they must promote another member or delete the group.
  → `group_view.php` leave handler + `group_admin_count()`.
- **BR28** Admins can promote regular members to Admin and remove regular members.
  → `promote` / `remove_member` handlers (`... AND role = 'Member'`).
- **BR29** Only Admins can delete the group; deleting a group deletes its memberships **and its posts** (CASCADE), so group posts never turn into personal posts.
  → `fk_posts_group ... ON DELETE CASCADE`, `fk_gm_group ... ON DELETE CASCADE`.
- **BR30** Public groups (`is_private = 0`, default) are visible to any logged-in user; private groups hide posts and member list from non-members.
  → `can_view_group()`, `group_view.php` `$canSeeContent`.
- **BR31** Group posts appear in the **group feed only**, not in the main newsfeed or profile lists.
  → `WHERE p.group_id IS NULL` in `index.php` and `profile.php`; `WHERE p.group_id = ?` in `group_view.php`.

## Operations
- **BR32** All actions use Post/Redirect/Get and show a flash message.
- **BR33** Every POST form carries a CSRF token that is verified server-side.
- **BR34** After login the session id is regenerated; logout destroys the session and its cookie.
- **BR35** Uploaded images: JPG/PNG/WEBP/GIF only (real MIME + extension), ≤ 2 MB, random stored name; only the relative path is stored.