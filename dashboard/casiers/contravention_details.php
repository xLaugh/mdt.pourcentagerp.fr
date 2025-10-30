<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: /login.php');
    exit;
}

// Inclusion du fichier de connexion à la base de données
require_once '../../config/db.php';

// Vérifier si un ID de contravention est fourni
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$contravention_id = intval($_GET['id']);
$message = '';
$error = '';

// Traitement de la mise à jour du statut de paiement
if (isset($_POST['marquer_paye']) && $_POST['marquer_paye'] == 1) {
    $stmt = $mysqli->prepare("UPDATE contraventions SET statut_paiement = 2 WHERE id = ?");
    $stmt->bind_param("i", $contravention_id);
    
    if ($stmt->execute()) {
        // Journaliser l'action
        if (isset($_SESSION['id'])) {
            $stmt = $mysqli->prepare("INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, ?, ?, ?)");
            $action = "Mise à jour";
            $description = "Contravention #" . $contravention_id . " marquée comme payée";
            $ip = $_SERVER['REMOTE_ADDR'];
            $stmt->bind_param("isss", $_SESSION['id'], $action, $description, $ip);
            $stmt->execute();
        }
        
        $message = "La contravention a été marquée comme payée avec succès.";
    } else {
        $error = "Une erreur est survenue lors de la mise à jour du statut de paiement.";
    }
}

// Traitement de l'ajout d'un rapport associé
if (isset($_POST['ajouter_rapport']) && !empty($_POST['rapport_id'])) {
    $rapport_id = intval($_POST['rapport_id']);
    
    // Vérifier si le rapport existe
    $stmt = $mysqli->prepare("SELECT id FROM rapports WHERE id = ?");
    $stmt->bind_param("i", $rapport_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Vérifier si le rapport n'est pas déjà associé
        $stmt = $mysqli->prepare("SELECT rapport_id FROM contravention_rapports WHERE contravention_id = ? AND rapport_id = ?");
        $stmt->bind_param("ii", $contravention_id, $rapport_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 0) {
            // Associer le rapport
            $stmt = $mysqli->prepare("INSERT INTO contravention_rapports (contravention_id, rapport_id) VALUES (?, ?)");
            $stmt->bind_param("ii", $contravention_id, $rapport_id);
            
            if ($stmt->execute()) {
                // Journaliser l'action
                if (isset($_SESSION['id'])) {
                    $stmt = $mysqli->prepare("INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, ?, ?, ?)");
                    $action = "Association";
                    $description = "Rapport #" . $rapport_id . " associé à la contravention #" . $contravention_id;
                    $ip = $_SERVER['REMOTE_ADDR'];
                    $stmt->bind_param("isss", $_SESSION['id'], $action, $description, $ip);
                    $stmt->execute();
                }
                
                // Redirection pour rafraîchir la page sans message
                header("Location: contravention_details.php?id=" . $contravention_id);
                exit;
            } else {
                $error = "Une erreur est survenue lors de l'association du rapport.";
            }
        } else {
            $error = "Ce rapport est déjà associé à cette contravention.";
        }
    } else {
        $error = "Le rapport sélectionné n'existe pas.";
    }
}

// Récupérer les informations de la contravention
$stmt = $mysqli->prepare("
    SELECT co.*, ca.citoyen_id, ca.id AS casier_id
    FROM contraventions co
    JOIN casiers ca ON co.casier_id = ca.id
    WHERE co.id = ?
");
$stmt->bind_param("i", $contravention_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('Location: index.php');
    exit;
}

$contravention = $result->fetch_assoc();
$casier_id = $contravention['casier_id'];
$citoyen_id = $contravention['citoyen_id'];

// Récupérer les informations du citoyen
$stmt = $mysqli->prepare("
    SELECT prenom, nom, date_naissance, telephone, photo_identite
    FROM citoyens
    WHERE id = ?
");
$stmt->bind_param("i", $citoyen_id);
$stmt->execute();
$citoyen = $stmt->get_result()->fetch_assoc();

// Récupérer les agents associés
$agents = [];
$stmt = $mysqli->prepare("
    SELECT a.id, a.prenom, a.nom, a.matricule, a.grade
    FROM contravention_agents ca
    JOIN agents a ON ca.agent_id = a.id
    WHERE ca.contravention_id = ?
");
$stmt->bind_param("i", $contravention_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $agents[] = $row;
}

// Récupérer les rapports associés
$rapports = [];
$stmt = $mysqli->prepare("
    SELECT r.id, r.titre, r.date_creation, a.prenom, a.nom
    FROM contravention_rapports cr
    JOIN rapports r ON cr.rapport_id = r.id
    LEFT JOIN agents a ON r.officier_id = a.id
    WHERE cr.contravention_id = ?
");
$stmt->bind_param("i", $contravention_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $rapports[] = $row;
}

// Récupérer les véhicules associés
$vehicules = [];
$stmt = $mysqli->prepare("
    SELECT v.id, v.plaque, v.modele, v.couleur, c.prenom, c.nom
    FROM contravention_vehicules cv
    JOIN vehicules v ON cv.vehicule_id = v.id
    LEFT JOIN citoyens c ON v.proprietaire_id = c.id
    WHERE cv.contravention_id = ?
");
$stmt->bind_param("i", $contravention_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $vehicules[] = $row;
}

// Récupérer les armes associées
$armes = [];
$stmt = $mysqli->prepare("
    SELECT a.id, a.arme, a.immatriculation, c.prenom, c.nom
    FROM contravention_armes ca
    JOIN armes a ON ca.arme_id = a.id
    LEFT JOIN citoyens c ON a.proprietaire_id = c.id
    WHERE ca.contravention_id = ?
");
$stmt->bind_param("i", $contravention_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $armes[] = $row;
}

// Récupérer les photos
$photos = [];
$stmt = $mysqli->prepare("
    SELECT id, chemin_photo, date_ajout
    FROM contravention_photos
    WHERE contravention_id = ?
    ORDER BY date_ajout
");
$stmt->bind_param("i", $contravention_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $photos[] = $row;
}

// Journaliser l'action
if (isset($_SESSION['agent_id'])) {
    $stmt = $mysqli->prepare("INSERT INTO logs (agent_id, action, description, date_creation) VALUES (?, ?, ?, NOW())");
    $action = "Consultation";
    $description = "Consultation de la contravention #" . $contravention_id . " du casier de " . $citoyen['prenom'] . ' ' . $citoyen['nom'];
    $stmt->bind_param("iss", $_SESSION['agent_id'], $action, $description);
    $stmt->execute();
}

// Fonction pour formater la date de naissance
function formatDateNaissance($date) {
    if (empty($date)) return "Non renseignée";
    return date('d/m/Y', strtotime($date));
}

// Fonction pour obtenir l'âge à partir de la date de naissance
function getAge($date_naissance) {
    if (empty($date_naissance)) return "?";
    $date = new DateTime($date_naissance);
    $now = new DateTime();
    $interval = $now->diff($date);
    return $interval->y;
}

// Fonction pour obtenir les initiales d'une personne
function getInitiales($prenom, $nom) {
    $initiales = "";
    if (!empty($prenom)) $initiales .= strtoupper(substr($prenom, 0, 1));
    if (!empty($nom)) $initiales .= strtoupper(substr($nom, 0, 1));
    return $initiales;
}

// Fonction pour formater le statut de paiement
function formatStatutPaiement($statut) {
    switch ($statut) {
        case 0:
            return '<span class="px-2 py-1 bg-gray-600 text-gray-200 rounded-full text-xs font-semibold">Non distribué</span>';
        case 1:
            return '<span class="px-2 py-1 bg-yellow-600 text-yellow-100 rounded-full text-xs font-semibold">En attente</span>';
        case 2:
            return '<span class="px-2 py-1 bg-green-600 text-green-100 rounded-full text-xs font-semibold">Payé</span>';
        default:
            return '<span class="px-2 py-1 bg-gray-600 text-gray-200 rounded-full text-xs font-semibold">Inconnu</span>';
    }
}

// Fonction pour formater la durée de GAV
function formatDureeGAV($minutes) {
    if ($minutes == 0) {
        return 'Aucune';
    }
    
    $heures = floor($minutes / 60);
    $mins = $minutes % 60;
    
    if ($heures > 0) {
        return $heures . 'h' . ($mins > 0 ? ' ' . $mins . 'min' : '');
    } else {
        return $mins . 'min';
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails de la Contravention - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fancyapps/ui@4.0/dist/fancybox.css">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #1f2937;
            color: #f3f4f6;
        }
        
        .main-content {
            margin-left: 16rem;
        }
        
        .card {
            background-color: #374151;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        
        .ts-control {
            background-color: #374151 !important;
            border-color: #4b5563 !important;
            color: #f3f4f6 !important;
        }
        
        .ts-dropdown {
            background-color: #374151 !important;
            border-color: #4b5563 !important;
            color: #f3f4f6 !important;
        }
        
        .ts-dropdown .active {
            background-color: #4b5563 !important;
            color: #f3f4f6 !important;
        }
        
        .ts-dropdown .option:hover {
            background-color: #6b7280 !important;
        }
        
        .ts-control input {
            color: #f3f4f6 !important;
        }
        
        .ts-control .item {
            background-color: #3b82f6 !important;
            color: #f3f4f6 !important;
            border-radius: 0.25rem !important;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include '../../includes/navbar.php'; ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Détails de la Contravention</h1>
            <div class="flex space-x-2">
                <a href="details.php?id=<?php echo $casier_id; ?>" class="px-4 py-2 bg-gray-700 text-white rounded-md hover:bg-gray-600">
                    <i class="fas fa-arrow-left mr-2"></i>Retour au casier
                </a>
                <?php if($_SESSION["grade"] == "Sergent 1" || $_SESSION["grade"] == "Sergent 2" || $_SESSION["grade"] == "Lieutenant" || $_SESSION["grade"] == "Shérif Adjoint" || $_SESSION["grade"] == "Shérif"): ?>
                <a href="modifier_contravention.php?id=<?php echo $contravention_id; ?>" class="px-4 py-2 bg-orange-600 text-white rounded-md hover:bg-orange-700">
                    <i class="fas fa-edit mr-2"></i>Modifier
                </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 alert" role="alert">
                <p><?php echo $message; ?></p>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 alert" role="alert">
                <p><?php echo $error; ?></p>
            </div>
        <?php endif; ?>

        <!-- Informations du citoyen -->
        <div class="bg-gray-800 rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold text-white mb-4">Informations du citoyen</h2>
            
            <div class="flex items-start">
                <?php if (!empty($citoyen['photo_identite'])): ?>
                    <img src="/<?php echo htmlspecialchars($citoyen['photo_identite']); ?>" alt="Photo d'identité" class="w-24 h-24 rounded-full object-cover mr-6">
                <?php else: ?>
                    <div class="w-24 h-24 rounded-full bg-gray-600 flex items-center justify-center mr-6">
                        <span class="text-2xl font-semibold text-gray-300">
                            <?php echo getInitiales($citoyen['prenom'], $citoyen['nom']); ?>
                        </span>
                    </div>
                <?php endif; ?>
                
                <div>
                    <h3 class="text-lg font-semibold text-white">
                        <?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?>
                    </h3>
                    <p class="text-sm text-gray-300 mt-1">
                        <i class="fas fa-birthday-cake mr-1"></i> 
                        <?php echo formatDateNaissance($citoyen['date_naissance']); ?> 
                        (<?php echo getAge($citoyen['date_naissance']); ?> ans)
                    </p>
                    <?php if (!empty($citoyen['telephone'])): ?>
                        <p class="text-sm text-gray-300 mt-1">
                            <i class="fas fa-phone mr-1"></i> 
                            <?php echo htmlspecialchars($citoyen['telephone']); ?>
                        </p>
                    <?php endif; ?>
                    <div class="mt-2">
                        <a href="../citoyens/details.php?id=<?php echo $citoyen_id; ?>" class="text-blue-400 hover:text-blue-300 text-sm">
                            <i class="fas fa-user mr-1"></i> Voir la fiche complète
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Détails de la contravention -->
        <div class="bg-gray-800 rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold text-white mb-4">Détails de la contravention</h2>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Infractions -->
                <div class="md:col-span-2">
                    <h3 class="text-lg font-semibold text-white mb-2">Infractions</h3>
                    <div class="bg-gray-700 rounded-lg p-4">
                        <p class="text-gray-300">
                            <?php echo nl2br(htmlspecialchars($contravention['infractions'])); ?>
                        </p>
                    </div>
                </div>
                
                <!-- Informations générales -->
                <div>
                    <h3 class="text-lg font-semibold text-white mb-2">Informations générales</h3>
                    <div class="bg-gray-700 rounded-lg p-4">
                        <p class="text-sm text-gray-300 mb-2">
                            <span class="font-medium">Date d'enregistrement:</span> 
                            <?php echo date('d/m/Y à H:i', strtotime($contravention['date_enregistrement'])); ?>
                        </p>
                        <p class="text-sm text-gray-300 mb-2">
                            <span class="font-medium">Montant de l'amende:</span> 
                            <?php echo $contravention['montant_amende'] > 0 ? number_format($contravention['montant_amende'], 0, ',', ' ') . ' $' : 'Aucune amende'; ?>
                        </p>
                        <p class="text-sm text-gray-300 mb-2">
                            <span class="font-medium">Durée de garde à vue:</span> 
                            <?php echo formatDureeGAV($contravention['duree_gav']); ?>
                        </p>
                        <p class="text-sm text-gray-300 mb-2" id="paiement">
                            <span class="font-medium">Statut de paiement:</span> 
                            <?php echo formatStatutPaiement($contravention['statut_paiement']); ?>
                            
                            <?php if ($contravention['statut_paiement'] == 1): ?>
                                <form method="post" action="" class="inline-block ml-2">
                                    <input type="hidden" name="marquer_paye" value="1">
                                    <button type="submit" class="px-2 py-1 bg-green-600 text-white text-xs rounded hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500">
                                        <i class="fas fa-check mr-1"></i>Marquer comme payé
                                    </button>
                                </form>
                            <?php endif; ?>
                        </p>
                        <p class="text-sm text-gray-300">
                            <span class="font-medium">Demande d'avocat:</span> 
                            <?php echo $contravention['demande_avocat'] ? 'Oui' : 'Non'; ?>
                        </p>
                    </div>
                </div>
                
                <!-- Notes -->
                <?php if (!empty($contravention['notes'])): ?>
                <div>
                    <h3 class="text-lg font-semibold text-white mb-2">Notes</h3>
                    <div class="bg-gray-700 rounded-lg p-4">
                        <p class="text-sm text-gray-300">
                            <?php echo nl2br(htmlspecialchars($contravention['notes'])); ?>
                        </p>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Agents impliqués -->
        <?php if (!empty($agents)): ?>
        <div class="bg-gray-800 rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold text-white mb-4">Agents impliqués</h2>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <?php foreach ($agents as $agent): ?>
                <div class="bg-gray-700 rounded-lg p-4">
                    <h3 class="text-md font-semibold text-white">
                        <?php echo htmlspecialchars($agent['grade'] . ' ' . $agent['prenom'] . ' ' . $agent['nom']); ?>
                    </h3>
                    <p class="text-sm text-gray-300 mt-1">
                        <i class="fas fa-id-badge mr-1"></i> Matricule: <?php echo htmlspecialchars($agent['matricule']); ?>
                    </p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Éléments associés -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <!-- Rapports associés -->
            <div class="bg-gray-800 rounded-lg shadow-md p-6">
                <div class="flex justify-between items-center mb-4">
                    <h2 class="text-xl font-semibold text-white">Rapports associés</h2>
                    <button type="button" id="toggleRapportForm" class="px-3 py-1 bg-blue-600 text-white rounded hover:bg-blue-700">
                        <i class="fas fa-plus mr-1"></i>Ajouter
                    </button>
                </div>
                
                <!-- Formulaire d'ajout de rapport (caché par défaut) -->
                <div id="rapportForm" class="bg-gray-700 rounded-lg p-4 mb-4" style="display: none;">
                    <form method="post" action="">
                        <div class="mb-3">
                            <label for="rapport_id" class="block text-sm font-medium text-gray-300 mb-1">Sélectionner un rapport</label>
                            <select id="rapport_id" name="rapport_id" class="w-full bg-gray-600 border border-gray-500 rounded-md text-white">
                                <?php
                                // Récupérer tous les rapports qui ne sont pas déjà associés
                                $stmt = $mysqli->prepare("
                                    SELECT r.id, r.titre, r.date_creation, a.prenom, a.nom
                                    FROM rapports r
                                    LEFT JOIN agents a ON r.officier_id = a.id
                                    WHERE r.id NOT IN (
                                        SELECT rapport_id FROM contravention_rapports WHERE contravention_id = ?
                                    )
                                    ORDER BY r.date_creation DESC
                                    LIMIT 50
                                ");
                                $stmt->bind_param("i", $contravention_id);
                                $stmt->execute();
                                $result = $stmt->get_result();
                                
                                while ($rapport = $result->fetch_assoc()) {
                                    $date = date('d/m/Y', strtotime($rapport['date_creation']));
                                    $officier = !empty($rapport['prenom']) ? $rapport['prenom'] . ' ' . $rapport['nom'] : 'Non assigné';
                                    echo '<option value="' . $rapport['id'] . '">' . htmlspecialchars($rapport['titre']) . ' - ' . $date . ' (' . $officier . ')</option>';
                                }
                                ?>
                            </select>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" name="ajouter_rapport" value="1" class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
                                <i class="fas fa-link mr-1"></i>Associer
                            </button>
                        </div>
                    </form>
                </div>
                
                <div class="space-y-3">
                    <?php if (!empty($rapports)): ?>
                        <?php foreach ($rapports as $rapport): ?>
                        <div class="bg-gray-700 rounded-lg p-3">
                            <h3 class="text-md font-semibold text-white">
                                <?php echo htmlspecialchars($rapport['titre']); ?>
                            </h3>
                            <p class="text-sm text-gray-300 mt-1">
                                <i class="fas fa-calendar mr-1"></i> 
                                <?php echo date('d/m/Y', strtotime($rapport['date_creation'])); ?>
                            </p>
                            <p class="text-sm text-gray-300 mt-1">
                                <i class="fas fa-user mr-1"></i> 
                                <?php echo htmlspecialchars($rapport['prenom'] . ' ' . $rapport['nom']); ?>
                            </p>
                            <div class="mt-2">
                                <a href="../rapports/voir.php?id=<?php echo $rapport['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm">
                                    <i class="fas fa-eye mr-1"></i> Voir le rapport
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="bg-gray-700 rounded-lg p-3">
                            <p class="text-gray-400 italic">Aucun rapport associé</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Véhicules impliqués -->
            <?php if (!empty($vehicules)): ?>
            <div class="bg-gray-800 rounded-lg shadow-md p-6">
                <h2 class="text-xl font-semibold text-white mb-4">Véhicules impliqués</h2>
                
                <div class="space-y-3">
                    <?php foreach ($vehicules as $vehicule): ?>
                    <div class="bg-gray-700 rounded-lg p-3">
                        <h3 class="text-md font-semibold text-white">
                            <?php echo htmlspecialchars($vehicule['plaque']); ?>
                        </h3>
                        <p class="text-sm text-gray-300 mt-1">
                            <i class="fas fa-car mr-1"></i> 
                            <?php echo htmlspecialchars($vehicule['modele'] . ' ' . $vehicule['couleur']); ?>
                        </p>
                        <?php if (!empty($vehicule['prenom'])): ?>
                        <p class="text-sm text-gray-300 mt-1">
                            <i class="fas fa-user mr-1"></i> 
                            Propriétaire: <?php echo htmlspecialchars($vehicule['prenom'] . ' ' . $vehicule['nom']); ?>
                        </p>
                        <?php endif; ?>
                        <div class="mt-2">
                            <a href="../vehicules/details.php?id=<?php echo $vehicule['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm">
                                <i class="fas fa-eye mr-1"></i> Voir le véhicule
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Armes impliquées -->
            <?php if (!empty($armes)): ?>
            <div class="bg-gray-800 rounded-lg shadow-md p-6">
                <h2 class="text-xl font-semibold text-white mb-4">Armes impliquées</h2>
                
                <div class="space-y-3">
                    <?php foreach ($armes as $arme): ?>
                    <div class="bg-gray-700 rounded-lg p-3">
                        <h3 class="text-md font-semibold text-white">
                            <?php echo htmlspecialchars($arme['arme']); ?>
                        </h3>
                        <p class="text-sm text-gray-300 mt-1">
                            <i class="fas fa-fingerprint mr-1"></i> 
                            Immatriculation: <?php echo htmlspecialchars($arme['immatriculation']); ?>
                        </p>
                        <?php if (!empty($arme['prenom'])): ?>
                        <p class="text-sm text-gray-300 mt-1">
                            <i class="fas fa-user mr-1"></i> 
                            Propriétaire: <?php echo htmlspecialchars($arme['prenom'] . ' ' . $arme['nom']); ?>
                        </p>
                        <?php endif; ?>
                        <div class="mt-2">
                            <a href="../armes/details.php?id=<?php echo $arme['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm">
                                <i class="fas fa-eye mr-1"></i> Voir l'arme
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Photos -->
        <?php if (!empty($photos)): ?>
        <div class="bg-gray-800 rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-xl font-semibold text-white mb-4">Photos (<?php echo count($photos); ?>)</h2>
            
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                <?php foreach ($photos as $photo): ?>
                <a href="/<?php echo htmlspecialchars($photo['chemin_photo']); ?>" data-fancybox="gallery" class="block">
                    <div class="bg-gray-700 rounded-lg overflow-hidden">
                        <img src="/<?php echo htmlspecialchars($photo['chemin_photo']); ?>" alt="Photo" class="w-full h-48 object-cover">
                        <div class="p-2">
                            <p class="text-xs text-gray-300">
                                <i class="fas fa-calendar mr-1"></i> 
                                <?php echo date('d/m/Y à H:i', strtotime($photo['date_ajout'])); ?>
                            </p>
                        </div>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/@fancyapps/ui@4.0/dist/fancybox.umd.js"></script>
    <script>
        $(document).ready(function() {
            // Initialisation de Fancybox pour les galeries d'images
            Fancybox.bind("[data-fancybox]", {
                // Options de Fancybox
            });
            
            // Gestion des alertes
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.transition = 'opacity 1s ease-out';
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        alert.style.display = 'none';
                    }, 1000);
                }, 5000);
            });
            
            // Toggle formulaire d'ajout de rapport
            $('#toggleRapportForm').click(function() {
                $('#rapportForm').slideToggle();
            });
            
            // Initialiser Tom Select pour le sélecteur de rapport
            new TomSelect('#rapport_id', {
                plugins: ['clear_button'],
                placeholder: 'Rechercher un rapport...',
                create: false
            });
        });
    </script>
</body>
</html> 