<?php
// security_guard.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==============================
// 1. CONFIGURATION (SETTINGS)
// ==============================
// 3 Minutes = 180 seconds
$timeout_duration = 18000; 

// ==============================
// 2. PHP SERVER-SIDE CHECK
// (Ito yung security kapag nag-refresh sila)
// ==============================

// Check kung logged in
if (empty($_SESSION['user_id'])) {
    // Kung nasa login page na, wag na mag-redirect loop
    if (basename($_SERVER['PHP_SELF']) != 'index.php') {
        header("Location: index.php");
        exit;
    }
}

// Check Timeout
if (isset($_SESSION['LAST_ACTIVITY'])) {
    $duration = time() - $_SESSION['LAST_ACTIVITY'];
    if ($duration > $timeout_duration) {
        session_unset();
        session_destroy();
        header("Location: index.php?timeout=1");
        exit;
    }
}

// Update Last Activity
$_SESSION['LAST_ACTIVITY'] = time();

?>

<script>
    // Kunin ang timeout galing sa PHP at gawing milliseconds (x1000)
    let timeoutDuration = <?php echo $timeout_duration * 1000; ?>;
    let logoutTimer;

    // Function na magpapabalik sa login page
    function autoLogout() {
        window.location.href = 'index.php?timeout=1';
    }

    // Function para i-reset ang timer kapag gumalaw ang user
    function resetTimer() {
        clearTimeout(logoutTimer);
        // Start ulit ng bilang
        logoutTimer = setTimeout(autoLogout, timeoutDuration);
    }

    // Mag-aabang ng galaw ng user (Mouse move, Click, Typing)
    window.onload = resetTimer;
    document.onmousemove = resetTimer;
    document.onkeypress = resetTimer;
    document.onclick = resetTimer;
    document.onscroll = resetTimer;
    
    // Start the timer immediately
    resetTimer();
</script>