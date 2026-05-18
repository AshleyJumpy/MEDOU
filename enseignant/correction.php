<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'enseignant') {
    header('Location: ../connection/login.php');
    exit();
}
require_once '../config/database.php';

$enseignant = $_SESSION['user'];
$message = '';
$erreur = '';

// Récupérer l'ID de la copie
$id_copie = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id_copie) {
    header('Location: copies.php');
    exit();
}

// Récupérer la copie + étudiant + évaluation
$stmt = $pdo->prepare("
    SELECT c.*, 
           e.nom AS etudiant_nom, e.prenom AS etudiant_prenom, e.matricule,
           ev.titre AS eval_titre, ev.bareme, ev.id_evaluation,
           m.nom_matiere
    FROM copie c
    JOIN etudiant e ON c.id_etudiant = e.id_etudiant
    JOIN evaluation ev ON c.id_evaluation = ev.id_evaluation
    JOIN matiere m ON ev.id_matiere = m.id_matiere
    WHERE c.id_copie = :id
");
$stmt->execute([':id' => $id_copie]);
$copie = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$copie) {
    header('Location: copies.php');
    exit();
}

// Récupérer les critères de la grille
$stmt2 = $pdo->prepare("
    SELECT * FROM grille_evaluation
    WHERE id_evaluation = :id_eval
    ORDER BY ordre ASC
");
$stmt2->execute([':id_eval' => $copie['id_evaluation']]);
$criteres = $stmt2->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les corrections déjà faites
$stmt3 = $pdo->prepare("
    SELECT * FROM correction_critere
    WHERE id_copie = :id_copie
");
$stmt3->execute([':id_copie' => $id_copie]);
$corrections_existantes = [];
foreach ($stmt3->fetchAll(PDO::FETCH_ASSOC) as $corr) {
    $corrections_existantes[$corr['id_critere']] = $corr;
}

// Traitement de la soumission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['soumettre_correction'])) {
    try {
        $note_totale = 0;
        $pdo->beginTransaction();

        // Supprimer les anciennes corrections
        $pdo->prepare("DELETE FROM correction_critere WHERE id_copie = ?")->execute([$id_copie]);

        foreach ($criteres as $critere) {
            $niveau = $_POST['niveau_' . $critere['id_critere']] ?? 'faible';
            $commentaire = $_POST['commentaire_' . $critere['id_critere']] ?? '';

            // Déterminer les points selon le niveau
            switch ($niveau) {
                case 'excellent': $points = $critere['pts_excellent']; break;
                case 'bien':      $points = $critere['pts_bien']; break;
                case 'moyen':     $points = $critere['pts_moyen']; break;
                default:          $points = $critere['pts_faible']; break;
            }
            $note_totale += $points;

            $stmt_ins = $pdo->prepare("
                INSERT INTO correction_critere (id_copie, id_critere, niveau, points_obtenus, commentaire)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt_ins->execute([$id_copie, $critere['id_critere'], $niveau, $points, $commentaire]);
        }

        // Commentaire global + note finale
        $commentaire_global = $_POST['commentaire_global'] ?? '';
        $stmt_upd = $pdo->prepare("
            UPDATE copie SET note = ?, statut = 'corrige', commentaire_correcteur = ?
            WHERE id_copie = ?
        ");
        $stmt_upd->execute([$note_totale, $commentaire_global, $id_copie]);

        $pdo->commit();
        $message = "Correction enregistrée ! Note : $note_totale / {$copie['bareme']}";

        // Recharger les corrections
        $stmt3->execute([':id_copie' => $id_copie]);
        $corrections_existantes = [];
        foreach ($stmt3->fetchAll(PDO::FETCH_ASSOC) as $corr) {
            $corrections_existantes[$corr['id_critere']] = $corr;
        }

    } catch (Exception $e) {
        $pdo->rollBack();
        $erreur = "Erreur : " . $e->getMessage();
    }
}

// Calcul note actuelle
$note_actuelle = 0;
foreach ($corrections_existantes as $corr) {
    $note_actuelle += $corr['points_obtenus'];
}

// Extension du fichier copie
$ext = strtolower(pathinfo($copie['fichier_copie'] ?? '', PATHINFO_EXTENSION));
$type_label = in_array($ext, ['pdf']) ? 'PDF' : (in_array($ext, ['doc','docx']) ? 'Word' : 'Image');
$type_color = $ext === 'pdf' ? '#e74c3c' : (in_array($ext, ['doc','docx']) ? '#2980b9' : '#8e44ad');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Correction – PEEL</title>
<style>
  :root {
    --vert:        #2e7d32;
    --vert-clair:  #43a047;
    --vert-pale:   #e8f5e9;
    --blanc:       #ffffff;
    --gris-bg:     #f4f6f8;
    --gris-border: #dde3ea;
    --texte:       #1a2332;
    --texte-2:     #5a6a7e;
    --sidebar-w:   240px;
    --rouge:       #e53935;
    --jaune:       #f9a825;
    --bleu:        #1976d2;
    --vert-niv:    #2e7d32;
    --rayon:       10px;
    --ombre:       0 2px 8px rgba(0,0,0,.08);
  }
  * { margin:0; padding:0; box-sizing:border-box; }
  body { font-family:'Segoe UI',Arial,sans-serif; background:var(--gris-bg); color:var(--texte); display:flex; min-height:100vh; }

  /* ── Sidebar ── */
  .sidebar {
    width:var(--sidebar-w); background:var(--vert); color:#fff;
    display:flex; flex-direction:column; position:fixed; top:0; left:0; height:100vh; z-index:100;
  }
  .sidebar-logo {
    padding:20px 16px 14px; display:flex; align-items:center; gap:10px;
    border-bottom:1px solid rgba(255,255,255,.15);
  }
  .logo-svg { width:36px; height:36px; flex-shrink:0; }
  .logo-text { font-size:1.3rem; font-weight:700; letter-spacing:.5px; }
  .logo-sub { font-size:.62rem; opacity:.75; letter-spacing:1px; text-transform:uppercase; margin-top:1px; }
  .sidebar nav { flex:1; padding:12px 0; overflow-y:auto; }
  .nav-section { font-size:.65rem; font-weight:700; letter-spacing:1.5px; text-transform:uppercase;
    color:rgba(255,255,255,.5); padding:14px 18px 4px; }
  .nav-item { display:flex; align-items:center; gap:10px; padding:9px 18px; font-size:.88rem;
    color:rgba(255,255,255,.85); text-decoration:none; transition:.15s; border-left:3px solid transparent; }
  .nav-item:hover { background:rgba(255,255,255,.12); color:#fff; }
  .nav-item.active { background:rgba(255,255,255,.15); color:#fff; border-left-color:#a5d6a7; font-weight:600; }
  .nav-item svg { width:16px; height:16px; opacity:.8; flex-shrink:0; }
  .sidebar-footer { padding:14px 16px; border-top:1px solid rgba(255,255,255,.15); font-size:.78rem; opacity:.75; }

  /* ── Main ── */
  .main { margin-left:var(--sidebar-w); flex:1; display:flex; flex-direction:column; }
  .topbar {
    background:var(--blanc); border-bottom:1px solid var(--gris-border);
    padding:0 28px; height:60px; display:flex; align-items:center; justify-content:space-between;
    position:sticky; top:0; z-index:50;
  }
  .topbar-left { display:flex; align-items:center; gap:12px; }
  .breadcrumb { display:flex; align-items:center; gap:6px; font-size:.83rem; color:var(--texte-2); }
  .breadcrumb a { color:var(--vert); text-decoration:none; }
  .breadcrumb a:hover { text-decoration:underline; }
  .page-title { font-size:1.05rem; font-weight:700; color:var(--texte); }
  .topbar-right { display:flex; align-items:center; gap:14px; }
  .user-chip { display:flex; align-items:center; gap:8px; background:var(--vert-pale);
    padding:5px 12px; border-radius:20px; font-size:.83rem; font-weight:600; color:var(--vert); }
  .avatar-sm { width:28px; height:28px; border-radius:50%; background:var(--vert);
    color:#fff; display:flex; align-items:center; justify-content:center; font-size:.75rem; font-weight:700; }

  .content { padding:28px; flex:1; }

  /* ── Alerts ── */
  .alert { padding:12px 18px; border-radius:var(--rayon); margin-bottom:20px; font-size:.9rem; display:flex; align-items:center; gap:10px; }
  .alert-success { background:#e8f5e9; color:#2e7d32; border:1px solid #a5d6a7; }
  .alert-error   { background:#ffebee; color:#c62828; border:1px solid #ef9a9a; }

  /* ── En-tête copie ── */
  .header-copie {
    background:var(--blanc); border-radius:var(--rayon); box-shadow:var(--ombre);
    padding:20px 24px; margin-bottom:22px;
    display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px;
  }
  .header-copie-left h2 { font-size:1.1rem; font-weight:700; color:var(--texte); margin-bottom:4px; }
  .header-copie-left p { font-size:.85rem; color:var(--texte-2); }
  .header-meta { display:flex; gap:14px; align-items:center; flex-wrap:wrap; }
  .badge-type { padding:4px 12px; border-radius:20px; font-size:.75rem; font-weight:700; color:#fff; }
  .btn-voir-copie {
    display:inline-flex; align-items:center; gap:6px;
    background:var(--vert); color:#fff; padding:8px 16px; border-radius:8px;
    text-decoration:none; font-size:.85rem; font-weight:600; transition:.15s;
  }
  .btn-voir-copie:hover { background:var(--vert-clair); }

  /* ── Progression ── */
  .progression-bar-wrap { background:var(--blanc); border-radius:var(--rayon); box-shadow:var(--ombre); padding:16px 24px; margin-bottom:22px; }
  .progression-label { display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; }
  .progression-label span { font-size:.85rem; font-weight:600; }
  .note-display { font-size:1.4rem; font-weight:800; color:var(--vert); }
  .bar-bg { height:12px; background:var(--gris-bg); border-radius:6px; overflow:hidden; }
  .bar-fill { height:100%; background:linear-gradient(90deg,var(--vert),var(--vert-clair)); border-radius:6px; transition:width .5s ease; }

  /* ── Grille correction ── */
  .grille-grid { display:flex; flex-direction:column; gap:16px; }
  .critere-card {
    background:var(--blanc); border-radius:var(--rayon); box-shadow:var(--ombre);
    overflow:hidden; border:2px solid var(--gris-border); transition:.2s;
  }
  .critere-card.niveau-faible    { border-color:var(--rouge); }
  .critere-card.niveau-moyen     { border-color:var(--jaune); }
  .critere-card.niveau-bien      { border-color:var(--bleu); }
  .critere-card.niveau-excellent { border-color:var(--vert-niv); }

  .critere-header { padding:14px 20px; display:flex; align-items:center; justify-content:space-between; background:var(--gris-bg); }
  .critere-header h3 { font-size:.95rem; font-weight:700; }
  .critere-bareme { font-size:.8rem; color:var(--texte-2); }
  .critere-body { padding:16px 20px; }

  /* Boutons niveaux */
  .niveaux-btns { display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin-bottom:14px; }
  .niveau-btn {
    border:2px solid transparent; border-radius:8px; padding:10px 8px;
    cursor:pointer; text-align:center; transition:.15s; background:var(--gris-bg);
    font-family:inherit;
  }
  .niveau-btn .niv-label { display:block; font-size:.75rem; font-weight:700; text-transform:uppercase; letter-spacing:.5px; }
  .niveau-btn .niv-pts { display:block; font-size:1.1rem; font-weight:800; margin-top:2px; }
  .niveau-btn input[type=radio] { display:none; }

  /* Faible */
  .niveau-btn.faible { border-color:#ffcdd2; }
  .niveau-btn.faible .niv-label { color:var(--rouge); }
  .niveau-btn.faible .niv-pts   { color:var(--rouge); }
  .niveau-btn.faible.selected, .niveau-btn.faible:has(input:checked) {
    background:#ffebee; border-color:var(--rouge); box-shadow:0 0 0 3px rgba(229,57,53,.15);
  }
  /* Moyen */
  .niveau-btn.moyen { border-color:#fff9c4; }
  .niveau-btn.moyen .niv-label { color:#f57f17; }
  .niveau-btn.moyen .niv-pts   { color:#f57f17; }
  .niveau-btn.moyen.selected, .niveau-btn.moyen:has(input:checked) {
    background:#fffde7; border-color:var(--jaune); box-shadow:0 0 0 3px rgba(249,168,37,.15);
  }
  /* Bien */
  .niveau-btn.bien { border-color:#bbdefb; }
  .niveau-btn.bien .niv-label { color:var(--bleu); }
  .niveau-btn.bien .niv-pts   { color:var(--bleu); }
  .niveau-btn.bien.selected, .niveau-btn.bien:has(input:checked) {
    background:#e3f2fd; border-color:var(--bleu); box-shadow:0 0 0 3px rgba(25,118,210,.15);
  }
  /* Excellent */
  .niveau-btn.excellent { border-color:#c8e6c9; }
  .niveau-btn.excellent .niv-label { color:var(--vert-niv); }
  .niveau-btn.excellent .niv-pts   { color:var(--vert-niv); }
  .niveau-btn.excellent.selected, .niveau-btn.excellent:has(input:checked) {
    background:#e8f5e9; border-color:var(--vert-niv); box-shadow:0 0 0 3px rgba(46,125,50,.15);
  }

  .critere-commentaire { margin-top:4px; }
  .critere-commentaire label { font-size:.78rem; font-weight:600; color:var(--texte-2); display:block; margin-bottom:5px; }
  .critere-commentaire textarea {
    width:100%; padding:8px 12px; border:1px solid var(--gris-border); border-radius:7px;
    font-family:inherit; font-size:.85rem; resize:vertical; min-height:60px; outline:none;
    transition:.15s;
  }
  .critere-commentaire textarea:focus { border-color:var(--vert); box-shadow:0 0 0 3px rgba(46,125,50,.1); }

  /* ── Commentaire global ── */
  .global-card { background:var(--blanc); border-radius:var(--rayon); box-shadow:var(--ombre); padding:20px 24px; margin-top:16px; }
  .global-card h3 { font-size:.95rem; font-weight:700; margin-bottom:12px; }
  .global-card textarea {
    width:100%; padding:10px 14px; border:1px solid var(--gris-border); border-radius:7px;
    font-family:inherit; font-size:.9rem; resize:vertical; min-height:90px; outline:none; transition:.15s;
  }
  .global-card textarea:focus { border-color:var(--vert); box-shadow:0 0 0 3px rgba(46,125,50,.1); }

  /* ── Bouton soumettre ── */
  .submit-bar { background:var(--blanc); border-top:1px solid var(--gris-border); padding:16px 28px; display:flex; align-items:center; justify-content:space-between; position:sticky; bottom:0; z-index:40; }
  .note-preview { font-size:1rem; color:var(--texte-2); }
  .note-preview strong { color:var(--vert); font-size:1.3rem; }
  .btn-submit {
    background:var(--vert); color:#fff; border:none; padding:12px 32px; border-radius:8px;
    font-size:.95rem; font-weight:700; cursor:pointer; display:flex; align-items:center; gap:8px; transition:.15s;
  }
  .btn-submit:hover { background:var(--vert-clair); transform:translateY(-1px); }
  .btn-back {
    display:inline-flex; align-items:center; gap:6px; background:var(--gris-bg); color:var(--texte-2);
    padding:8px 16px; border-radius:8px; text-decoration:none; font-size:.85rem; font-weight:600;
    border:1px solid var(--gris-border); transition:.15s;
  }
  .btn-back:hover { background:var(--gris-border); }

  @media(max-width:768px){
    .niveaux-btns { grid-template-columns:repeat(2,1fr); }
    .sidebar { display:none; }
    .main { margin-left:0; }
  }
</style>
</head>
<body>

<!-- ══════════════ SIDEBAR ══════════════ -->
<aside class="sidebar">
  <div class="sidebar-logo">
    <svg class="logo-svg" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
      <rect width="40" height="40" rx="10" fill="rgba(255,255,255,0.15)"/>
      <path d="M8 30 L20 10 L32 30" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
      <path d="M13 22 L27 22" stroke="white" stroke-width="2.5" stroke-linecap="round"/>
      <circle cx="20" cy="10" r="3" fill="white"/>
    </svg>
    <div>
      <div class="logo-text">PEEL</div>
      <div class="logo-sub">Portail Éval.</div>
    </div>
  </div>
  <nav>
    <div class="nav-section">Menu</div>
    <a href="dashboard.php" class="nav-item">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
      Tableau de bord
    </a>
    <a href="evaluations.php" class="nav-item">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14,2 14,8 20,8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10,9 9,9 8,9"/></svg>
      Évaluations
    </a>
    <a href="copies.php" class="nav-item active">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      Copies
    </a>
  </nav>
  <div class="sidebar-footer">
    <?= htmlspecialchars($enseignant['prenom'] . ' ' . $enseignant['nom']) ?>
  </div>
</aside>

<!-- ══════════════ MAIN ══════════════ -->
<div class="main">
  <!-- Topbar -->
  <div class="topbar">
    <div class="topbar-left">
      <div class="breadcrumb">
        <a href="copies.php">Copies</a>
        <span>›</span>
        <span class="page-title">Correction</span>
      </div>
    </div>
    <div class="topbar-right">
      <div class="user-chip">
        <div class="avatar-sm"><?= strtoupper(substr($enseignant['prenom'],0,1).substr($enseignant['nom'],0,1)) ?></div>
        <?= htmlspecialchars($enseignant['prenom'].' '.$enseignant['nom']) ?>
      </div>
      <a href="../connection/logout.php" style="color:var(--texte-2);font-size:.83rem;text-decoration:none;">Déconnexion</a>
    </div>
  </div>

  <!-- Contenu -->
  <div class="content">

    <?php if ($message): ?>
    <div class="alert alert-success">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22,4 12,14.01 9,11.01"/></svg>
      <?= htmlspecialchars($message) ?>
    </div>
    <?php endif; ?>
    <?php if ($erreur): ?>
    <div class="alert alert-error">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <?= htmlspecialchars($erreur) ?>
    </div>
    <?php endif; ?>

    <!-- Header copie -->
    <div class="header-copie">
      <div class="header-copie-left">
        <h2>
          <?= htmlspecialchars($copie['etudiant_prenom'].' '.$copie['etudiant_nom']) ?>
          <span style="font-weight:400;color:var(--texte-2);font-size:.85rem;margin-left:8px;">(<?= htmlspecialchars($copie['matricule']) ?>)</span>
        </h2>
        <p><?= htmlspecialchars($copie['eval_titre']) ?> — <?= htmlspecialchars($copie['nom_matiere']) ?></p>
      </div>
      <div class="header-meta">
        <span class="badge-type" style="background:<?= $type_color ?>"><?= $type_label ?></span>
        <span style="font-size:.83rem;color:var(--texte-2);">Barème : <strong><?= $copie['bareme'] ?> pts</strong></span>
        <?php if (!empty($copie['fichier_copie'])): ?>
        <a href="../uploads/copies/<?= htmlspecialchars($copie['fichier_copie']) ?>" target="_blank" class="btn-voir-copie">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          Voir la copie
        </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Barre de progression -->
    <div class="progression-bar-wrap">
      <div class="progression-label">
        <span>Note calculée en temps réel</span>
        <span class="note-display" id="note-live"><?= $note_actuelle ?> / <?= $copie['bareme'] ?> pts</span>
      </div>
      <div class="bar-bg">
        <div class="bar-fill" id="bar-fill" style="width:<?= $copie['bareme'] > 0 ? round($note_actuelle/$copie['bareme']*100) : 0 ?>%"></div>
      </div>
    </div>

    <!-- Formulaire de correction -->
    <?php if (empty($criteres)): ?>
    <div style="background:var(--blanc);border-radius:var(--rayon);box-shadow:var(--ombre);padding:40px;text-align:center;color:var(--texte-2);">
      <p style="font-size:1rem;">Aucun critère défini pour cette évaluation.</p>
      <a href="grille.php?id=<?= $copie['id_evaluation'] ?>" style="color:var(--vert);font-weight:600;">→ Définir la grille de correction</a>
    </div>
    <?php else: ?>
    <form method="POST" id="form-correction">
      <div class="grille-grid">

        <?php foreach ($criteres as $critere):
          $corr = $corrections_existantes[$critere['id_critere']] ?? null;
          $niveau_actuel = $corr ? $corr['niveau'] : 'faible';
          $commentaire_actuel = $corr ? $corr['commentaire'] : '';
          $niveaux = [
            'faible'    => ['label'=>'Faible',    'pts'=>$critere['pts_faible'],    'class'=>'faible'],
            'moyen'     => ['label'=>'Moyen',     'pts'=>$critere['pts_moyen'],     'class'=>'moyen'],
            'bien'      => ['label'=>'Bien',      'pts'=>$critere['pts_bien'],      'class'=>'bien'],
            'excellent' => ['label'=>'Excellent', 'pts'=>$critere['pts_excellent'], 'class'=>'excellent'],
          ];
        ?>
        <div class="critere-card niveau-<?= $niveau_actuel ?>" id="card-<?= $critere['id_critere'] ?>">
          <div class="critere-header">
            <h3><?= htmlspecialchars($critere['nom_critere'] ?? $critere['intitule'] ?? 'Critère') ?></h3>
            <span class="critere-bareme">Barème : <?= $critere['points_max'] ?? $critere['bareme_critere'] ?> pts</span>
          </div>
          <div class="critere-body">
            <div class="niveaux-btns">
              <?php foreach ($niveaux as $key => $niv): ?>
              <label class="niveau-btn <?= $niv['class'] ?><?= $niveau_actuel === $key ? ' selected' : '' ?>">
                <input type="radio" name="niveau_<?= $critere['id_critere'] ?>"
                       value="<?= $key ?>"
                       data-critere="<?= $critere['id_critere'] ?>"
                       data-pts="<?= $niv['pts'] ?>"
                       data-bareme="<?= $copie['bareme'] ?>"
                       <?= $niveau_actuel === $key ? 'checked' : '' ?>>
                <span class="niv-label"><?= $niv['label'] ?></span>
                <span class="niv-pts"><?= $niv['pts'] ?> pts</span>
              </label>
              <?php endforeach; ?>
            </div>
            <div class="critere-commentaire">
              <label>Commentaire (optionnel)</label>
              <textarea name="commentaire_<?= $critere['id_critere'] ?>" placeholder="Remarque sur ce critère..."><?= htmlspecialchars($commentaire_actuel) ?></textarea>
            </div>
          </div>
        </div>
        <?php endforeach; ?>

        <!-- Commentaire global -->
        <div class="global-card">
          <h3>💬 Appréciation générale</h3>
          <textarea name="commentaire_global" placeholder="Commentaire global sur la copie..."><?= htmlspecialchars($copie['commentaire_correcteur'] ?? '') ?></textarea>
        </div>

      </div>

      <!-- Barre de soumission -->
      <div class="submit-bar">
        <div style="display:flex;align-items:center;gap:16px;">
          <a href="copies.php" class="btn-back">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15,18 9,12 15,6"/></svg>
            Retour
          </a>
          <div class="note-preview">Note : <strong id="note-preview"><?= $note_actuelle ?></strong> / <?= $copie['bareme'] ?> pts</div>
        </div>
        <button type="submit" name="soumettre_correction" class="btn-submit">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v14a2 2 0 0 1-2 2z"/><polyline points="17,21 17,13 7,13 7,21"/><polyline points="7,3 7,8 15,8"/></svg>
          Enregistrer la correction
        </button>
      </div>
    </form>
    <?php endif; ?>

  </div><!-- /content -->
</div><!-- /main -->

<script>
// Calcul note en temps réel
const bareme = <?= (int)$copie['bareme'] ?>;

// Stocker les points actuels par critère
const pointsParCritere = {};

<?php foreach ($criteres as $critere):
  $corr = $corrections_existantes[$critere['id_critere']] ?? null;
  $pts_init = $corr ? $corr['points_obtenus'] : $critere['pts_faible'];
?>
pointsParCritere[<?= $critere['id_critere'] ?>] = <?= (float)$pts_init ?>;
<?php endforeach; ?>

function updateNote() {
  let total = 0;
  for (const k in pointsParCritere) total += pointsParCritere[k];
  total = Math.round(total * 100) / 100;

  document.getElementById('note-live').textContent    = total + ' / ' + bareme + ' pts';
  document.getElementById('note-preview').textContent = total;
  const pct = bareme > 0 ? Math.min(100, (total / bareme) * 100) : 0;
  document.getElementById('bar-fill').style.width = pct + '%';
}

// Écouter les changements de niveau
document.querySelectorAll('input[type=radio]').forEach(radio => {
  radio.addEventListener('change', function() {
    const idCritere = this.dataset.critere;
    const pts = parseFloat(this.dataset.pts);

    pointsParCritere[idCritere] = pts;
    updateNote();

    // Mettre à jour la couleur de la carte
    const card = document.getElementById('card-' + idCritere);
    card.className = 'critere-card niveau-' + this.value;

    // Mettre à jour les boutons selected
    const btns = card.querySelectorAll('.niveau-btn');
    btns.forEach(b => b.classList.remove('selected'));
    this.closest('.niveau-btn').classList.add('selected');
  });
});

updateNote();
</script>
</body>
</html>