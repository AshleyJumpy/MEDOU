<?php
session_start();
require_once '../config/database.php';

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $mdp   = trim($_POST['mot_de_passe'] ?? '');
    $role  = $_POST['role'] ?? '';

    if (empty($email) || empty($mdp) || empty($role)) {
        $erreur = 'Veuillez remplir tous les champs.';
    } else {
        $tables = [
            'admin'      => ['table' => 'administrateur', 'id' => 'id_admin'],
            'enseignant' => ['table' => 'enseignant',      'id' => 'id_enseignant'],
            'etudiant'   => ['table' => 'etudiant',        'id' => 'id_etudiant'],
        ];

        if (!array_key_exists($role, $tables)) {
            $erreur = 'Role invalide.';
        } else {
            $table  = $tables[$role]['table'];
            $id_col = $tables[$role]['id'];

            $stmt = $pdo->prepare("SELECT * FROM $table WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($mdp, $user['mot_de_passe'])) {
                $_SESSION['user'] = [
                    'id'     => $user[$id_col],
                    'nom'    => $user['nom'],
                    'prenom' => $user['prenom'],
                    'email'  => $user['email'],
                    'role'   => $role,
                ];
                if ($role === 'admin')          header('Location: ../admin/dashboard.php');
                elseif ($role === 'enseignant') header('Location: ../enseignant/dashboard.php');
                else                            header('Location: ../etudiant/dashboard.php');
                exit();
            } else {
                $erreur = 'Email ou mot de passe incorrect.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PEEL — Connexion</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=DM+Sans:ital,wght@0,300;0,400;0,500;1,400&display=swap" rel="stylesheet">
    <style>
        :root {
            --green-dark:  #1a3c2e;
            --green-main:  #2d6a4f;
            --green-mid:   #40916c;
            --green-light: #74c69d;
            --white:       #ffffff;
            --gray-50:     #f8fafb;
            --gray-100:    #f0f2f4;
            --gray-300:    #cdd5da;
            --gray-500:    #7a8a94;
            --gray-800:    #1e2a32;
            --radius:      10px;
            --shadow:      0 2px 10px rgba(0,0,0,0.08);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'DM Sans', sans-serif;
            min-height: 100vh;
            display: flex;
        }

        /* ── GAUCHE ── */
        .left {
            width: 45%;
            background: var(--green-dark);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 44px 48px;
            position: relative;
            overflow: hidden;
        }

        .left::before {
            content: '';
            position: absolute;
            width: 380px; height: 380px;
            background: radial-gradient(circle, rgba(64,145,108,0.3) 0%, transparent 70%);
            top: -100px; right: -100px;
            pointer-events: none;
        }

        .left::after {
            content: '';
            position: absolute;
            width: 260px; height: 260px;
            background: radial-gradient(circle, rgba(116,198,157,0.15) 0%, transparent 70%);
            bottom: 40px; left: -60px;
            pointer-events: none;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            position: relative;
            z-index: 1;
        }

        .brand-logo {
            width: 38px; height: 38px;
            background: var(--green-mid);
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
        }

        .brand-logo svg {
            width: 20px; height: 20px;
            fill: none; stroke: white;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .brand-name {
            font-family: 'Syne', sans-serif;
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--white);
            letter-spacing: 3px;
        }

        /* Hero */
        .hero {
            position: relative;
            z-index: 1;
        }

        .hero h2 {
            font-family: 'Syne', sans-serif;
            font-size: 2.2rem;
            font-weight: 800;
            color: var(--white);
            line-height: 1.25;
            margin-bottom: 16px;
        }

        .hero h2 span { color: var(--green-light); }

        .hero p {
            color: rgba(255,255,255,0.55);
            font-size: 0.88rem;
            line-height: 1.75;
            max-width: 300px;
            margin-bottom: 40px;
        }

        /* Citation */
        .citation-block {
            border-left: 3px solid var(--green-mid);
            padding: 20px 24px;
            background: rgba(255,255,255,0.05);
            border-radius: 0 10px 10px 0;
            position: relative;
        }

        .citation-block .guillemet {
            font-family: 'Syne', sans-serif;
            font-size: 3.5rem;
            color: var(--green-mid);
            line-height: 0.5;
            display: block;
            margin-bottom: 12px;
            opacity: 0.7;
        }

        .citation-block p {
            font-family: 'DM Sans', sans-serif;
            font-style: italic;
            font-size: 0.95rem;
            color: rgba(255,255,255,0.8);
            line-height: 1.65;
            margin-bottom: 14px;
        }

        .citation-block .auteur {
            font-family: 'Syne', sans-serif;
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--green-light);
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .left-foot {
            color: rgba(255,255,255,0.2);
            font-size: 0.72rem;
            position: relative;
            z-index: 1;
        }

        /* ── DROITE ── */
        .right {
            flex: 1;
            background: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 48px 52px;
        }

        .form-box {
            width: 100%;
            max-width: 360px;
            animation: up 0.45s ease both;
        }

        @keyframes up {
            from { opacity: 0; transform: translateY(18px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .form-box h3 {
            font-family: 'Syne', sans-serif;
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 4px;
        }

        .form-box .sub {
            color: var(--gray-500);
            font-size: 0.85rem;
            margin-bottom: 28px;
        }

        /* Roles */
        .roles {
            display: flex;
            gap: 5px;
            background: var(--gray-100);
            padding: 4px;
            border-radius: var(--radius);
            margin-bottom: 24px;
        }

        .rbtn {
            flex: 1;
            padding: 8px 4px;
            border: none;
            background: transparent;
            border-radius: 7px;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.78rem;
            font-weight: 500;
            color: var(--gray-500);
            cursor: pointer;
            transition: all 0.2s;
        }

        .rbtn.active {
            background: var(--white);
            color: var(--green-dark);
            font-weight: 700;
            box-shadow: var(--shadow);
        }

        /* Champs */
        .fg { margin-bottom: 16px; }

        .fg label {
            display: block;
            font-size: 0.8rem;
            font-weight: 500;
            color: var(--gray-800);
            margin-bottom: 6px;
        }

        .iw { position: relative; }

        .iw svg {
            position: absolute;
            left: 13px; top: 50%;
            transform: translateY(-50%);
            width: 15px; height: 15px;
            stroke: var(--gray-300);
            fill: none;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .iw input {
            width: 100%;
            padding: 12px 14px 12px 38px;
            border: 1.5px solid var(--gray-100);
            border-radius: var(--radius);
            font-family: 'DM Sans', sans-serif;
            font-size: 0.88rem;
            color: var(--gray-800);
            background: var(--gray-50);
            outline: none;
            transition: border-color 0.2s, background 0.2s;
        }

        .iw input:focus {
            border-color: var(--green-mid);
            background: var(--white);
        }

        .btn {
            width: 100%;
            padding: 13px;
            background: var(--green-dark);
            color: var(--white);
            border: none;
            border-radius: var(--radius);
            font-family: 'Syne', sans-serif;
            font-size: 0.9rem;
            font-weight: 700;
            letter-spacing: 0.5px;
            cursor: pointer;
            margin-top: 6px;
            transition: background 0.2s, transform 0.15s, box-shadow 0.2s;
            box-shadow: 0 4px 14px rgba(26,60,46,0.22);
        }

        .btn:hover {
            background: var(--green-main);
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(26,60,46,0.28);
        }

        .btn:active { transform: translateY(0); }

        .err {
            background: #fff5f5;
            border: 1.5px solid #fed7d7;
            color: #c53030;
            padding: 11px 14px;
            border-radius: var(--radius);
            font-size: 0.82rem;
            margin-bottom: 18px;
        }

        @media (max-width: 768px) {
            .left { display: none; }
            .right { padding: 32px 24px; }
        }
    </style>
</head>
<body>

<!-- GAUCHE -->
<div class="left">
    <div class="brand">
        <div class="brand-logo">
            <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
        </div>
        <span class="brand-name">PEEL</span>
    </div>

    <div class="hero">
        <h2>Evaluez.<br><span>Corrigez.</span><br>Publiez.</h2>
        <p>Le portail centralise pour la gestion des evaluations universitaires — simple, rapide et transparent.</p>

        <div class="citation-block">
            <span class="guillemet">"</span>
            <p>L'education est l'arme la plus puissante que vous puissiez utiliser pour changer le monde.</p>
            <span class="auteur"></span>
        </div>
    </div>

    <div class="left-foot">2026 PEEL — </div>
</div>

<!-- DROITE -->
<div class="right">
    <div class="form-box">
        <h3>Bienvennue</h3> 
        <p class="sub">Connectez-vous a votre espace</p>

        <?php if ($erreur): ?>
        <div class="err"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="role" id="rh" value="<?= htmlspecialchars($_POST['role'] ?? 'etudiant') ?>">

            <div class="roles">
                <button type="button" class="rbtn" onclick="setRole('admin',this)">Administrateur</button>
                <button type="button" class="rbtn" onclick="setRole('enseignant',this)">Enseignant</button>
                <button type="button" class="rbtn" onclick="setRole('etudiant',this)">Etudiant</button>
            </div>

            <div class="fg">
                <label>Adresse email</label>
                <div class="iw">
                    <svg viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="M2 7l10 7 10-7"/></svg>
                    <input type="email" name="email" placeholder="exemple@email.com"
                        value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                </div>
            </div>

            <div class="fg">
                <label>Mot de passe</label>
                <div class="iw">
                    <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                    <input type="password" name="mot_de_passe" placeholder="••••••••" required>
                </div>
            </div>

            <button type="submit" class="btn">Se connecter</button>
        </form>
    </div>
</div>

<script>
    function setRole(role, btn) {
        document.getElementById('rh').value = role;
        document.querySelectorAll('.rbtn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
    }
    document.addEventListener('DOMContentLoaded', () => {
        const v = document.getElementById('rh').value || 'etudiant';
        const btns = document.querySelectorAll('.rbtn');
        if (v === 'admin') btns[0].classList.add('active');
        else if (v === 'enseignant') btns[1].classList.add('active');
        else btns[2].classList.add('active');
    });
</script>
</body>
</html>