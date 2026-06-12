<?php
require __DIR__ . '/../config/session.php';

// Redirect logged-in users to their dashboard
if (isLoggedIn()) {
    switch (currentRole()) {
        case 'admin':
            header('Location: /admin/index.php');
            exit;
        case 'lecturer':
            header('Location: /lecturer/index.php');
            exit;
        case 'student':
            header('Location: /student/index.php');
            exit;
    }
}

// Not logged in — show landing page
?>
<!DOCTYPE html>
<html>
<head><title>HUST Timetable</title></head>
<body style="text-align:center; padding-top:80px; font-family:Arial, sans-serif">

  <h1>HUST Timetable Management System</h1>
  <p style="font-size:1.2em; color:#555; margin-bottom:32px">
    Log in to view your timetable.
  </p>
  <a href="/login.php"
     style="
       display:inline-block;
       padding:12px 32px;
       background:#1a73e8;
       color:#fff;
       text-decoration:none;
       border-radius:4px;
       font-size:1em;
     ">
    Log In
  </a>

</body>
</html>
