<?php
// actions/book_rdv.php
session_start();
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit;
}

// Sanitize & collect inputs matching NEW DATABASE.txt columns
$nom        = trim($_POST['nom'] ?? '');
$prenom     = trim($_POST['prenom'] ?? '');
$sexe       = $_POST['sexe'] ?? 'M';
$adresse    = trim($_POST['adresse'] ?? '');
$dob        = $_POST['date_naissance'] ?? '';
$telephone  = trim($_POST['telephone'] ?? '');
$assurance  = !empty($_POST['type_assurance']) ? $_POST['type_assurance'] : null;
$num_assur  = !empty($_POST['numero_assurance']) ? trim($_POST['numero_assurance']) : null;
$travail    = !empty($_POST['type_travail']) ? $_POST['type_travail'] : null;

$id_medecin = (int) ($_POST['id_medecin'] ?? 0);
$date_heure = str_replace('T', ' ', $_POST['date_heure'] ?? '') . ':00';
$motif      = trim($_POST['motif'] ?? 'Consultation générale');

try {
    $conn->begin_transaction();

    // 1. Check if Patient already exists by unique Telephone
    $stmt = $conn->prepare("SELECT ID_Patient FROM Patient WHERE Telephone = ?");
    $stmt->bind_param("s", $telephone);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($row = $res->fetch_assoc()) {
        $id_patient = (int) $row['ID_Patient'];
    } else {
        // Insert new Patient
        $insertPatient = $conn->prepare(
            "INSERT INTO Patient (Nom, Prenom, Sexe, Adresse, Date_Naissance, Telephone, Type_Assurance, Numero_Assurance, Type_Travail)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $insertPatient->bind_param(
            "sssssssss",
            $nom, $prenom, $sexe, $adresse, $dob, $telephone, $assurance, $num_assur, $travail
        );
        $insertPatient->execute();
        $id_patient = $conn->insert_id;
    }

    // 2. Insert Rendez_Vous (Statut defaults to 'EN ATTENTE')
    $insertRdv = $conn->prepare(
        "INSERT INTO Rendez_Vous (Date_Heure, Motif, FK_ID_Patient, FK_ID_Medecin)
         VALUES (?, ?, ?, ?)"
    );
    $insertRdv->bind_param("ssii", $date_heure, $motif, $id_patient, $id_medecin);
    $insertRdv->execute();

    $conn->commit();
    $_SESSION['flash_success'] = "Rendez-vous confirmé (Statut : EN ATTENTE) pour le " . htmlspecialchars($date_heure) . ".";
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    // Error 1062 = Duplicate entry (e.g., uq_medecin_creneau time slot already taken)
    if ($e->getCode() === 1062) {
        $_SESSION['flash_error'] = "Ce créneau est déjà réservé pour ce médecin. Veuillez choisir une autre heure.";
    } else {
        $_SESSION['flash_error'] = "Impossible d'enregistrer le rendez-vous : " . $e->getMessage();
    }
}

header('Location: ../index.php#rendez-vous');
exit;