<?php
// init.php – runs at the very beginning of every protected page
session_start();

// If the user is not logged in, redirect to login page
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// If the role is not set in the session, fetch it from the database
if (!isset($_SESSION['role'])) {
    require_once 'db.php';
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $_SESSION['role'] = $stmt->fetchColumn() ?: 'staff';
}
?>