# ConnectSphere — Setup

1. Install XAMPP, start **Apache** + **MySQL**.
2. Copy folder `connectsphere/` into `C:\xampp\htdocs\` (or `/opt/lampp/htdocs/`).
3. Open phpMyAdmin → Import `database.sql`.
4. Open `http://localhost/connectsphere/auth/register.php`.
5. Register a user → Login → try publishing posts, sending friend requests, etc.
6. To get realistic seed passwords: run
   `php -r "echo password_hash('password123', PASSWORD_DEFAULT);"`
   and paste the resulting hash into `users.password_hash` in phpMyAdmin.