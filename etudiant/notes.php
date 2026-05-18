<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'etudiant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$etu    = $_SESSION['user'];
$id_etu = $etu['id'];

// Notes de l'étudiant
$stmt = $pdo->prepare("
    SELECT n.*, ev.titre, ev.bareme_total, ev.type, m.nom_matiere
    FROM note n
    JOIN evaluation ev ON n.id_evaluation = ev.id_evaluation
    JOIN matiere m ON ev.id_matiere = m.id_matiere
    WHERE n.id_etudiant = ?
    ORDER BY n.id_note DESC
");
$stmt->execute([$id_etu]);
$notes = $stmt->fetchAll();

$moyenne = 0;
if (!empty($notes)) {
    $total = array_sum(array_column($notes, 'note_obtenue'));
    $moyenne = round($total / count($notes), 2);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Mes notes</title>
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

        /* Moyenne banner */
        .moyenne-banner{background:var(--green-dark);border-radius:14px;padding:24px 28px;margin-bottom:28px;display:flex;align-items:center;justify-content:space-between;color:white;}
        .moyenne-banner h3{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;margin-bottom:4px;}
        .moyenne-banner p{font-size:0.82rem;opacity:0.7;}
        .moyenne-num{font-family:'Syne',sans-serif;font-size:2.5rem;font-weight:800;line-height:1;}
        .moyenne-label{font-size:0.78rem;opacity:0.7;margin-top:4px;}

        .card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);overflow:hidden;}
        .card-header{padding:16px 24px;border-bottom:1px solid var(--gray-200);display:flex;align-items:center;justify-content:space-between;}
        .card-header h4{font-family:'Syne',sans-serif;font-size:0.95rem;font-weight:700;}
        .card-count{font-size:0.78rem;color:var(--gray-500);}

        table{width:100%;border-collapse:collapse;}
        thead th{background:var(--gray-50);padding:10px 24px;font-size:0.72rem;font-weight:600;color:var(--gray-500);text-align:left;text-transform:uppercase;letter-spacing:0.5px;}
        tbody td{padding:14px 24px;font-size:0.85rem;border-top:1px solid var(--gray-200);}
        tbody tr:hover{background:var(--gray-50);}

        .note-cell{display:flex;align-items:center;gap:10px;}
        .note-num{font-family:'Syne',sans-serif;font-size:1.1rem;font-weight:800;}
        .note-num.haute{color:var(--green-mid);}
        .note-num.moyenne{color:#e67e22;}
        .note-num.basse{color:#e74c3c;}
        .note-barre{flex:1;max-width:120px;height:6px;background:var(--gray-100);border-radius:10px;overflow:hidden;}
        .note-barre-fill{height:100%;border-radius:10px;transition:width 0.5s;}
        .fill-haute{background:var(--green-mid);}
        .fill-moyenne{background:#e67e22;}
        .fill-basse{background:#e74c3c;}

        .badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:0.72rem;font-weight:600;}
        .badge-blue{background:#e3f2fd;color:#1565c0;}

        .empty-state{padding:60px;text-align:center;color:var(--gray-500);}
        .empty-state svg{width:44px;height:44px;stroke:var(--gray-300);fill:none;stroke-width:1.5;stroke-linecap:round;stroke-linejoin:round;margin-bottom:14px;display:block;margin-inline:auto;}
        .empty-state p{font-size:0.85rem;}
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
            <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Tableau de bord
        </a>
        <a href="evaluations.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>Mes epreuves
        </a>
        <a href="notes.php" class="nav-item active">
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
            <h1>Mes notes</h1>
            <p>Consultez vos resultats d'evaluations</p>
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

        <div class="moyenne-banner">
            <div>
                <h3>Votre moyenne generale</h3>
                <p>Calculee sur <?= count($notes) ?> evaluation(s) corrigee(s)</p>
            </div>
            <div style="text-align:right;">
                <div class="moyenne-num"><?= $moyenne ?></div>
                <div class="moyenne-label">/ 20 pts</div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h4>Toutes mes notes</h4>
                <span class="card-count"><?= count($notes) ?> note(s)</span>
            </div>

            <?php if (empty($notes)): ?>
                <div class="empty-state">
                    <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <p>Aucune note disponible pour l'instant. Attendez la correction de vos evaluations.</p>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr><th>Evaluation</th><th>Matiere</th><th>Type</th><th>Note</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($notes as $n):
                            $pct = $n['bareme_total'] > 0 ? ($n['note_obtenue'] / $n['bareme_total']) * 100 : 0;
                            $classe = $pct >= 70 ? 'haute' : ($pct >= 50 ? 'moyenne' : 'basse');
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($n['titre']) ?></td>
                            <td><?= htmlspecialchars($n['nom_matiere']) ?></td>
                            <td><span class="badge badge-blue"><?= htmlspecialchars($n['type']) ?></span></td>
                            <td>
                                <div class="note-cell">
                                    <span class="note-num <?= $classe ?>"><?= $n['note_obtenue'] ?> / <?= $n['bareme_total'] ?></span>
                                    <div class="note-barre">
                                        <div class="note-barre-fill fill-<?= $classe ?>" style="width:<?= $pct ?>%"></div>
                                    </div>
                                </div>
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