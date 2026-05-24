<?php
session_start();

// Destroy everything in the session
$_SESSION = [];
session_destroy();

// Redirect to homepage
header("Location: ../index.php");
exit();