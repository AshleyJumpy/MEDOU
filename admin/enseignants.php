<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$message = '';
$erreur  = '';

// ── AJOUTER ──
if (isset($_POST['action']) && $_POST['action'] === 'ajouter') {
    $nom        = trim($_POST['nom'] ?? '');
    $prenom     = trim($_POST['prenom'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $mdp        = trim($_POST['mot_de_passe'] ?? '');
    $specialite = trim($_POST['specialite'] ?? '');
    if (empty($nom) || empty($prenom) || empty($email) || empty($mdp)) {
        $erreur = 'Tous les champs obligatoires doivent etre remplis.';
    } else {
        try {
            $hash = password_hash($mdp, PASSWORD_DEFAULT);
            $pdo->prepare("INSERT INTO enseignant (nom,prenom,email,mot_de_passe,specialite) VALUES (?,?,?,?,?)")
                ->execute([$nom,$prenom,$email,$hash,$specialite]);
            $message = 'Enseignant ajoute avec succes.';
        } catch (PDOException $e) {
            $erreur = 'Cet email existe deja.';
        }
    }
}

// ── MODIFIER ──
if (isset($_POST['action']) && $_POST['action'] === 'modifier') {
    $id         = (int)$_POST['id_enseignant'];
    $nom        = trim($_POST['nom'] ?? '');
    $prenom     = trim($_POST['prenom'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $specialite = trim($_POST['specialite'] ?? '');
    if (empty($nom) || empty($prenom) || empty($email)) {
        $erreur = 'Nom, prenom et email sont obligatoires.';
    } else {
        try {
            $pdo->prepare("UPDATE enseignant SET nom=?,prenom=?,email=?,specialite=? WHERE id_enseignant=?")
                ->execute([$nom,$prenom,$email,$specialite,$id]);
            if (!empty($_POST['mot_de_passe'])) {
                $pdo->prepare("UPDATE enseignant SET mot_de_passe=? WHERE id_enseignant=?")
                    ->execute([password_hash($_POST['mot_de_passe'], PASSWORD_DEFAULT), $id]);
            }
            $message = 'Enseignant modifie avec succes.';
        } catch (PDOException $e) {
            $erreur = 'Cet email existe deja.';
        }
    }
}

// ── SUPPRIMER ──
if (isset($_GET['supprimer'])) {
    try {
        $pdo->prepare("DELETE FROM enseignant WHERE id_enseignant=?")->execute([(int)$_GET['supprimer']]);
        $message = 'Enseignant supprime avec succes.';
    } catch (PDOException $e) {
        $erreur = 'Impossible de supprimer : des donnees sont liees a cet enseignant.';
    }
}

// ── ASSIGNER MATIERES ──
if (isset($_POST['action']) && $_POST['action'] === 'assigner') {
    $id_ens   = (int)$_POST['id_enseignant_assigner'];
    $matieres = $_POST['matieres'] ?? [];
    // Supprimer les anciennes assignations
    $pdo->prepare("DELETE FROM enseigne WHERE id_enseignant=?")->execute([$id_ens]);
    // Inserer les nouvelles
    foreach ($matieres as $id_mat) {
        try {
            $pdo->prepare("INSERT INTO enseigne (id_enseignant,id_matiere) VALUES (?,?)")
                ->execute([$id_ens,(int)$id_mat]);
        } catch (PDOException $e) {}
    }
    $message = 'Matieres assignees avec succes.';
}

$enseignants = $pdo->query("SELECT * FROM enseignant ORDER BY nom")->fetchAll();
$toutes_matieres = $pdo->query("SELECT m.*,f.nom_filiere,n.nom_niveau FROM matiere m JOIN filiere f ON m.id_filiere=f.id_filiere JOIN niveau n ON m.id_niveau=n.id_niveau ORDER BY f.nom_filiere,m.nom_matiere")->fetchAll();

$ens_edit = null;
if (isset($_GET['modifier'])) {
    $stmt = $pdo->prepare("SELECT * FROM enseignant WHERE id_enseignant=?");
    $stmt->execute([(int)$_GET['modifier']]);
    $ens_edit = $stmt->fetch();
}

// Quel enseignant on assigne
$ens_assigner = null;
$matieres_assignees = [];
if (isset($_GET['assigner'])) {
    $stmt = $pdo->prepare("SELECT * FROM enseignant WHERE id_enseignant=?");
    $stmt->execute([(int)$_GET['assigner']]);
    $ens_assigner = $stmt->fetch();
    $stmt2 = $pdo->prepare("SELECT id_matiere FROM enseigne WHERE id_enseignant=?");
    $stmt2->execute([(int)$_GET['assigner']]);
    $matieres_assignees = array_column($stmt2->fetchAll(), 'id_matiere');
}

$admin = $_SESSION['user'];

// Nombre de matieres par enseignant
$nb_matieres_ens = [];
foreach ($enseignants as $e) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM enseigne WHERE id_enseignant=?");
    $stmt->execute([$e['id_enseignant']]);
    $nb_matieres_ens[$e['id_enseignant']] = $stmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Enseignants</title>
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
        .admin-info .name{font-size:0.85rem;font-weight:600;text-align:right;}
        .admin-info .role{font-size:0.72rem;color:var(--gray-500);}
        .content{padding:32px;}
        .alert{padding:12px 16px;border-radius:var(--radius);font-size:0.85rem;margin-bottom:24px;}
        .alert-success{background:var(--green-pale);color:var(--green-dark);border:1px solid var(--green-light);}
        .alert-error{background:#fff5f5;color:#c53030;border:1px solid #fed7d7;}
        .layout{display:grid;grid-template-columns:1fr 340px;gap:24px;align-items:start;}
        .card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);overflow:hidden;}
        .card-header{padding:20px 24px;border-bottom:1px solid var(--gray-100);display:flex;align-items:center;justify-content:space-between;}
        .card-header h2{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;}
        .badge{background:var(--green-pale);color:var(--green-dark);padding:3px 10px;border-radius:20px;font-size:0.75rem;font-weight:600;}
        table{width:100%;border-collapse:collapse;}
        thead th{padding:12px 20px;text-align:left;font-size:0.75rem;font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:0.8px;background:var(--gray-50);border-bottom:1px solid var(--gray-100);}
        tbody td{padding:12px 20px;font-size:0.85rem;border-bottom:1px solid var(--gray-100);}
        tbody tr:last-child td{border-bottom:none;}
        tbody tr:hover{background:var(--gray-50);}
        .user-cell{display:flex;align-items:center;gap:10px;}
        .user-avatar{width:32px;height:32px;background:var(--green-pale);border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-size:0.75rem;font-weight:700;color:var(--green-dark);flex-shrink:0;}
        .user-name{font-weight:500;font-size:0.85rem;}
        .user-email{font-size:0.75rem;color:var(--gray-500);}
        .mat-count{background:var(--green-pale);color:var(--green-dark);padding:3px 8px;border-radius:6px;font-size:0.75rem;font-weight:600;}
        .mat-count.zero{background:var(--gray-100);color:var(--gray-500);}
        .actions{display:flex;gap:6px;flex-wrap:wrap;}
        .btn-sm{padding:5px 10px;border-radius:6px;font-size:0.75rem;font-weight:500;text-decoration:none;border:none;cursor:pointer;transition:all 0.2s;white-space:nowrap;}
        .btn-edit{background:var(--green-pale);color:var(--green-dark);}
        .btn-edit:hover{background:var(--green-light);}
        .btn-delete{background:#fff5f5;color:#c53030;}
        .btn-delete:hover{background:#fed7d7;}
        .btn-assign{background:#e3f2fd;color:#1565c0;}
        .btn-assign:hover{background:#bbdefb;}
        .empty{text-align:center;padding:40px;color:var(--gray-500);font-size:0.85rem;}
        .form-card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);padding:24px;}
        .form-card h2{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;margin-bottom:20px;padding-bottom:14px;border-bottom:1px solid var(--gray-100);}
        .fg{margin-bottom:14px;}
        .fg label{display:block;font-size:0.8rem;font-weight:500;color:var(--gray-800);margin-bottom:6px;}
        .fg input{width:100%;padding:11px 14px;border:1.5px solid var(--gray-100);border-radius:var(--radius);font-family:'DM Sans',sans-serif;font-size:0.88rem;color:var(--gray-800);background:var(--gray-50);outline:none;transition:border-color 0.2s;}
        .fg input:focus{border-color:var(--green-mid);background:var(--white);}
        .hint{font-size:0.72rem;color:var(--gray-500);margin-top:4px;}
        .btn-submit{width:100%;padding:12px;background:var(--green-dark);color:var(--white);border:none;border-radius:var(--radius);font-family:'Syne',sans-serif;font-size:0.88rem;font-weight:700;cursor:pointer;transition:background 0.2s;box-shadow:0 4px 14px rgba(26,60,46,0.2);}
        .btn-submit:hover{background:var(--green-main);}
        .btn-annuler{width:100%;padding:11px;background:var(--gray-100);color:var(--gray-500);border:none;border-radius:var(--radius);font-size:0.85rem;cursor:pointer;margin-top:8px;text-align:center;text-decoration:none;display:block;transition:background 0.2s;}
        .btn-annuler:hover{background:var(--gray-200);}

        /* Panneau assignation */
        .assign-panel{background:var(--white);border-radius:14px;box-shadow:var(--shadow);padding:24px;margin-top:24px;}
        .assign-panel h2{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;margin-bottom:6px;}
        .assign-panel .sub{font-size:0.82rem;color:var(--gray-500);margin-bottom:20px;padding-bottom:16px;border-bottom:1px solid var(--gray-100);}
        .filiere-group{margin-bottom:20px;}
        .filiere-label{font-family:'Syne',sans-serif;font-size:0.8rem;font-weight:700;color:var(--green-dark);background:var(--green-pale);padding:6px 12px;border-radius:6px;margin-bottom:10px;display:block;}
        .matiere-list{display:flex;flex-direction:column;gap:8px;padding-left:8px;}
        .matiere-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border:1.5px solid var(--gray-100);border-radius:8px;cursor:pointer;transition:all 0.2s;}
        .matiere-item:hover{border-color:var(--green-light);background:var(--gray-50);}
        .matiere-item input[type=checkbox]{width:16px;height:16px;accent-color:var(--green-mid);cursor:pointer;}
        .matiere-item .mat-name{font-size:0.85rem;font-weight:500;}
        .matiere-item .mat-meta{font-size:0.72rem;color:var(--gray-500);}
        .assign-actions{display:flex;gap:10px;margin-top:20px;}
        .btn-save-assign{flex:1;padding:12px;background:var(--green-dark);color:white;border:none;border-radius:var(--radius);font-family:'Syne',sans-serif;font-size:0.88rem;font-weight:700;cursor:pointer;transition:background 0.2s;}
        .btn-save-assign:hover{background:var(--green-main);}
        .btn-cancel-assign{padding:12px 20px;background:var(--gray-100);color:var(--gray-500);border:none;border-radius:var(--radius);font-size:0.85rem;cursor:pointer;text-decoration:none;display:flex;align-items:center;transition:background 0.2s;}
        .btn-cancel-assign:hover{background:var(--gray-200);}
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
        <a href="filieres.php" class="nav-item"><svg viewBox="0 0 24 24"><path d="M2 20h20M6 20V10m4 10V4m4 16v-6m4 6v-3"/></svg>Filieres</a>
        <a href="niveaux.php" class="nav-item"><svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>Niveaux</a>
        <a href="matieres.php" class="nav-item"><svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>Matieres</a>
    </div>
    <div class="sidebar-section">
        <div class="sidebar-section-title">Utilisateurs</div>
        <a href="enseignants.php" class="nav-item active"><svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>Enseignants</a>
        <a href="etudiants.php" class="nav-item"><svg viewBox="0 0 24 24"><path d="M22 10v6M2 10l10-5 10 5-10 5-10-5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>Etudiants</a>
    </div>
    <div class="sidebar-footer">
        <a href="../connection/logout.php"><svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>Deconnexion</a>
    </div>
</aside>

<div class="main">
    <header class="header">
        <div class="header-left">
            <h1>Gestion des enseignants</h1>
            <p>Ajouter, modifier, supprimer et assigner les matieres</p>
        </div>
        <div class="header-right">
            <div class="admin-info">
                <div class="name"><?= htmlspecialchars($admin['prenom'].' '.$admin['nom']) ?></div>
                <div class="role">Administrateur</div>
            </div>
            <div class="avatar"><?= strtoupper(substr($admin['prenom'],0,1).substr($admin['nom'],0,1)) ?></div>
        </div>
    </header>

    <div class="content">
        <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if ($erreur): ?><div class="alert alert-error"><?= htmlspecialchars($erreur) ?></div><?php endif; ?>

        <div class="layout">
            <!-- Tableau -->
            <div class="card">
                <div class="card-header">
                    <h2>Liste des enseignants</h2>
                    <span class="badge"><?= count($enseignants) ?> enseignant(s)</span>
                </div>
                <?php if (empty($enseignants)): ?>
                <div class="empty">Aucun enseignant enregistre.</div>
                <?php else: ?>
                <table>
                    <thead><tr><th>Enseignant</th><th>Specialite</th><th>Matieres</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($enseignants as $e): ?>
                        <tr>
                            <td>
                                <div class="user-cell">
                                    <div class="user-avatar"><?= strtoupper(substr($e['prenom'],0,1).substr($e['nom'],0,1)) ?></div>
                                    <div>
                                        <div class="user-name"><?= htmlspecialchars($e['prenom'].' '.$e['nom']) ?></div>
                                        <div class="user-email"><?= htmlspecialchars($e['email']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($e['specialite'] ?? '—') ?></td>
                            <td>
                                <span class="mat-count <?= $nb_matieres_ens[$e['id_enseignant']] == 0 ? 'zero' : '' ?>">
                                    <?= $nb_matieres_ens[$e['id_enseignant']] ?> matiere(s)
                                </span>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="?assigner=<?= $e['id_enseignant'] ?>" class="btn-sm btn-assign">Matieres</a>
                                    <a href="?modifier=<?= $e['id_enseignant'] ?>" class="btn-sm btn-edit">Modifier</a>
                                    <a href="?supprimer=<?= $e['id_enseignant'] ?>" class="btn-sm btn-delete" onclick="return confirm('Supprimer cet enseignant ?')">Supprimer</a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>

            <!-- Formulaire -->
            <div class="form-card">
                <h2><?= $ens_edit ? 'Modifier l\'enseignant' : 'Ajouter un enseignant' ?></h2>
                <form method="POST">
                    <input type="hidden" name="action" value="<?= $ens_edit ? 'modifier' : 'ajouter' ?>">
                    <?php if ($ens_edit): ?><input type="hidden" name="id_enseignant" value="<?= $ens_edit['id_enseignant'] ?>"><?php endif; ?>
                    <div class="fg">
                        <label>Nom *</label>
                        <input type="text" name="nom" placeholder="ex : Dupont" value="<?= htmlspecialchars($ens_edit['nom'] ?? '') ?>" required>
                    </div>
                    <div class="fg">
                        <label>Prenom *</label>
                        <input type="text" name="prenom" placeholder="ex : Jean" value="<?= htmlspecialchars($ens_edit['prenom'] ?? '') ?>" required>
                    </div>
                    <div class="fg">
                        <label>Email *</label>
                        <input type="email" name="email" placeholder="ex : jean@univ.cm" value="<?= htmlspecialchars($ens_edit['email'] ?? '') ?>" required>
                    </div>
                    <div class="fg">
                        <label>Mot de passe <?= $ens_edit ? '' : '*' ?></label>
                        <input type="password" name="mot_de_passe" placeholder="<?= $ens_edit ? 'Laisser vide pour ne pas changer' : 'Mot de passe' ?>" <?= $ens_edit ? '' : 'required' ?>>
                        <?php if ($ens_edit): ?><div class="hint">Laisser vide pour conserver l'ancien</div><?php endif; ?>
                    </div>
                    <div class="fg">
                        <label>Specialite</label>
                        <input type="text" name="specialite" placeholder="ex : Informatique" value="<?= htmlspecialchars($ens_edit['specialite'] ?? '') ?>">
                    </div>
                    <button type="submit" class="btn-submit"><?= $ens_edit ? 'Enregistrer' : 'Ajouter l\'enseignant' ?></button>
                    <?php if ($ens_edit): ?><a href="enseignants.php" class="btn-annuler">Annuler</a><?php endif; ?>
                </form>
            </div>
        </div>

        <!-- Panneau assignation matieres -->
        <?php if ($ens_assigner): ?>
        <div class="assign-panel">
            <h2>Assigner les matieres — <?= htmlspecialchars($ens_assigner['prenom'].' '.$ens_assigner['nom']) ?></h2>
            <p class="sub">Cochez les matieres que cet enseignant peut enseigner</p>

            <form method="POST">
                <input type="hidden" name="action" value="assigner">
                <input type="hidden" name="id_enseignant_assigner" value="<?= $ens_assigner['id_enseignant'] ?>">

                <?php
                // Grouper les matieres par filiere
                $groupes = [];
                foreach ($toutes_matieres as $m) {
                    $groupes[$m['nom_filiere']][] = $m;
                }
                foreach ($groupes as $nom_filiere => $mats):
                ?>
                <div class="filiere-group">
                    <span class="filiere-label"><?= htmlspecialchars($nom_filiere) ?></span>
                    <div class="matiere-list">
                        <?php foreach ($mats as $m): ?>
                        <label class="matiere-item">
                            <input type="checkbox" name="matieres[]" value="<?= $m['id_matiere'] ?>"
                                <?= in_array($m['id_matiere'], $matieres_assignees) ? 'checked' : '' ?>>
                            <div>
                                <div class="mat-name"><?= htmlspecialchars($m['nom_matiere']) ?></div>
                                <div class="mat-meta"><?= htmlspecialchars($m['nom_niveau']) ?> — Coef. <?= $m['coefficient'] ?></div>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <div class="assign-actions">
                    <button type="submit" class="btn-save-assign">Enregistrer les assignations</button>
                    <a href="enseignants.php" class="btn-cancel-assign">Annuler</a>
                </div>
            </form>
        </div>
        <?php endif; ?>

    </div>
</div>
</body>
</html>