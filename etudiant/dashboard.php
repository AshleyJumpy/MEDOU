<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'etudiant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$etu    = $_SESSION['user'];
$id_etu = $etu['id'];

// Infos complètes étudiant
$stmt = $pdo->prepare("
    SELECT e.*, f.nom_filiere, n.nom_niveau
    FROM etudiant e
    JOIN filiere f ON e.id_filiere = f.id_filiere
    JOIN niveau  n ON e.id_niveau  = n.id_niveau
    WHERE e.id_etudiant = ?
");
$stmt->execute([$id_etu]);
$etudiant = $stmt->fetch();

$id_filiere = $etudiant['id_filiere'];

// Stats
$nb_epreuves = $pdo->prepare("
    SELECT COUNT(*) FROM evaluation ev
    JOIN matiere m ON ev.id_matiere = m.id_matiere
    WHERE m.id_filiere = ? AND ev.statut = 'publie'
");
$nb_epreuves->execute([$id_filiere]);
$nb_epreuves = $nb_epreuves->fetchColumn();

$nb_copies = $pdo->prepare("SELECT COUNT(*) FROM copie WHERE id_etudiant = ?");
$nb_copies->execute([$id_etu]);
$nb_copies = $nb_copies->fetchColumn();

$nb_notes = $pdo->prepare("SELECT COUNT(*) FROM note WHERE id_etudiant = ?");
$nb_notes->execute([$id_etu]);
$nb_notes = $nb_notes->fetchColumn();

$moyenne = $pdo->prepare("SELECT AVG(note_obtenue) FROM note WHERE id_etudiant = ?");
$moyenne->execute([$id_etu]);
$moyenne = round($moyenne->fetchColumn() ?? 0, 2);

// Dernières épreuves
$stmt = $pdo->prepare("
    SELECT ev.*, m.nom_matiere,
           (SELECT COUNT(*) FROM copie c WHERE c.id_evaluation = ev.id_evaluation AND c.id_etudiant = ?) as deja_soumis,
           (SELECT statut FROM copie c WHERE c.id_evaluation = ev.id_evaluation AND c.id_etudiant = ? LIMIT 1) as statut_copie
    FROM evaluation ev
    JOIN matiere m ON ev.id_matiere = m.id_matiere
    WHERE m.id_filiere = ? AND ev.statut = 'publie'
    ORDER BY ev.id_evaluation DESC
    LIMIT 5
");
$stmt->execute([$id_etu, $id_etu, $id_filiere]);
$epreuves = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Etudiant</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
    <style>
        :root{--green-dark:#1a3c2e;--green-main:#2d6a4f;--green-mid:#40916c;--green-light:#74c69d;--green-pale:#d8f3dc;--white:#ffffff;--gray-50:#f8fafb;--gray-100:#f0f2f4;--gray-200:#e4e9ec;--gray-500:#7a8a94;--gray-800:#1e2a32;--radius:10px;--shadow:0 2px 10px rgba(0,0,0,0.07);--shadow-md:0 4px 20px rgba(0,0,0,0.1);--sidebar-w:240px;}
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
        .sidebar-footer{margin-top:auto;padding:16px;border-top:1px solid rgba(255,255,255,0.08);}
        .sidebar-footer a{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:var(--radius);color:rgba(255,255,255,0.5);text-decoration:none;font-size:0.85rem;transition:all 0.2s;}
        .sidebar-footer a svg{width:16px;height:16px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;}
        .sidebar-footer a:hover{background:rgba(255,255,255,0.08);color:white;}
        .main{margin-left:var(--sidebar-w);flex:1;display:flex;flex-direction:column;}
        .header{background:var(--white);border-bottom:1px solid var(--gray-200);padding:0 32px;height:64px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:50;}
        .header-left h1{font-family:'Syne',sans-serif;font-size:1.2rem;font-weight:700;}
        .header-left p{font-size:0.78rem;color:var(--gray-500);margin-top:1px;}
        .header-right{display:flex;align-items:center;gap:16px;}
        .avatar{width:36px;height:36px;background:var(--green-pale);border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-size:0.85rem;font-weight:700;color:var(--green-dark);}
        .user-info .name{font-size:0.85rem;font-weight:600;text-align:right;}
        .user-info .role{font-size:0.72rem;color:var(--gray-500);text-align:right;}
        .content{padding:32px;}
        .welcome-card{background:var(--green-dark);border-radius:14px;padding:24px 28px;margin-bottom:28px;display:flex;align-items:center;justify-content:space-between;}
        .welcome-card h2{font-family:'Syne',sans-serif;font-size:1.3rem;font-weight:800;color:white;}
        .welcome-card p{color:rgba(255,255,255,0.6);font-size:0.85rem;margin-top:4px;}
        .welcome-badges{display:flex;gap:10px;flex-wrap:wrap;}
        .w-badge{background:rgba(255,255,255,0.1);color:rgba(255,255,255,0.8);padding:6px 14px;border-radius:20px;font-size:0.78rem;font-weight:500;}
        .stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:20px;margin-bottom:28px;}
        .stat-card{background:var(--white);border-radius:14px;padding:22px;box-shadow:var(--shadow);display:flex;align-items:center;gap:14px;}
        .stat-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .stat-icon svg{width:20px;height:20px;stroke:white;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;}
        .stat-icon.g1{background:var(--green-mid);}
        .stat-icon.g2{background:var(--green-dark);}
        .stat-icon.g3{background:#52b788;}
        .stat-icon.g4{background:var(--green-main);}
        .stat-num{font-family:'Syne',sans-serif;font-size:1.6rem;font-weight:800;line-height:1;}
        .stat-lbl{font-size:0.75rem;color:var(--gray-500);margin-top:3px;}
        .section-title{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;margin-bottom:16px;}
        .card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);overflow:hidden;}
        .card-header{padding:18px 24px;border-bottom:1px solid var(--gray-100);display:flex;align-items:center;justify-content:space-between;}
        .card-header h2{font-family:'Syne',sans-serif;font-size:0.95rem;font-weight:700;}
        .btn-primary{padding:8px 16px;background:var(--green-dark);color:white;border:none;border-radius:8px;font-family:'Syne',sans-serif;font-size:0.78rem;font-weight:700;cursor:pointer;text-decoration:none;transition:background 0.2s;}
        .btn-primary:hover{background:var(--green-main);}
        table{width:100%;border-collapse:collapse;}
        thead th{padding:12px 20px;text-align:left;font-size:0.72rem;font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:0.8px;background:var(--gray-50);border-bottom:1px solid var(--gray-100);}
        tbody td{padding:13px 20px;font-size:0.85rem;border-bottom:1px solid var(--gray-100);}
        tbody tr:last-child td{border-bottom:none;}
        tbody tr:hover{background:var(--gray-50);}
        .badge{padding:4px 10px;border-radius:20px;font-size:0.72rem;font-weight:600;}
        .badge-green{background:var(--green-pale);color:var(--green-dark);}
        .badge-gray{background:var(--gray-100);color:var(--gray-500);}
        .badge-blue{background:#e3f2fd;color:#1565c0;}
        .badge-orange{background:#fef3e2;color:#e67e22;}
        .btn-sm{padding:5px 12px;border-radius:6px;font-size:0.78rem;font-weight:500;text-decoration:none;border:none;cursor:pointer;transition:all 0.2s;}
        .btn-soumettre{background:var(--green-pale);color:var(--green-dark);}
        .btn-soumettre:hover{background:var(--green-light);}
        .btn-deja{background:var(--gray-100);color:var(--gray-500);cursor:default;}
        .empty{text-align:center;padding:40px;color:var(--gray-500);font-size:0.85rem;}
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
        <a href="dashboard.php" class="nav-item active">
            <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Tableau de bord
        </a>
        <a href="evaluations.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>Mes epreuves
        </a>
        <a href="notes.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>Mes notes
        </a>
    </div>
    <div class="sidebar-footer">
        <a href="../connection/logout.php">
            <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>Deconnexion
        </a>
    </div>
</aside>

<div class="main">
    <header class="header">
        <div class="header-left">
            <h1>Tableau de bord</h1>
            <p>Bienvenue sur votre espace etudiant</p>
        </div>
        <div class="header-right">
            <div class="user-info">
                <div class="name"><?= htmlspecialchars($etu['prenom'].' '.$etu['nom']) ?></div>
                <div class="role">Etudiant</div>
            </div>
            <div class="avatar"><?= strtoupper(substr($etu['prenom'],0,1).substr($etu['nom'],0,1)) ?></div>
        </div>
    </header>

    <div class="content">
        <div class="welcome-card">
            <div>
                <h2>Bonjour, <?= htmlspecialchars($etu['prenom']) ?> !</h2>
                <p>Voici un apercu de votre espace academique</p>
            </div>
            <div class="welcome-badges">
                <span class="w-badge"><?= htmlspecialchars($etudiant['nom_filiere']) ?></span>
                <span class="w-badge"><?= htmlspecialchars($etudiant['nom_niveau']) ?></span>
                <span class="w-badge"><?= htmlspecialchars($etudiant['matricule']) ?></span>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon g1"><svg viewBox="0 0 24 24"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg></div>
                <div><div class="stat-num"><?= $nb_epreuves ?></div><div class="stat-lbl">Epreuves disponibles</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon g2"><svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6"/></svg></div>
                <div><div class="stat-num"><?= $nb_copies ?></div><div class="stat-lbl">Copies soumises</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon g3"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></div>
                <div><div class="stat-num"><?= $nb_notes ?></div><div class="stat-lbl">Notes recues</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon g4"><svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/></svg></div>
                <div><div class="stat-num"><?= $moyenne ?></div><div class="stat-lbl">Moyenne generale</div></div>
            </div>
        </div>

        <div class="section-title">Epreuves recentes</div>
        <div class="card">
            <div class="card-header">
                <h2>Epreuves disponibles</h2>
                <a href="evaluations.php" class="btn-primary">Voir tout</a>
            </div>
            <?php if (empty($epreuves)): ?>
                <div class="empty">Aucune epreuve disponible pour le moment.</div>
            <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Titre</th><th>Matiere</th><th>Type</th><th>Date limite</th><th>Statut</th><th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($epreuves as $ep): ?>
                    <tr>
                        <td><?= htmlspecialchars($ep['titre']) ?></td>
                        <td><?= htmlspecialchars($ep['nom_matiere']) ?></td>
                        <td><span class="badge badge-blue"><?= htmlspecialchars($ep['type']) ?></span></td>
                        <td><?= $ep['date_epreuve'] ? date('d/m/Y', strtotime($ep['date_epreuve'])) : '—' ?></td>
                        <td>
                            <?php if ($ep['deja_soumis']): ?>
                                <?php if ($ep['statut_copie'] === 'corrigee'): ?>
                                    <span class="badge badge-green">Corrigee</span>
                                <?php else: ?>
                                    <span class="badge badge-orange">Soumise</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-gray">A rendre</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ep['deja_soumis']): ?>
                                <span class="btn-sm btn-deja">Deja soumis</span>
                            <?php else: ?>
                                <a href="soumettre.php?id=<?= $ep['id_evaluation'] ?>" class="btn-sm btn-soumettre">Soumettre</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>