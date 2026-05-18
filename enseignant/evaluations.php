<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'enseignant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$prof = $_SESSION['user'];
$id_prof = $prof['id'];

$message = '';
$erreur  = '';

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

// CRÉER une évaluation
if (isset($_POST['action']) && $_POST['action'] === 'creer') {
    $titre       = trim($_POST['titre'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $id_matiere  = $_POST['id_matiere'] ?? '';
    $bareme      = (int)($_POST['bareme'] ?? 20);

    if (empty($titre) || empty($id_matiere)) {
        $erreur = 'Le titre et la matiere sont obligatoires.';
    } else {
        $fichier_epreuve = null;
        if (isset($_FILES['fichier']) && $_FILES['fichier']['error'] === 0) {
            $ext = strtolower(pathinfo($_FILES['fichier']['name'], PATHINFO_EXTENSION));
            $autorise = ['pdf','doc','docx','jpg','jpeg','png','gif'];
            if (!in_array($ext, $autorise)) {
                $erreur = 'Format non autorise. Utilisez PDF, Word ou image.';
            } else {
                $dossier = '../assets/uploads/epreuves/';
                if (!is_dir($dossier)) mkdir($dossier, 0777, true);
                $nom_fichier = 'epreuve_' . time() . '_' . uniqid() . '.' . $ext;
                if (move_uploaded_file($_FILES['fichier']['tmp_name'], $dossier . $nom_fichier)) {
                    $fichier_epreuve = $nom_fichier;
                } else {
                    $erreur = 'Erreur lors de l\'upload du fichier.';
                }
            }
        }

        if (empty($erreur)) {
            try {
                $pdo->prepare("
                    INSERT INTO evaluation (titre, description, bareme, fichier_epreuve, id_matiere, id_enseignant, statut)
                    VALUES (?, ?, ?, ?, ?, ?, 'brouillon')
                ")->execute([$titre, $description, $bareme, $fichier_epreuve, $id_matiere, $id_prof]);
                $id_nouvelle = $pdo->lastInsertId();
                header('Location: grille.php?id=' . $id_nouvelle . '&nouveau=1');
                exit();
            } catch (PDOException $e) {
                $erreur = 'Erreur lors de la creation : ' . $e->getMessage();
            }
        }
    }
}

// PUBLIER
if (isset($_GET['publier'])) {
    $id_eval = (int)$_GET['publier'];
    $pdo->prepare("UPDATE evaluation SET statut='publiee' WHERE id_evaluation=? AND id_enseignant=?")
        ->execute([$id_eval, $id_prof]);
    $message = 'Evaluation publiee. Les etudiants peuvent maintenant la voir.';
}

// DÉPUBLIER
if (isset($_GET['depublier'])) {
    $id_eval = (int)$_GET['depublier'];
    $pdo->prepare("UPDATE evaluation SET statut='brouillon' WHERE id_evaluation=? AND id_enseignant=?")
        ->execute([$id_eval, $id_prof]);
    $message = 'Evaluation remise en brouillon.';
}

// SUPPRIMER
if (isset($_GET['supprimer'])) {
    $id_eval = (int)$_GET['supprimer'];
    $stmt = $pdo->prepare("SELECT fichier_epreuve FROM evaluation WHERE id_evaluation=? AND id_enseignant=?");
    $stmt->execute([$id_eval, $id_prof]);
    $ev = $stmt->fetch();
    if ($ev && $ev['fichier_epreuve']) {
        @unlink('../assets/uploads/epreuves/' . $ev['fichier_epreuve']);
    }
    $pdo->prepare("DELETE FROM evaluation WHERE id_evaluation=? AND id_enseignant=?")->execute([$id_eval, $id_prof]);
    $message = 'Evaluation supprimee.';
}

// Liste des évaluations de ce prof
$stmt = $pdo->prepare("
    SELECT ev.*, m.nom_matiere, f.nom_filiere, n.nom_niveau,
           COUNT(DISTINCT c.id_copie) as nb_copies
    FROM evaluation ev
    JOIN matiere m ON ev.id_matiere = m.id_matiere
    JOIN filiere f ON m.id_filiere = f.id_filiere
    JOIN niveau n ON m.id_niveau = n.id_niveau
    LEFT JOIN copie c ON c.id_evaluation = ev.id_evaluation
    WHERE ev.id_enseignant = ?
    GROUP BY ev.id_evaluation
    ORDER BY ev.id_evaluation DESC
");
$stmt->execute([$id_prof]);
$evaluations = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Mes Evaluations</title>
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
        .alert{padding:12px 16px;border-radius:var(--radius);font-size:0.85rem;margin-bottom:24px;}
        .alert-success{background:var(--green-pale);color:var(--green-dark);border:1px solid var(--green-light);}
        .alert-error{background:#fff5f5;color:#c53030;border:1px solid #fed7d7;}
        .layout{display:grid;grid-template-columns:1fr 360px;gap:24px;align-items:start;}
        .card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);overflow:hidden;}
        .card-header{padding:20px 24px;border-bottom:1px solid var(--gray-100);display:flex;align-items:center;justify-content:space-between;}
        .card-header h2{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;}
        .badge{padding:3px 10px;border-radius:20px;font-size:0.72rem;font-weight:600;}
        .badge-green{background:var(--green-pale);color:var(--green-dark);}
        .badge-gray{background:var(--gray-100);color:var(--gray-500);}
        .badge-blue{background:#eff6ff;color:#1d4ed8;}
        .badge-orange{background:#fff7ed;color:#ea580c;}
        table{width:100%;border-collapse:collapse;}
        thead th{padding:11px 20px;text-align:left;font-size:0.72rem;font-weight:600;color:var(--gray-500);text-transform:uppercase;letter-spacing:0.8px;background:var(--gray-50);border-bottom:1px solid var(--gray-100);}
        tbody td{padding:13px 20px;font-size:0.85rem;border-bottom:1px solid var(--gray-100);vertical-align:middle;}
        tbody tr:last-child td{border-bottom:none;}
        tbody tr:hover{background:var(--gray-50);}
        .empty{text-align:center;padding:40px;color:var(--gray-500);font-size:0.85rem;}
        .actions{display:flex;gap:6px;flex-wrap:wrap;}
        .btn-sm{padding:5px 11px;border-radius:6px;font-size:0.75rem;font-weight:500;text-decoration:none;border:none;cursor:pointer;transition:all 0.2s;white-space:nowrap;}
        .btn-green{background:var(--green-pale);color:var(--green-dark);}
        .btn-green:hover{background:var(--green-light);}
        .btn-blue{background:#eff6ff;color:#1d4ed8;}
        .btn-blue:hover{background:#dbeafe;}
        .btn-orange{background:#fff7ed;color:#ea580c;}
        .btn-orange:hover{background:#fed7aa;}
        .btn-red{background:#fff5f5;color:#c53030;}
        .btn-red:hover{background:#fed7d7;}
        .fichier-link{display:inline-flex;align-items:center;gap:4px;font-size:0.75rem;color:var(--green-main);text-decoration:none;}
        .fichier-link:hover{text-decoration:underline;}
        .fichier-link svg{width:12px;height:12px;stroke:currentColor;fill:none;stroke-width:2;}
        .form-card{background:var(--white);border-radius:14px;box-shadow:var(--shadow);padding:24px;}
        .form-card h2{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;margin-bottom:20px;padding-bottom:14px;border-bottom:1px solid var(--gray-100);}
        .fg{margin-bottom:16px;}
        .fg label{display:block;font-size:0.8rem;font-weight:500;color:var(--gray-800);margin-bottom:6px;}
        .fg input,.fg select,.fg textarea{width:100%;padding:11px 14px;border:1.5px solid var(--gray-100);border-radius:var(--radius);font-family:'DM Sans',sans-serif;font-size:0.88rem;color:var(--gray-800);background:var(--gray-50);outline:none;transition:border-color 0.2s;}
        .fg input:focus,.fg select:focus,.fg textarea:focus{border-color:var(--green-mid);background:var(--white);}
        .fg textarea{resize:vertical;min-height:80px;}
        .hint{font-size:0.72rem;color:var(--gray-500);margin-top:4px;}
        .upload-zone{border:2px dashed var(--gray-200);border-radius:var(--radius);padding:24px;text-align:center;cursor:pointer;transition:all 0.2s;background:var(--gray-50);}
        .upload-zone:hover,.upload-zone.dragover{border-color:var(--green-mid);background:var(--green-pale);}
        .upload-zone svg{width:32px;height:32px;stroke:var(--gray-500);fill:none;stroke-width:1.5;margin-bottom:8px;}
        .upload-zone p{font-size:0.82rem;color:var(--gray-500);}
        .upload-zone strong{color:var(--green-dark);}
        .upload-zone input{display:none;}
        .file-selected{font-size:0.8rem;color:var(--green-dark);font-weight:500;margin-top:8px;}
        .btn-submit{width:100%;padding:12px;background:var(--green-dark);color:var(--white);border:none;border-radius:var(--radius);font-family:'Syne',sans-serif;font-size:0.88rem;font-weight:700;cursor:pointer;transition:background 0.2s,transform 0.15s;box-shadow:0 4px 14px rgba(26,60,46,0.2);}
        .btn-submit:hover{background:var(--green-main);transform:translateY(-1px);}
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
        <a href="dashboard.php" class="nav-item">
            <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            Tableau de bord
        </a>
        <a href="evaluations.php" class="nav-item active">
            <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            Mes evaluations
        </a>
        <a href="copies.php" class="nav-item">
            <svg viewBox="0 0 24 24"><path d="M13 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V9z"/><polyline points="13 2 13 9 20 9"/></svg>
            Copies rendues
        </a>
    </div>
    <div class="sidebar-footer">
        <a href="../connection/logout.php"><svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>Deconnexion</a>
    </div>
</aside>

<div class="main">
    <header class="header">
        <div class="header-left">
            <h1>Mes evaluations</h1>
            <p>Creer et gerer vos evaluations</p>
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
        <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if ($erreur): ?><div class="alert alert-error"><?= htmlspecialchars($erreur) ?></div><?php endif; ?>

        <div class="layout">

            <!-- LISTE -->
            <div class="card">
                <div class="card-header">
                    <h2>Liste des evaluations</h2>
                    <span class="badge badge-green"><?= count($evaluations) ?> evaluation(s)</span>
                </div>
                <?php if (empty($evaluations)): ?>
                <div class="empty">Aucune evaluation. Creez-en une depuis le formulaire.</div>
                <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Evaluation</th>
                            <th>Matiere / Filiere / Niveau</th>
                            <th>Copies</th>
                            <th>Statut</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($evaluations as $ev): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($ev['titre']) ?></strong><br>
                                <?php if ($ev['fichier_epreuve']): ?>
                                <a href="../assets/uploads/epreuves/<?= htmlspecialchars($ev['fichier_epreuve']) ?>" target="_blank" class="fichier-link">
                                    <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                    Voir l'epreuve
                                </a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($ev['nom_matiere']) ?><br>
                                <span style="font-size:0.72rem;color:var(--gray-500)">
                                    <?= htmlspecialchars($ev['nom_filiere']) ?> — <?= htmlspecialchars($ev['nom_niveau']) ?>
                                </span>
                            </td>
                            <td><span class="badge badge-blue"><?= $ev['nb_copies'] ?></span></td>
                            <td>
                                <?php if (($ev['statut'] ?? '') === 'publiee'): ?>
                                    <span class="badge badge-green">Publiee</span>
                                <?php else: ?>
                                    <span class="badge badge-gray">Brouillon</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="grille.php?id=<?= $ev['id_evaluation'] ?>" class="btn-sm btn-orange">Grille</a>
                                    <a href="copies.php?id=<?= $ev['id_evaluation'] ?>" class="btn-sm btn-blue">Copies</a>
                                    <?php if (($ev['statut'] ?? '') === 'publiee'): ?>
                                        <a href="?depublier=<?= $ev['id_evaluation'] ?>" class="btn-sm btn-orange">Retirer</a>
                                    <?php else: ?>
                                        <a href="?publier=<?= $ev['id_evaluation'] ?>" class="btn-sm btn-green">Publier</a>
                                    <?php endif; ?>
                                    <a href="?supprimer=<?= $ev['id_evaluation'] ?>" class="btn-sm btn-red" onclick="return confirm('Supprimer cette evaluation ?')">Sup.</a>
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
                <h2>Nouvelle evaluation</h2>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="creer">

                    <div class="fg">
                        <label>Titre de l'evaluation *</label>
                        <input type="text" name="titre" placeholder="ex : Devoir sur les algorithmes" required>
                    </div>

                    <div class="fg">
                        <label>Description</label>
                        <textarea name="description" placeholder="Instructions supplementaires..."></textarea>
                    </div>

                    <div class="fg">
                        <label>Matiere *</label>
                        <select name="id_matiere" required>
                            <option value="">-- Choisir une matiere --</option>
                            <?php foreach ($matieres as $m): ?>
                            <option value="<?= $m['id_matiere'] ?>">
                                <?= htmlspecialchars($m['nom_matiere']) ?> — <?= htmlspecialchars($m['nom_filiere']) ?> (<?= htmlspecialchars($m['nom_niveau']) ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (empty($matieres)): ?>
                        <div class="hint" style="color:#c53030">Aucune matiere assignee. Contactez l'administrateur.</div>
                        <?php endif; ?>
                    </div>

                    <div class="fg">
                        <label>Bareme total (points)</label>
                        <input type="number" name="bareme" value="20" min="1" max="100">
                    </div>

                    <div class="fg">
                        <label>Fichier epreuve (PDF, Word, image)</label>
                        <div class="upload-zone" id="uploadZone" onclick="document.getElementById('fichierInput').click()">
                            <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            <p><strong>Cliquez pour choisir</strong> ou glissez votre fichier</p>
                            <p style="margin-top:4px">PDF, DOC, DOCX, JPG, PNG — max 10 Mo</p>
                            <div class="file-selected" id="fileName"></div>
                            <input type="file" id="fichierInput" name="fichier" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif">
                        </div>
                    </div>

                    <button type="submit" class="btn-submit" <?= empty($matieres) ? 'disabled' : '' ?>>
                        Creer et definir la grille
                    </button>
                </form>
            </div>

        </div>
    </div>
</div>

<script>
document.getElementById('fichierInput').addEventListener('change', function() {
    const name = this.files[0] ? this.files[0].name : '';
    document.getElementById('fileName').textContent = name ? '✓ ' + name : '';
});
const zone = document.getElementById('uploadZone');
zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('dragover'); });
zone.addEventListener('dragleave', () => zone.classList.remove('dragover'));
zone.addEventListener('drop', e => {
    e.preventDefault();
    zone.classList.remove('dragover');
    const file = e.dataTransfer.files[0];
    if (file) {
        document.getElementById('fichierInput').files = e.dataTransfer.files;
        document.getElementById('fileName').textContent = '✓ ' + file.name;
    }
});
</script>
</body>
</html>