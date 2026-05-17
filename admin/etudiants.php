<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$message = '';
$erreur  = '';

// Récupérer filières et niveaux pour le formulaire
$filieres = $pdo->query("SELECT * FROM filiere ORDER BY nom_filiere")->fetchAll();
$niveaux  = $pdo->query("SELECT * FROM niveau ORDER BY nom_niveau")->fetchAll();

// AJOUTER
if (isset($_POST['action']) && $_POST['action'] === 'ajouter') {
    $nom        = trim($_POST['nom'] ?? '');
    $prenom     = trim($_POST['prenom'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $matricule  = trim($_POST['matricule'] ?? '');
    $mdp        = trim($_POST['mot_de_passe'] ?? '');
    $id_filiere = $_POST['id_filiere'] ?? '';
    $id_niveau  = $_POST['id_niveau'] ?? '';

    if (empty($nom) || empty($prenom) || empty($email) || empty($matricule) || empty($mdp)) {
        $erreur = 'Tous les champs obligatoires doivent etre remplis.';
    } else {
        try {
            $hash = password_hash($mdp, PASSWORD_DEFAULT);
            $pdo->prepare("INSERT INTO etudiant (nom,prenom,email,matricule,mot_de_passe,id_filiere,id_niveau) VALUES (?,?,?,?,?,?,?)")
                ->execute([$nom,$prenom,$email,$matricule,$hash,$id_filiere,$id_niveau]);
            $message = 'Etudiant ajoute avec succes.';
        } catch (PDOException $e) {
            $erreur = 'Cet email ou matricule existe deja.';
        }
    }
}

// SUPPRIMER
if (isset($_GET['supprimer'])) {
    try {
        $pdo->prepare("DELETE FROM etudiant WHERE id_etudiant=?")->execute([(int)$_GET['supprimer']]);
        $message = 'Etudiant supprime avec succes.';
    } catch (PDOException $e) {
        $erreur = 'Impossible de supprimer : des donnees sont liees a cet etudiant.';
    }
}

// MODIFIER
if (isset($_POST['action']) && $_POST['action'] === 'modifier') {
    $id         = (int)$_POST['id_etudiant'];
    $nom        = trim($_POST['nom'] ?? '');
    $prenom     = trim($_POST['prenom'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $matricule  = trim($_POST['matricule'] ?? '');
    $id_filiere = $_POST['id_filiere'] ?? '';
    $id_niveau  = $_POST['id_niveau'] ?? '';

    if (empty($nom) || empty($prenom) || empty($email) || empty($matricule)) {
        $erreur = 'Nom, prenom, email et matricule sont obligatoires.';
    } else {
        try {
            $pdo->prepare("UPDATE etudiant SET nom=?,prenom=?,email=?,matricule=?,id_filiere=?,id_niveau=? WHERE id_etudiant=?")
                ->execute([$nom,$prenom,$email,$matricule,$id_filiere,$id_niveau,$id]);
            if (!empty($_POST['mot_de_passe'])) {
                $hash = password_hash($_POST['mot_de_passe'], PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE etudiant SET mot_de_passe=? WHERE id_etudiant=?")->execute([$hash,$id]);
            }
            $message = 'Etudiant modifie avec succes.';
        } catch (PDOException $e) {
            $erreur = 'Cet email ou matricule existe deja.';
        }
    }
}

// Liste étudiants avec filière et niveau
$etudiants = $pdo->query("
    SELECT e.*, f.nom_filiere, n.nom_niveau
    FROM etudiant e
    LEFT JOIN filiere f ON e.id_filiere = f.id_filiere
    LEFT JOIN niveau n ON e.id_niveau = n.id_niveau
    ORDER BY e.nom
")->fetchAll();

$etu_edit = null;
if (isset($_GET['modifier'])) {
    $stmt = $pdo->prepare("SELECT * FROM etudiant WHERE id_etudiant=?");
    $stmt->execute([(int)$_GET['modifier']]);
    $etu_edit = $stmt->fetch();
}

$admin = $_SESSION['user'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Etudiants</title>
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
        .admin-info .name{font-size:0.85rem;font-weight:600;}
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
        .badge-filiere{background:#eff6ff;color:#1d4ed8;padding:3px 10px;border-radius:20px;font-size:0.75rem;font-weight:500;}
        .badge-niveau{background:#fefce8;color:#854d0e;padding:3px 10px;border-radius:20px;font-size:0.75rem;font-weight:500;}
        table{width:100%;border-collapse:collapse;}
        thead th{padding:12px 20px;text-align:left;font-size:0.75rem;font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:0.8px;background:var(--gray-50);border-bottom:1px solid var(--gray-100);}
        tbody td{padding:14px 20px;font-size:0.85rem;border-bottom:1px solid var(--gray-100);}
        tbody tr:last-child td{border-bottom:none;}
        tbody tr:hover{background:var(--gray-50);}
        .user-cell{display:flex;align-items:center;gap:10px;}
        .user-avatar{width:32px;height:32px;background:var(--green-pale);border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-size:0.75rem;font-weight:700;color:var(--green-dark);flex-shrink:0;}
        .user-name{font-weight:500;}
        .user-email{font-size:0.75rem;color:var(--gray-500);}
        .matricule{font-family:monospace;font-size:0.78rem;background:var(--gray-100);padding:2px 7px;border-radius:4px;color:var(--gray-500);}
        .actions{display:flex;gap:8px;}
        .btn-edit,.btn-delete{padding:6px 12px;border-radius:6px;font-size:0.78rem;font-weight:500;text-decoration:none;border:none;cursor:pointer;transition:all 0.2s;}
        .btn-edit{background:var(--green-pale);color:var(--green-dark);}
        .btn-edit:hover{background:var(--green-light);}
        .btn-delete{background:#fff5f5;color:#c53030;}
        .btn-delete:hover{background:#fed7d7;}
        .empty{text-align:center;padding:40px;color:var(--gray-500);font-size:0.85rem;}
        .form-card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);padding:24px;}
        .form-card h2{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;margin-bottom:20px;padding-bottom:14px;border-bottom:1px solid var(--gray-100);}
        .fg{margin-bottom:16px;}
        .fg label{display:block;font-size:0.8rem;font-weight:500;color:var(--gray-800);margin-bottom:6px;}
        .fg input,.fg select{width:100%;padding:11px 14px;border:1.5px solid var(--gray-100);border-radius:var(--radius);font-family:'DM Sans',sans-serif;font-size:0.88rem;color:var(--gray-800);background:var(--gray-50);outline:none;transition:border-color 0.2s;}
        .fg input:focus,.fg select:focus{border-color:var(--green-mid);background:var(--white);}
        .fg-row{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
        .hint{font-size:0.72rem;color:var(--gray-500);margin-top:4px;}
        .btn-submit{width:100%;padding:12px;background:var(--green-dark);color:var(--white);border:none;border-radius:var(--radius);font-family:'Syne',sans-serif;font-size:0.88rem;font-weight:700;cursor:pointer;transition:background 0.2s,transform 0.15s;box-shadow:0 4px 14px rgba(26,60,46,0.2);}
        .btn-submit:hover{background:var(--green-main);transform:translateY(-1px);}
        .btn-annuler{width:100%;padding:11px;background:var(--gray-100);color:var(--gray-500);border:none;border-radius:var(--radius);font-size:0.85rem;cursor:pointer;margin-top:8px;text-align:center;text-decoration:none;display:block;transition:background 0.2s;}
        .btn-annuler:hover{background:var(--gray-200);}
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
        <a href="enseignants.php" class="nav-item"><svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>Enseignants</a>
        <a href="etudiants.php" class="nav-item active"><svg viewBox="0 0 24 24"><path d="M22 10v6M2 10l10-5 10 5-10 5-10-5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>Etudiants</a>
    </div>
    <div class="sidebar-footer">
        <a href="../connection/logout.php"><svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>Deconnexion</a>
    </div>
</aside>

<div class="main">
    <header class="header">
        <div class="header-left">
            <h1>Gestion des etudiants</h1>
            <p>Ajouter, modifier et supprimer les comptes etudiants</p>
        </div>
        <div class="header-right">
            <div class="admin-info" style="text-align:right">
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
            <!-- TABLEAU -->
            <div class="card">
                <div class="card-header">
                    <h2>Liste des etudiants</h2>
                    <span class="badge"><?= count($etudiants) ?> etudiant(s)</span>
                </div>
                <?php if (empty($etudiants)): ?>
                <div class="empty">Aucun etudiant enregistre.</div>
                <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Etudiant</th>
                            <th>Matricule</th>
                            <th>Filiere</th>
                            <th>Niveau</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($etudiants as $e): ?>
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
                            <td><span class="matricule"><?= htmlspecialchars($e['matricule']) ?></span></td>
                            <td><span class="badge-filiere"><?= htmlspecialchars($e['nom_filiere'] ?? '—') ?></span></td>
                            <td><span class="badge-niveau"><?= htmlspecialchars($e['nom_niveau'] ?? '—') ?></span></td>
                            <td>
                                <div class="actions">
                                    <a href="?modifier=<?= $e['id_etudiant'] ?>" class="btn-edit">Modifier</a>
                                    <a href="?supprimer=<?= $e['id_etudiant'] ?>" class="btn-delete" onclick="return confirm('Supprimer cet etudiant ?')">Supprimer</a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>

            <!-- FORMULAIRE -->
            <div class="form-card">
                <h2><?= $etu_edit ? "Modifier l'etudiant" : 'Ajouter un etudiant' ?></h2>
                <form method="POST">
                    <input type="hidden" name="action" value="<?= $etu_edit ? 'modifier' : 'ajouter' ?>">
                    <?php if ($etu_edit): ?><input type="hidden" name="id_etudiant" value="<?= $etu_edit['id_etudiant'] ?>"><?php endif; ?>

                    <div class="fg-row">
                        <div class="fg">
                            <label>Nom *</label>
                            <input type="text" name="nom" placeholder="ex : Dupont" value="<?= htmlspecialchars($etu_edit['nom'] ?? '') ?>" required>
                        </div>
                        <div class="fg">
                            <label>Prenom *</label>
                            <input type="text" name="prenom" placeholder="ex : Jean" value="<?= htmlspecialchars($etu_edit['prenom'] ?? '') ?>" required>
                        </div>
                    </div>

                    <div class="fg">
                        <label>Email *</label>
                        <input type="email" name="email" placeholder="ex : jean@univ.cm" value="<?= htmlspecialchars($etu_edit['email'] ?? '') ?>" required>
                    </div>

                    <div class="fg">
                        <label>Matricule *</label>
                        <input type="text" name="matricule" placeholder="ex : ETU2024001" value="<?= htmlspecialchars($etu_edit['matricule'] ?? '') ?>" required>
                    </div>

                    <div class="fg-row">
                        <div class="fg">
                            <label>Filiere</label>
                            <select name="id_filiere">
                                <option value="">-- Choisir --</option>
                                <?php foreach ($filieres as $f): ?>
                                <option value="<?= $f['id_filiere'] ?>" <?= (isset($etu_edit['id_filiere']) && $etu_edit['id_filiere'] == $f['id_filiere']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($f['nom_filiere']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="fg">
                            <label>Niveau</label>
                            <select name="id_niveau">
                                <option value="">-- Choisir --</option>
                                <?php foreach ($niveaux as $n): ?>
                                <option value="<?= $n['id_niveau'] ?>" <?= (isset($etu_edit['id_niveau']) && $etu_edit['id_niveau'] == $n['id_niveau']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($n['nom_niveau']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="fg">
                        <label>Mot de passe <?= $etu_edit ? '' : '*' ?></label>
                        <input type="password" name="mot_de_passe" placeholder="<?= $etu_edit ? 'Laisser vide pour ne pas changer' : 'Mot de passe initial' ?>" <?= $etu_edit ? '' : 'required' ?>>
                        <?php if ($etu_edit): ?><div class="hint">Laisser vide pour conserver l'ancien mot de passe</div><?php endif; ?>
                    </div>

                    <button type="submit" class="btn-submit"><?= $etu_edit ? 'Enregistrer les modifications' : "Ajouter l'etudiant" ?></button>
                    <?php if ($etu_edit): ?><a href="etudiants.php" class="btn-annuler">Annuler</a><?php endif; ?>
                </form>
            </div>
        </div>
    </div>
</div>
</body>
</html>