<?php
// ============================================================
//  PEEL — Page d'accueil
//  Fichier : index.php
// ============================================================

session_start();

// Si déjà connecté, rediriger vers le bon dashboard
if (isset($_SESSION['user'])) {
    $role = $_SESSION['user']['role'];
    if ($role === 'admin') {
        header('Location: connection/login.php');
    } elseif ($role === 'enseignant') {
        header('Location: connection/login.php');
    } elseif ($role === 'etudiant') {
        header('Location: connection/login.php');
    }
    exit();
}

// Sinon rediriger vers le login
header('Location: connection/login.php');
exit();