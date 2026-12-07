<?php
session_start();

// Auto-resolve db.php whether config/ is inside booking/ or one folder above
$dbPath = file_exists(__DIR__ . '/config/db.php')
    ? __DIR__ . '/config/db.php'
    : __DIR__ . '/../config/db.php';
require_once $dbPath;

// 1. Fetch Specialties with Active Doctor Counts
$specialites = [];
$sqlSpec = "SELECT s.ID_Specialite, s.Nom_Specialite, s.Description,
                   COUNT(m.ID_Medecin) AS Nb_Medecins
            FROM Specialite s
            LEFT JOIN Medecin m ON s.ID_Specialite = m.FK_ID_Specialite AND m.Affectation = 'Active'
            GROUP BY s.ID_Specialite
            ORDER BY s.Nom_Specialite ASC";
$resSpec = $conn->query($sqlSpec);
while ($row = $resSpec->fetch_assoc()) {
    $specialites[] = $row;
}

// 2. Fetch Active Doctors joined with Specialty
$medecins = [];
$sqlMed = "SELECT m.ID_Medecin, m.Nom, m.Prenom, m.Email, m.Telephone,
                  s.ID_Specialite, s.Nom_Specialite
           FROM Medecin m
           INNER JOIN Specialite s ON m.FK_ID_Specialite = s.ID_Specialite
           WHERE m.Affectation = 'Active'
           ORDER BY m.Nom ASC";
$resMed = $conn->query($sqlMed);
while ($row = $resMed->fetch_assoc()) {
    $medecins[] = $row;
}

// 3. Patient Portal Lookup (Vue_Patients_Avec_Age, Dossier_Medical, Rendez_Vous, Facture)
$portalPatient  = null;
$portalDossier  = null;
$portalRdvs     = [];
$portalFactures = [];
$portalSearched = false;

if (!empty($_GET['portal_tel'])) {
    $portalSearched = true;
    $tel = trim($_GET['portal_tel']);

    $stmtP = $conn->prepare("SELECT * FROM Vue_Patients_Avec_Age WHERE Telephone = ?");
    $stmtP->bind_param("s", $tel);
    $stmtP->execute();
    $portalPatient = $stmtP->get_result()->fetch_assoc();

    if ($portalPatient) {
        $pid = (int) $portalPatient['ID_Patient'];

        $stmtD = $conn->prepare("SELECT * FROM Dossier_Medical WHERE FK_ID_Patient = ?");
        $stmtD->bind_param("i", $pid);
        $stmtD->execute();
        $portalDossier = $stmtD->get_result()->fetch_assoc();

        $stmtR = $conn->prepare(
            "SELECT r.Date_Heure, r.Motif, r.Statut, m.Nom AS MedNom, m.Prenom AS MedPrenom, s.Nom_Specialite
             FROM Rendez_Vous r
             JOIN Medecin m ON r.FK_ID_Medecin = m.ID_Medecin
             JOIN Specialite s ON m.FK_ID_Specialite = s.ID_Specialite
             WHERE r.FK_ID_Patient = ?
             ORDER BY r.Date_Heure DESC LIMIT 5"
        );
        $stmtR->bind_param("i", $pid);
        $stmtR->execute();
        $portalRdvs = $stmtR->get_result()->fetch_all(MYSQLI_ASSOC);

        $stmtF = $conn->prepare(
            "SELECT ID_Facture, Montant, Date_Facture, Mode_De_Paiement, Statut
             FROM Facture WHERE FK_ID_Patient = ? ORDER BY Date_Facture DESC LIMIT 5"
        );
        $stmtF->bind_param("i", $pid);
        $stmtF->execute();
        $portalFactures = $stmtF->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

// Helper for Specialty SVG icon + subtle accent tint
function getSpecialtyVisual(string $name): array {
    $lower = mb_strtolower($name, 'UTF-8');
    if (str_contains($lower, 'cardio')) {
        return ['color' => '#e11d48', 'bg' => 'rgba(225,29,72,0.1)', 'model' => 'heart',
                'svg' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>'];
    }
    if (str_contains($lower, 'neuro')) {
        return ['color' => '#7c3aed', 'bg' => 'rgba(124,58,237,0.1)', 'model' => 'neuro',
                'svg' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/>'];
    }
    if (str_contains($lower, 'ortho')) {
        return ['color' => '#0284c7', 'bg' => 'rgba(2,132,199,0.1)', 'model' => 'dna',
                'svg' => '<path d="M17 10c.7-.7 1.69 0 2.5 0a2.5 2.5 0 1 0 0-5 .5.5 0 0 1-.5-.5 2.5 2.5 0 1 0-5 0c0 .81.7 1.8 0 2.5l-7 7c-.7.7-1.69 0-2.5 0a2.5 2.5 0 0 0 0 5c.28 0 .5.22.5.5a2.5 2.5 0 1 0 5 0c0-.81-.7-1.8 0-2.5Z"/>'];
    }
    if (str_contains($lower, 'pédia') || str_contains($lower, 'pedia')) {
        return ['color' => '#d97706', 'bg' => 'rgba(217,119,6,0.1)', 'model' => 'dna',
                'svg' => '<path d="M9 12h.01M15 12h.01M10 16c.5.3 1.2.5 2 .5s1.5-.2 2-.5"/><circle cx="12" cy="12" r="9"/>'];
    }
    return ['color' => '#0d9488', 'bg' => 'rgba(13,148,136,0.1)', 'model' => 'dna',
            'svg' => '<path d="M11 2v2M5 2v2M5 3H4a2 2 0 0 0-2 2v4a6 6 0 0 0 12 0V5a2 2 0 0 0-2-2h-1M8 15a6 6 0 0 0 12 0v-3"/><circle cx="20" cy="10" r="2"/>'];
}

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>CHU Atlas Santé — Médecine de Précision &amp; Parcours Patient</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Newsreader:ital,opsz,wght@0,6..72,500;0,6..72,600;1,6..72,500&display=swap" rel="stylesheet">
  <!-- Three.js for Interactive 3D Medical Models -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
  <style>
    :root {
      --bg: #f5f7fb;
      --surface: #ffffff;
      --glass: rgba(255, 255, 255, 0.72);
      --glass-border: rgba(255, 255, 255, 0.65);
      --obsidian: #07111f;
      --obsidian-2: #0d1d33;
      --primary: #0d9488;
      --primary-bright: #14b8a6;
      --cyan: #0ea5e9;
      --text: #0f172a;
      --muted: #64748b;
      --border: rgba(15, 23, 42, 0.08);
      --shadow-sm: 0 4px 20px rgba(15, 23, 42, 0.04);
      --shadow-lg: 0 24px 60px rgba(15, 23, 42, 0.09);
      --radius: 22px;
      --base-font: 16px;
    }

    body.high-contrast {
      --bg: #000000;
      --surface: #0a0a0a;
      --glass: #0a0a0a;
      --obsidian: #000000;
      --obsidian-2: #141414;
      --primary: #facc15;
      --primary-bright: #fde047;
      --cyan: #38bdf8;
      --text: #ffffff;
      --muted: #e2e8f0;
      --border: #ffffff;
    }
    body.high-contrast .btn-primary { color: #000 !important; }

    * { box-sizing: border-box; margin: 0; padding: 0; }
    html { font-size: var(--base-font); scroll-behavior: smooth; }
    body {
      font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.6;
      overflow-x: hidden;
      -webkit-font-smoothing: antialiased;
    }

    h1, h2, h3 {
      font-family: 'Newsreader', Georgia, serif;
      letter-spacing: -0.025em;
    }

    /* Utility Ribbon (Mount Sinai Accessibility) */
    .utility-bar {
      background: var(--obsidian);
      color: #cbd5e1;
      font-size: 0.82rem;
      padding: 0.5rem 5%;
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 0.75rem;
    }
    .live-pill {
      display: inline-flex; align-items: center; gap: 0.5rem;
    }
    .pulse-dot {
      width: 8px; height: 8px; border-radius: 50%; background: #22c55e;
      box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.7);
      animation: pulseRing 2s infinite;
    }
    @keyframes pulseRing {
      0% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.7); }
      70% { box-shadow: 0 0 0 8px rgba(34, 197, 94, 0); }
      100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0); }
    }
    .a11y-controls { display: flex; gap: 0.4rem; align-items: center; }
    .a11y-btn {
      background: rgba(255,255,255,0.08);
      color: #f8fafc;
      border: 1px solid rgba(255,255,255,0.18);
      padding: 0.22rem 0.65rem;
      border-radius: 999px;
      cursor: pointer;
      font-size: 0.78rem;
      transition: 0.2s;
    }
    .a11y-btn:hover { background: rgba(255,255,255,0.2); }

    /* Frosted Glass Floating Header */
    header {
      position: sticky;
      top: 0;
      z-index: 100;
      background: rgba(255, 255, 255, 0.78);
      backdrop-filter: blur(22px) saturate(180%);
      -webkit-backdrop-filter: blur(22px) saturate(180%);
      border-bottom: 1px solid var(--border);
      padding: 0.9rem 5%;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 1rem;
    }
    body.high-contrast header { background: #000; }

    .brand {
      display: flex; align-items: center; gap: 0.7rem;
      text-decoration: none; color: var(--text); font-weight: 800; font-size: 1.12rem;
      letter-spacing: -0.02em;
    }
    .brand-mark {
      width: 38px; height: 38px; border-radius: 12px;
      background: linear-gradient(135deg, var(--primary), var(--cyan));
      color: #fff; display: grid; place-items: center;
      box-shadow: 0 8px 20px rgba(13, 148, 136, 0.3);
    }

    nav { display: flex; gap: 1.75rem; align-items: center; flex-wrap: wrap; }
    nav a {
      text-decoration: none; color: var(--muted); font-weight: 500; font-size: 0.92rem;
      transition: color 0.2s;
    }
    nav a:hover { color: var(--text); }

    .btn {
      display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem;
      padding: 0.72rem 1.45rem; border-radius: 999px; font-weight: 600;
      text-decoration: none; border: none; cursor: pointer; font-size: 0.92rem;
      transition: transform 0.22s cubic-bezier(.2,.8,.2,1), box-shadow 0.22s, background 0.22s;
    }
    .btn-primary {
      background: linear-gradient(135deg, var(--primary), #0f766e);
      color: #fff;
      box-shadow: 0 10px 24px rgba(13, 148, 136, 0.25);
    }
    .btn-primary:hover {
      transform: translateY(-2px);
      box-shadow: 0 16px 32px rgba(13, 148, 136, 0.34);
    }
    .btn-glass {
      background: var(--surface); color: var(--text);
      border: 1px solid var(--border); box-shadow: var(--shadow-sm);
    }
    .btn-glass:hover { transform: translateY(-2px); border-color: var(--primary); color: var(--primary); }

    /* Hero Studio with Ambient Mesh + Interactive 3D Canvas */
    .hero {
      position: relative;
      padding: 3.5rem 5% 4.5rem;
      overflow: hidden;
      background:
        radial-gradient(circle at 12% 18%, rgba(14, 165, 233, 0.12), transparent 42%),
        radial-gradient(circle at 86% 24%, rgba(13, 148, 136, 0.16), transparent 45%),
        radial-gradient(circle at 50% 100%, rgba(99, 102, 241, 0.08), transparent 45%),
        var(--bg);
    }
    body.high-contrast .hero { background: #000; }

    .hero-container {
      max-width: 1260px; margin: 0 auto;
      display: grid; grid-template-columns: 1.05fr 0.95fr; gap: 3rem; align-items: center;
    }

    .hero-eyebrow {
      display: inline-flex; align-items: center; gap: 0.55rem;
      padding: 0.42rem 1rem; border-radius: 999px;
      background: var(--glass); border: 1px solid var(--border);
      backdrop-filter: blur(12px); font-size: 0.82rem; font-weight: 600; color: var(--primary);
      margin-bottom: 1.35rem; box-shadow: var(--shadow-sm);
    }

    .hero h1 {
      font-size: clamp(2.55rem, 4.6vw, 4.1rem);
      line-height: 1.06;
      margin-bottom: 1.25rem;
      color: var(--text);
    }
    .hero h1 em {
      font-style: italic;
      background: linear-gradient(120deg, var(--primary), var(--cyan));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
    }
    .hero-lead {
      font-size: 1.08rem; color: var(--muted); max-width: 540px; margin-bottom: 2rem;
    }

    /* Mayo-Inspired Elevated Smart Search */
    .search-shell {
      display: flex; align-items: center; gap: 0.5rem;
      background: var(--surface);
      padding: 0.45rem 0.45rem 0.45rem 1.25rem;
      border-radius: 999px;
      border: 1px solid var(--border);
      box-shadow: 0 18px 45px rgba(15, 23, 42, 0.08);
      max-width: 580px;
      transition: box-shadow 0.25s, border-color 0.25s;
    }
    .search-shell:focus-within {
      border-color: var(--primary);
      box-shadow: 0 18px 45px rgba(13, 148, 136, 0.16);
    }
    .search-shell input {
      flex: 1; border: none; outline: none; background: transparent;
      font-size: 0.98rem; color: var(--text); font-family: inherit;
    }

    /* Hero KPI Pills */
    .hero-kpis {
      display: flex; gap: 1rem; flex-wrap: wrap; margin-top: 2rem;
    }
    .kpi-pill {
      background: var(--glass); backdrop-filter: blur(14px);
      border: 1px solid var(--border); border-radius: 16px;
      padding: 0.85rem 1.2rem; min-width: 138px;
      box-shadow: var(--shadow-sm);
    }
    .kpi-pill strong {
      display: block; font-family: 'Newsreader', serif; font-size: 1.7rem; line-height: 1.1; color: var(--text);
    }
    .kpi-pill span { font-size: 0.78rem; color: var(--muted); font-weight: 500; }

    /* Interactive 3D Stage */
    .stage-3d-wrap {
      position: relative;
      height: 500px;
      border-radius: 32px;
      background: radial-gradient(circle at 50% 45%, #112a46 0%, #07111f 72%);
      border: 1px solid rgba(255, 255, 255, 0.14);
      box-shadow: 0 32px 80px rgba(7, 17, 31, 0.28), inset 0 1px 0 rgba(255,255,255,0.2);
      overflow: hidden;
      cursor: grab;
    }
    .stage-3d-wrap:active { cursor: grabbing; }

    #canvas3d {
      width: 100%; height: 100%; display: block;
    }

    /* Floating Glass Widgets over 3D Canvas */
    .hud-top {
      position: absolute; top: 18px; left: 18px; right: 18px;
      display: flex; justify-content: space-between; align-items: center;
      pointer-events: none;
    }
    .hud-chip {
      background: rgba(15, 23, 42, 0.55);
      backdrop-filter: blur(14px);
      border: 1px solid rgba(255,255,255,0.16);
      color: #f8fafc;
      font-size: 0.76rem; font-weight: 600;
      padding: 0.42rem 0.85rem; border-radius: 999px;
      display: inline-flex; align-items: center; gap: 0.45rem;
    }

    /* 3D Model Mode Switcher */
    .model-switcher {
      position: absolute; bottom: 18px; left: 50%; transform: translateX(-50%);
      display: flex; gap: 0.35rem;
      background: rgba(15, 23, 42, 0.62);
      backdrop-filter: blur(18px);
      border: 1px solid rgba(255,255,255,0.16);
      padding: 0.32rem; border-radius: 999px;
    }
    .model-btn {
      background: transparent; color: #cbd5e1; border: none;
      padding: 0.45rem 1rem; border-radius: 999px; font-size: 0.8rem; font-weight: 600;
      cursor: pointer; transition: 0.25s; font-family: inherit;
    }
    .model-btn.active {
      background: linear-gradient(135deg, var(--primary-bright), var(--cyan));
      color: #fff; box-shadow: 0 4px 14px rgba(14, 165, 233, 0.35);
    }
    .model-btn:hover:not(.active) { color: #fff; }

    /* Bento Quick Actions */
    .quick-strip {
      max-width: 1260px; margin: 3rem auto 0;
      display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem;
    }
    .bento-action {
      background: var(--glass); backdrop-filter: blur(16px);
      border: 1px solid var(--border); border-radius: 20px;
      padding: 1.25rem 1.35rem; text-decoration: none; color: var(--text);
      display: flex; align-items: center; gap: 1rem;
      box-shadow: var(--shadow-sm);
      transition: transform 0.25s, box-shadow 0.25s, border-color 0.25s;
    }
    .bento-action:hover {
      transform: translateY(-4px); box-shadow: var(--shadow-lg); border-color: rgba(13, 148, 136, 0.35);
    }
    .icon-well {
      width: 46px; height: 46px; border-radius: 14px; flex-shrink: 0;
      display: grid; place-items: center;
      background: rgba(13, 148, 136, 0.1); color: var(--primary);
    }
    .bento-action strong { display: block; font-size: 0.96rem; margin-bottom: 0.1rem; }
    .bento-action span { font-size: 0.82rem; color: var(--muted); }

    /* Sections & Reveal Motion */
    section { padding: 5.5rem 5%; }
    .container { max-width: 1260px; margin: 0 auto; }
    .section-head {
      display: flex; justify-content: space-between; align-items: end;
      flex-wrap: wrap; gap: 1.25rem; margin-bottom: 2.75rem;
    }
    .section-kicker {
      font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.12em;
      font-weight: 700; color: var(--primary); margin-bottom: 0.5rem; display: block;
    }
    .section-head h2 { font-size: clamp(2rem, 3.3vw, 2.85rem); line-height: 1.1; }
    .section-head p { color: var(--muted); max-width: 520px; font-size: 1rem; }

    .reveal {
      opacity: 0; transform: translateY(26px);
      transition: opacity 0.7s cubic-bezier(.2,.8,.2,1), transform 0.7s cubic-bezier(.2,.8,.2,1);
    }
    .reveal.visible { opacity: 1; transform: translateY(0); }

    /* 3D Tilt Cards (Specialties & Doctors) */
    .grid-cards {
      display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 1.35rem;
    }
    .tilt-card {
      position: relative;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      padding: 1.75rem;
      box-shadow: var(--shadow-sm);
      transform-style: preserve-3d;
      transition: transform 0.18s ease-out, box-shadow 0.25s, border-color 0.25s;
      overflow: hidden;
    }
    .tilt-card:hover {
      box-shadow: var(--shadow-lg);
      border-color: rgba(13, 148, 136, 0.28);
    }
    .tilt-glare {
      position: absolute; inset: 0; pointer-events: none;
      background: radial-gradient(circle at var(--mx, 50%) var(--my, 50%), rgba(255,255,255,0.45), transparent 58%);
      opacity: 0; transition: opacity 0.25s;
    }
    .tilt-card:hover .tilt-glare { opacity: 1; }

    .spec-icon-box {
      width: 52px; height: 52px; border-radius: 16px;
      display: grid; place-items: center; margin-bottom: 1.25rem;
    }
    .spec-badge {
      display: inline-block; font-size: 0.76rem; font-weight: 700;
      padding: 0.28rem 0.75rem; border-radius: 999px; margin-bottom: 0.75rem;
    }

    /* Filter Pills */
    .filter-pills { display: flex; gap: 0.55rem; flex-wrap: wrap; margin-bottom: 2rem; }
    .pill-btn {
      padding: 0.52rem 1.15rem; border-radius: 999px; border: 1px solid var(--border);
      background: var(--surface); color: var(--muted); cursor: pointer; font-weight: 600;
      font-size: 0.88rem; transition: 0.2s; font-family: inherit;
    }
    .pill-btn.active, .pill-btn:hover {
      background: var(--obsidian); color: #fff; border-color: var(--obsidian);
    }

    /* Doctor Cards */
    .doc-card { display: flex; flex-direction: column; justify-content: space-between; gap: 1.25rem; }
    .doc-top { display: flex; gap: 1rem; align-items: center; }
    .doc-avatar {
      width: 62px; height: 62px; border-radius: 20px; position: relative;
      background: linear-gradient(135deg, #0d1d33, #0d9488);
      color: #fff; display: grid; place-items: center; font-weight: 700; font-size: 1.15rem;
      flex-shrink: 0; box-shadow: 0 10px 20px rgba(13, 29, 51, 0.18);
    }
    .doc-online {
      position: absolute; bottom: -2px; right: -2px; width: 15px; height: 15px;
      border-radius: 50%; background: #22c55e; border: 3px solid var(--surface);
    }
    .doc-info-row {
      display: flex; align-items: center; gap: 0.5rem; font-size: 0.86rem; color: var(--muted);
      margin-top: 0.35rem;
    }

    /* Obsidian Dark Patient Portal */
    .portal-section {
      position: relative;
      background: var(--obsidian);
      color: #f8fafc;
      overflow: hidden;
    }
    .portal-section::before {
      content: ""; position: absolute; width: 620px; height: 620px; border-radius: 50%;
      background: radial-gradient(circle, rgba(13, 148, 136, 0.25), transparent 65%);
      top: -200px; right: -150px; pointer-events: none;
    }
    .portal-section::after {
      content: ""; position: absolute; width: 520px; height: 520px; border-radius: 50%;
      background: radial-gradient(circle, rgba(14, 165, 233, 0.18), transparent 65%);
      bottom: -180px; left: -120px; pointer-events: none;
    }
    .portal-section .section-head p { color: #94a3b8; }

    .portal-glass {
      position: relative; z-index: 2;
      background: rgba(255, 255, 255, 0.04);
      backdrop-filter: blur(24px);
      border: 1px solid rgba(255, 255, 255, 0.1);
      border-radius: 28px;
      padding: 2.25rem;
    }
    .portal-search {
      display: flex; gap: 0.75rem; flex-wrap: wrap; max-width: 560px;
    }
    .portal-search input {
      flex: 1; min-width: 220px; padding: 0.85rem 1.25rem; border-radius: 999px;
      border: 1px solid rgba(255,255,255,0.18); background: rgba(255,255,255,0.08);
      color: #fff; font-size: 0.96rem; outline: none;
    }
    .portal-search input::placeholder { color: #94a3b8; }
    .portal-search input:focus { border-color: var(--primary-bright); background: rgba(255,255,255,0.12); }

    .portal-grid {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
      gap: 1.25rem; margin-top: 2rem;
    }
    .portal-tile {
      background: rgba(255, 255, 255, 0.05);
      border: 1px solid rgba(255, 255, 255, 0.09);
      border-radius: 20px; padding: 1.45rem;
    }
    .portal-tile h4 {
      font-family: 'Plus Jakarta Sans', sans-serif; font-size: 0.8rem;
      text-transform: uppercase; letter-spacing: 0.09em; color: #5eead4; margin-bottom: 1rem;
    }
    .blood-badge {
      display: inline-flex; align-items: center; justify-content: center;
      padding: 0.25rem 0.75rem; border-radius: 8px; font-weight: 800;
      background: rgba(244, 63, 94, 0.2); color: #fda4af; border: 1px solid rgba(244,63,94,0.35);
    }
    .status-chip {
      display: inline-block; padding: 0.18rem 0.6rem; border-radius: 999px;
      font-size: 0.72rem; font-weight: 700;
      background: rgba(94, 234, 212, 0.16); color: #99f6e4;
    }

    /* Split Appointment Studio + Live Wallet Pass */
    .booking-layout {
      display: grid; grid-template-columns: 1.35fr 0.65fr; gap: 2rem; align-items: start;
    }
    .form-studio {
      background: var(--surface); border: 1px solid var(--border);
      border-radius: 28px; padding: 2.25rem; box-shadow: var(--shadow-sm);
    }
    .form-group-title {
      font-size: 0.78rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em;
      color: var(--primary); margin: 1.5rem 0 1rem; padding-bottom: 0.5rem;
      border-bottom: 1px solid var(--border);
    }
    .form-group-title:first-of-type { margin-top: 0; }
    .form-grid {
      display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1rem;
    }
    label { display: block; font-size: 0.82rem; font-weight: 600; color: var(--text); margin-bottom: 0.35rem; }
    input, select {
      width: 100%; padding: 0.75rem 0.95rem; border-radius: 12px;
      border: 1px solid var(--border); background: var(--bg); color: var(--text);
      font-family: inherit; font-size: 0.92rem; transition: 0.2s;
    }
    input:focus, select:focus {
      outline: none; border-color: var(--primary); background: var(--surface);
      box-shadow: 0 0 0 4px rgba(13, 148, 136, 0.12);
    }

    /* Live Digital Appointment Pass */
    .live-pass {
      position: sticky; top: 95px;
      background: linear-gradient(155deg, #0b1c31 0%, #0f3a4a 100%);
      color: #fff; border-radius: 28px; padding: 1.85rem;
      box-shadow: 0 28px 60px rgba(7, 17, 31, 0.24);
      border: 1px solid rgba(255,255,255,0.14);
    }
    .pass-header {
      display: flex; justify-content: space-between; align-items: center;
      padding-bottom: 1.15rem; border-bottom: 1px dashed rgba(255,255,255,0.2);
      margin-bottom: 1.25rem;
    }
    .pass-row { margin-bottom: 1rem; }
    .pass-label { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.08em; color: #94a3b8; }
    .pass-val { font-size: 1.02rem; font-weight: 600; color: #f8fafc; margin-top: 0.15rem; }
    .pass-footer {
      margin-top: 1.25rem; padding-top: 1rem; border-top: 1px dashed rgba(255,255,255,0.2);
      display: flex; justify-content: space-between; align-items: center; font-size: 0.78rem; color: #99f6e4;
    }

    .alert {
      padding: 1rem 1.25rem; border-radius: 16px; margin-bottom: 1.5rem; font-weight: 600; font-size: 0.92rem;
    }
    .alert-success { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
    .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }

    /* Minimalist FAQ Accordion */
    details {
      background: var(--surface); border: 1px solid var(--border);
      border-radius: 18px; padding: 1.25rem 1.5rem; margin-bottom: 0.9rem;
      box-shadow: var(--shadow-sm); transition: border-color 0.2s;
    }
    details[open] { border-color: rgba(13, 148, 136, 0.35); }
    summary {
      font-weight: 600; cursor: pointer; list-style: none;
      display: flex; justify-content: space-between; align-items: center; gap: 1rem;
    }
    summary::after {
      content: "+"; font-size: 1.35rem; font-weight: 400; color: var(--primary); transition: transform 0.25s;
    }
    details[open] summary::after { transform: rotate(45deg); }
    details p { margin-top: 0.85rem; color: var(--muted); font-size: 0.95rem; }

    footer {
      background: var(--obsidian); color: #94a3b8; padding: 3rem 5%;
      text-align: center; font-size: 0.88rem; border-top: 1px solid rgba(255,255,255,0.08);
    }

    @media (max-width: 980px) {
      .hero-container, .booking-layout { grid-template-columns: 1fr; }
      .stage-3d-wrap { height: 390px; }
      .live-pass { position: static; }
    }
  </style>
</head>
<body>

  <!-- Accessibility & Emergency Utility Bar -->
  <div class="utility-bar">
    <div class="live-pill">
      <span class="pulse-dot"></span>
      <span>Urgences &amp; Accueil 24h/24 &bull; <strong>+212 5 24 00 00 00</strong></span>
    </div>
    <div class="a11y-controls">
      <span>Accessibilité :</span>
      <button class="a11y-btn" onclick="adjustFont(-1)" aria-label="Diminuer la taille du texte">A-</button>
      <button class="a11y-btn" onclick="adjustFont(1)" aria-label="Augmenter la taille du texte">A+</button>
      <button class="a11y-btn" onclick="toggleContrast()">Contraste élevé</button>
    </div>
  </div>

  <!-- Frosted Glass Header -->
  <header>
    <a href="#" class="brand">
      <span class="brand-mark">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
      </span>
      <span>CHU Atlas Santé</span>
    </a>
    <nav>
      <a href="#specialites">Spécialités</a>
      <a href="#medecins">Médecins</a>
      <a href="#portail">Espace Patient</a>
      <a href="#faq">FAQ</a>
      <a href="#rendez-vous" class="btn btn-primary">Prendre Rendez-vous</a>
    </nav>
  </header>

  <!-- Hero Studio with Interactive 3D WebGL Models -->
  <section class="hero">
    <div class="hero-container">
      <div>
        <span class="hero-eyebrow">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
          Médecine de précision &bull; Conventionné CNSS / CNOPS
        </span>
        <h1>L'excellence clinique, <em>réinventée</em> autour du patient.</h1>
        <p class="hero-lead">
          Explorez nos pôles de spécialités, consultez votre dossier médical en temps réel et réservez votre consultation en quelques secondes.
        </p>

        <div class="search-shell">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="text" id="globalSearch" placeholder="Spécialité ou médecin (ex: Cardiologie, Benali)..." oninput="filterDirectory()" />
          <a href="#medecins" class="btn btn-primary" style="padding:0.62rem 1.25rem;">Rechercher</a>
        </div>

        <div class="hero-kpis">
          <div class="kpi-pill">
            <strong><?= count($specialites) ?>+</strong>
            <span>Pôles cliniques</span>
          </div>
          <div class="kpi-pill">
            <strong><?= count($medecins) ?></strong>
            <span>Praticiens actifs</span>
          </div>
          <div class="kpi-pill">
            <strong>24/7</strong>
            <span>Suivi &amp; Dossier unifié</span>
          </div>
        </div>
      </div>

      <!-- Interactive Three.js 3D Stage -->
      <div class="stage-3d-wrap" id="stage3d" title="Cliquez et glissez pour faire pivoter le modèle 3D">
        <div class="hud-top">
          <span class="hud-chip">
            <span class="pulse-dot"></span>
            <span id="modelLabel">Visualisation 3D : Hélice ADN</span>
          </span>
          <span class="hud-chip">Glisser 360°</span>
        </div>

        <canvas id="canvas3d"></canvas>

        <div class="model-switcher">
          <button class="model-btn active" onclick="switch3DModel('dna', this)">ADN 3D</button>
          <button class="model-btn" onclick="switch3DModel('heart', this)">Cardio 3D</button>
          <button class="model-btn" onclick="switch3DModel('neuro', this)">Neuro 3D</button>
        </div>
      </div>
    </div>

    <!-- Bento Quick Actions -->
    <div class="quick-strip">
      <a href="#medecins" class="bento-action">
        <div class="icon-well">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </div>
        <div><strong>Trouver un Médecin</strong><span>Filtre par pôle &amp; contact direct</span></div>
      </a>
      <a href="#rendez-vous" class="bento-action">
        <div class="icon-well">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
        </div>
        <div><strong>Réserver en Ligne</strong><span>Vérification de créneau instantanée</span></div>
      </a>
      <a href="#portail" class="bento-action">
        <div class="icon-well">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 15h6M12 12v6"/></svg>
        </div>
        <div><strong>Dossier &amp; Factures</strong><span>Groupe sanguin, RDV et paiements</span></div>
      </a>
      <a href="#faq" class="bento-action">
        <div class="icon-well">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </div>
        <div><strong>Assurances &amp; Soins</strong><span>CNSS, CNOPS et Mutuelles Privées</span></div>
      </a>
    </div>
  </section>

  <!-- Specialties Section (3D Tilt Cards) -->
  <section id="specialites">
    <div class="container">
      <div class="section-head reveal">
        <div>
          <span class="section-kicker">Départements cliniques</span>
          <h2>Nos Spécialités Médicales</h2>
        </div>
        <p>Chaque pôle associe plateau technique de pointe et praticiens dédiés. Cliquez sur un pôle pour filtrer ses spécialistes.</p>
      </div>

      <div class="grid-cards">
        <?php foreach ($specialites as $sp):
          $vis = getSpecialtyVisual($sp['Nom_Specialite']);
        ?>
          <div class="tilt-card reveal">
            <div class="tilt-glare"></div>
            <div class="spec-icon-box" style="background:<?= $vis['bg'] ?>; color:<?= $vis['color'] ?>;">
              <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <?= $vis['svg'] ?>
              </svg>
            </div>
            <span class="spec-badge" style="background:<?= $vis['bg'] ?>; color:<?= $vis['color'] ?>;">
              <?= (int)$sp['Nb_Medecins'] ?> médecin(s) actif(s)
            </span>
            <h3 style="font-size:1.45rem; margin-bottom:0.5rem;"><?= htmlspecialchars($sp['Nom_Specialite']) ?></h3>
            <p style="color:var(--muted); font-size:0.92rem; margin-bottom:1.35rem;">
              <?= htmlspecialchars($sp['Description']) ?>
            </p>
            <button class="btn btn-glass" style="padding:0.55rem 1.15rem; font-size:0.86rem;"
                    onclick="filterBySpecialty('<?= htmlspecialchars($sp['Nom_Specialite'], ENT_QUOTES) ?>')">
              Explorer les praticiens &rarr;
            </button>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- Doctor Directory -->
  <section id="medecins" style="background: var(--surface); border-top:1px solid var(--border); border-bottom:1px solid var(--border);">
    <div class="container">
      <div class="section-head reveal">
        <div>
          <span class="section-kicker">Corps médical</span>
          <h2>Trouver un Médecin</h2>
        </div>
        <p>Sélectionnez votre spécialiste pour pré-remplir instantanément votre carte de rendez-vous ci-dessous.</p>
      </div>

      <div class="filter-pills reveal">
        <button class="pill-btn active" onclick="filterBySpecialty('ALL', this)">Toutes les spécialités</button>
        <?php foreach ($specialites as $sp): ?>
          <button class="pill-btn" onclick="filterBySpecialty('<?= htmlspecialchars($sp['Nom_Specialite'], ENT_QUOTES) ?>', this)">
            <?= htmlspecialchars($sp['Nom_Specialite']) ?>
          </button>
        <?php endforeach; ?>
      </div>

      <div class="grid-cards" id="doctorGrid">
        <?php foreach ($medecins as $doc):
          $initials = strtoupper(substr($doc['Prenom'], 0, 1) . substr($doc['Nom'], 0, 1));
          $vis = getSpecialtyVisual($doc['Nom_Specialite']);
        ?>
          <div class="tilt-card doc-card reveal"
               data-name="<?= strtolower(htmlspecialchars($doc['Prenom'] . ' ' . $doc['Nom'] . ' ' . $doc['Nom_Specialite'])) ?>"
               data-spec="<?= htmlspecialchars($doc['Nom_Specialite']) ?>">
            <div class="tilt-glare"></div>
            <div>
              <div class="doc-top">
                <div class="doc-avatar">
                  <?= $initials ?>
                  <span class="doc-online" title="Disponible"></span>
                </div>
                <div>
                  <h3 style="font-size:1.3rem;">Dr. <?= htmlspecialchars($doc['Prenom'] . ' ' . $doc['Nom']) ?></h3>
                  <span class="spec-badge" style="margin:0.25rem 0 0; background:<?= $vis['bg'] ?>; color:<?= $vis['color'] ?>;">
                    <?= htmlspecialchars($doc['Nom_Specialite']) ?>
                  </span>
                </div>
              </div>
              <div style="margin-top:1.1rem;">
                <div class="doc-info-row">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                  <?= htmlspecialchars($doc['Telephone']) ?>
                </div>
                <?php if ($doc['Email']): ?>
                  <div class="doc-info-row">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                    <?= htmlspecialchars($doc['Email']) ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>
            <button class="btn btn-primary" style="width:100%;" onclick="selectDoctor(<?= (int)$doc['ID_Medecin'] ?>)">
              Prendre Rendez-vous
            </button>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- Obsidian Dark Patient Portal -->
  <section id="portail" class="portal-section">
    <div class="container">
      <div class="section-head reveal">
        <div>
          <span class="section-kicker" style="color:#5eead4;">Portail unifié</span>
          <h2>Espace Patient Sécurisé</h2>
        </div>
        <p>Accédez à votre profil médical (âge calculé automatiquement), allergies, groupe sanguin, rendez-vous et factures via votre numéro de téléphone.</p>
      </div>

      <div class="portal-glass reveal">
        <form method="GET" action="#portail" class="portal-search">
          <input type="text" name="portal_tel" value="<?= htmlspecialchars($_GET['portal_tel'] ?? '') ?>"
                 placeholder="Numéro de téléphone (ex: 0662000099)" required />
          <button type="submit" class="btn btn-primary">Consulter mon dossier</button>
        </form>

        <?php if ($portalSearched && !$portalPatient): ?>
          <p style="margin-top:1.35rem; color:#fda4af;">Aucun patient enregistré avec ce numéro de téléphone.</p>
        <?php elseif ($portalPatient): ?>
          <div class="portal-grid">
            <div class="portal-tile">
              <h4>Identité &amp; Couverture</h4>
              <p style="font-size:1.15rem; font-weight:700; margin-bottom:0.35rem;">
                <?= htmlspecialchars($portalPatient['Prenom'] . ' ' . $portalPatient['Nom']) ?>
              </p>
              <p style="color:#cbd5e1; font-size:0.9rem;">Âge : <strong><?= (int)$portalPatient['Age'] ?> ans</strong> &bull; Sexe : <?= htmlspecialchars($portalPatient['Sexe']) ?></p>
              <p style="color:#cbd5e1; font-size:0.9rem; margin-top:0.35rem;">
                Assurance : <?= htmlspecialchars($portalPatient['Type_Assurance'] ?? 'Aucune') ?>
                <?= $portalPatient['Numero_Assurance'] ? '(' . htmlspecialchars($portalPatient['Numero_Assurance']) . ')' : '' ?>
              </p>
              <p style="color:#94a3b8; font-size:0.84rem; margin-top:0.25rem;"><?= htmlspecialchars($portalPatient['Type_Travail'] ?? 'Statut non précisé') ?></p>
            </div>

            <div class="portal-tile">
              <h4>Dossier Médical</h4>
              <?php if ($portalDossier): ?>
                <p style="margin-bottom:0.65rem;">Groupe sanguin : <span class="blood-badge"><?= htmlspecialchars($portalDossier['Groupe_Sanguin']) ?></span></p>
                <p style="font-size:0.9rem; color:#cbd5e1;"><strong>Allergies :</strong> <?= htmlspecialchars($portalDossier['Allergies']) ?></p>
                <p style="font-size:0.9rem; color:#cbd5e1; margin-top:0.25rem;"><strong>Antécédents :</strong> <?= htmlspecialchars($portalDossier['Antecedents']) ?></p>
                <p style="font-size:0.9rem; color:#cbd5e1; margin-top:0.25rem;"><strong>Traitement :</strong> <?= htmlspecialchars($portalDossier['Traitement']) ?></p>
              <?php else: ?>
                <p style="color:#94a3b8;">Dossier médical non encore initialisé.</p>
              <?php endif; ?>
            </div>

            <div class="portal-tile">
              <h4>Rendez-vous Récents</h4>
              <?php if (empty($portalRdvs)): ?>
                <p style="color:#94a3b8;">Aucun rendez-vous enregistré.</p>
              <?php else: foreach ($portalRdvs as $r): ?>
                <div style="padding-bottom:0.6rem; margin-bottom:0.6rem; border-bottom:1px solid rgba(255,255,255,0.08);">
                  <div style="font-weight:600; font-size:0.9rem;"><?= htmlspecialchars($r['Date_Heure']) ?></div>
                  <div style="font-size:0.84rem; color:#cbd5e1;">Dr. <?= htmlspecialchars($r['MedNom']) ?> &bull; <?= htmlspecialchars($r['Nom_Specialite']) ?></div>
                  <span class="status-chip" style="margin-top:0.3rem;"><?= htmlspecialchars($r['Statut']) ?></span>
                </div>
              <?php endforeach; endif; ?>
            </div>

            <div class="portal-tile">
              <h4>Facturation</h4>
              <?php if (empty($portalFactures)): ?>
                <p style="color:#94a3b8;">Aucune facture en cours.</p>
              <?php else: foreach ($portalFactures as $f): ?>
                <div style="padding-bottom:0.6rem; margin-bottom:0.6rem; border-bottom:1px solid rgba(255,255,255,0.08);">
                  <div style="font-weight:700;">Facture #<?= (int)$f['ID_Facture'] ?> &mdash; <?= number_format((float)$f['Montant'], 2) ?> DH</div>
                  <div style="font-size:0.82rem; color:#cbd5e1;"><?= htmlspecialchars($f['Mode_De_Paiement']) ?> &bull; <span class="status-chip"><?= htmlspecialchars($f['Statut']) ?></span></div>
                </div>
              <?php endforeach; endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- Appointment Booking Studio + Live Digital Ticket -->
  <section id="rendez-vous">
    <div class="container">
      <div class="section-head reveal">
        <div>
          <span class="section-kicker">Réservation directe</span>
          <h2>Prendre Rendez-vous en Ligne</h2>
        </div>
        <p>Votre carte de rendez-vous se génère en direct. Les créneaux sont protégés contre tout double-booking dans MySQL.</p>
      </div>

      <?php if ($flashSuccess): ?>
        <div class="alert alert-success"><?= $flashSuccess ?></div>
      <?php endif; ?>
      <?php if ($flashError): ?>
        <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
      <?php endif; ?>

      <div class="booking-layout">
        <div class="form-studio reveal">
          <form method="POST" action="actions/book_rdv.php" id="rdvForm">
            <div class="form-group-title">1. Identité du Patient</div>
            <div class="form-grid">
              <div>
                <label for="nom">Nom *</label>
                <input id="nom" name="nom" required placeholder="Ex: Alami" oninput="updateLivePass()" />
              </div>
              <div>
                <label for="prenom">Prénom *</label>
                <input id="prenom" name="prenom" required placeholder="Ex: Sara" oninput="updateLivePass()" />
              </div>
              <div>
                <label for="sexe">Sexe *</label>
                <select id="sexe" name="sexe" required>
                  <option value="F">Féminin (F)</option>
                  <option value="M">Masculin (M)</option>
                </select>
              </div>
              <div>
                <label for="date_naissance">Date de naissance *</label>
                <input type="date" id="date_naissance" name="date_naissance" required />
              </div>
              <div>
                <label for="telephone">Téléphone *</label>
                <input id="telephone" name="telephone" required placeholder="06XXXXXXXX" oninput="updateLivePass()" />
              </div>
              <div>
                <label for="adresse">Adresse *</label>
                <input id="adresse" name="adresse" required placeholder="Ville, Quartier..." />
              </div>
            </div>

            <div class="form-group-title">2. Couverture Médicale &amp; Statut</div>
            <div class="form-grid">
              <div>
                <label for="type_assurance">Assurance Médicale</label>
                <select id="type_assurance" name="type_assurance" onchange="updateLivePass()">
                  <option value="">Aucune</option>
                  <option value="CNSS">CNSS</option>
                  <option value="CNOPS">CNOPS</option>
                  <option value="PRIVEE">PRIVEE</option>
                  <option value="AUTRE">AUTRE</option>
                </select>
              </div>
              <div>
                <label for="numero_assurance">N° d'Assurance</label>
                <input id="numero_assurance" name="numero_assurance" placeholder="Optionnel" />
              </div>
              <div>
                <label for="type_travail">Catégorie Professionnelle</label>
                <select id="type_travail" name="type_travail">
                  <option value="">Non spécifié</option>
                  <option value="FONCTIONNAIRE PUBLIC">FONCTIONNAIRE PUBLIC</option>
                  <option value="FONCTIONNAIRE D'ETAT">FONCTIONNAIRE D'ETAT</option>
                  <option value="PRIVE">PRIVE</option>
                  <option value="AUTRE">AUTRE</option>
                </select>
              </div>
            </div>

            <div class="form-group-title">3. Choix du Praticien &amp; Créneau</div>
            <div class="form-grid">
              <div>
                <label for="id_medecin">Médecin *</label>
                <select id="id_medecin" name="id_medecin" required onchange="updateLivePass()">
                  <option value="">-- Choisir un médecin --</option>
                  <?php foreach ($medecins as $doc): ?>
                    <option value="<?= (int)$doc['ID_Medecin'] ?>">
                      Dr. <?= htmlspecialchars($doc['Prenom'] . ' ' . $doc['Nom'] . ' — ' . $doc['Nom_Specialite']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div>
                <label for="date_heure">Date &amp; Heure *</label>
                <input type="datetime-local" id="date_heure" name="date_heure" required onchange="updateLivePass()" />
              </div>
              <div>
                <label for="motif">Motif de consultation</label>
                <input id="motif" name="motif" placeholder="Ex: Bilan annuel, suivi..." oninput="updateLivePass()" />
              </div>
            </div>

            <div style="margin-top:2rem;">
              <button type="submit" class="btn btn-primary" style="padding:0.9rem 2rem; font-size:0.98rem;">
                Confirmer mon Rendez-vous
              </button>
            </div>
          </form>
        </div>

        <!-- Live Digital Pass Preview -->
        <aside class="live-pass reveal">
          <div class="pass-header">
            <div>
              <div style="font-size:0.72rem; letter-spacing:0.12em; text-transform:uppercase; color:#5eead4;">Carte de Consultation</div>
              <div style="font-family:'Newsreader',serif; font-size:1.35rem;">CHU Atlas Santé</div>
            </div>
            <span class="status-chip">EN ATTENTE</span>
          </div>

          <div class="pass-row">
            <div class="pass-label">Patient</div>
            <div class="pass-val" id="passPatient">Votre Nom Complet</div>
          </div>
          <div class="pass-row">
            <div class="pass-label">Médecin &amp; Spécialité</div>
            <div class="pass-val" id="passDoctor">Non sélectionné</div>
          </div>
          <div class="pass-row">
            <div class="pass-label">Date &amp; Heure</div>
            <div class="pass-val" id="passDate">À définir</div>
          </div>
          <div class="pass-row">
            <div class="pass-label">Couverture</div>
            <div class="pass-val" id="passInsurance">Sans assurance sélectionnée</div>
          </div>
          <div class="pass-row">
            <div class="pass-label">Motif</div>
            <div class="pass-val" id="passMotif" style="font-weight:400; color:#cbd5e1;">Consultation générale</div>
          </div>

          <div class="pass-footer">
            <span>Vérification MySQL en direct</span>
            <strong>#RDV-AUTO</strong>
          </div>
        </aside>
      </div>
    </div>
  </section>

  <!-- FAQ Accordion -->
  <section id="faq" style="background: var(--surface); border-top:1px solid var(--border);">
    <div class="container" style="max-width:860px;">
      <div class="section-head reveal">
        <div>
          <span class="section-kicker">Informations pratiques</span>
          <h2>Questions Fréquentes</h2>
        </div>
      </div>

      <div class="reveal">
        <details open>
          <summary>Quelles assurances médicales et modes de paiement sont acceptés ?</summary>
          <p>Nous prenons en charge la CNSS, la CNOPS, les mutuelles privées ainsi que les règlements par Espèce, Banque, Chèque ou tiers-payant Assurance.</p>
        </details>
        <details>
          <summary>Comment le système évite-t-il les doublons de rendez-vous ?</summary>
          <p>La contrainte d'unicité sur chaque couple médecin/horaire vérifie instantanément la disponibilité dans la base de données avant validation.</p>
        </details>
        <details>
          <summary>Comment accéder à mon dossier médical et mes factures ?</summary>
          <p>Saisissez simplement le numéro de téléphone fourni lors de votre inscription dans la section <strong>Espace Patient Sécurisé</strong>.</p>
        </details>
      </div>
    </div>
  </section>

  <footer>
    &copy; <?= date('Y') ?> CHU Atlas Santé &mdash; Interface 3D WebGL connectée à MySQL <code>Hopital</code> via PHP &amp; MySQLi.
  </footer>

  <script>
    /* ==========================================================
       1. INTERACTIVE 3D MEDICAL MODELS (Three.js WebGL Studio)
       ========================================================== */
    (function init3DStage() {
      const container = document.getElementById('stage3d');
      const canvas = document.getElementById('canvas3d');
      if (!window.THREE || !container || !canvas) return;

      const scene = new THREE.Scene();
      const camera = new THREE.PerspectiveCamera(42, container.clientWidth / container.clientHeight, 0.1, 100);
      camera.position.set(0, 0, 9.2);

      const renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: true });
      renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
      renderer.setSize(container.clientWidth, container.clientHeight);
      renderer.toneMapping = THREE.ACESFilmicToneMapping;
      renderer.toneMappingExposure = 1.2;

      // Studio Three-Point Lighting
      scene.add(new THREE.AmbientLight(0xbbeeff, 0.7));

      const keyLight = new THREE.DirectionalLight(0xffffff, 1.4);
      keyLight.position.set(6, 8, 10);
      scene.add(keyLight);

      const rimTeal = new THREE.PointLight(0x14b8a6, 3.2, 25);
      rimTeal.position.set(-6, 3, 4);
      scene.add(rimTeal);

      const rimCyan = new THREE.PointLight(0x38bdf8, 2.8, 25);
      rimCyan.position.set(6, -4, 3);
      scene.add(rimCyan);

      // Shared Glass & Clinical PBR Materials
      const tealGlass = new THREE.MeshPhysicalMaterial({
        color: 0x14b8a6, metalness: 0.15, roughness: 0.18,
        clearcoat: 1.0, clearcoatRoughness: 0.1, reflectivity: 0.9
      });
      const cyanGlass = new THREE.MeshPhysicalMaterial({
        color: 0x38bdf8, metalness: 0.2, roughness: 0.16,
        clearcoat: 1.0, clearcoatRoughness: 0.08
      });
      const pearlMat = new THREE.MeshPhysicalMaterial({
        color: 0xf1f5f9, metalness: 0.35, roughness: 0.22, clearcoat: 0.9
      });

      // Ambient Floating Cellular Particles
      const particleGeo = new THREE.BufferGeometry();
      const pCount = 140;
      const pPos = new Float32Array(pCount * 3);
      for (let i = 0; i < pCount * 3; i++) {
        pPos[i] = (Math.random() - 0.5) * 14;
      }
      particleGeo.setAttribute('position', new THREE.BufferAttribute(pPos, 3));
      const particles = new THREE.Points(
        particleGeo,
        new THREE.PointsMaterial({ color: 0x99f6e4, size: 0.055, transparent: true, opacity: 0.65 })
      );
      scene.add(particles);

      const rootGroup = new THREE.Group();
      scene.add(rootGroup);

      /* --- Model A: 3D Molecular DNA Double Helix --- */
      function buildDNA() {
        const group = new THREE.Group();
        const turns = 2.4;
        const height = 6.2;
        const radius = 1.25;
        const pts1 = [], pts2 = [];
        const steps = 64;

        for (let i = 0; i <= steps; i++) {
          const t = i / steps;
          const angle = t * Math.PI * 2 * turns;
          const y = (t - 0.5) * height;
          pts1.push(new THREE.Vector3(Math.cos(angle) * radius, y, Math.sin(angle) * radius));
          pts2.push(new THREE.Vector3(Math.cos(angle + Math.PI) * radius, y, Math.sin(angle + Math.PI) * radius));
        }

        const strand1 = new THREE.Mesh(new THREE.TubeGeometry(new THREE.CatmullRomCurve3(pts1), 100, 0.11, 16, false), tealGlass);
        const strand2 = new THREE.Mesh(new THREE.TubeGeometry(new THREE.CatmullRomCurve3(pts2), 100, 0.11, 16, false), cyanGlass);
        group.add(strand1, strand2);

        const sphereGeo = new THREE.SphereGeometry(0.17, 20, 20);
        const rungGeo = new THREE.CylinderGeometry(0.045, 0.045, radius * 2, 12);

        for (let i = 3; i < steps - 2; i += 4) {
          const p1 = pts1[i], p2 = pts2[i];
          const mid = new THREE.Vector3().addVectors(p1, p2).multiplyScalar(0.5);
          const rung = new THREE.Mesh(rungGeo, pearlMat);
          rung.position.copy(mid);
          rung.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), new THREE.Vector3().subVectors(p2, p1).normalize());
          group.add(rung);

          const n1 = new THREE.Mesh(sphereGeo, tealGlass); n1.position.copy(p1);
          const n2 = new THREE.Mesh(sphereGeo, cyanGlass); n2.position.copy(p2);
          group.add(n1, n2);
        }
        group.rotation.z = 0.28;
        return group;
      }

      /* --- Model B: Sculpted Pulsing 3D Cardio Heart --- */
      function buildHeart() {
        const group = new THREE.Group();
        const shape = new THREE.Shape();
        shape.moveTo(0, 0.45);
        shape.bezierCurveTo(0, 0.45, -0.1, 1.45, -1.1, 1.45);
        shape.bezierCurveTo(-2.3, 1.45, -2.3, -0.15, -2.3, -0.15);
        shape.bezierCurveTo(-2.3, -1.15, -1.1, -1.95, 0, -2.65);
        shape.bezierCurveTo(1.1, -1.95, 2.3, -1.15, 2.3, -0.15);
        shape.bezierCurveTo(2.3, -0.15, 2.3, 1.45, 1.1, 1.45);
        shape.bezierCurveTo(0.25, 1.45, 0, 0.45, 0, 0.45);

        const heartGeo = new THREE.ExtrudeGeometry(shape, {
          depth: 0.75, bevelEnabled: true, bevelSegments: 14,
          steps: 2, bevelSize: 0.55, bevelThickness: 0.55
        });
        heartGeo.center();

        const crimsonGlass = new THREE.MeshPhysicalMaterial({
          color: 0xe11d48, emissive: 0x4c0519, emissiveIntensity: 0.35,
          metalness: 0.15, roughness: 0.15, clearcoat: 1.0, clearcoatRoughness: 0.08
        });
        const heartMesh = new THREE.Mesh(heartGeo, crimsonGlass);
        heartMesh.scale.setScalar(0.82);
        group.add(heartMesh);

        // Orbiting ECG Pulse Rings
        const ringMat = new THREE.MeshBasicMaterial({ color: 0xfda4af, transparent: true, opacity: 0.35 });
        const ring1 = new THREE.Mesh(new THREE.TorusGeometry(2.55, 0.025, 16, 100), ringMat);
        ring1.rotation.x = Math.PI / 2.4;
        const ring2 = new THREE.Mesh(new THREE.TorusGeometry(3.05, 0.018, 16, 100), ringMat);
        ring2.rotation.x = Math.PI / 2.4; ring2.rotation.y = 0.5;
        group.add(ring1, ring2);
        group.userData = { heartMesh, ring1, ring2 };
        return group;
      }

      /* --- Model C: Geodesic 3D Neural Network Sphere --- */
      function buildNeuro() {
        const group = new THREE.Group();
        const icoGeo = new THREE.IcosahedronGeometry(2.15, 1);

        const core = new THREE.Mesh(
          new THREE.IcosahedronGeometry(1.45, 2),
          new THREE.MeshPhysicalMaterial({
            color: 0x7c3aed, emissive: 0x2e1065, emissiveIntensity: 0.4,
            metalness: 0.2, roughness: 0.12, clearcoat: 1.0, transparent: true, opacity: 0.72
          })
        );
        group.add(core);

        const wire = new THREE.LineSegments(
          new THREE.EdgesGeometry(icoGeo),
          new THREE.LineBasicMaterial({ color: 0x38bdf8, transparent: true, opacity: 0.65 })
        );
        group.add(wire);

        // Glowing Synaptic Nodes on Vertices
        const pos = icoGeo.attributes.position;
        const seen = new Set();
        const nodeGeo = new THREE.SphereGeometry(0.11, 14, 14);
        const nodeMat = new THREE.MeshPhysicalMaterial({
          color: 0x5eead4, emissive: 0x0d9488, emissiveIntensity: 0.65, roughness: 0.15
        });
        for (let i = 0; i < pos.count; i++) {
          const x = pos.getX(i), y = pos.getY(i), z = pos.getZ(i);
          const key = `${x.toFixed(2)},${y.toFixed(2)},${z.toFixed(2)}`;
          if (!seen.has(key)) {
            seen.add(key);
            const node = new THREE.Mesh(nodeGeo, nodeMat);
            node.position.set(x, y, z);
            group.add(node);
          }
        }
        return group;
      }

      const models = {
        dna: buildDNA(),
        heart: buildHeart(),
        neuro: buildNeuro()
      };
      let activeKey = 'dna';
      rootGroup.add(models.dna);

      window.switch3DModel = function(key, btn) {
        if (!models[key] || key === activeKey) return;
        rootGroup.remove(models[activeKey]);
        activeKey = key;
        rootGroup.add(models[activeKey]);
        rootGroup.scale.setScalar(0.75);

        document.querySelectorAll('.model-btn').forEach(b => b.classList.remove('active'));
        if (btn) btn.classList.add('active');

        const labels = {
          dna: 'Visualisation 3D : Hélice ADN',
          heart: 'Visualisation 3D : Pouls Cardiaque',
          neuro: 'Visualisation 3D : Réseau Neuronal'
        };
        document.getElementById('modelLabel').textContent = labels[key];
      };

      // Interactive Drag Rotation with Smooth Inertia
      let isDragging = false, prevX = 0, prevY = 0;
      let targetRotY = 0, targetRotX = 0, currentRotY = 0, currentRotX = 0;

      container.addEventListener('pointerdown', (e) => {
        if (e.target.closest('.model-switcher')) return;
        isDragging = true; prevX = e.clientX; prevY = e.clientY;
      });
      window.addEventListener('pointerup', () => { isDragging = false; });
      window.addEventListener('pointermove', (e) => {
        if (!isDragging) return;
        targetRotY += (e.clientX - prevX) * 0.009;
        targetRotX = Math.max(-0.9, Math.min(0.9, targetRotX + (e.clientY - prevY) * 0.007));
        prevX = e.clientX; prevY = e.clientY;
      });

      const clock = new THREE.Clock();
      function animate() {
        requestAnimationFrame(animate);
        const t = clock.getElapsedTime();

        if (!isDragging) targetRotY += 0.0055;
        currentRotY += (targetRotY - currentRotY) * 0.08;
        currentRotX += (targetRotX - currentRotX) * 0.08;

        rootGroup.rotation.y = currentRotY;
        rootGroup.rotation.x = currentRotX;
        rootGroup.position.y = Math.sin(t * 1.4) * 0.14;
        rootGroup.scale.lerp(new THREE.Vector3(1, 1, 1), 0.08);

        // Realistic Double-Beat Cardiac Pulse
        if (activeKey === 'heart') {
          const cycle = (t * 1.15) % 1;
          const beat = Math.exp(-Math.pow((cycle - 0.15) * 14, 2)) * 0.12
                     + Math.exp(-Math.pow((cycle - 0.34) * 16, 2)) * 0.08;
          const { heartMesh, ring1, ring2 } = models.heart.userData;
          heartMesh.scale.setScalar(0.82 + beat);
          ring1.rotation.z = t * 0.4;
          ring2.rotation.z = -t * 0.3;
        }

        particles.rotation.y = t * 0.04;
        renderer.render(scene, camera);
      }
      animate();

      window.addEventListener('resize', () => {
        const w = container.clientWidth, h = container.clientHeight;
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h);
      });
    })();

    /* ==========================================================
       2. 3D PERSPECTIVE TILT CARDS & SCROLL REVEAL
       ========================================================== */
    document.querySelectorAll('.tilt-card').forEach(card => {
      card.addEventListener('mousemove', e => {
        const rect = card.getBoundingClientRect();
        const x = e.clientX - rect.left;
        const y = e.clientY - rect.top;
        const rx = ((y / rect.height) - 0.5) * -8;
        const ry = ((x / rect.width) - 0.5) * 8;
        card.style.transform = `perspective(900px) rotateX(${rx}deg) rotateY(${ry}deg) translateY(-4px)`;
        card.style.setProperty('--mx', `${(x / rect.width) * 100}%`);
        card.style.setProperty('--my', `${(y / rect.height) * 100}%`);
      });
      card.addEventListener('mouseleave', () => {
        card.style.transform = 'perspective(900px) rotateX(0) rotateY(0) translateY(0)';
      });
    });

    const observer = new IntersectionObserver(entries => {
      entries.forEach(entry => {
        if (entry.isIntersecting) entry.target.classList.add('visible');
      });
    }, { threshold: 0.12 });
    document.querySelectorAll('.reveal').forEach(el => observer.observe(el));

    /* ==========================================================
       3. ACCESSIBILITY, DIRECTORY FILTERING & LIVE PASS
       ========================================================== */
    let currentFont = 16;
    function adjustFont(delta) {
      currentFont = Math.min(20, Math.max(13, currentFont + delta));
      document.documentElement.style.setProperty('--base-font', currentFont + 'px');
    }
    function toggleContrast() {
      document.body.classList.toggle('high-contrast');
    }

    let activeSpec = 'ALL';
    function filterBySpecialty(spec, btnEl) {
      activeSpec = spec;
      document.querySelectorAll('.pill-btn').forEach(b => b.classList.remove('active'));
      if (btnEl) {
        btnEl.classList.add('active');
      } else {
        document.querySelectorAll('.pill-btn').forEach(b => {
          if (b.textContent.trim() === spec) b.classList.add('active');
        });
        document.getElementById('medecins').scrollIntoView({ behavior: 'smooth' });
      }
      filterDirectory();
    }

    function filterDirectory() {
      const q = document.getElementById('globalSearch').value.toLowerCase().trim();
      document.querySelectorAll('#doctorGrid .doc-card').forEach(card => {
        const matchesSpec = (activeSpec === 'ALL' || card.dataset.spec === activeSpec);
        const matchesQuery = (!q || card.dataset.name.includes(q));
        card.style.display = (matchesSpec && matchesQuery) ? 'flex' : 'none';
      });
    }

    function selectDoctor(id) {
      document.getElementById('id_medecin').value = id;
      updateLivePass();
      document.getElementById('rendez-vous').scrollIntoView({ behavior: 'smooth' });
    }

    function updateLivePass() {
      const nom = document.getElementById('nom').value.trim();
      const prenom = document.getElementById('prenom').value.trim();
      document.getElementById('passPatient').textContent = (prenom || nom) ? `${prenom} ${nom}`.trim() : 'Votre Nom Complet';

      const docSelect = document.getElementById('id_medecin');
      document.getElementById('passDoctor').textContent = docSelect.value
        ? docSelect.options[docSelect.selectedIndex].text
        : 'Non sélectionné';

      const dt = document.getElementById('date_heure').value;
      document.getElementById('passDate').textContent = dt ? dt.replace('T', ' à ') : 'À définir';

      const ins = document.getElementById('type_assurance').value;
      document.getElementById('passInsurance').textContent = ins ? `Prise en charge ${ins}` : 'Sans assurance sélectionnée';

      const motif = document.getElementById('motif').value.trim();
      document.getElementById('passMotif').textContent = motif || 'Consultation générale';
    }
  </script>
</body>
</html>