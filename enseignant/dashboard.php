<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'enseignant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$enseignant = $_SESSION['user'];

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM evaluation WHERE id_enseignant = ?");
    $stmt->execute([$enseignant['id']]);
    $nb_evaluations = $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM copie c
        JOIN evaluation e ON c.id_evaluation = e.id_evaluation
        WHERE e.id_enseignant = ? AND c.statut = 'soumise'
    ");
    $stmt->execute([$enseignant['id']]);
    $nb_copies = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM enseigne WHERE id_enseignant = ?");
    $stmt->execute([$enseignant['id']]);
    $nb_matieres = $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT e.*, m.nom_matiere,
               (SELECT COUNT(*) FROM copie c WHERE c.id_evaluation = e.id_evaluation) as nb_soumissions
        FROM evaluation e
        LEFT JOIN matiere m ON e.id_matiere = m.id_matiere
        WHERE e.id_enseignant = ?
        ORDER BY e.date_creation DESC
        LIMIT 5
    ");
    $stmt->execute([$enseignant['id']]);
    $dernieres_evaluations = $stmt->fetchAll();

} catch (Exception $ex) {
    $nb_evaluations = 0;
    $nb_copies = 0;
    $nb_matieres = 0;
    $dernieres_evaluations = [];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Dashboard Enseignant</title>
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

        /* ══ SIDEBAR ══ */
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

        .sidebar-section { padding: 20px 16px 8px; }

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

        .nav-item:hover { background: rgba(255,255,255,0.08); color: white; }
        .nav-item.active { background: var(--green-mid); color: white; font-weight: 500; }

        .nav-badge {
            margin-left: auto;
            background: #e74c3c;
            color: #fff;
            font-size: 0.65rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 20px;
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

        .sidebar-footer a:hover { background: rgba(255,255,255,0.08); color: white; }

        /* ══ MAIN ══ */
        .main { margin-left: var(--sidebar-w); flex: 1; display: flex; flex-direction: column; }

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

        .header-left p { font-size: 0.78rem; color: var(--gray-500); margin-top: 1px; }

        .header-right { display: flex; align-items: center; gap: 16px; }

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

        .user-info { text-align: right; }
        .user-info .name { font-size: 0.85rem; font-weight: 600; color: var(--gray-800); }
        .user-info .role { font-size: 0.72rem; color: var(--gray-500); }

        .content { padding: 32px; flex: 1; }

        /* Stats */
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

        .stat-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); }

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

        .stat-icon.green { background: var(--green-mid); }
        .stat-icon.dark  { background: var(--green-dark); }
        .stat-icon.main  { background: var(--green-main); }

        .stat-info .number {
            font-family: 'Syne', sans-serif;
            font-size: 1.8rem;
            font-weight: 800;
            color: var(--gray-800);
            line-height: 1;
        }

        .stat-info .label { font-size: 0.8rem; color: var(--gray-500); margin-top: 4px; }

        .section-title {
            font-family: 'Syne', sans-serif;
            font-size: 1rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 16px;
        }

        .two-col { display: grid; grid-template-columns: 1fr 300px; gap: 24px; }

        .card { background: var(--white); border-radius: 14px; box-shadow: var(--shadow); overflow: hidden; }

        .card-header {
            padding: 16px 24px;
            border-bottom: 1px solid var(--gray-200);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .card-header h4 {
            font-family: 'Syne', sans-serif;
            font-size: 0.95rem;
            font-weight: 700;
        }

        .btn-sm {
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 0.78rem;
            font-weight: 600;
            text-decoration: none;
            background: var(--green-pale);
            color: var(--green-dark);
            border: none;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-sm:hover { background: var(--green-light); color: white; }

        table { width: 100%; border-collapse: collapse; }

        thead th {
            background: var(--gray-50);
            padding: 10px 20px;
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--gray-500);
            text-align: left;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tbody td {
            padding: 13px 20px;
            font-size: 0.85rem;
            border-top: 1px solid var(--gray-200);
        }

        tbody tr:hover { background: var(--gray-50); }

        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 600;
        }

        .badge-publie    { background: var(--green-pale); color: var(--green-dark); }
        .badge-brouillon { background: var(--gray-100); color: var(--gray-500); }
        .badge-ferme     { background: #fdecea; color: #c0392b; }

        .empty-state { padding: 50px; text-align: center; color: var(--gray-500); }
        .empty-state svg {
            width: 40px; height: 40px;
            stroke: var(--gray-300); fill: none;
            stroke-width: 1.5; stroke-linecap: round; stroke-linejoin: round;
            margin-bottom: 12px; display: block; margin-inline: auto;
        }
        .empty-state p { font-size: 0.85rem; }

        /* Actions rapides */
        .shortcuts-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }

        .shortcut-card {
            background: var(--white);
            border-radius: 14px;
            padding: 16px;
            box-shadow: var(--shadow);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.2s;
            border: 1.5px solid transparent;
            color: var(--gray-800);
        }

        .shortcut-card:hover {
            border-color: var(--green-light);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .shortcut-icon {
            width: 38px; height: 38px;
            background: var(--green-pale);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }

        .shortcut-icon svg {
            width: 17px; height: 17px;
            stroke: var(--green-dark); fill: none;
            stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round;
        }

        .shortcut-info .title { font-size: 0.8rem; font-weight: 600; }
        .shortcut-info .desc  { font-size: 0.7rem; color: var(--gray-500); margin-top: 2px; }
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

        <a href="evaluations.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><line x1="9" y1="12" x2="15" y2="12"/><line x1="9" y1="16" x2="13" y2="16"/></svg>
            Mes evaluations
        </a>

        <a href="copies.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            Copies a corriger
            <?php if ($nb_copies > 0): ?>
                <span class="nav-badge"><?= $nb_copies ?></span>
            <?php endif; ?>
        </a>

        <a href="grille.php" class="nav-item">
            <svg viewBox="0 0 24 24"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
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

<!-- MAIN -->
<div class="main">

    <header class="header">
        <div class="header-left">
            <h1>Tableau de bord</h1>
            <p>Bienvenue sur votre espace enseignant</p>
        </div>
        <div class="header-right">
            <div class="user-info">
                <div class="name"><?= htmlspecialchars($enseignant['prenom'] . ' ' . $enseignant['nom']) ?></div>
                <div class="role">Enseignant</div>
            </div>
            <div class="avatar">
                <?= strtoupper(substr($enseignant['prenom'], 0, 1) . substr($enseignant['nom'], 0, 1)) ?>
            </div>
        </div>
    </header>

    <div class="content">

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon green">
                    <svg viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_evaluations ?></div>
                    <div class="label">Mes evaluations</div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon dark">
                    <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_copies ?></div>
                    <div class="label">Copies a corriger</div>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon main">
                    <svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_matieres ?></div>
                    <div class="label">Matieres enseignees</div>
                </div>
            </div>
        </div>

        <div class="two-col">

            <div>
                <div class="section-title">Dernieres evaluations</div>
                <div class="card">
                    <div class="card-header">
                        <h4>Evaluations recentes</h4>
                        <a href="evaluations.php" class="btn-sm">Voir tout</a>
                    </div>
                    <?php if (empty($dernieres_evaluations)): ?>
                        <div class="empty-state">
                            <svg viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
                            <p>Aucune evaluation creee pour l'instant.</p>
                        </div>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Titre</th>
                                    <th>Matiere</th>
                                    <th>Copies</th>
                                    <th>Statut</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dernieres_evaluations as $ev): ?>
                                <tr>
                                    <td><?= htmlspecialchars($ev['titre']) ?></td>
                                    <td><?= htmlspecialchars($ev['nom_matiere'] ?? '—') ?></td>
                                    <td><?= $ev['nb_soumissions'] ?></td>
                                    <td>
                                        <?php
                                        $statut = $ev['statut'] ?? 'brouillon';
                                        $classe = match($statut) { 'publie' => 'badge-publie', 'ferme' => 'badge-ferme', default => 'badge-brouillon' };
                                        $label  = match($statut) { 'publie' => 'Publie', 'ferme' => 'Ferme', default => 'Brouillon' };
                                        ?>
                                        <span class="badge <?= $classe ?>"><?= $label ?></span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <div class="section-title">Actions rapides</div>
                <div class="shortcuts-grid">
                    <a href="evaluations.php?action=new" class="shortcut-card">
                        <div class="shortcut-icon">
                            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                        </div>
                        <div class="shortcut-info">
                            <div class="title">Nouvelle evaluation</div>
                            <div class="desc">Creer une epreuve</div>
                        </div>
                    </a>

                    <a href="copies.php" class="shortcut-card">
                        <div class="shortcut-icon">
                            <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        </div>
                        <div class="shortcut-info">
                            <div class="title">Voir les copies</div>
                            <div class="desc"><?= $nb_copies ?> en attente</div>
                        </div>
                    </a>

                    <a href="grille.php" class="shortcut-card">
                        <div class="shortcut-icon">
                            <svg viewBox="0 0 24 24"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/></svg>
                        </div>
                        <div class="shortcut-info">
                            <div class="title">Grilles</div>
                            <div class="desc">Gerer les criteres</div>
                        </div>
                    </a>

                    <a href="correction.php" class="shortcut-card">
                        <div class="shortcut-icon">
                            <svg viewBox="0 0 24 24"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                        </div>
                        <div class="shortcut-info">
                            <div class="title">Corriger</div>
                            <div class="desc">Remplir les grilles</div>
                        </div>
                    </a>
                </div>
            </div>

        </div>
    </div>
</div>

</body>
</html>