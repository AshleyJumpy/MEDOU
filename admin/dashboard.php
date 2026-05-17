<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

// Statistiques
$nb_etudiants   = $pdo->query("SELECT COUNT(*) FROM etudiant")->fetchColumn();
$nb_enseignants = $pdo->query("SELECT COUNT(*) FROM enseignant")->fetchColumn();
$nb_filieres    = $pdo->query("SELECT COUNT(*) FROM filiere")->fetchColumn();
$nb_evaluations = $pdo->query("SELECT COUNT(*) FROM evaluation")->fetchColumn();
$nb_niveaux     = $pdo->query("SELECT COUNT(*) FROM niveau")->fetchColumn();
$nb_matieres    = $pdo->query("SELECT COUNT(*) FROM matiere")->fetchColumn();

$admin = $_SESSION['user'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Dashboard Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        :root {
            --green-dark:  #1a3c2e;
            --green-main:  #2d6a4f;
            --green-mid:   #40916c;
            --green-light: #74c69d;
            --green-pale:  #d8f3dc;
            --white:       #ffffff;
            --gray-50:     #f8fafb;
            --gray-100:    #f0f2f4;
            --gray-200:    #e4e9ec;
            --gray-300:    #cdd5da;
            --gray-500:    #7a8a94;
            --gray-800:    #1e2a32;
            --radius:      10px;
            --shadow:      0 2px 10px rgba(0,0,0,0.07);
            --shadow-md:   0 4px 20px rgba(0,0,0,0.1);
            --sidebar-w:   240px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--gray-50);
            color: var(--gray-800);
            display: flex;
            min-height: 100vh;
        }

        /* ══════════════════════════
           SIDEBAR
        ══════════════════════════ */
        .sidebar {
            width: var(--sidebar-w);
            background: var(--green-dark);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0; left: 0;
            z-index: 100;
        }

        .sidebar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 28px 24px 24px;
            border-bottom: 1px solid rgba(255,255,255,0.08);
        }

        .sidebar-brand .logo {
            width: 36px; height: 36px;
            background: var(--green-mid);
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
        }

        .sidebar-brand .logo svg {
            width: 18px; height: 18px;
            stroke: white; fill: none;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .sidebar-brand span {
            font-family: 'Syne', sans-serif;
            font-size: 1.2rem;
            font-weight: 800;
            color: white;
            letter-spacing: 2px;
        }

        .sidebar-section {
            padding: 20px 16px 8px;
        }

        .sidebar-section-title {
            font-size: 0.65rem;
            font-weight: 600;
            color: rgba(255,255,255,0.3);
            letter-spacing: 1.5px;
            text-transform: uppercase;
            padding: 0 8px;
            margin-bottom: 6px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            border-radius: var(--radius);
            color: rgba(255,255,255,0.6);
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 400;
            transition: all 0.2s;
            margin-bottom: 2px;
        }

        .nav-item svg {
            width: 16px; height: 16px;
            stroke: currentColor; fill: none;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
            flex-shrink: 0;
        }

        .nav-item:hover {
            background: rgba(255,255,255,0.08);
            color: white;
        }

        .nav-item.active {
            background: var(--green-mid);
            color: white;
            font-weight: 500;
        }

        .sidebar-footer {
            margin-top: auto;
            padding: 16px;
            border-top: 1px solid rgba(255,255,255,0.08);
        }

        .sidebar-footer a {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            border-radius: var(--radius);
            color: rgba(255,255,255,0.5);
            text-decoration: none;
            font-size: 0.85rem;
            transition: all 0.2s;
        }

        .sidebar-footer a svg {
            width: 16px; height: 16px;
            stroke: currentColor; fill: none;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .sidebar-footer a:hover {
            background: rgba(255,255,255,0.08);
            color: white;
        }

        /* ══════════════════════════
           CONTENU PRINCIPAL
        ══════════════════════════ */
        .main {
            margin-left: var(--sidebar-w);
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        /* Header */
        .header {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding: 0 32px;
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 50;
        }

        .header-left h1 {
            font-family: 'Syne', sans-serif;
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--gray-800);
        }

        .header-left p {
            font-size: 0.78rem;
            color: var(--gray-500);
            margin-top: 1px;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .avatar {
            width: 36px; height: 36px;
            background: var(--green-pale);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-family: 'Syne', sans-serif;
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--green-dark);
        }

        .admin-info {
            text-align: right;
        }

        .admin-info .name {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .admin-info .role {
            font-size: 0.72rem;
            color: var(--gray-500);
        }

        /* Contenu */
        .content {
            padding: 32px;
            flex: 1;
        }

        /* Cartes stats */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 32px;
        }

        .stat-card {
            background: var(--white);
            border-radius: 14px;
            padding: 24px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 18px;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .stat-icon {
            width: 48px; height: 48px;
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }

        .stat-icon svg {
            width: 22px; height: 22px;
            stroke: white; fill: none;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .stat-icon.green  { background: var(--green-mid); }
        .stat-icon.dark   { background: var(--green-dark); }
        .stat-icon.light  { background: var(--green-light); }
        .stat-icon.main   { background: var(--green-main); }
        .stat-icon.pale   { background: #52b788; }
        .stat-icon.accent { background: #1b4332; }

        .stat-info .number {
            font-family: 'Syne', sans-serif;
            font-size: 1.8rem;
            font-weight: 800;
            color: var(--gray-800);
            line-height: 1;
        }

        .stat-info .label {
            font-size: 0.8rem;
            color: var(--gray-500);
            margin-top: 4px;
        }

        /* Raccourcis */
        .section-title {
            font-family: 'Syne', sans-serif;
            font-size: 1rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 16px;
        }

        .shortcuts-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
        }

        .shortcut-card {
            background: var(--white);
            border-radius: 14px;
            padding: 22px 24px;
            box-shadow: var(--shadow);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 14px;
            transition: all 0.2s;
            border: 1.5px solid transparent;
        }

        .shortcut-card:hover {
            border-color: var(--green-light);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .shortcut-icon {
            width: 40px; height: 40px;
            background: var(--green-pale);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }

        .shortcut-icon svg {
            width: 18px; height: 18px;
            stroke: var(--green-dark); fill: none;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .shortcut-info .title {
            font-size: 0.88rem;
            font-weight: 600;
            color: var(--gray-800);
        }

        .shortcut-info .desc {
            font-size: 0.75rem;
            color: var(--gray-500);
            margin-top: 2px;
        }

        .arrow {
            margin-left: auto;
            color: var(--gray-300);
        }

        .arrow svg {
            width: 16px; height: 16px;
            stroke: currentColor; fill: none;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
    </style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
    <div class="sidebar-brand">
        <div class="logo">
            <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
        </div>
        <span>PEEL</span>
    </div>

    <div class="sidebar-section">
        <div class="sidebar-section-title">Menu</div>

        <a href="dashboard.php" class="nav-item active">
            <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            Tableau de bord
        </a>

        <a href="filieres.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M2 20h20M6 20V10m4 10V4m4 16v-6m4 6v-3"/></svg>
            Filieres
        </a>

        <a href="niveaux.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
            Niveaux
        </a>

        <a href="matieres.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>
            Matieres
        </a>
    </div>

    <div class="sidebar-section">
        <div class="sidebar-section-title">Utilisateurs</div>

        <a href="enseignants.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
            Enseignants
        </a>

        <a href="etudiants.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M22 10v6M2 10l10-5 10 5-10 5-10-5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
            Etudiants
        </a>
    </div>

    <div class="sidebar-footer">
        <a href="../connection/logout.php">
            <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>
            Deconnexion
        </a>
    </div>
</aside>

<!-- CONTENU PRINCIPAL -->
<div class="main">

    <!-- Header -->
    <header class="header">
        <div class="header-left">
            <h1>Tableau de bord</h1>
            <p>Bienvenue sur votre espace d'administration</p>
        </div>
        <div class="header-right">
            <div class="admin-info">
                <div class="name"><?= htmlspecialchars($admin['prenom'] . ' ' . $admin['nom']) ?></div>
                <div class="role">Administrateur</div>
            </div>
            <div class="avatar">
                <?= strtoupper(substr($admin['prenom'], 0, 1) . substr($admin['nom'], 0, 1)) ?>
            </div>
        </div>
    </header>

    <!-- Contenu -->
    <div class="content">

        <!-- Statistiques -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon green">
                    <svg viewBox="0 0 24 24"><path d="M22 10v6M2 10l10-5 10 5-10 5-10-5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_etudiants ?></div>
                    <div class="label">Etudiants</div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon dark">
                    <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_enseignants ?></div>
                    <div class="label">Enseignants</div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon main">
                    <svg viewBox="0 0 24 24"><path d="M2 20h20M6 20V10m4 10V4m4 16v-6m4 6v-3"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_filieres ?></div>
                    <div class="label">Filieres</div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon light">
                    <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_niveaux ?></div>
                    <div class="label">Niveaux</div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon pale">
                    <svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_matieres ?></div>
                    <div class="label">Matieres</div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon accent">
                    <svg viewBox="0 0 24 24"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_evaluations ?></div>
                    <div class="label">Evaluations</div>
                </div>
            </div>
        </div>

        <!-- Raccourcis -->
        <div class="section-title">Acces rapide</div>
        <div class="shortcuts-grid">
            <a href="filieres.php" class="shortcut-card">
                <div class="shortcut-icon">
                    <svg viewBox="0 0 24 24"><path d="M2 20h20M6 20V10m4 10V4m4 16v-6m4 6v-3"/></svg>
                </div>
                <div class="shortcut-info">
                    <div class="title">Gerer les filieres</div>
                    <div class="desc">Ajouter, modifier, supprimer</div>
                </div>
                <div class="arrow"><svg viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg></div>
            </a>

            <a href="niveaux.php" class="shortcut-card">
                <div class="shortcut-icon">
                    <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
                </div>
                <div class="shortcut-info">
                    <div class="title">Gerer les niveaux</div>
                    <div class="desc">Ajouter, modifier, supprimer</div>
                </div>
                <div class="arrow"><svg viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg></div>
            </a>

            <a href="matieres.php" class="shortcut-card">
                <div class="shortcut-icon">
                    <svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>
                </div>
                <div class="shortcut-info">
                    <div class="title">Gerer les matieres</div>
                    <div class="desc">Ajouter, modifier, supprimer</div>
                </div>
                <div class="arrow"><svg viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg></div>
            </a>

            <a href="enseignants.php" class="shortcut-card">
                <div class="shortcut-icon">
                    <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
                </div>
                <div class="shortcut-info">
                    <div class="title">Gerer les enseignants</div>
                    <div class="desc">Ajouter, modifier, supprimer</div>
                </div>
                <div class="arrow"><svg viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg></div>
            </a>

            <a href="etudiants.php" class="shortcut-card">
                <div class="shortcut-icon">
                    <svg viewBox="0 0 24 24"><path d="M22 10v6M2 10l10-5 10 5-10 5-10-5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                </div>
                <div class="shortcut-info">
                    <div class="title">Gerer les etudiants</div>
                    <div class="desc">Ajouter, modifier, supprimer</div>
                </div>
                <div class="arrow"><svg viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg></div>
            </a>
        </div>

    </div>
</div>

</body>
</html>