<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'enseignant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$prof = $_SESSION['user'];
$id_prof = $prof['id'];

// Matières assignées à ce prof avec filière ET niveau
$stmt = $pdo->prepare("
    SELECT m.*, f.nom_filiere, n.nom_niveau
    FROM enseigne en
    JOIN matiere m ON en.id_matiere = m.id_matiere
    JOIN filiere f ON m.id_filiere = f.id_filiere
    JOIN niveau n ON m.id_niveau = n.id_niveau
    WHERE en.id_enseignant = ?
    ORDER BY f.nom_filiere, n.nom_niveau, m.nom_matiere
");
$stmt->execute([$id_prof]);
$matieres = $stmt->fetchAll();

// Nombre d'évaluations créées par ce prof
$stmt = $pdo->prepare("SELECT COUNT(*) FROM evaluation WHERE id_enseignant = ?");
$stmt->execute([$id_prof]);
$nb_evaluations = $stmt->fetchColumn();

// Nombre de copies à corriger
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM copie c
    JOIN evaluation e ON c.id_evaluation = e.id_evaluation
    WHERE e.id_enseignant = ? AND c.statut = 'soumise'
");
$stmt->execute([$id_prof]);
$nb_copies = $stmt->fetchColumn();

$nb_matieres = count($matieres);

// Dernières évaluations
$stmt = $pdo->prepare("
    SELECT ev.*, m.nom_matiere, f.nom_filiere, n.nom_niveau,
           COUNT(c.id_copie) as nb_copies
    FROM evaluation ev
    JOIN matiere m ON ev.id_matiere = m.id_matiere
    JOIN filiere f ON m.id_filiere = f.id_filiere
    JOIN niveau n ON m.id_niveau = n.id_niveau
    LEFT JOIN copie c ON c.id_evaluation = ev.id_evaluation
    WHERE ev.id_enseignant = ?
    GROUP BY ev.id_evaluation
    ORDER BY ev.id_evaluation DESC
    LIMIT 5
");
$stmt->execute([$id_prof]);
$dernieres_evals = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Dashboard Enseignant</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        :root{--green-dark:#1a3c2e;--green-main:#2d6a4f;--green-mid:#40916c;--green-light:#74c69d;--green-pale:#d8f3dc;--white:#ffffff;--gray-50:#f8fafb;--gray-100:#f0f2f4;--gray-200:#e4e9ec;--gray-500:#7a8a94;--gray-800:#1e2a32;--radius:10px;--shadow:0 2px 10px rgba(0,0,0,0.07);--sidebar-w:240px;}
        *{margin:0;padding:0;box-sizing:border-box;}
        body{font-family:'DM Sans',sans-serif;background:var(--gray-50);color:var(--gray-800);display:flex;min-height:100vh;}
        .sidebar{width:var(--sidebar-w);background:var(--green-dark);min-height:100vh;display:flex;flex-direction:column;position:fixed;top:0;left:0;z-index:100;}
        .sidebar-brand{display:flex;align-items:center;gap:10px;padding:28px 24px 24px;border-bottom:1px solid rgba(255,255,255,0.08);}
        .sidebar-brand .logo{width:36px;height:36px;background:var(--green-mid);border-radius:8px;display:flex;align-items:center;justify-content:center;}
        .sidebar-brand .logo svg{width:18px;height:18px;stroke:white;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;}
        .sidebar-brand span{font-family:'Syne',sans-serif;font-size:1.2rem;font-weight:800;color:white;letter-spacing:2px;}
        .sidebar-section{padding:20px 16px 8px;}
        .sidebar-section-title{font-size:0.65rem;font-weight:600;color:rgba(255,255,255,0.3);letter-spacing:1.5px;text-transform:uppercase;padding:0 8px;margin-bottom:6px;}
        .nav-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:var(--radius);color:rgba(255,255,255,0.6);text-decoration:none;font-size:0.85rem;transition:all 0.2s;margin-bottom:2px;}
        .nav-item svg{width:16px;height:16px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex-shrink:0;}
        .nav-item:hover{background:rgba(255,255,255,0.08);color:white;}
        .nav-item.active{background:var(--green-mid);color:white;font-weight:500;}
        .nav-item .notif{background:#ef4444;color:white;font-size:0.65rem;font-weight:700;padding:1px 6px;border-radius:10px;margin-left:auto;}
        .sidebar-footer{margin-top:auto;padding:16px;border-top:1px solid rgba(255,255,255,0.08);}
        .sidebar-footer a{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:var(--radius);color:rgba(255,255,255,0.5);text-decoration:none;font-size:0.85rem;transition:all 0.2s;}
        .sidebar-footer a svg{width:16px;height:16px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;}
        .sidebar-footer a:hover{background:rgba(255,255,255,0.08);color:white;}
        .prof-info{padding:16px 20px;border-bottom:1px solid rgba(255,255,255,0.08);display:flex;align-items:center;gap:10px;}
        .prof-avatar{width:38px;height:38px;background:var(--green-mid);border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-size:0.85rem;font-weight:700;color:white;flex-shrink:0;}
        .prof-name{font-size:0.82rem;font-weight:600;color:white;}
        .prof-role{font-size:0.7rem;color:rgba(255,255,255,0.4);}
        .main{margin-left:var(--sidebar-w);flex:1;display:flex;flex-direction:column;}
        .header{background:var(--white);border-bottom:1px solid var(--gray-200);padding:0 32px;height:64px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:50;}
        .header-left h1{font-family:'Syne',sans-serif;font-size:1.2rem;font-weight:700;}
        .header-left p{font-size:0.78rem;color:var(--gray-500);margin-top:1px;}
        .header-right{display:flex;align-items:center;gap:16px;}
        .avatar{width:36px;height:36px;background:var(--green-pale);border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-size:0.85rem;font-weight:700;color:var(--green-dark);}
        .admin-info .name{font-size:0.85rem;font-weight:600;}
        .admin-info .role{font-size:0.72rem;color:var(--gray-500);}
        .content{padding:32px;}
        .stats-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px;margin-bottom:32px;}
        .stat-card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);padding:22px 24px;display:flex;align-items:center;gap:16px;}
        .stat-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .stat-icon.green{background:var(--green-pale);}
        .stat-icon.orange{background:#fff7ed;}
        .stat-icon.blue{background:#eff6ff;}
        .stat-icon svg{width:22px;height:22px;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;}
        .stat-icon.green svg{stroke:var(--green-dark);}
        .stat-icon.orange svg{stroke:#ea580c;}
        .stat-icon.blue svg{stroke:#1d4ed8;}
        .stat-label{font-size:0.78rem;color:var(--gray-500);}
        .stat-value{font-family:'Syne',sans-serif;font-size:1.8rem;font-weight:800;line-height:1.1;}
        .stat-value.green{color:var(--green-dark);}
        .stat-value.orange{color:#ea580c;}
        .stat-value.blue{color:#1d4ed8;}
        .page-grid{display:grid;grid-template-columns:1fr 300px;gap:24px;align-items:start;}
        .card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);overflow:hidden;}
        .card-header{padding:20px 24px;border-bottom:1px solid var(--gray-100);display:flex;align-items:center;justify-content:space-between;}
        .card-header h2{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;}
        .btn-primary{display:inline-flex;align-items:center;gap:7px;padding:8px 16px;background:var(--green-dark);color:white;border-radius:8px;font-size:0.82rem;font-weight:600;text-decoration:none;transition:background 0.2s;}
        .btn-primary:hover{background:var(--green-main);}
        .btn-primary svg{width:14px;height:14px;stroke:white;fill:none;stroke-width:2;}
        table{width:100%;border-collapse:collapse;}
        thead th{padding:11px 20px;text-align:left;font-size:0.72rem;font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:0.8px;background:var(--gray-50);border-bottom:1px solid var(--gray-100);}
        tbody td{padding:13px 20px;font-size:0.85rem;border-bottom:1px solid var(--gray-100);}
        tbody tr:last-child td{border-bottom:none;}
        tbody tr:hover{background:var(--gray-50);}
        .empty{text-align:center;padding:36px;color:var(--gray-500);font-size:0.85rem;}
        .badge{padding:3px 10px;border-radius:20px;font-size:0.72rem;font-weight:600;}
        .badge-green{background:var(--green-pale);color:var(--green-dark);}
        .badge-orange{background:#fff7ed;color:#ea580c;}
        .badge-blue{background:#eff6ff;color:#1d4ed8;}
        .badge-gray{background:var(--gray-100);color:var(--gray-500);}
        .matiere-item{padding:14px 20px;border-bottom:1px solid var(--gray-100);display:flex;align-items:center;gap:12px;}
        .matiere-item:last-child{border-bottom:none;}
        .matiere-dot{width:8px;height:8px;border-radius:50%;background:var(--green-mid);flex-shrink:0;}
        .matiere-name{font-size:0.85rem;font-weight:500;}
        .matiere-filiere{font-size:0.72rem;color:var(--gray-500);margin-top:1px;}
        .actions{display:flex;gap:8px;}
        .btn-sm{padding:5px 11px;border-radius:6px;font-size:0.75rem;font-weight:500;text-decoration:none;transition:all 0.2s;}
        .btn-sm-green{background:var(--green-pale);color:var(--green-dark);}
        .btn-sm-green:hover{background:var(--green-light);}
        .btn-sm-orange{background:#fff7ed;color:#ea580c;}
        .btn-sm-orange:hover{background:#fed7aa;}
    </style>
</head>
<body>
<aside class="sidebar">
    <div class="sidebar-brand">
        <div class="logo"><svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg></div>
        <span>PEEL</span>
    </div>
    <div class="prof-info">
        <div class="prof-avatar"><?= strtoupper(substr($prof['prenom'],0,1).substr($prof['nom'],0,1)) ?></div>
        <div>
            <div class="prof-name"><?= htmlspecialchars($prof['prenom'].' '.$prof['nom']) ?></div>
            <div class="prof-role">Enseignant</div>
        </div>
    </div>
    <div class="sidebar-section">
        <div class="sidebar-section-title">Menu</div>
        <a href="dashboard.php" class="nav-item active">
            <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            Tableau de bord
        </a>
        <a href="evaluations.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            Mes evaluations
        </a>
        <a href="copies.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M13 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V9z"/><polyline points="13 2 13 9 20 9"/></svg>
            Copies rendues
            <?php if ($nb_copies > 0): ?>
            <span class="notif"><?= $nb_copies ?></span>
            <?php endif; ?>
        </a>
    </div>
    <div class="sidebar-footer">
        <a href="../connection/logout.php"><svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>Deconnexion</a>
    </div>
</aside>

<div class="main">
    <header class="header">
        <div class="header-left">
            <h1>Tableau de bord</h1>
            <p>Bienvenue, <?= htmlspecialchars($prof['prenom']) ?> — voici votre espace enseignant</p>
        </div>
        <div class="header-right">
            <div class="admin-info" style="text-align:right">
                <div class="name"><?= htmlspecialchars($prof['prenom'].' '.$prof['nom']) ?></div>
                <div class="role">Enseignant</div>
            </div>
            <div class="avatar"><?= strtoupper(substr($prof['prenom'],0,1).substr($prof['nom'],0,1)) ?></div>
        </div>
    </header>

    <div class="content">

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon green">
                    <svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>
                </div>
                <div>
                    <div class="stat-label">Mes matieres</div>
                    <div class="stat-value green"><?= $nb_matieres ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon blue">
                    <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                </div>
                <div>
                    <div class="stat-label">Evaluations creees</div>
                    <div class="stat-value blue"><?= $nb_evaluations ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon orange">
                    <svg viewBox="0 0 24 24"><path d="M13 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V9z"/><polyline points="13 2 13 9 20 9"/></svg>
                </div>
                <div>
                    <div class="stat-label">Copies a corriger</div>
                    <div class="stat-value orange"><?= $nb_copies ?></div>
                </div>
            </div>
        </div>

        <div class="page-grid">
            <div class="card">
                <div class="card-header">
                    <h2>Dernieres evaluations</h2>
                    <a href="evaluations.php" class="btn-primary">
                        <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Nouvelle evaluation
                    </a>
                </div>
                <?php if (empty($dernieres_evals)): ?>
                <div class="empty">Aucune evaluation pour l'instant.</div>
                <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Titre</th>
                            <th>Matiere</th>
                            <th>Copies</th>
                            <th>Statut</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dernieres_evals as $ev): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($ev['titre']) ?></strong></td>
                            <td>
                                <?= htmlspecialchars($ev['nom_matiere']) ?><br>
                                <span style="font-size:0.72rem;color:var(--gray-500)">
                                    <?= htmlspecialchars($ev['nom_filiere']) ?> — <?= htmlspecialchars($ev['nom_niveau']) ?>
                                </span>
                            </td>
                            <td><span class="badge badge-blue"><?= $ev['nb_copies'] ?> copie(s)</span></td>
                            <td>
                                <?php if (($ev['statut'] ?? '') === 'publiee'): ?>
                                    <span class="badge badge-green">Publiee</span>
                                <?php else: ?>
                                    <span class="badge badge-gray">Brouillon</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="copies.php?id=<?= $ev['id_evaluation'] ?>" class="btn-sm btn-sm-green">Copies</a>
                                    <a href="grille.php?id=<?= $ev['id_evaluation'] ?>" class="btn-sm btn-sm-orange">Grille</a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Mes matieres</h2>
                </div>
                <?php if (empty($matieres)): ?>
                <div class="empty">Aucune matiere assignee.<br>Contactez l'administrateur.</div>
                <?php else: ?>
                    <?php foreach ($matieres as $m): ?>
                    <div class="matiere-item">
                        <div class="matiere-dot"></div>
                        <div>
                            <div class="matiere-name"><?= htmlspecialchars($m['nom_matiere']) ?></div>
                            <div class="matiere-filiere">
                                <?= htmlspecialchars($m['nom_filiere']) ?> — <?= htmlspecialchars($m['nom_niveau']) ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>