<?php
// Afficher toutes les erreurs pour le débogage
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Définir le fuseau horaire sur Europe/Paris
date_default_timezone_set('Europe/Paris');

session_start();

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../../index.php");
    exit;
}

require_once "../../config/db.php";

// Vérifier si l'ID du citoyen est fourni
if(!isset($_GET["id"]) || empty(trim($_GET["id"]))){
    header("location: index.php");
    exit;
}

// Récupérer les détails du citoyen
$id = trim($_GET["id"]);
$citoyen = null;

// Récupérer les informations sur l'agent connecté
$agent_id = $_SESSION["id"];
$agent_grade = $_SESSION["grade"];

$sql = "SELECT * FROM citoyens WHERE id = ?";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows == 1){
            $citoyen = $result->fetch_assoc();
        } else{
            // Citoyen non trouvé
            header("location: index.php");
            exit;
        }
    } else{
        echo "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
    }
    
    $stmt->close();
} else{
    echo "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
}

// Vérifier si l'agent a le droit de modifier ce citoyen
$can_edit = false;

// Si l'agent est Deputy 1 ou supérieur, il peut modifier
if ($agent_grade == "Deputy 1" || $agent_grade == "Deputy 2" || $agent_grade == "Deputy 3" || $agent_grade == "Senior Deputy" || 
    $agent_grade == "Sergent 1" || $agent_grade == "Sergent 2" || $agent_grade == "Lieutenant" || 
    $agent_grade == "Shérif Adjoint" || $agent_grade == "Shérif") {
    $can_edit = true;
}
// Si l'agent est l'auteur de la fiche, il peut modifier
else {
    // Vérifier si l'agent est celui qui a créé le citoyen
    $sql_creator = "SELECT agent_id FROM logs WHERE action = 'Création citoyen' AND description LIKE ? ORDER BY date_action ASC LIMIT 1";
    if($stmt_creator = $mysqli->prepare($sql_creator)){
        $description_pattern = "%citoyen (ID: " . $id . ")%";
        $stmt_creator->bind_param("s", $description_pattern);
        
        if($stmt_creator->execute()){
            $result_creator = $stmt_creator->get_result();
            
            if($result_creator->num_rows == 1){
                $log = $result_creator->fetch_assoc();
                if($log['agent_id'] == $agent_id){
                    $can_edit = true;
                }
            }
        }
        
        $stmt_creator->close();
    }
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

// Récupérer les véhicules du citoyen
$vehicules = [];
$sql = "SELECT * FROM vehicules WHERE proprietaire_id = ? ORDER BY modele";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        while($row = $result->fetch_assoc()){
            $vehicules[] = $row;
        }
    }
    
    $stmt->close();
}

// Récupérer les armes du citoyen
$armes = [];
$sql = "SELECT * FROM armes WHERE proprietaire_id = ? ORDER BY arme";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        while($row = $result->fetch_assoc()){
            $armes[] = $row;
        }
    }
    
    $stmt->close();
}

// Récupérer les plaintes liées au citoyen
$plaintes = [];
$sql = "SELECT p.*, a.prenom as officier_prenom, a.nom as officier_nom 
        FROM plaintes p 
        LEFT JOIN agents a ON p.officier_id = a.id 
        WHERE p.citoyen_id = ? 
        ORDER BY p.date_creation DESC";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        while($row = $result->fetch_assoc()){
            $plaintes[] = $row;
        }
    }
    
    $stmt->close();
}

// Récupérer les rapports liés au citoyen
$rapports = [];
$sql = "SELECT r.*, a.prenom as officier_prenom, a.nom as officier_nom 
        FROM rapports r 
        JOIN rapport_citoyen rc ON r.id = rc.rapport_id 
        LEFT JOIN agents a ON r.officier_id = a.id 
        WHERE rc.citoyen_id = ? 
        ORDER BY r.date_creation DESC";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        while($row = $result->fetch_assoc()){
            $rapports[] = $row;
        }
    }
    
    $stmt->close();
}

// Récupérer les informations du casier judiciaire
$casier = null;
$sql = "SELECT id, date_creation FROM casiers WHERE citoyen_id = ?";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows > 0){
            $casier = $result->fetch_assoc();
        }
    }
    
    $stmt->close();
}

// Récupérer la dernière contravention si un casier existe
$derniere_contravention = null;
if($casier){
    $sql = "SELECT id, infractions, montant_amende, date_enregistrement, statut_paiement 
            FROM contraventions 
            WHERE casier_id = ? 
            ORDER BY date_enregistrement DESC 
            LIMIT 1";
    if($stmt = $mysqli->prepare($sql)){
        $stmt->bind_param("i", $casier['id']);
        
        if($stmt->execute()){
            $result = $stmt->get_result();
            
            if($result->num_rows > 0){
                $derniere_contravention = $result->fetch_assoc();
            }
        }
        
        $stmt->close();
    }
    
    // Compter le nombre total de contraventions
    $sql = "SELECT COUNT(*) as total FROM contraventions WHERE casier_id = ?";
    if($stmt = $mysqli->prepare($sql)){
        $stmt->bind_param("i", $casier['id']);
        
        if($stmt->execute()){
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $casier['nb_contraventions'] = $row['total'];
        }
        
        $stmt->close();
    }
}

$mysqli->close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails du citoyen - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #111827;
            color: #f3f4f6;
        }
        
        .main-content {
            margin-left: 16rem;
        }
        
        .card {
            background-color: #1f2937;
            border-radius: 0.75rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            transition: all 0.3s ease;
        }
        
        .card:hover {
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background-color: #374151;
            padding: 0.75rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.875rem;
            color: #f3f4f6;
        }
        
        td {
            padding: 0.75rem;
            border-bottom: 1px solid #4b5563;
        }
        
        tr:hover {
            background-color: #374151;
        }
        
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .badge-blue {
            background-color: rgba(59, 130, 246, 0.1);
            color: #60a5fa;
        }
        
        .badge-green {
            background-color: rgba(16, 185, 129, 0.1);
            color: #34d399;
        }
        
        .badge-red {
            background-color: rgba(239, 68, 68, 0.1);
            color: #f87171;
        }
        
        .badge-yellow {
            background-color: rgba(245, 158, 11, 0.1);
            color: #fbbf24;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            font-weight: 500;
            transition: all 0.2s ease;
        }
        
        .btn-primary {
            background-color: #3b82f6;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #2563eb;
        }
        
        .btn-warning {
            background-color: #f59e0b;
            color: white;
        }
        
        .btn-warning:hover {
            background-color: #d97706;
        }
        
        .btn-gray {
            background-color: #4b5563;
            color: white;
        }
        
        .btn-gray:hover {
            background-color: #374151;
        }
        
        .info-card {
            background-color: #1f2937;
            border-radius: 0.5rem;
            padding: 1.5rem;
            transition: all 0.3s ease;
        }
        
        .info-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <div>
                <a href="index.php" class="text-gray-400 hover:text-gray-300 flex items-center">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                    Retour à la liste
                </a>
                <h1 class="text-3xl font-bold text-white mt-2">
                    <?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?>
                </h1>
            </div>
            
            <div class="flex space-x-3">
                <?php if($can_edit): ?>
                <a href="modifier.php?id=<?php echo $citoyen['id']; ?>" class="btn btn-warning">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                    Modifier
                </a>
                <?php endif; ?>
                
                <a href="index.php" class="btn btn-gray">
                    Retour à la liste
                </a>
            </div>
        </div>
        
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-1">
                <div class="bg-gray-800 rounded-md overflow-hidden mb-6">
                    <div class="p-6">
                        <h2 class="text-xl font-semibold text-white mb-4">Informations personnelles</h2>
                    
                        <div class="flex flex-col md:flex-row">
                    <!-- Photo d'identité -->
                            <div class="mb-4 md:mb-0 md:mr-6 flex-shrink-0">
                        <?php if(!empty($citoyen['photo_identite'])): ?>
                                <div class="w-40 h-40 rounded-md overflow-hidden bg-gray-700">
                                    <img src="../../<?php echo htmlspecialchars($citoyen['photo_identite']); ?>" alt="Photo d'identité" class="w-full h-full object-cover">
                        </div>
                        <?php else: ?>
                                <div class="w-40 h-40 rounded-md overflow-hidden bg-gray-700 flex items-center justify-center">
                                    <svg class="w-20 h-20 text-gray-500" fill="currentColor" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg">
                                        <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd"></path>
                            </svg>
                                </div>
                                <?php endif; ?>
                                <?php if($can_edit): ?>
                                <div class="mt-2 text-center">
                                    <a href="modifier.php?id=<?php echo $citoyen['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm">
                                        <?php echo empty($citoyen['photo_identite']) ? 'Ajouter une photo' : 'Modifier la photo'; ?>
                                    </a>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                            <!-- Informations -->
                            <div class="flex-grow space-y-4">
                        <div>
                            <p class="text-sm text-gray-400">Nom complet</p>
                            <p class="font-medium"><?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?></p>
                        </div>
                        
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                                        <p class="text-sm text-gray-400">Sexe</p>
                                        <p class="font-medium">
                                            <?php 
                                            if($citoyen['sexe'] === 0) {
                                                echo "Homme";
                                            } elseif($citoyen['sexe'] === 1) {
                                                echo "Femme";
                                            } else {
                                                echo "Non spécifié";
                                            }
                                            ?>
                                        </p>
                        </div>
                        
                        <div>
                            <p class="text-sm text-gray-400">Date de naissance</p>
                            <p class="font-medium">
                                <?php 
                                if(!empty($citoyen['date_naissance'])) {
                                                $date = new DateTime($citoyen['date_naissance']);
                                                echo $date->format('d/m/Y');
                                } else {
                                                echo "Non renseignée";
                                }
                                ?>
                            </p>
                        </div>
                        
                        <div>
                            <p class="text-sm text-gray-400">Lieu de naissance</p>
                                        <p class="font-medium">
                                            <?php echo !empty($citoyen['lieu_naissance']) ? htmlspecialchars($citoyen['lieu_naissance']) : "Non renseigné"; ?>
                                        </p>
                                    </div>
                                    
                                    <div>
                                        <p class="text-sm text-gray-400">Ethnie</p>
                                        <p class="font-medium">
                                            <?php echo !empty($citoyen['ethnie']) ? htmlspecialchars($citoyen['ethnie']) : "Non renseignée"; ?>
                                        </p>
                        </div>
                        
                        <div>
                            <p class="text-sm text-gray-400">Téléphone</p>
                                        <p class="font-medium">
                                            <?php echo !empty($citoyen['telephone']) ? htmlspecialchars($citoyen['telephone']) : "Non renseigné"; ?>
                                        </p>
                        </div>
                        
                        <div>
                                        <p class="text-sm text-gray-400">Travail</p>
                                        <p class="font-medium">
                                            <?php echo !empty($citoyen['travail']) ? htmlspecialchars($citoyen['travail']) : "Non renseigné"; ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Licences et statut -->
                        <div class="mt-6 pt-6 border-t border-gray-700">
                            <h3 class="text-lg font-medium text-white mb-3">Licences et statut</h3>
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                                <div class="bg-gray-700 p-3 rounded-md text-center">
                                    <p class="text-sm text-gray-400 mb-1">Permis de conduire</p>
                                    <div class="<?php echo $citoyen['driver_licence'] ? 'text-green-400' : 'text-red-400'; ?> font-medium">
                                        <?php echo $citoyen['driver_licence'] ? 'Valide' : 'Non valide'; ?>
                                    </div>
                                </div>
                                
                                <div class="bg-gray-700 p-3 rounded-md text-center">
                                    <p class="text-sm text-gray-400 mb-1">Permis d'armes</p>
                                    <div class="<?php echo $citoyen['weapon_licence'] ? 'text-green-400' : 'text-red-400'; ?> font-medium">
                                        <?php echo $citoyen['weapon_licence'] ? 'Valide' : 'Non valide'; ?>
                                    </div>
                                </div>
                                
                                <div class="bg-gray-700 p-3 rounded-md text-center">
                                    <p class="text-sm text-gray-400 mb-1">Bracelet électronique</p>
                                    <div class="<?php echo $citoyen['bracelet_electronique'] ? 'text-yellow-400' : 'text-red-400'; ?> font-medium">
                                        <?php echo $citoyen['bracelet_electronique'] ? 'Actif' : 'Inactif'; ?>
                                    </div>
                        </div>
                        
                                <div class="bg-gray-700 p-3 rounded-md text-center">
                                    <p class="text-sm text-gray-400 mb-1">Date d'enregistrement</p>
                                    <div class="text-white font-medium">
                                        <?php echo date('d/m/Y', strtotime($citoyen['date_enregistrement'])); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-gray-800 rounded-lg shadow-lg overflow-hidden mb-6">
                    <div class="p-6">
                        <h2 class="text-xl font-semibold text-white mb-4 flex items-center">
                            <svg class="w-5 h-5 mr-2 text-blue-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            Véhicules
                        </h2>
                        
                        <?php if(empty($vehicules)): ?>
                        <div class="bg-gray-700 rounded-lg p-4 text-center">
                            <p class="text-gray-400">Aucun véhicule enregistré.</p>
                        </div>
                        <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <?php foreach($vehicules as $vehicule): ?>
                            <div class="bg-gray-700 p-4 rounded-lg hover:bg-gray-600 transition-colors">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <div class="font-medium text-lg">
                                            <?php echo htmlspecialchars($vehicule['marque'] . ' ' . $vehicule['modele']); ?>
                                        </div>
                                        <div class="text-sm text-gray-400 mt-1">
                                            <span class="inline-flex items-center bg-gray-800 px-2 py-1 rounded-md">
                                                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5zm6-10.125a1.875 1.875 0 11-3.75 0 1.875 1.875 0 013.75 0zm1.294 6.336a6.721 6.721 0 01-3.17.789 6.721 6.721 0 01-3.168-.789 3.376 3.376 0 016.338 0z" />
                                                </svg>
                                                <?php echo htmlspecialchars($vehicule['plaque']); ?>
                                            </span>
                                            <?php if(!empty($vehicule['couleur'])): ?>
                                            <span class="inline-flex items-center bg-gray-800 px-2 py-1 rounded-md ml-2">
                                                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01" />
                                                </svg>
                                                <?php echo htmlspecialchars($vehicule['couleur']); ?>
                                            </span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if($vehicule['vehicule_vole']): ?>
                                        <div class="mt-2">
                                            <span class="badge badge-red">Véhicule volé</span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <a href="../vehicules/details.php?id=<?php echo $vehicule['id']; ?>" class="btn btn-primary text-xs">
                                        Détails
                                    </a>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        
                        <div class="mt-4">
                            <a href="../vehicules/ajouter.php?citoyen_id=<?php echo $citoyen['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm flex items-center">
                                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                </svg>
                                Ajouter un véhicule
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="bg-gray-800 rounded-lg shadow-lg overflow-hidden mb-6">
                    <div class="p-6">
                        <h2 class="text-xl font-semibold text-white mb-4 flex items-center">
                            <svg class="w-5 h-5 mr-2 text-red-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                            </svg>
                            Armes
                        </h2>
                        
                        <?php if(empty($armes)): ?>
                        <div class="bg-gray-700 rounded-lg p-4 text-center">
                            <p class="text-gray-400">Aucune arme enregistrée.</p>
                        </div>
                        <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <?php foreach($armes as $arme): ?>
                            <div class="bg-gray-700 p-4 rounded-lg hover:bg-gray-600 transition-colors">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <div class="font-medium text-lg">
                                            <?php echo htmlspecialchars($arme['arme']); ?>
                                        </div>
                                        <div class="text-sm text-gray-400 mt-1">
                                            <span class="inline-flex items-center bg-gray-800 px-2 py-1 rounded-md">
                                                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2" />
                                                </svg>
                                                <?php echo htmlspecialchars($arme['immatriculation']); ?>
                                            </span>
                                        </div>
                                        <?php if($arme['arme_volee']): ?>
                                        <div class="mt-2">
                                            <span class="badge badge-red">Arme volée</span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <a href="../armes/details.php?id=<?php echo $arme['id']; ?>" class="btn btn-primary text-xs">
                                        Détails
                                    </a>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        
                        <div class="mt-4">
                            <a href="../armes/ajouter.php?citoyen_id=<?php echo $citoyen['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm flex items-center">
                                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                </svg>
                                Ajouter une arme
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="lg:col-span-2">
                <div class="bg-gray-800 rounded-lg shadow-lg overflow-hidden mb-6">
                    <div class="p-6">
                        <h2 class="text-xl font-semibold text-white mb-4 flex items-center">
                            <svg class="w-5 h-5 mr-2 text-red-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3" />
                            </svg>
                            Casier Judiciaire
                        </h2>
                        
                        <?php if(!$casier): ?>
                        <div class="bg-gray-700 rounded-lg p-4 text-center">
                            <p class="text-gray-400">Aucun casier judiciaire enregistré.</p>
                            <a href="../casiers/creer_casier.php?citoyen_id=<?php echo $citoyen['id']; ?>" class="inline-block mt-3 px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                                <svg class="w-4 h-4 mr-1 inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                </svg>
                                Créer un casier
                            </a>
                        </div>
                        <?php else: ?>
                        <div class="bg-gray-700 rounded-lg p-4">
                            <div class="flex justify-between items-start">
                                <div>
                                    <p class="text-sm text-gray-300 mb-2">
                                        <span class="font-medium">Date de création:</span> 
                                        <?php echo date('d/m/Y à H:i', strtotime($casier['date_creation'])); ?>
                                    </p>
                                    <p class="text-sm text-gray-300 mb-2">
                                        <span class="font-medium">Nombre de contraventions:</span> 
                                        <span class="px-2 py-1 bg-blue-600 text-white rounded-full text-xs font-semibold">
                                            <?php echo $casier['nb_contraventions']; ?> contravention(s)
                                        </span>
                                    </p>
                                </div>
                                <a href="../casiers/details.php?id=<?php echo $casier['id']; ?>" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                                    <svg class="w-4 h-4 mr-1 inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    Voir le casier
                                </a>
                            </div>
                            
                            <?php if($derniere_contravention): ?>
                            <div class="mt-4 border-t border-gray-600 pt-4">
                                <h3 class="text-lg font-semibold text-white mb-2">Dernière contravention</h3>
                                <div class="bg-gray-800 rounded-lg p-3">
                                    <div class="flex justify-between items-start">
                                        <div>
                                            <p class="font-medium text-white">
                                                <?php 
                                                $infractions = htmlspecialchars($derniere_contravention['infractions']);
                                                echo (strlen($infractions) > 100) ? substr($infractions, 0, 100) . '...' : $infractions; 
                                                ?>
                                            </p>
                                            <p class="text-sm text-gray-300 mt-1">
                                                <i class="fas fa-calendar mr-1"></i> 
                                                <?php echo date('d/m/Y à H:i', strtotime($derniere_contravention['date_enregistrement'])); ?>
                                            </p>
                                            <div class="mt-2 flex flex-wrap gap-2">
                                                <?php if($derniere_contravention['montant_amende'] > 0): ?>
                                                <span class="px-2 py-1 bg-red-900 text-red-100 rounded-full text-xs font-semibold">
                                                    <i class="fas fa-dollar-sign mr-1"></i> <?php echo number_format($derniere_contravention['montant_amende'], 0, ',', ' '); ?> $
                                                </span>
                                                <?php endif; ?>
                                                
                                                <?php echo formatStatutPaiement($derniere_contravention['statut_paiement']); ?>
                                            </div>
                                        </div>
                                        <a href="../casiers/contravention_details.php?id=<?php echo $derniere_contravention['id']; ?>" class="px-3 py-1 bg-blue-600 text-white rounded-md hover:bg-blue-700 text-xs">
                                            <svg class="w-4 h-4 mr-1 inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                            Détails
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="mt-4">
                                <a href="../casiers/ajouter_contravention.php?casier_id=<?php echo $casier['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm flex items-center">
                                    <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                    </svg>
                                    Ajouter une contravention
                                </a>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="bg-gray-800 rounded-lg shadow-lg overflow-hidden mb-6">
                    <div class="p-6">
                        <h2 class="text-xl font-semibold text-white mb-4 flex items-center">
                            <svg class="w-5 h-5 mr-2 text-red-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            Plaintes
                        </h2>
                        
                        <?php if(empty($plaintes)): ?>
                        <div class="bg-gray-700 rounded-lg p-4 text-center">
                            <p class="text-gray-400">Aucune plainte enregistrée.</p>
                            </div>
                            <?php else: ?>
                        <div class="overflow-x-auto bg-gray-700 rounded-lg">
                                <table class="min-w-full">
                                <thead>
                                    <tr>
                                        <th class="rounded-tl-lg">Titre</th>
                                        <th>Statut</th>
                                        <th>Agent</th>
                                        <th class="rounded-tr-lg">Date</th>
                                        </tr>
                                    </thead>
                                <tbody>
                                    <?php foreach($plaintes as $plainte): ?>
                                    <tr class="hover:bg-gray-600 transition-colors">
                                        <td>
                                            <a href="../plaintes/details.php?id=<?php echo $plainte['id']; ?>" class="text-blue-400 hover:text-blue-300 font-medium">
                                                <?php echo htmlspecialchars($plainte['titre']); ?>
                                                </a>
                                            </td>
                                        <td>
                                            <?php 
                                            $status_class = '';
                                            switch($plainte['status']) {
                                                case 'En cours':
                                                    $status_class = 'badge-blue';
                                                    break;
                                                case 'Traitée':
                                                    $status_class = 'badge-green';
                                                    break;
                                                case 'Classée sans suite':
                                                    $status_class = 'badge-red';
                                                    break;
                                            }
                                            ?>
                                            <span class="badge <?php echo $status_class; ?>">
                                                <?php echo htmlspecialchars($plainte['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php 
                                            if(!empty($plainte['officier_prenom']) && !empty($plainte['officier_nom'])) {
                                                echo htmlspecialchars($plainte['officier_prenom'] . ' ' . $plainte['officier_nom']);
                                            } else {
                                                echo "Non assigné";
                                            }
                                            ?>
                                        </td>
                                        <td><?php echo date('d/m/Y', strtotime($plainte['date_creation'])); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php endif; ?>
                        
                        <div class="mt-4">
                            <a href="../plaintes/ajouter.php?citoyen_id=<?php echo $citoyen['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm flex items-center">
                                    <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                    </svg>
                                Ajouter une plainte
                                </a>
                            </div>
                    </div>
                </div>
                
                <div class="bg-gray-800 rounded-lg shadow-lg overflow-hidden mb-6">
                    <div class="p-6">
                        <h2 class="text-xl font-semibold text-white mb-4 flex items-center">
                            <svg class="w-5 h-5 mr-2 text-green-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Rapports
                        </h2>
                        
                        <?php if(empty($rapports)): ?>
                        <div class="bg-gray-700 rounded-lg p-4 text-center">
                            <p class="text-gray-400">Aucun rapport enregistré.</p>
                            </div>
                            <?php else: ?>
                        <div class="overflow-x-auto bg-gray-700 rounded-lg">
                                <table class="min-w-full">
                                <thead>
                                    <tr>
                                        <th class="rounded-tl-lg">Titre</th>
                                        <th>Type</th>
                                        <th>Agent</th>
                                        <th class="rounded-tr-lg">Date</th>
                                        </tr>
                                    </thead>
                                <tbody>
                                    <?php foreach($rapports as $rapport): ?>
                                    <tr class="hover:bg-gray-600 transition-colors">
                                        <td>
                                            <a href="../rapports/details.php?id=<?php echo $rapport['id']; ?>" class="text-blue-400 hover:text-blue-300 font-medium">
                                                <?php echo htmlspecialchars($rapport['titre']); ?>
                                                </a>
                                            </td>
                                        <td><?php echo isset($rapport['type']) ? htmlspecialchars($rapport['type']) : "Non spécifié"; ?></td>
                                        <td>
                                            <?php 
                                            if(!empty($rapport['officier_prenom']) && !empty($rapport['officier_nom'])) {
                                                echo htmlspecialchars($rapport['officier_prenom'] . ' ' . $rapport['officier_nom']);
                                            } else {
                                                echo "Non assigné";
                                            }
                                            ?>
                                        </td>
                                        <td><?php echo date('d/m/Y', strtotime($rapport['date_creation'])); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php endif; ?>
                        
                        <div class="mt-4">
                            <a href="../rapports/ajouter.php?citoyen_id=<?php echo $citoyen['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm flex items-center">
                                    <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                    </svg>
                                    Ajouter un rapport
                                </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Ajouter une classe active au lien de navigation correspondant
            const currentPage = 'citoyens';
            const navLinks = document.querySelectorAll('.nav-link');
            
            navLinks.forEach(link => {
                if (link.dataset.page === currentPage) {
                    link.classList.add('active');
                }
            });
        });
    </script>
</body>
</html>
