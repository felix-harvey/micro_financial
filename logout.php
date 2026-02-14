<?php
// logout.php
session_start();

// 1. Unset all variables
$_SESSION = array();

// 2. Kill the Cookie (Importante ito para sa issue mo!)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 3. Destroy session
session_destroy();

// 4. Redirect
header("Location: index.php");
exit;
?>