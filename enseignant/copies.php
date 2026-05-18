<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'enseignant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$enseignant = $_SESSION['user'];

// Badge sidebar
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM copie c
    JOIN evaluation e ON c.id_evaluation = e.id_evaluation
    WHERE e.id_enseignant = ? AND c.statut = 'soumise'
");
$stmt->execute([$enseignant['id']]);
$nb_copies_attente = $stmt->fetchColumn();

// Filtre par évaluation
$filtre_eval = $_GET['id_eval'] ?? '';

// Toutes les évaluations du prof
$stmt = $pdo->prepare("
    SELECT ev.*, m.nom_matiere
    FROM evaluation ev
    LEFT JOIN matiere m ON ev.id_matiere = m.id_matiere
    WHERE ev.id_enseignant = ?
    ORDER BY ev.id_evaluation DESC
");
$stmt->execute([$enseignant['id']]);
$evaluations = $stmt->fetchAll();

// Copies reçues
try {
    $sql = "
        SELECT c.*,
               et.nom AS etudiant_nom, et.prenom AS etudiant_prenom,
               et.matricule, et.email AS etudiant_email,
               ev.titre AS eval_titre, ev.bareme,
               m.nom_matiere,
               n.note_finale
        FROM copie c
        JOIN etudiant et ON c.id_etudiant = et.id_etudiant
        JOIN evaluation ev ON c.id_evaluation = ev.id_evaluation
        LEFT JOIN matiere m ON ev.id_matiere = m.id_matiere
        LEFT JOIN note n ON (n.id_etudiant = c.id_etudiant AND n.id_evaluation = c.id_evaluation)
        WHERE ev.id_enseignant = ?
    ";
    $params = [$enseignant['id']];

    if ($filtre_eval) {
        $sql .= " AND c.id_evaluation = ?";
        $params[] = $filtre_eval;
    }

    $sql .= " ORDER BY c.date_soumission DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $copies = $stmt->fetchAll();
} catch (Exception $e) {
    $copies = [];
}

// Stats
$nb_soumises  = count(array_filter($copies, fn($c) => $c['statut'] === 'soumise'));
$nb_corrigees = count(array_filter($copies, fn($c) => $c['statut'] === 'corrigee'));
$nb_total     = count($copies);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Copies recues</title>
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
        body { font-family: 'DM Sans', sans-serif; background: var(--gray-50); color: var(--gray-800); display: flex; min-height: 100vh; }

        /* SIDEBAR */
        .sidebar { width: var(--sidebar-w); background: var(--green-dark); min-height: 100vh; display: flex; flex-direction: column; position: fixed; top: 0; left: 0; z-index: 100; }
        .sidebar-brand { display: flex; align-items: center; gap: 10px; padding: 28px 24px 24px; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .sidebar-brand .logo { width: 36px; height: 36px; background: var(--green-mid); border-radius: 8px; display: flex; align-items: center; justify-content: center; }
        .sidebar-brand .logo svg { width: 18px; height: 18px; stroke: white; fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .sidebar-brand span { font-family: 'Syne', sans-serif; font-size: 1.2rem; font-weight: 800; color: white; letter-spacing: 2px; }
        .sidebar-section { padding: 20px 16px 8px; }
        .sidebar-section-title { font-size: 0.65rem; font-weight: 600; color: rgba(255,255,255,0.3); letter-spacing: 1.5px; text-transform: uppercase; padding: 0 8px; margin-bottom: 6px; }
        .nav-item { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: var(--radius); color: rgba(255,255,255,0.6); text-decoration: none; font-size: 0.85rem; font-weight: 400; transition: all 0.2s; margin-bottom: 2px; }
        .nav-item svg { width: 16px; height: 16px; stroke: currentColor; fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; flex-shrink: 0; }
        .nav-item:hover { background: rgba(255,255,255,0.08); color: white; }
        .nav-item.active { background: var(--green-mid); color: white; font-weight: 500; }
        .nav-badge { margin-left: auto; background: #e74c3c; color: white; font-size: 0.65rem; font-weight: 700; padding: 2px 7px; border-radius: 20px; }
        .sidebar-footer { margin-top: auto; padding: 16px; border-top: 1px solid rgba(255,255,255,0.08); }
        .sidebar-footer a { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: var(--radius); color: rgba(255,255,255,0.5); text-decoration: none; font-size: 0.85rem; transition: all 0.2s; }
        .sidebar-footer a svg { width: 16px; height: 16px; stroke: currentColor; fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .sidebar-footer a:hover { background: rgba(255,255,255,0.08); color: white; }

        /* MAIN */
        .main { margin-left: var(--sidebar-w); flex: 1; display: flex; flex-direction: column; }
        .header { background: var(--white); border-bottom: 1px solid var(--gray-200); padding: 0 32px; height: 64px; display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 50; }
        .header-left h1 { font-family: 'Syne', sans-serif; font-size: 1.2rem; font-weight: 700; color: var(--gray-800); }
        .header-left p { font-size: 0.78rem; color: var(--gray-500); margin-top: 1px; }
        .header-right { display: flex; align-items: center; gap: 16px; }
        .avatar { width: 36px; height: 36px; background: var(--green-pale); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-family: 'Syne', sans-serif; font-size: 0.85rem; font-weight: 700; color: var(--green-dark); }
        .admin-info { text-align: right; }
        .admin-info .name { font-size: 0.85rem; font-weight: 600; color: var(--gray-800); }
        .admin-info .role { font-size: 0.72rem; color: var(--gray-500); }

        .content { padding: 32px; flex: 1; }

        /* STATS */
        .stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 24px; }
        .stat-card { background: var(--white); border-radius: 14px; padding: 20px 24px; box-shadow: var(--shadow); display: flex; align-items: center; gap: 16px; }
        .stat-icon { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .stat-icon svg { width: 20px; height: 20px; stroke: white; fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .stat-icon.total    { background: var(--green-mid); }
        .stat-icon.attente  { background: #e67e22; }
        .stat-icon.corrigee { background: #2980b9; }
        .stat-info .number { font-family: 'Syne', sans-serif; font-size: 1.6rem; font-weight: 800; color: var(--gray-800); line-height: 1; }
        .stat-info .label  { font-size: 0.78rem; color: var(--gray-500); margin-top: 3px; }

        /* TOOLBAR */
        .toolbar { display: flex; align-items: center; gap: 12px; margin-bottom: 20px; flex-wrap: wrap; }
        .search-box { display: flex; align-items: center; gap: 8px; background: var(--white); border: 1px solid var(--gray-200); border-radius: var(--radius); padding: 8px 14px; flex: 1; min-width: 200px; max-width: 300px; box-shadow: var(--shadow); }
        .search-box svg { width: 15px; height: 15px; stroke: var(--gray-300); fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; flex-shrink: 0; }
        .search-box input { border: none; outline: none; font-size: 0.85rem; color: var(--gray-800); background: transparent; width: 100%; font-family: 'DM Sans', sans-serif; }
        .search-box input::placeholder { color: var(--gray-300); }

        .filter-form { display: flex; align-items: center; gap: 8px; }
        .filter-select { padding: 8px 12px; border: 1px solid var(--gray-200); border-radius: var(--radius); font-size: 0.85rem; color: var(--gray-800); background: var(--white); outline: none; font-family: 'DM Sans', sans-serif; box-shadow: var(--shadow); cursor: pointer; }
        .filter-select:focus { border-color: var(--green-mid); }
        .btn-filter { padding: 8px 16px; background: var(--green-mid); color: white; border: none; border-radius: var(--radius); font-size: 0.85rem; font-weight: 500; cursor: pointer; font-family: 'DM Sans', sans-serif; transition: background 0.2s; }
        .btn-filter:hover { background: var(--green-main); }

        /* TABLE */
        .table-card { background: var(--white); border-radius: 14px; box-shadow: var(--shadow); overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        thead th { padding: 13px 16px; text-align: left; font-size: 0.72rem; font-weight: 600; letter-spacing: 1px; text-transform: uppercase; color: var(--gray-500); background: var(--gray-50); border-bottom: 1px solid var(--gray-200); }
        tbody tr { border-bottom: 1px solid var(--gray-100); transition: background 0.15s; }
        tbody tr:last-child { border-bottom: none; }
        tbody tr:hover { background: var(--gray-50); }
        td { padding: 14px 16px; font-size: 0.85rem; vertical-align: middle; }

        .etudiant-cell { display: flex; align-items: center; gap: 10px; }
        .etudiant-avatar { width: 32px; height: 32px; background: var(--green-pale); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-family: 'Syne', sans-serif; font-size: 0.75rem; font-weight: 700; color: var(--green-dark); flex-shrink: 0; }
        .etudiant-name { font-weight: 500; color: var(--gray-800); font-size: 0.85rem; }
        .etudiant-matricule { font-size: 0.75rem; color: var(--gray-500); }

        .eval-name { font-weight: 500; color: var(--gray-800); }
        .matiere-name { font-size: 0.75rem; color: var(--gray-500); }

        .badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 0.72rem; font-weight: 600; }
        .badge-soumise  { background: #fef3e2; color: #e67e22; }
        .badge-corrigee { background: var(--green-pale); color: var(--green-main); }

        .note-cell { font-family: 'Syne', sans-serif; font-weight: 700; color: var(--green-main); }
        .note-cell.pending { color: var(--gray-300); font-weight: 400; font-family: 'DM Sans', sans-serif; font-size: 0.8rem; }

        .date-cell { font-size: 0.8rem; color: var(--gray-500); }

        .actions { display: flex; gap: 6px; align-items: center; }
        .btn-sm { display: inline-flex; align-items: center; gap: 4px; padding: 5px 10px; border-radius: 6px; font-size: 0.75rem; font-weight: 500; border: none; cursor: pointer; transition: all 0.2s; font-family: 'DM Sans', sans-serif; text-decoration: none; }
        .btn-sm svg { width: 12px; height: 12px; stroke: currentColor; fill: none; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
        .btn-voir     { background: #e8f4fd; color: #1a6fa8; }
        .btn-voir:hover { background: #1a6fa8; color: white; }
        .btn-corriger { background: var(--green-pale); color: var(--green-main); }
        .btn-corriger:hover { background: var(--green-mid); color: white; }

        .empty-row td { text-align: center; padding: 60px; color: var(--gray-300); font-size: 0.9rem; }
        .empty-row svg { width: 40px; height: 40px; stroke: var(--gray-200); fill: none; stroke-width: 1.5; stroke-linecap: round; stroke-linejoin: round; margin: 0 auto 12px; display: block; }

        /* FILE ICON */
        .file-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 6px; font-size: 0.72rem; font-weight: 600; background: var(--gray-100); color: var(--gray-500); }
        .file-badge.pdf  { background: #fdecea; color: #c0392b; }
        .file-badge.word { background: #e8f0fe; color: #2980b9; }
        .file-badge.img  { background: #fef3e2; color: #e67e22; }
    </style>
</head>
<body>

<aside class="sidebar">
    <div class="sidebar-brand">
        <div class="logo">
            <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
        </div>
        <span>PEEL</span>
    </div>
    <div class="sidebar-section">
        <div class="sidebar-section-title">Menu</div>
        <a href="dashboard.php" class="nav-item">
            <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            Tableau de bord
        </a>
        <a href="evaluations.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            Mes evaluations
        </a>
        <a href="copies.php" class="nav-item active">
            <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            Copies recues
            <?php if ($nb_copies_attente > 0): ?>
                <span class="nav-badge"><?= $nb_copies_attente ?></span>
            <?php endif; ?>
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
            <h1>Copies recues</h1>
            <p>Consultez et corrigez les copies soumises par les etudiants</p>
        </div>
        <div class="header-right">
            <div class="admin-info">
                <div class="name"><?= htmlspecialchars(($enseignant['prenom'] ?? '') . ' ' . ($enseignant['nom'] ?? '')) ?></div>
                <div class="role">Enseignant</div>
            </div>
            <div class="avatar"><?= strtoupper(substr($enseignant['prenom'] ?? 'E', 0, 1) . substr($enseignant['nom'] ?? '', 0, 1)) ?></div>
        </div>
    </header>

    <div class="content">

        <!-- STATS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon total">
                    <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_total ?></div>
                    <div class="label">Copies totales</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon attente">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_soumises ?></div>
                    <div class="label">En attente de correction</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon corrigee">
                    <svg viewBox="0 0 24 24"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                </div>
                <div class="stat-info">
                    <div class="number"><?= $nb_corrigees ?></div>
                    <div class="label">Corrigees</div>
                </div>
            </div>
        </div>

        <!-- TOOLBAR -->
        <div class="toolbar">
            <div class="search-box">
                <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                <input type="text" id="searchInput" placeholder="Rechercher un etudiant..." oninput="filtrer()">
            </div>
            <form method="GET" class="filter-form">
                <select name="id_eval" class="filter-select">
                    <option value="">Toutes les evaluations</option>
                    <?php foreach ($evaluations as $ev): ?>
                    <option value="<?= $ev['id_evaluation'] ?>" <?= $filtre_eval == $ev['id_evaluation'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($ev['titre']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-filter">Filtrer</button>
            </form>
        </div>

        <!-- TABLE -->
        <div class="table-card">
            <table>
                <thead>
                    <tr>
                        <th>Etudiant</th>
                        <th>Evaluation</th>
                        <th>Fichier</th>
                        <th>Date soumission</th>
                        <th>Note</th>
                        <th>Statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="tbody">
                    <?php if (empty($copies)): ?>
                    <tr class="empty-row">
                        <td colspan="7">
                            <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                            Aucune copie recue pour l'instant.
                        </td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($copies as $copie): ?>
                    <?php
                        $initiales = strtoupper(substr($copie['etudiant_prenom'] ?? 'E', 0, 1) . substr($copie['etudiant_nom'] ?? '', 0, 1));
                        $nom_complet = htmlspecialchars(($copie['etudiant_prenom'] ?? '') . ' ' . ($copie['etudiant_nom'] ?? ''));
                        // Détecter le type de fichier
                        $fichier = $copie['fichier_copie'] ?? $copie['contenu_reponse'] ?? '';
                        $ext = strtolower(pathinfo($fichier, PATHINFO_EXTENSION));
                        $file_class = match(true) {
                            in_array($ext, ['pdf']) => 'pdf',
                            in_array($ext, ['doc', 'docx']) => 'word',
                            in_array($ext, ['jpg', 'jpeg', 'png', 'gif']) => 'img',
                            default => ''
                        };
                        $file_label = match(true) {
                            in_array($ext, ['pdf']) => 'PDF',
                            in_array($ext, ['doc', 'docx']) => 'Word',
                            in_array($ext, ['jpg', 'jpeg', 'png', 'gif']) => 'Image',
                            $fichier !== '' => 'Texte',
                            default => '—'
                        };
                    ?>
                    <tr data-search="<?= strtolower($nom_complet . ' ' . htmlspecialchars($copie['matricule'] ?? '')) ?>">
                        <td>
                            <div class="etudiant-cell">
                                <div class="etudiant-avatar"><?= $initiales ?></div>
                                <div>
                                    <div class="etudiant-name"><?= $nom_complet ?></div>
                                    <div class="etudiant-matricule"><?= htmlspecialchars($copie['matricule'] ?? '—') ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="eval-name"><?= htmlspecialchars($copie['eval_titre']) ?></div>
                            <div class="matiere-name"><?= htmlspecialchars($copie['nom_matiere'] ?? '—') ?></div>
                        </td>
                        <td>
                            <?php if ($fichier): ?>
                                <span class="file-badge <?= $file_class ?>"><?= $file_label ?></span>
                            <?php else: ?>
                                <span style="color:var(--gray-300);font-size:0.8rem">Aucun</span>
                            <?php endif; ?>
                        </td>
                        <td class="date-cell">
                            <?= $copie['date_soumission'] ? date('d/m/Y H:i', strtotime($copie['date_soumission'])) : '—' ?>
                        </td>
                        <td>
                            <?php if ($copie['note_finale'] !== null): ?>
                                <span class="note-cell"><?= $copie['note_finale'] ?> / <?= $copie['bareme'] ?></span>
                            <?php else: ?>
                                <span class="note-cell pending">Non note</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?= $copie['statut'] === 'corrigee' ? 'badge-corrigee' : 'badge-soumise' ?>">
                                <?= $copie['statut'] === 'corrigee' ? 'Corrigee' : 'A corriger' ?>
                            </span>
                        </td>
                        <td>
                            <div class="actions">
                                <?php if ($fichier): ?>
                                <a href="../assets/uploads/<?= htmlspecialchars($fichier) ?>"
                                   target="_blank" class="btn-sm btn-voir">
                                    <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    Voir
                                </a>
                                <?php endif; ?>
                                <a href="correction.php?id_copie=<?= $copie['id_copie'] ?>" class="btn-sm btn-corriger">
                                    <svg viewBox="0 0 24 24"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                                    <?= $copie['statut'] === 'corrigee' ? 'Voir correction' : 'Corriger' ?>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function filtrer() {
    const q = document.getElementById('searchInput').value.toLowerCase();
    document.querySelectorAll('#tbody tr[data-search]').forEach(r => {
        r.style.display = r.dataset.search.includes(q) ? '' : 'none';
    });
}
</script>
</body>
</html>