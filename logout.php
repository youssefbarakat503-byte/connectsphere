<?php
session_start();
session_destroy();
header('Location: /connectsphere/auth/login.php');
exit;