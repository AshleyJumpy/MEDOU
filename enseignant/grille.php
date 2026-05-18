<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'enseignant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$enseignant = $_SESSION['user'];
$message = '';
$erreur  = '';

$id_eval = intval($_GET['id_eval'] ?? 0);

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM copie c
    JOIN evaluation e ON c.id_evaluation = e.id_evaluation
    WHERE e.id_enseignant = ? AND c.statut = 'soumise'
");
$stmt->execute([$enseignant['id']]);
$nb_copies = $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT ev.*, m.nom_matiere
    FROM evaluation ev
    LEFT JOIN matiere m ON ev.id_matiere = m.id_matiere
    WHERE ev.id_enseignant = ?
    ORDER BY ev.id_evaluation DESC
");
$stmt->execute([$enseignant['id']]);
$evaluations = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'ajout_critere') {
        $id_eval_f     = intval($_POST['id_eval'] ?? 0);
        $intitule      = trim($_POST['nom_critere'] ?? '');  // champ form = nom_critere, colonne BDD = intitule
        $pts_faible    = intval($_POST['pts_faible'] ?? 0);
        $pts_moyen     = intval($_POST['pts_moyen'] ?? 0);
        $pts_bien      = intval($_POST['pts_bien'] ?? 0);
        $pts_excellent = intval($_POST['pts_excellent'] ?? 0);

        if ($intitule && $id_eval_f) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO grille_evaluation
                        (id_evaluation, intitule, pts_faible, pts_moyen, pts_bien, pts_excellent, id_etudiant)
                    VALUES (?, ?, ?, ?, ?, ?, NULL)
                ");
                $stmt->execute([$id_eval_f, $intitule, $pts_faible, $pts_moyen, $pts_bien, $pts_excellent]);
                $message = "Critere ajoute.";
                $id_eval = $id_eval_f;
            } catch (Exception $e) {
                $erreur = "Erreur : " . $e->getMessage();
            }
        } else {
            $erreur = "Remplissez le nom du critere et selectionnez une evaluation.";
        }
    }

    if ($action === 'supprimer_critere') {
        $id_critere = intval($_POST['id_critere'] ?? 0);
        if ($id_critere) {
            try {
                $pdo->prepare("DELETE FROM grille_evaluation WHERE id_grille = ? AND id_etudiant IS NULL")->execute([$id_critere]);
                $message = "Critere supprime.";
            } catch (Exception $e) {
                $erreur = "Erreur suppression.";
            }
        }
    }
}

$criteres = [];
if ($id_eval) {
    $stmt = $pdo->prepare("
        SELECT * FROM grille_evaluation
        WHERE id_evaluation = ? AND id_etudiant IS NULL
        ORDER BY id_grille ASC
    ");
    $stmt->execute([$id_eval]);
    $criteres = $stmt->fetchAll();
}

$eval_sel = null;
if ($id_eval) {
    $stmt = $pdo->prepare("
        SELECT ev.*, m.nom_matiere FROM evaluation ev
        LEFT JOIN matiere m ON ev.id_matiere = m.id_matiere
        WHERE ev.id_evaluation = ? AND ev.id_enseignant = ?
    ");
    $stmt->execute([$id_eval, $enseignant['id']]);
    $eval_sel = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Grille d'evaluation</title>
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
            --sidebar-w:   240px;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DM Sans', sans-serif; background: var(--gray-50); color: var(--gray-800); display: flex; min-height: 100vh; }
        .sidebar { width: var(--sidebar-w); background: var(--green-dark); min-height: 100vh; display: flex; flex-direction: column; position: fixed; top: 0; left: 0; z-index: 100; }
        .sidebar-brand { display: flex; align-items: center; gap: 10px; padding: 28px 24px 24px; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .sidebar-brand .logo { width: 36px; height: 36px; background: var(--green-mid); border-radius: 8px; display: flex; align-items: center; justify-content: center; }
        .sidebar-brand .logo svg { width: 18px; height: 18px; stroke: white; fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .sidebar-brand span { font-family: 'Syne', sans-serif; font-size: 1.2rem; font-weight: 800; color: white; letter-spacing: 2px; }
        .sidebar-section { padding: 20px 16px 8px; }
        .sidebar-section-title { font-size: 0.65rem; font-weight: 600; color: rgba(255,255,255,0.3); letter-spacing: 1.5px; text-transform: uppercase; padding: 0 8px; margin-bottom: 6px; }
        .nav-item { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: var(--radius); color: rgba(255,255,255,0.6); text-decoration: none; font-size: 0.85rem; transition: all 0.2s; margin-bottom: 2px; }
        .nav-item svg { width: 16px; height: 16px; stroke: currentColor; fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; flex-shrink: 0; }
        .nav-item:hover { background: rgba(255,255,255,0.08); color: white; }
        .nav-item.active { background: var(--green-mid); color: white; font-weight: 500; }
        .nav-badge { margin-left: auto; background: #e74c3c; color: #fff; font-size: 0.65rem; font-weight: 700; padding: 2px 7px; border-radius: 20px; }
        .sidebar-footer { margin-top: auto; padding: 16px; border-top: 1px solid rgba(255,255,255,0.08); }
        .sidebar-footer a { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: var(--radius); color: rgba(255,255,255,0.5); text-decoration: none; font-size: 0.85rem; transition: all 0.2s; }
        .sidebar-footer a svg { width: 16px; height: 16px; stroke: currentColor; fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .sidebar-footer a:hover { background: rgba(255,255,255,0.08); color: white; }
        .main { margin-left: var(--sidebar-w); flex: 1; display: flex; flex-direction: column; }
        .header { background: var(--white); border-bottom: 1px solid var(--gray-200); padding: 0 32px; height: 64px; display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 50; }
        .header-left h1 { font-family: 'Syne', sans-serif; font-size: 1.2rem; font-weight: 700; }
        .header-left p { font-size: 0.78rem; color: var(--gray-500); margin-top: 1px; }
        .header-right { display: flex; align-items: center; gap: 16px; }
        .avatar { width: 36px; height: 36px; background: var(--green-pale); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-family: 'Syne', sans-serif; font-size: 0.85rem; font-weight: 700; color: var(--green-dark); }
        .user-info { text-align: right; }
        .user-info .name { font-size: 0.85rem; font-weight: 600; }
        .user-info .role { font-size: 0.72rem; color: var(--gray-500); }
        .content { padding: 32px; flex: 1; }
        .alert { padding: 12px 16px; border-radius: var(--radius); font-size: 0.85rem; margin-bottom: 20px; }
        .alert-success { background: var(--green-pale); color: var(--green-dark); }
        .alert-error { background: #fdecea; color: #c0392b; }
        .eval-selector { background: var(--white); border-radius: 14px; box-shadow: var(--shadow); padding: 20px 24px; margin-bottom: 24px; display: flex; align-items: center; gap: 16px; }
        .eval-selector label { font-size: 0.85rem; font-weight: 600; white-space: nowrap; }
        .eval-selector select { flex: 1; padding: 9px 12px; border: 1px solid var(--gray-200); border-radius: var(--radius); font-size: 0.85rem; font-family: 'DM Sans', sans-serif; color: var(--gray-800); outline: none; transition: border-color 0.2s; }
        .eval-selector select:focus { border-color: var(--green-mid); }
        .btn-select { padding: 9px 20px; background: var(--green-mid); color: white; border: none; border-radius: var(--radius); font-size: 0.85rem; font-weight: 600; cursor: pointer; font-family: 'DM Sans', sans-serif; transition: background 0.2s; white-space: nowrap; }
        .btn-select:hover { background: var(--green-main); }
        .eval-banner { background: linear-gradient(135deg, var(--green-dark), var(--green-main)); border-radius: 14px; padding: 20px 24px; color: white; margin-bottom: 24px; display: flex; align-items: center; justify-content: space-between; }
        .eval-banner h3 { font-family: 'Syne', sans-serif; font-size: 1rem; font-weight: 700; margin-bottom: 4px; }
        .eval-banner p { font-size: 0.8rem; opacity: 0.75; }
        .eval-banner-right { text-align: right; }
        .eval-banner-right .bareme { font-family: 'Syne', sans-serif; font-size: 1.6rem; font-weight: 800; }
        .eval-banner-right small { font-size: 0.75rem; opacity: 0.7; }
        .two-col { display: grid; grid-template-columns: 1fr 360px; gap: 24px; align-items: start; }
        .card { background: var(--white); border-radius: 14px; box-shadow: var(--shadow); overflow: hidden; }
        .card-header { padding: 16px 24px; border-bottom: 1px solid var(--gray-200); display: flex; align-items: center; justify-content: space-between; }
        .card-header h4 { font-family: 'Syne', sans-serif; font-size: 0.95rem; font-weight: 700; }
        .card-count { font-size: 0.78rem; color: var(--gray-500); }
        .critere-item { padding: 16px 24px; border-top: 1px solid var(--gray-200); display: flex; align-items: center; gap: 16px; }
        .critere-item:first-child { border-top: none; }
        .critere-num { width: 28px; height: 28px; background: var(--green-pale); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-family: 'Syne', sans-serif; font-size: 0.75rem; font-weight: 700; color: var(--green-dark); flex-shrink: 0; }
        .critere-info { flex: 1; }
        .critere-info .nom { font-size: 0.88rem; font-weight: 600; color: var(--gray-800); margin-bottom: 8px; }
        .niveaux-row { display: flex; gap: 6px; flex-wrap: wrap; }
        .niveau-tag { display: flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 20px; font-size: 0.72rem; font-weight: 600; }
        .niveau-tag.faible    { background: #fdecea; color: #c0392b; }
        .niveau-tag.moyen     { background: #fef3e2; color: #e67e22; }
        .niveau-tag.bien      { background: #e8f0fe; color: #2980b9; }
        .niveau-tag.excellent { background: var(--green-pale); color: var(--green-dark); }
        .niveau-tag .pts { font-weight: 800; }
        .critere-actions { flex-shrink: 0; }
        .btn-icon { width: 30px; height: 30px; border-radius: 8px; border: 1px solid var(--gray-200); background: var(--white); display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s; }
        .btn-icon svg { width: 14px; height: 14px; stroke: var(--gray-500); fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .btn-icon.danger:hover { background: #fdecea; border-color: #f5c6cb; }
        .btn-icon.danger:hover svg { stroke: #c0392b; }
        .empty-state { padding: 50px; text-align: center; color: var(--gray-500); }
        .empty-state svg { width: 40px; height: 40px; stroke: var(--gray-300); fill: none; stroke-width: 1.5; stroke-linecap: round; stroke-linejoin: round; margin-bottom: 12px; display: block; margin-inline: auto; }
        .empty-state p { font-size: 0.85rem; }
        .bareme-total { padding: 14px 24px; background: var(--gray-50); border-top: 1px solid var(--gray-200); display: flex; align-items: center; justify-content: space-between; }
        .bareme-total span { font-size: 0.85rem; color: var(--gray-500); }
        .bareme-total strong { font-family: 'Syne', sans-serif; font-size: 1rem; color: var(--green-dark); }
        .form-card { background: var(--white); border-radius: 14px; box-shadow: var(--shadow); overflow: hidden; }
        .form-header { padding: 16px 24px; border-bottom: 1px solid var(--gray-200); }
        .form-header h4 { font-family: 'Syne', sans-serif; font-size: 0.95rem; font-weight: 700; }
        .form-header p { font-size: 0.78rem; color: var(--gray-500); margin-top: 2px; }
        .form-body { padding: 20px 24px; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 0.78rem; font-weight: 600; margin-bottom: 6px; }
        .required { color: #e74c3c; margin-left: 2px; }
        .form-group input { width: 100%; padding: 9px 12px; border: 1px solid var(--gray-200); border-radius: var(--radius); font-size: 0.85rem; color: var(--gray-800); background: var(--white); outline: none; transition: border-color 0.2s; font-family: 'DM Sans', sans-serif; }
        .form-group input:focus { border-color: var(--green-mid); }
        .niveaux-form { background: var(--gray-50); border-radius: var(--radius); padding: 14px; margin-bottom: 16px; }
        .niveaux-form-title { font-size: 0.78rem; font-weight: 600; margin-bottom: 12px; color: var(--gray-800); }
        .niveaux-form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .niveau-input-group label { font-size: 0.72rem; font-weight: 600; margin-bottom: 4px; display: block; }
        .niveau-input-group.faible    label { color: #c0392b; }
        .niveau-input-group.moyen     label { color: #e67e22; }
        .niveau-input-group.bien      label { color: #2980b9; }
        .niveau-input-group.excellent label { color: var(--green-dark); }
        .niveau-input-group input { width: 100%; padding: 7px 10px; border: 1px solid var(--gray-200); border-radius: 8px; font-size: 0.85rem; font-family: 'DM Sans', sans-serif; outline: none; }
        .niveau-input-group.faible    input:focus { border-color: #e74c3c; }
        .niveau-input-group.moyen     input:focus { border-color: #e67e22; }
        .niveau-input-group.bien      input:focus { border-color: #2980b9; }
        .niveau-input-group.excellent input:focus { border-color: var(--green-mid); }
        .btn-submit { width: 100%; padding: 11px; background: var(--green-mid); color: white; border: none; border-radius: var(--radius); font-size: 0.88rem; font-weight: 600; cursor: pointer; transition: background 0.2s; font-family: 'DM Sans', sans-serif; }
        .btn-submit:hover { background: var(--green-main); }
        .no-eval-msg { background: var(--white); border-radius: 14px; box-shadow: var(--shadow); padding: 50px; text-align: center; color: var(--gray-500); }
        .no-eval-msg svg { width: 44px; height: 44px; stroke: var(--gray-300); fill: none; stroke-width: 1.5; stroke-linecap: round; stroke-linejoin: round; margin-bottom: 14px; display: block; margin-inline: auto; }
        .no-eval-msg a { display: inline-block; margin-top: 14px; padding: 9px 20px; background: var(--green-mid); color: white; border-radius: var(--radius); text-decoration: none; font-size: 0.85rem; font-weight: 600; }
    </style>
</head>
<body>

<aside class="sidebar">
    <div class="sidebar-brand">
        <div class="logo"><svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg></div>
        <span>PEEL</span>
    </div>
    <div class="sidebar-section">
        <div class="sidebar-section-title">Menu</div>
        <a href="dashboard.php" class="nav-item">
            <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            Tableau de bord
        </a>
        <a href="evaluations.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
            Mes evaluations
        </a>
        <a href="copies.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            Copies a corriger
            <?php if ($nb_copies > 0): ?>
                <span class="nav-badge"><?= $nb_copies ?></span>
            <?php endif; ?>
        </a>
        <a href="grille.php" class="nav-item active">
            <svg viewBox="0 0 24 24"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg>
            Grilles d'evaluation
        </a>
        <a href="correction.php" class="nav-item">
            <svg viewBox="0 0 24 24"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
            Correction
        </a>
    </div>
    <div class="sidebar-footer">
        <a href="../connection/logout.php">
            <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>
            Deconnexion
        </a>
    </div>
</aside>

<div class="main">
    <header class="header">
        <div class="header-left">
            <h1>Grilles d'evaluation</h1>
            <p>Definir les criteres et niveaux de performance</p>
        </div>
        <div class="header-right">
            <div class="user-info">
                <div class="name"><?= htmlspecialchars($enseignant['prenom'] . ' ' . $enseignant['nom']) ?></div>
                <div class="role">Enseignant</div>
            </div>
            <div class="avatar"><?= strtoupper(substr($enseignant['prenom'], 0, 1) . substr($enseignant['nom'], 0, 1)) ?></div>
        </div>
    </header>

    <div class="content">

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($erreur): ?>
            <div class="alert alert-error"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <form method="GET" action="grille.php">
            <div class="eval-selector">
                <label>Choisir une evaluation :</label>
                <select name="id_eval">
                    <option value="">-- Selectionnez une evaluation --</option>
                    <?php foreach ($evaluations as $ev): ?>
                        <option value="<?= $ev['id_evaluation'] ?>" <?= $id_eval == $ev['id_evaluation'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($ev['titre']) ?> — <?= htmlspecialchars($ev['nom_matiere'] ?? '') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-select">Charger</button>
            </div>
        </form>

        <?php if (!$id_eval || !$eval_sel): ?>
            <div class="no-eval-msg">
                <svg viewBox="0 0 24 24"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg>
                <p>Selectionnez une evaluation ci-dessus pour gerer sa grille de correction.</p>
                <a href="evaluations.php">Voir mes evaluations</a>
            </div>

        <?php else: ?>

            <div class="eval-banner">
                <div>
                    <h3><?= htmlspecialchars($eval_sel['titre']) ?></h3>
                    <p><?= htmlspecialchars($eval_sel['nom_matiere'] ?? '') ?></p>
                </div>
                <div class="eval-banner-right">
                    <div class="bareme"><?= $eval_sel['bareme'] ?> pts</div>
                    <small>Bareme total</small>
                </div>
            </div>

            <div class="two-col">

                <div class="card">
                    <div class="card-header">
                        <h4>Criteres de correction</h4>
                        <span class="card-count"><?= count($criteres) ?> critere(s)</span>
                    </div>

                    <?php if (empty($criteres)): ?>
                        <div class="empty-state">
                            <svg viewBox="0 0 24 24"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg>
                            <p>Aucun critere defini. Ajoutez vos criteres avec le formulaire.</p>
                        </div>
                    <?php else: ?>
                        <?php
                        $total_excellent = 0;
                        foreach ($criteres as $i => $c):
                            $total_excellent += $c['pts_excellent'];
                        ?>
                        <div class="critere-item">
                            <div class="critere-num"><?= $i + 1 ?></div>
                            <div class="critere-info">
                                <!-- CORRECTION : utilise $c['intitule'] au lieu de $c['nom_critere'] -->
                                <div class="nom"><?= htmlspecialchars($c['intitule']) ?></div>
                                <div class="niveaux-row">
                                    <span class="niveau-tag faible">Faible &nbsp;<span class="pts"><?= $c['pts_faible'] ?> pt</span></span>
                                    <span class="niveau-tag moyen">Moyen &nbsp;<span class="pts"><?= $c['pts_moyen'] ?> pt</span></span>
                                    <span class="niveau-tag bien">Bien &nbsp;<span class="pts"><?= $c['pts_bien'] ?> pt</span></span>
                                    <span class="niveau-tag excellent">Excellent &nbsp;<span class="pts"><?= $c['pts_excellent'] ?> pt</span></span>
                                </div>
                            </div>
                            <div class="critere-actions">
                                <form method="POST">
                                    <input type="hidden" name="action" value="supprimer_critere">
                                    <input type="hidden" name="id_critere" value="<?= $c['id_grille'] ?>">
                                    <input type="hidden" name="id_eval" value="<?= $id_eval ?>">
                                    <button type="submit" class="btn-icon danger" onclick="return confirm('Supprimer ce critere ?')">
                                        <svg viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                                    </button>
                                </form>
                            </div>
                        </div>
                        <?php endforeach; ?>

                        <div class="bareme-total">
                            <span>Total si tout Excellent</span>
                            <strong><?= $total_excellent ?> / <?= $eval_sel['bareme'] ?> pts</strong>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-card">
                    <div class="form-header">
                        <h4>Ajouter un critere</h4>
                        <p>Definissez les points par niveau de performance</p>
                    </div>
                    <div class="form-body">
                        <form method="POST">
                            <input type="hidden" name="action" value="ajout_critere">
                            <input type="hidden" name="id_eval" value="<?= $id_eval ?>">

                            <div class="form-group">
                                <label>Nom du critere <span class="required">*</span></label>
                                <input type="text" name="nom_critere" placeholder="Ex: Qualite de la redaction" required>
                            </div>

                            <div class="niveaux-form">
                                <div class="niveaux-form-title">Points par niveau de performance</div>
                                <div class="niveaux-form-grid">
                                    <div class="niveau-input-group faible">
                                        <label>Faible (min)</label>
                                        <input type="number" name="pts_faible" value="0" min="0" max="100">
                                    </div>
                                    <div class="niveau-input-group moyen">
                                        <label>Moyen</label>
                                        <input type="number" name="pts_moyen" value="1" min="0" max="100">
                                    </div>
                                    <div class="niveau-input-group bien">
                                        <label>Bien</label>
                                        <input type="number" name="pts_bien" value="2" min="0" max="100">
                                    </div>
                                    <div class="niveau-input-group excellent">
                                        <label>Excellent (max)</label>
                                        <input type="number" name="pts_excellent" value="3" min="0" max="100">
                                    </div>
                                </div>
                            </div>

                            <button type="submit" class="btn-submit">Ajouter le critere</button>
                        </form>
                    </div>
                </div>

            </div>
        <?php endif; ?>

    </div>
</div>

</body>
</html>