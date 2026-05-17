<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'enseignant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$enseignant = $_SESSION['user'];
$message = '';
$erreur = '';

// Récupérer les matières de cet enseignant
try {
    $stmt = $pdo->prepare("
        SELECT m.id_matiere, m.nom_matiere, m.code_matiere
        FROM matiere m
        JOIN enseigne e ON m.id_matiere = e.id_matiere
        WHERE e.id_enseignant = ?
    ");
    $stmt->execute([$enseignant['id']]);
    $matieres = $stmt->fetchAll();
} catch (Exception $ex) {
    $matieres = [];
}

// Ajouter une évaluation
if (isset($_POST['action']) && $_POST['action'] === 'ajout') {
    $titre       = trim($_POST['titre'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $id_matiere  = $_POST['id_matiere'] ?? '';
    $type_eval   = $_POST['type_eval'] ?? '';
    $bareme      = $_POST['bareme'] ?? 20;
    $date_limite = $_POST['date_limite'] ?? '';

    if ($titre && $id_matiere && $type_eval && $date_limite) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO evaluation (titre, description, id_matiere, id_enseignant, type_evaluation, bareme, date_limite, statut)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'brouillon')
            ");
            $stmt->execute([$titre, $description, $id_matiere, $enseignant['id'], $type_eval, $bareme, $date_limite]);
            $message = "Évaluation créée avec succès !";
        } catch (Exception $ex) {
            $erreur = "Erreur lors de la création : " . $ex->getMessage();
        }
    } else {
        $erreur = "Veuillez remplir tous les champs obligatoires.";
    }
}

// Modifier une évaluation
if (isset($_POST['action']) && $_POST['action'] === 'modifier') {
    $id_eval     = $_POST['id_evaluation'] ?? '';
    $titre       = trim($_POST['titre'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $id_matiere  = $_POST['id_matiere'] ?? '';
    $type_eval   = $_POST['type_eval'] ?? '';
    $bareme      = $_POST['bareme'] ?? 20;
    $date_limite = $_POST['date_limite'] ?? '';

    if ($id_eval && $titre && $id_matiere && $date_limite) {
        try {
            $stmt = $pdo->prepare("
                UPDATE evaluation SET titre=?, description=?, id_matiere=?, type_evaluation=?, bareme=?, date_limite=?
                WHERE id_evaluation=? AND id_enseignant=?
            ");
            $stmt->execute([$titre, $description, $id_matiere, $type_eval, $bareme, $date_limite, $id_eval, $enseignant['id']]);
            $message = "Évaluation modifiée avec succès !";
        } catch (Exception $ex) {
            $erreur = "Erreur lors de la modification.";
        }
    }
}

// Supprimer une évaluation
if (isset($_POST['action']) && $_POST['action'] === 'supprimer') {
    $id_eval = $_POST['id_evaluation'] ?? '';
    if ($id_eval) {
        try {
            $stmt = $pdo->prepare("DELETE FROM evaluation WHERE id_evaluation=? AND id_enseignant=?");
            $stmt->execute([$id_eval, $enseignant['id']]);
            $message = "Évaluation supprimée.";
        } catch (Exception $ex) {
            $erreur = "Erreur lors de la suppression.";
        }
    }
}

// Publier une évaluation
if (isset($_POST['action']) && $_POST['action'] === 'publier') {
    $id_eval = $_POST['id_evaluation'] ?? '';
    if ($id_eval) {
        try {
            $stmt = $pdo->prepare("UPDATE evaluation SET statut='publiee' WHERE id_evaluation=? AND id_enseignant=?");
            $stmt->execute([$id_eval, $enseignant['id']]);
            $message = "Évaluation publiée avec succès !";
        } catch (Exception $ex) {
            $erreur = "Erreur lors de la publication.";
        }
    }
}

// Récupérer toutes les évaluations de cet enseignant
try {
    $stmt = $pdo->prepare("
        SELECT ev.*, m.nom_matiere, m.code_matiere,
               COUNT(DISTINCT c.id_copie) as nb_copies
        FROM evaluation ev
        LEFT JOIN matiere m ON ev.id_matiere = m.id_matiere
        LEFT JOIN copie c ON ev.id_evaluation = c.id_evaluation
        WHERE ev.id_enseignant = ?
        GROUP BY ev.id_evaluation
        ORDER BY ev.id_evaluation DESC
    ");
    $stmt->execute([$enseignant['id']]);
    $evaluations = $stmt->fetchAll();
} catch (Exception $ex) {
    $evaluations = [];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes Évaluations — PEEL</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;500;600;700;800&family=DM+Sans:ital,wght@0,300;0,400;0,500;0,600;1,400&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --green-dark:   #0d2b1f;
            --green-mid:    #1a4731;
            --green-main:   #2d6a4f;
            --green-light:  #52b788;
            --green-pale:   #d8f3dc;
            --accent:       #74c69d;
            --white:        #ffffff;
            --gray-50:      #f8fafb;
            --gray-100:     #f0f4f2;
            --gray-200:     #e2e8e4;
            --gray-400:     #9ab0a2;
            --gray-600:     #4a6358;
            --gray-800:     #1e3329;
            --sidebar-w:    260px;
            --radius:       12px;
            --shadow:       0 2px 12px rgba(13,43,31,.10);
            --shadow-lg:    0 8px 32px rgba(13,43,31,.15);
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--gray-50);
            color: var(--gray-800);
            display: flex;
            min-height: 100vh;
        }

        /* ── SIDEBAR ── */
        .sidebar {
            width: var(--sidebar-w);
            background: var(--green-dark);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0; left: 0; bottom: 0;
            z-index: 100;
        }
        .sidebar-logo {
            padding: 28px 24px 20px;
            border-bottom: 1px solid rgba(255,255,255,.08);
        }
        .logo-box {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .logo-square {
            width: 40px; height: 40px;
            background: var(--green-light);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-family: 'Syne', sans-serif;
            font-weight: 800;
            font-size: 16px;
            color: var(--green-dark);
            flex-shrink: 0;
        }
        .logo-text { font-family: 'Syne', sans-serif; font-weight: 700; font-size: 18px; color: var(--white); }
        .logo-sub  { font-size: 10px; color: var(--accent); letter-spacing: .08em; text-transform: uppercase; margin-top: 1px; }

        .sidebar-nav { padding: 20px 16px; flex: 1; }
        .nav-section-label {
            font-size: 10px; font-weight: 600; letter-spacing: .1em;
            text-transform: uppercase; color: var(--accent);
            padding: 0 10px; margin: 16px 0 8px;
        }
        .nav-link {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 14px; border-radius: 8px;
            color: rgba(255,255,255,.65);
            text-decoration: none; font-size: 14px; font-weight: 500;
            transition: all .2s; margin-bottom: 2px;
        }
        .nav-link:hover { background: rgba(255,255,255,.08); color: var(--white); }
        .nav-link.active { background: var(--green-main); color: var(--white); }
        .nav-link svg { width: 17px; height: 17px; opacity: .85; flex-shrink: 0; }

        .sidebar-footer {
            padding: 16px; border-top: 1px solid rgba(255,255,255,.08);
        }
        .sidebar-footer .nav-link { color: rgba(255,255,255,.5); }
        .sidebar-footer .nav-link:hover { color: #ff8a80; background: rgba(255,80,80,.1); }

        /* ── MAIN ── */
        .main {
            margin-left: var(--sidebar-w);
            flex: 1;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        /* ── TOPBAR ── */
        .topbar {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding: 0 32px;
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky; top: 0; z-index: 50;
        }
        .topbar-title { font-family: 'Syne', sans-serif; font-weight: 700; font-size: 18px; color: var(--gray-800); }
        .topbar-right { display: flex; align-items: center; gap: 16px; }
        .profile-chip {
            display: flex; align-items: center; gap: 10px;
            background: var(--gray-100); border-radius: 50px;
            padding: 6px 14px 6px 6px;
        }
        .profile-avatar {
            width: 32px; height: 32px;
            background: var(--green-main);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: var(--white); font-weight: 700; font-size: 13px;
        }
        .profile-name { font-size: 13px; font-weight: 600; color: var(--gray-800); }

        /* ── CONTENT ── */
        .content { padding: 32px; flex: 1; }

        /* ── ALERTS ── */
        .alert {
            padding: 12px 18px; border-radius: var(--radius);
            margin-bottom: 24px; font-size: 14px; font-weight: 500;
        }
        .alert-success { background: var(--green-pale); color: var(--green-main); border: 1px solid var(--accent); }
        .alert-error   { background: #fff0f0; color: #c0392b; border: 1px solid #f5b7b1; }

        /* ── SECTION HEADER ── */
        .section-header {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 24px;
        }
        .section-title {
            font-family: 'Syne', sans-serif; font-weight: 700; font-size: 20px;
            color: var(--gray-800);
        }
        .btn-primary {
            display: inline-flex; align-items: center; gap: 8px;
            background: var(--green-main); color: var(--white);
            border: none; border-radius: 8px;
            padding: 10px 20px; font-size: 14px; font-weight: 600;
            cursor: pointer; text-decoration: none;
            transition: background .2s;
        }
        .btn-primary:hover { background: var(--green-light); }

        /* ── SEARCH BAR ── */
        .search-bar {
            display: flex; align-items: center; gap: 12px;
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: 10px;
            padding: 10px 16px;
            margin-bottom: 24px;
            box-shadow: var(--shadow);
        }
        .search-bar svg { color: var(--gray-400); flex-shrink: 0; }
        .search-bar input {
            flex: 1; border: none; outline: none;
            font-size: 14px; color: var(--gray-800);
            background: transparent;
            font-family: 'DM Sans', sans-serif;
        }
        .search-bar input::placeholder { color: var(--gray-400); }

        /* ── GRID ── */
        .eval-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 20px;
        }

        /* ── EVAL CARD ── */
        .eval-card {
            background: var(--white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            transition: box-shadow .2s, transform .2s;
        }
        .eval-card:hover { box-shadow: var(--shadow-lg); transform: translateY(-2px); }

        .card-header {
            padding: 18px 20px 14px;
            border-bottom: 1px solid var(--gray-100);
            display: flex; justify-content: space-between; align-items: flex-start;
        }
        .card-title {
            font-family: 'Syne', sans-serif; font-weight: 700; font-size: 15px;
            color: var(--gray-800); flex: 1; margin-right: 10px;
        }
        .badge {
            display: inline-flex; align-items: center;
            padding: 3px 10px; border-radius: 50px;
            font-size: 11px; font-weight: 600; white-space: nowrap;
        }
        .badge-brouillon { background: #fff3cd; color: #856404; }
        .badge-publiee   { background: var(--green-pale); color: var(--green-main); }
        .badge-fermee    { background: var(--gray-100); color: var(--gray-600); }

        .card-body { padding: 16px 20px; }
        .card-meta {
            display: flex; flex-direction: column; gap: 8px;
            font-size: 13px; color: var(--gray-600);
        }
        .meta-row { display: flex; align-items: center; gap: 8px; }
        .meta-row svg { width: 14px; height: 14px; color: var(--green-light); flex-shrink: 0; }
        .meta-label { font-weight: 500; color: var(--gray-400); margin-right: 2px; }

        .card-footer {
            padding: 12px 20px;
            border-top: 1px solid var(--gray-100);
            display: flex; gap: 8px; flex-wrap: wrap;
        }
        .btn-sm {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 6px 12px; border-radius: 6px;
            font-size: 12px; font-weight: 600;
            border: none; cursor: pointer; transition: all .2s;
        }
        .btn-edit    { background: var(--gray-100); color: var(--gray-800); }
        .btn-edit:hover { background: var(--gray-200); }
        .btn-delete  { background: #fff0f0; color: #c0392b; }
        .btn-delete:hover { background: #fde8e8; }
        .btn-publish { background: var(--green-pale); color: var(--green-main); }
        .btn-publish:hover { background: var(--accent); color: var(--white); }
        .btn-grille  { background: #e8f4fd; color: #1a6fa8; }
        .btn-grille:hover { background: #1a6fa8; color: var(--white); }

        /* empty state */
        .empty-state {
            text-align: center; padding: 60px 20px;
            color: var(--gray-400); grid-column: 1/-1;
        }
        .empty-state svg { width: 56px; height: 56px; margin-bottom: 16px; opacity: .4; }
        .empty-state p { font-size: 15px; }

        /* ── MODAL ── */
        .modal-overlay {
            display: none; position: fixed;
            inset: 0; background: rgba(0,0,0,.5);
            z-index: 200; align-items: center; justify-content: center;
        }
        .modal-overlay.open { display: flex; }
        .modal {
            background: var(--white); border-radius: var(--radius);
            width: 100%; max-width: 540px; max-height: 90vh;
            overflow-y: auto; box-shadow: var(--shadow-lg);
        }
        .modal-header {
            padding: 22px 28px 16px;
            border-bottom: 1px solid var(--gray-200);
            display: flex; justify-content: space-between; align-items: center;
        }
        .modal-title { font-family: 'Syne', sans-serif; font-weight: 700; font-size: 18px; }
        .modal-close {
            background: none; border: none; cursor: pointer;
            color: var(--gray-400); font-size: 22px; line-height: 1;
        }
        .modal-close:hover { color: var(--gray-800); }
        .modal-body { padding: 24px 28px; }

        .form-group { margin-bottom: 18px; }
        .form-label {
            display: block; font-size: 13px; font-weight: 600;
            color: var(--gray-600); margin-bottom: 6px;
        }
        .form-label span { color: #e74c3c; }
        .form-control {
            width: 100%; padding: 10px 14px;
            border: 1.5px solid var(--gray-200); border-radius: 8px;
            font-size: 14px; color: var(--gray-800);
            font-family: 'DM Sans', sans-serif;
            transition: border-color .2s; outline: none;
            background: var(--white);
        }
        .form-control:focus { border-color: var(--green-main); }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .modal-footer {
            padding: 16px 28px;
            border-top: 1px solid var(--gray-200);
            display: flex; justify-content: flex-end; gap: 12px;
        }
        .btn-cancel {
            padding: 10px 20px; border-radius: 8px;
            background: var(--gray-100); color: var(--gray-800);
            border: none; cursor: pointer; font-size: 14px; font-weight: 600;
        }
        .btn-cancel:hover { background: var(--gray-200); }

        /* confirm modal */
        .modal-confirm { max-width: 380px; }
        .confirm-body { padding: 28px; text-align: center; }
        .confirm-body p { font-size: 15px; color: var(--gray-600); line-height: 1.6; }
        .confirm-body strong { color: var(--gray-800); }
        .btn-danger {
            padding: 10px 20px; border-radius: 8px;
            background: #e74c3c; color: var(--white);
            border: none; cursor: pointer; font-size: 14px; font-weight: 600;
        }
        .btn-danger:hover { background: #c0392b; }
    </style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
    <div class="sidebar-logo">
        <div class="logo-box">
            <div class="logo-square">P</div>
            <div>
                <div class="logo-text">PEEL</div>
                <div class="logo-sub">Espace Enseignant</div>
            </div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Navigation</div>
        <a href="dashboard.php" class="nav-link">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            Tableau de bord
        </a>
        <a href="evaluations.php" class="nav-link active">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            Mes évaluations
        </a>
        <a href="copies.php" class="nav-link">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
            Copies reçues
        </a>
        <a href="correction.php" class="nav-link">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            Correction
        </a>
    </nav>

    <div class="sidebar-footer">
        <a href="../connection/logout.php" class="nav-link">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
            Déconnexion
        </a>
    </div>
</aside>

<!-- MAIN -->
<main class="main">
    <!-- TOPBAR -->
    <header class="topbar">
        <span class="topbar-title">Mes Évaluations</span>
        <div class="topbar-right">
            <div class="profile-chip">
                <div class="profile-avatar">
                    <?= strtoupper(substr($enseignant['prenom'] ?? 'E', 0, 1)) ?>
                </div>
                <span class="profile-name"><?= htmlspecialchars(($enseignant['prenom'] ?? '') . ' ' . ($enseignant['nom'] ?? '')) ?></span>
            </div>
        </div>
    </header>

    <!-- CONTENT -->
    <div class="content">

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($erreur): ?>
            <div class="alert alert-error"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <div class="section-header">
            <span class="section-title">Liste des évaluations</span>
            <button class="btn-primary" onclick="openModal('modal-add')">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                Nouvelle évaluation
            </button>
        </div>

        <!-- SEARCH -->
        <div class="search-bar">
            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            <input type="text" id="searchInput" placeholder="Rechercher une évaluation..." oninput="filtrerEvals()">
        </div>

        <!-- GRID -->
        <div class="eval-grid" id="evalGrid">
            <?php if (empty($evaluations)): ?>
                <div class="empty-state">
                    <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    <p>Aucune évaluation créée pour l'instant.<br>Cliquez sur <strong>Nouvelle évaluation</strong> pour commencer.</p>
                </div>
            <?php else: ?>
                <?php foreach ($evaluations as $ev): ?>
                <div class="eval-card" data-search="<?= strtolower(htmlspecialchars($ev['titre'] . ' ' . $ev['nom_matiere'])) ?>">
                    <div class="card-header">
                        <div class="card-title"><?= htmlspecialchars($ev['titre']) ?></div>
                        <?php
                            $badgeClass = match($ev['statut'] ?? 'brouillon') {
                                'publiee' => 'badge-publiee',
                                'fermee'  => 'badge-fermee',
                                default   => 'badge-brouillon',
                            };
                            $badgeLabel = match($ev['statut'] ?? 'brouillon') {
                                'publiee' => 'Publiée',
                                'fermee'  => 'Fermée',
                                default   => 'Brouillon',
                            };
                        ?>
                        <span class="badge <?= $badgeClass ?>"><?= $badgeLabel ?></span>
                    </div>
                    <div class="card-body">
                        <div class="card-meta">
                            <div class="meta-row">
                                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                                <span><span class="meta-label">Matière :</span><?= htmlspecialchars($ev['nom_matiere'] ?? '—') ?> <?= $ev['code_matiere'] ? '(' . $ev['code_matiere'] . ')' : '' ?></span>
                            </div>
                            <div class="meta-row">
                                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                                <span><span class="meta-label">Type :</span><?= htmlspecialchars($ev['type_evaluation'] ?? '—') ?></span>
                            </div>
                            <div class="meta-row">
                                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                                <span><span class="meta-label">Date limite :</span><?= $ev['date_limite'] ? date('d/m/Y', strtotime($ev['date_limite'])) : '—' ?></span>
                            </div>
                            <div class="meta-row">
                                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <span><span class="meta-label">Copies reçues :</span><?= $ev['nb_copies'] ?? 0 ?></span>
                            </div>
                            <div class="meta-row">
                                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/></svg>
                                <span><span class="meta-label">Barème :</span><?= $ev['bareme'] ?? 20 ?> pts</span>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button class="btn-sm btn-edit" onclick="ouvrirModif(<?= htmlspecialchars(json_encode($ev)) ?>)">
                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            Modifier
                        </button>
                        <button class="btn-sm btn-grille" onclick="window.location.href='grille.php?id=<?= $ev['id_evaluation'] ?>'">
                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                            Grille
                        </button>
                        <?php if (($ev['statut'] ?? 'brouillon') === 'brouillon'): ?>
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="action" value="publier">
                            <input type="hidden" name="id_evaluation" value="<?= $ev['id_evaluation'] ?>">
                            <button type="submit" class="btn-sm btn-publish">
                                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                                Publier
                            </button>
                        </form>
                        <?php endif; ?>
                        <button class="btn-sm btn-delete" onclick="confirmerSuppr(<?= $ev['id_evaluation'] ?>, '<?= htmlspecialchars(addslashes($ev['titre'])) ?>')">
                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            Supprimer
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- MODAL AJOUT -->
<div class="modal-overlay" id="modal-add">
    <div class="modal">
        <div class="modal-header">
            <span class="modal-title">Nouvelle évaluation</span>
            <button class="modal-close" onclick="closeModal('modal-add')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="ajout">
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Titre <span>*</span></label>
                    <input type="text" name="titre" class="form-control" placeholder="Ex : Devoir sur table N°1" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Matière <span>*</span></label>
                        <select name="id_matiere" class="form-control" required>
                            <option value="">-- Choisir --</option>
                            <?php foreach ($matieres as $m): ?>
                                <option value="<?= $m['id_matiere'] ?>"><?= htmlspecialchars($m['nom_matiere']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Type <span>*</span></label>
                        <select name="type_eval" class="form-control" required>
                            <option value="">-- Choisir --</option>
                            <option value="Devoir">Devoir</option>
                            <option value="Examen">Examen</option>
                            <option value="Quiz">Quiz</option>
                            <option value="Projet">Projet</option>
                            <option value="TP">Travaux Pratiques</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Barème (points) <span>*</span></label>
                        <input type="number" name="bareme" class="form-control" value="20" min="1" max="100" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date limite <span>*</span></label>
                        <input type="date" name="date_limite" class="form-control" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Description / Consignes</label>
                    <textarea name="description" class="form-control" rows="3" placeholder="Instructions pour les étudiants..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('modal-add')">Annuler</button>
                <button type="submit" class="btn-primary">Créer l'évaluation</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL MODIFICATION -->
<div class="modal-overlay" id="modal-edit">
    <div class="modal">
        <div class="modal-header">
            <span class="modal-title">Modifier l'évaluation</span>
            <button class="modal-close" onclick="closeModal('modal-edit')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="modifier">
            <input type="hidden" name="id_evaluation" id="edit_id">
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Titre <span>*</span></label>
                    <input type="text" name="titre" id="edit_titre" class="form-control" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Matière <span>*</span></label>
                        <select name="id_matiere" id="edit_matiere" class="form-control" required>
                            <?php foreach ($matieres as $m): ?>
                                <option value="<?= $m['id_matiere'] ?>"><?= htmlspecialchars($m['nom_matiere']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Type <span>*</span></label>
                        <select name="type_eval" id="edit_type" class="form-control" required>
                            <option value="Devoir">Devoir</option>
                            <option value="Examen">Examen</option>
                            <option value="Quiz">Quiz</option>
                            <option value="Projet">Projet</option>
                            <option value="TP">Travaux Pratiques</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Barème (points)</label>
                        <input type="number" name="bareme" id="edit_bareme" class="form-control" min="1" max="100">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date limite</label>
                        <input type="date" name="date_limite" id="edit_date" class="form-control">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Description / Consignes</label>
                    <textarea name="description" id="edit_desc" class="form-control" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('modal-edit')">Annuler</button>
                <button type="submit" class="btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL CONFIRMATION SUPPRESSION -->
<div class="modal-overlay" id="modal-delete">
    <div class="modal modal-confirm">
        <div class="modal-header">
            <span class="modal-title">Confirmer la suppression</span>
            <button class="modal-close" onclick="closeModal('modal-delete')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="supprimer">
            <input type="hidden" name="id_evaluation" id="delete_id">
            <div class="confirm-body">
                <p>Supprimer l'évaluation <strong id="delete_nom"></strong> ?<br>Cette action est irréversible.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('modal-delete')">Annuler</button>
                <button type="submit" class="btn-danger">Supprimer</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

// Fermer en cliquant dehors
document.querySelectorAll('.modal-overlay').forEach(el => {
    el.addEventListener('click', e => { if (e.target === el) el.classList.remove('open'); });
});

function ouvrirModif(ev) {
    document.getElementById('edit_id').value     = ev.id_evaluation;
    document.getElementById('edit_titre').value  = ev.titre;
    document.getElementById('edit_desc').value   = ev.description || '';
    document.getElementById('edit_bareme').value = ev.bareme;
    document.getElementById('edit_date').value   = ev.date_limite ? ev.date_limite.substring(0,10) : '';
    document.getElementById('edit_matiere').value = ev.id_matiere;
    const typeSelect = document.getElementById('edit_type');
    for (let opt of typeSelect.options) {
        if (opt.value === ev.type_evaluation) { opt.selected = true; break; }
    }
    openModal('modal-edit');
}

function confirmerSuppr(id, nom) {
    document.getElementById('delete_id').value = id;
    document.getElementById('delete_nom').textContent = nom;
    openModal('modal-delete');
}

function filtrerEvals() {
    const q = document.getElementById('searchInput').value.toLowerCase();
    document.querySelectorAll('.eval-card').forEach(card => {
        card.style.display = card.dataset.search.includes(q) ? '' : 'none';
    });
}
</script>

</body>
</html>