<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'etudiant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$etu    = $_SESSION['user'];
$id_etu = $etu['id'];
$message = '';
$erreur  = '';

$id_eval = intval($_GET['id'] ?? 0);

// Vérifier que l'évaluation existe et est publiée pour sa filière
$eval = null;
if ($id_eval) {
    $stmt = $pdo->prepare("
        SELECT ev.*, m.nom_matiere
        FROM evaluation ev
        JOIN matiere m ON ev.id_matiere = m.id_matiere
        JOIN etudiant et ON m.id_filiere = et.id_filiere
        WHERE ev.id_evaluation = ? AND et.id_etudiant = ? AND ev.statut = 'publie'
    ");
    $stmt->execute([$id_eval, $id_etu]);
    $eval = $stmt->fetch();
}

// Vérifier si déjà soumis
$deja_soumis = false;
if ($eval) {
    $stmt = $pdo->prepare("SELECT id_copie FROM copie WHERE id_evaluation = ? AND id_etudiant = ?");
    $stmt->execute([$id_eval, $id_etu]);
    $deja_soumis = (bool) $stmt->fetch();
}

// Traitement soumission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$deja_soumis) {
    $id_eval_f = intval($_POST['id_eval'] ?? 0);

    if (empty($_FILES['fichier_copie']['name'])) {
        $erreur = "Veuillez selectionner un fichier.";
    } else {
        $ext = strtolower(pathinfo($_FILES['fichier_copie']['name'], PATHINFO_EXTENSION));
        $allowed = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
        if (!in_array($ext, $allowed)) {
            $erreur = "Format non autorise. Utilisez PDF, Word ou image.";
        } else {
            $nom_fichier = 'copie_' . $id_etu . '_' . $id_eval_f . '_' . time() . '.' . $ext;
            $dest = '../assets/uploads/' . $nom_fichier;

            if (!is_dir('../assets/uploads/')) {
                mkdir('../assets/uploads/', 0777, true);
            }

            if (move_uploaded_file($_FILES['fichier_copie']['tmp_name'], $dest)) {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO copie (id_etudiant, id_evaluation, fichier_copie, statut, date_soumission)
                        VALUES (?, ?, ?, 'soumise', NOW())
                    ");
                    $stmt->execute([$id_etu, $id_eval_f, $nom_fichier]);
                    $message = "Votre copie a ete soumise avec succes !";
                    $deja_soumis = true;
                } catch (Exception $e) {
                    $erreur = "Erreur lors de la soumission : " . $e->getMessage();
                }
            } else {
                $erreur = "Erreur lors de l'upload du fichier.";
            }
        }
    }
}

// Toutes les évaluations disponibles (pour choisir si pas de ?id)
$stmt = $pdo->prepare("
    SELECT ev.*, m.nom_matiere,
           (SELECT COUNT(*) FROM copie c WHERE c.id_evaluation = ev.id_evaluation AND c.id_etudiant = ?) as deja_soumis
    FROM evaluation ev
    JOIN matiere m ON ev.id_matiere = m.id_matiere
    JOIN etudiant et ON m.id_filiere = et.id_filiere
    WHERE et.id_etudiant = ? AND ev.statut = 'publie'
    ORDER BY ev.id_evaluation DESC
");
$stmt->execute([$id_etu, $id_etu]);
$evals_dispo = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Soumettre un travail</title>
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
        .content{padding:32px;flex:1;}
        .alert{padding:12px 16px;border-radius:var(--radius);font-size:0.85rem;margin-bottom:20px;}
        .alert-success{background:var(--green-pale);color:var(--green-dark);}
        .alert-error{background:#fdecea;color:#c0392b;}

        .two-col{display:grid;grid-template-columns:1fr 380px;gap:24px;align-items:start;}

        /* Liste évaluations */
        .card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);overflow:hidden;}
        .card-header{padding:16px 24px;border-bottom:1px solid var(--gray-200);display:flex;align-items:center;justify-content:space-between;}
        .card-header h4{font-family:'Syne',sans-serif;font-size:0.95rem;font-weight:700;}
        table{width:100%;border-collapse:collapse;}
        thead th{background:var(--gray-50);padding:10px 20px;font-size:0.72rem;font-weight:600;color:var(--gray-500);text-align:left;text-transform:uppercase;letter-spacing:0.5px;}
        tbody td{padding:13px 20px;font-size:0.85rem;border-top:1px solid var(--gray-200);}
        tbody tr:hover{background:var(--gray-50);}
        .badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:0.72rem;font-weight:600;}
        .badge-blue{background:#e3f2fd;color:#1565c0;}
        .badge-green{background:var(--green-pale);color:var(--green-dark);}
        .badge-gray{background:var(--gray-100);color:var(--gray-500);}
        .btn-table{padding:5px 12px;border-radius:6px;font-size:0.75rem;font-weight:600;text-decoration:none;border:none;cursor:pointer;transition:all 0.2s;}
        .btn-soumettre{background:var(--green-pale);color:var(--green-dark);}
        .btn-soumettre:hover{background:var(--green-mid);color:white;}
        .btn-deja{background:var(--gray-100);color:var(--gray-500);cursor:default;}
        .empty{padding:40px;text-align:center;color:var(--gray-500);font-size:0.85rem;}

        /* Formulaire */
        .form-card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);overflow:hidden;}
        .form-header{padding:16px 24px;border-bottom:1px solid var(--gray-200);}
        .form-header h4{font-family:'Syne',sans-serif;font-size:0.95rem;font-weight:700;}
        .form-header p{font-size:0.78rem;color:var(--gray-500);margin-top:2px;}
        .form-body{padding:24px;}
        .form-group{margin-bottom:18px;}
        .form-group label{display:block;font-size:0.78rem;font-weight:600;margin-bottom:6px;}
        .required{color:#e74c3c;margin-left:2px;}
        .form-group select{width:100%;padding:9px 12px;border:1px solid var(--gray-200);border-radius:var(--radius);font-size:0.85rem;font-family:'DM Sans',sans-serif;color:var(--gray-800);outline:none;}
        .form-group select:focus{border-color:var(--green-mid);}

        /* Eval info box */
        .eval-info-box{background:var(--green-pale);border-radius:var(--radius);padding:14px 16px;margin-bottom:18px;}
        .eval-info-box h5{font-family:'Syne',sans-serif;font-size:0.88rem;font-weight:700;color:var(--green-dark);margin-bottom:4px;}
        .eval-info-box p{font-size:0.78rem;color:var(--green-main);}

        /* Upload zone */
        .upload-zone{border:2px dashed var(--gray-200);border-radius:var(--radius);padding:30px 20px;text-align:center;cursor:pointer;transition:all 0.2s;position:relative;}
        .upload-zone:hover{border-color:var(--green-mid);background:rgba(64,145,108,0.04);}
        .upload-zone input{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%;}
        .upload-zone svg{width:28px;height:28px;stroke:var(--gray-300);fill:none;stroke-width:1.5;stroke-linecap:round;stroke-linejoin:round;margin-bottom:10px;display:block;margin-inline:auto;}
        .upload-zone .uz-title{font-size:0.85rem;font-weight:600;color:var(--gray-800);margin-bottom:4px;}
        .upload-zone .uz-sub{font-size:0.75rem;color:var(--gray-500);}
        .upload-zone.has-file{border-color:var(--green-mid);background:var(--green-pale);}
        .upload-zone.has-file svg{stroke:var(--green-mid);}
        .upload-zone.has-file .uz-title{color:var(--green-dark);}

        .btn-submit{width:100%;padding:12px;background:var(--green-mid);color:white;border:none;border-radius:var(--radius);font-size:0.88rem;font-weight:600;cursor:pointer;transition:background 0.2s;font-family:'DM Sans',sans-serif;margin-top:4px;}
        .btn-submit:hover{background:var(--green-main);}

        .success-box{background:var(--green-pale);border-radius:14px;padding:40px;text-align:center;}
        .success-box svg{width:48px;height:48px;stroke:var(--green-mid);fill:none;stroke-width:1.5;stroke-linecap:round;stroke-linejoin:round;margin-bottom:14px;display:block;margin-inline:auto;}
        .success-box h4{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;color:var(--green-dark);margin-bottom:8px;}
        .success-box p{font-size:0.85rem;color:var(--green-main);margin-bottom:16px;}
        .success-box a{display:inline-block;padding:9px 20px;background:var(--green-dark);color:white;border-radius:var(--radius);text-decoration:none;font-size:0.85rem;font-weight:600;}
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
        <a href="evaluations.php" class="nav-item active">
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
            <h1>Soumettre un travail</h1>
            <p>Uploadez votre copie en PDF, Word ou image</p>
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
        <?php if ($erreur): ?><div class="alert alert-error"><?= htmlspecialchars($erreur) ?></div><?php endif; ?>

        <div class="two-col">

            <!-- Liste des épreuves -->
            <div class="card">
                <div class="card-header">
                    <h4>Epreuves disponibles</h4>
                </div>
                <?php if (empty($evals_dispo)): ?>
                    <div class="empty">Aucune epreuve disponible.</div>
                <?php else: ?>
                <table>
                    <thead>
                        <tr><th>Titre</th><th>Matiere</th><th>Type</th><th>Date</th><th>Epreuve</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($evals_dispo as $ev): ?>
                        <tr>
                            <td><?= htmlspecialchars($ev['titre']) ?></td>
                            <td><?= htmlspecialchars($ev['nom_matiere']) ?></td>
                            <td><span class="badge badge-blue"><?= htmlspecialchars($ev['type']) ?></span></td>
                            <td><?= $ev['date_epreuve'] ? date('d/m/Y', strtotime($ev['date_epreuve'])) : '—' ?></td>
                            <td>
                                <?php if (!empty($ev['fichier_epreuve'])): ?>
                                    <a href="../assets/uploads/<?= htmlspecialchars($ev['fichier_epreuve']) ?>" target="_blank" style="color:var(--green-mid);font-size:0.78rem;font-weight:600;">Telecharger</a>
                                <?php else: ?>
                                    <span style="color:var(--gray-500);font-size:0.78rem;">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($ev['deja_soumis']): ?>
                                    <span class="btn-table btn-deja">Deja soumis</span>
                                <?php else: ?>
                                    <a href="soumettre.php?id=<?= $ev['id_evaluation'] ?>" class="btn-table btn-soumettre">Soumettre</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>

            <!-- Formulaire soumission -->
            <div class="form-card">
                <div class="form-header">
                    <h4>Deposer ma copie</h4>
                    <p>Formats acceptes : PDF, DOC, DOCX, JPG, PNG</p>
                </div>
                <div class="form-body">

                    <?php if ($deja_soumis && $message): ?>
                        <div class="success-box">
                            <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                            <h4>Copie soumise !</h4>
                            <p>Votre travail a ete envoye avec succes. Attendez la correction de votre enseignant.</p>
                            <a href="dashboard.php">Retour au tableau de bord</a>
                        </div>

                    <?php elseif ($deja_soumis && !$message): ?>
                        <div class="success-box">
                            <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                            <h4>Deja soumis</h4>
                            <p>Vous avez deja soumis votre copie pour cette evaluation.</p>
                            <a href="evaluations.php">Voir mes epreuves</a>
                        </div>

                    <?php else: ?>
                        <?php if ($eval): ?>
                            <div class="eval-info-box">
                                <h5><?= htmlspecialchars($eval['titre']) ?></h5>
                                <p><?= htmlspecialchars($eval['nom_matiere']) ?> &mdash; Bareme : <?= $eval['bareme_total'] ?> pts</p>
                            </div>
                        <?php endif; ?>

                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="id_eval" value="<?= $id_eval ?>">

                            <?php if (!$id_eval): ?>
                            <div class="form-group">
                                <label>Choisir l'evaluation <span class="required">*</span></label>
                                <select name="id_eval" required onchange="window.location='soumettre.php?id='+this.value">
                                    <option value="">-- Selectionnez --</option>
                                    <?php foreach ($evals_dispo as $ev): ?>
                                        <?php if (!$ev['deja_soumis']): ?>
                                        <option value="<?= $ev['id_evaluation'] ?>"><?= htmlspecialchars($ev['titre']) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php endif; ?>

                            <div class="form-group">
                                <label>Votre copie <span class="required">*</span></label>
                                <div class="upload-zone" id="uploadZone">
                                    <input type="file" name="fichier_copie" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required onchange="majUpload(this)">
                                    <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                    <div class="uz-title" id="uzTitle">Glissez votre fichier ici ou cliquez</div>
                                    <div class="uz-sub">PDF, DOC, DOCX, JPG, PNG — Max 10 Mo</div>
                                </div>
                            </div>

                            <button type="submit" class="btn-submit">Soumettre ma copie</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
function majUpload(input) {
    const zone = document.getElementById('uploadZone');
    const titre = document.getElementById('uzTitle');
    if (input.files && input.files[0]) {
        titre.textContent = input.files[0].name;
        zone.classList.add('has-file');
    }
}
</script>
</body>
</html>