<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'etudiant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$etu    = $_SESSION['user'];
$id_etu = $etu['id'];

// Recuperer la filiere de l'etudiant
$stmt = $pdo->prepare("SELECT id_filiere, id_niveau FROM etudiant WHERE id_etudiant=?");
$stmt->execute([$id_etu]);
$info = $stmt->fetch();
$id_filiere = $info['id_filiere'];

// Toutes les epreuves publiees pour sa filiere
$stmt = $pdo->prepare("
    SELECT ev.*,
           m.nom_matiere,
           ens.nom AS ens_nom, ens.prenom AS ens_prenom,
           (SELECT COUNT(*) FROM copie c WHERE c.id_evaluation=ev.id_evaluation AND c.id_etudiant=?) as deja_soumis
    FROM evaluation ev
    JOIN matiere m ON ev.id_matiere = m.id_matiere
    JOIN enseignant ens ON ev.id_enseignant = ens.id_enseignant
    WHERE m.id_filiere = ?
    AND ev.statut = 'publie'
    ORDER BY ev.date_epreuve DESC
");
$stmt->execute([$id_etu, $id_filiere]);
$epreuves = $stmt->fetchAll();

function extraire_fichier($desc) {
    if ($desc && strpos($desc, 'FILE:') !== false) {
        preg_match('/FILE:([^\|]+)/', $desc, $m);
        return $m[1] ?? null;
    }
    return null;
}

function ext_icone($fichier) {
    if (!$fichier) return '';
    $ext = strtolower(pathinfo($fichier, PATHINFO_EXTENSION));
    $map = ['pdf'=>'PDF','doc'=>'Word','docx'=>'Word','jpg'=>'Image','jpeg'=>'Image','png'=>'Image','ppt'=>'PPT','pptx'=>'PPT'];
    return $map[$ext] ?? strtoupper($ext);
}

$etu_full = $_SESSION['user'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Mes epreuves</title>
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
        .cards-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:20px;}
        .epreuve-card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);overflow:hidden;transition:transform 0.2s,box-shadow 0.2s;}
        .epreuve-card:hover{transform:translateY(-2px);box-shadow:var(--shadow-md);}
        .card-top{padding:20px 22px 16px;border-bottom:1px solid var(--gray-100);}
        .card-top-row{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:8px;}
        .card-title{font-family:'Syne',sans-serif;font-size:0.95rem;font-weight:700;color:var(--gray-800);}
        .statut-badge{padding:4px 10px;border-radius:20px;font-size:0.7rem;font-weight:600;white-space:nowrap;flex-shrink:0;}
        .statut-deja{background:var(--green-pale);color:var(--green-dark);}
        .statut-non{background:var(--gray-100);color:var(--gray-500);}
        .card-meta{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;}
        .meta-chip{background:var(--gray-100);color:var(--gray-500);padding:3px 8px;border-radius:6px;font-size:0.72rem;font-weight:500;}
        .meta-chip.blue{background:#e3f2fd;color:#1565c0;}
        .meta-chip.green{background:var(--green-pale);color:var(--green-dark);}
        .card-bottom{padding:14px 22px;display:flex;align-items:center;justify-content:space-between;gap:10px;}
        .prof-info{font-size:0.78rem;color:var(--gray-500);}
        .card-actions{display:flex;gap:8px;}
        .btn-dl{padding:7px 14px;border-radius:8px;font-size:0.78rem;font-weight:600;text-decoration:none;border:none;cursor:pointer;transition:all 0.2s;background:#e3f2fd;color:#1565c0;}
        .btn-dl:hover{background:#bbdefb;}
        .btn-soumettre{padding:7px 14px;border-radius:8px;font-size:0.78rem;font-weight:600;text-decoration:none;border:none;cursor:pointer;transition:all 0.2s;background:var(--green-dark);color:white;}
        .btn-soumettre:hover{background:var(--green-main);}
        .btn-deja{padding:7px 14px;border-radius:8px;font-size:0.78rem;font-weight:500;background:var(--gray-100);color:var(--gray-500);cursor:default;}
        .empty{text-align:center;padding:60px;color:var(--gray-500);font-size:0.85rem;background:var(--white);border-radius:14px;box-shadow:var(--shadow);}
        .empty-title{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;color:var(--gray-800);margin-bottom:8px;}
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
        <a href="dashboard.php" class="nav-item"><svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Tableau de bord</a>
        <a href="evaluations.php" class="nav-item active"><svg viewBox="0 0 24 24"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>Mes epreuves</a>
        <a href="notes.php" class="nav-item"><svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>Mes notes</a>
    </div>
    <div class="sidebar-footer">
        <a href="../connection/logout.php"><svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>Deconnexion</a>
    </div>
</aside>
<div class="main">
    <header class="header">
        <div class="header-left">
            <h1>Mes epreuves</h1>
            <p>Consultez et soumettez vos travaux</p>
        </div>
        <div class="header-right">
            <div class="user-info">
                <div class="name"><?= htmlspecialchars($etu_full['prenom'].' '.$etu_full['nom']) ?></div>
                <div class="role">Etudiant</div>
            </div>
            <div class="avatar"><?= strtoupper(substr($etu_full['prenom'],0,1).substr($etu_full['nom'],0,1)) ?></div>
        </div>
    </header>
    <div class="content">
        <?php if (empty($epreuves)): ?>
        <div class="empty">
            <div class="empty-title">Aucune epreuve disponible</div>
            <p>Les epreuves publiees par vos enseignants apparaitront ici.</p>
        </div>
        <?php else: ?>
        <div class="cards-grid">
            <?php foreach ($epreuves as $ep):
                $fichier = extraire_fichier($ep['description'] ?? '');
                $icone   = ext_icone($fichier);
            ?>
            <div class="epreuve-card">
                <div class="card-top">
                    <div class="card-top-row">
                        <div class="card-title"><?= htmlspecialchars($ep['titre']) ?></div>
                        <span class="statut-badge <?= $ep['deja_soumis'] ? 'statut-deja' : 'statut-non' ?>">
                            <?= $ep['deja_soumis'] ? 'Soumis' : 'A rendre' ?>
                        </span>
                    </div>
                    <div class="card-meta">
                        <span class="meta-chip blue"><?= htmlspecialchars($ep['type']) ?></span>
                        <span class="meta-chip"><?= htmlspecialchars($ep['nom_matiere']) ?></span>
                        <span class="meta-chip"><?= date('d/m/Y', strtotime($ep['date_epreuve'])) ?></span>
                        <span class="meta-chip green"><?= $ep['bareme_total'] ?> pts</span>
                        <?php if ($fichier): ?>
                        <span class="meta-chip blue"><?= $icone ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-bottom">
                    <div class="prof-info">
                        Par <?= htmlspecialchars($ep['ens_prenom'].' '.$ep['ens_nom']) ?>
                    </div>
                    <div class="card-actions">
                        <?php if ($fichier): ?>
                        <a href="../assets/uploads/epreuves/<?= urlencode($fichier) ?>" target="_blank" class="btn-dl">Telecharger</a>
                        <?php endif; ?>
                        <?php if ($ep['deja_soumis']): ?>
                        <span class="btn-deja">Deja soumis</span>
                        <?php else: ?>
                        <a href="soumettre.php?id=<?= $ep['id_evaluation'] ?>" class="btn-soumettre">Soumettre</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>