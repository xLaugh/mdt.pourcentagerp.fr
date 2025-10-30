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

// Vérifier si un ID de casier est fourni
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$casier_id = intval($_GET['id']);
$message = '';
$error = '';

// Récupérer les informations du casier et du citoyen
$stmt = $mysqli->prepare("
    SELECT c.*, ci.prenom, ci.nom, ci.date_naissance, ci.telephone, ci.travail, ci.photo_identite, ci.sexe
    FROM casiers c
    JOIN citoyens ci ON c.citoyen_id = ci.id
    WHERE c.id = ?
");
$stmt->bind_param("i", $casier_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('Location: index.php');
    exit;
}

$casier = $result->fetch_assoc();

// Récupérer les contraventions du casier
$contraventions = [];
$stmt = $mysqli->prepare("
    SELECT co.*, 
           (SELECT COUNT(*) FROM contravention_photos WHERE contravention_id = co.id) AS nb_photos
    FROM contraventions co
    WHERE co.casier_id = ?
    ORDER BY co.date_enregistrement DESC
");
$stmt->bind_param("i", $casier_id);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    // Vérifier si l'agent actuel est impliqué dans cette contravention
    $stmt_agent = $mysqli->prepare("SELECT COUNT(*) as count FROM contravention_agents WHERE contravention_id = ? AND agent_id = ?");
    $stmt_agent->bind_param("ii", $row['id'], $_SESSION['id']);
    $stmt_agent->execute();
    $is_involved = $stmt_agent->get_result()->fetch_assoc()['count'] > 0;
    
    // Ajouter l'information de permission
    $grades_autorises = ["Sergent 1", "Sergent 2", "Lieutenant", "Shérif Adjoint", "Shérif"];
    $has_sergeant_rights = in_array($_SESSION["grade"], $grades_autorises);
    $row['can_modify'] = $is_involved || $has_sergeant_rights;
    
    $contraventions[] = $row;
}

// Journaliser l'action
if (isset($_SESSION['agent_id'])) {
    $stmt = $mysqli->prepare("INSERT INTO logs (agent_id, action, description, date_creation) VALUES (?, ?, ?, NOW())");
    $action = "Consultation";
    $description = "Consultation du casier judiciaire de " . $casier['prenom'] . ' ' . $casier['nom'];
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
    <title>Détails du Casier Judiciaire - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 2px;
            background-color: #4b5563;
            transform: translateX(-50%);
        }
        
        .timeline-dot {
            position: absolute;
            left: 0;
            top: 0;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background-color: #3b82f6;
            transform: translate(-50%, 50%);
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include '../../includes/navbar.php'; ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Détails du Casier Judiciaire</h1>
            <div class="flex space-x-2">
                <a href="index.php" class="px-4 py-2 bg-gray-700 text-white rounded-md hover:bg-gray-600">
                    <i class="fas fa-arrow-left mr-2"></i>Retour
                </a>
                <a href="ajouter_contravention.php?casier_id=<?php echo $casier_id; ?>" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                    <i class="fas fa-plus-circle mr-2"></i>Ajouter une contravention
                </a>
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
            
            <div class="flex flex-col md:flex-row">
                <div class="flex items-start mb-4 md:mb-0 md:mr-8">
                    <?php if (!empty($casier['photo_identite'])): ?>
                        <img src="/<?php echo htmlspecialchars($casier['photo_identite']); ?>" alt="Photo d'identité" class="w-24 h-24 rounded-full object-cover mr-6">
                    <?php else: ?>
                        <div class="w-24 h-24 rounded-full bg-gray-600 flex items-center justify-center mr-6">
                            <span class="text-2xl font-semibold text-gray-300">
                                <?php echo getInitiales($casier['prenom'], $casier['nom']); ?>
                            </span>
                        </div>
                    <?php endif; ?>
                    
                    <div>
                        <h3 class="text-lg font-semibold text-white">
                            <?php echo htmlspecialchars($casier['prenom'] . ' ' . $casier['nom']); ?>
                        </h3>
                        <p class="text-sm text-gray-300 mt-1">
                            <i class="fas fa-birthday-cake mr-1"></i> 
                            <?php echo formatDateNaissance($casier['date_naissance']); ?> 
                            (<?php echo getAge($casier['date_naissance']); ?> ans)
                        </p>
                        <?php if (!empty($casier['telephone'])): ?>
                            <p class="text-sm text-gray-300 mt-1">
                                <i class="fas fa-phone mr-1"></i> 
                                <?php echo htmlspecialchars($casier['telephone']); ?>
                            </p>
                        <?php endif; ?>
                        <?php if (!empty($casier['travail'])): ?>
                            <p class="text-sm text-gray-300 mt-1">
                                <i class="fas fa-briefcase mr-1"></i> 
                                <?php echo htmlspecialchars($casier['travail']); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="flex-grow">
                    <div class="bg-gray-700 rounded-lg p-4">
                        <h4 class="text-sm font-semibold text-gray-300 uppercase mb-2">Informations du casier</h4>
                        <p class="text-sm text-gray-300">
                            <span class="font-medium">Date de création:</span> 
                            <?php echo date('d/m/Y à H:i', strtotime($casier['date_creation'])); ?>
                        </p>
                        <p class="text-sm text-gray-300 mt-1">
                            <span class="font-medium">Nombre de contraventions:</span> 
                            <?php echo count($contraventions); ?>
                        </p>
                        <div class="mt-3">
                            <a href="../citoyens/details.php?id=<?php echo $casier['citoyen_id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm">
                                <i class="fas fa-user mr-1"></i> Voir la fiche du citoyen
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Liste des contraventions -->
        <div class="bg-gray-800 rounded-lg shadow-md p-6">
            <h2 class="text-xl font-semibold text-white mb-4">Contraventions</h2>
            
            <?php if (empty($contraventions)): ?>
                <div class="bg-gray-700 rounded-lg p-6 text-center">
                    <p class="text-gray-300">Aucune contravention n'a été enregistrée pour ce casier.</p>
                    <a href="ajouter_contravention.php?casier_id=<?php echo $casier_id; ?>" class="inline-block mt-4 px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                        <i class="fas fa-plus-circle mr-2"></i>Ajouter une contravention
                    </a>
                </div>
            <?php else: ?>
                <div class="space-y-6">
                    <?php foreach ($contraventions as $contravention): ?>
                        <div class="bg-gray-700 rounded-lg p-4 hover:bg-gray-600 transition-colors">
                            <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                                <div>
                                    <h3 class="text-lg font-semibold text-white">
                                        <?php echo htmlspecialchars($contravention['infractions']); ?>
                                    </h3>
                                    <p class="text-sm text-gray-300 mt-1">
                                        <i class="fas fa-calendar mr-1"></i> 
                                        <?php echo date('d/m/Y à H:i', strtotime($contravention['date_enregistrement'])); ?>
                                    </p>
                                </div>
                                
                                <div class="mt-3 md:mt-0 flex flex-wrap gap-2">
                                    <?php if ($contravention['montant_amende'] > 0): ?>
                                        <div class="px-3 py-1 bg-red-900 text-red-100 rounded-full text-xs font-semibold">
                                            <i class="fas fa-dollar-sign mr-1"></i> <?php echo number_format($contravention['montant_amende'], 0, ',', ' '); ?> $
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($contravention['duree_gav'] > 0): ?>
                                        <div class="px-3 py-1 bg-orange-900 text-orange-100 rounded-full text-xs font-semibold">
                                            <i class="fas fa-clock mr-1"></i> GAV: <?php echo formatDureeGAV($contravention['duree_gav']); ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="px-3 py-1 rounded-full text-xs font-semibold">
                                        <?php echo formatStatutPaiement($contravention['statut_paiement']); ?>
                                    </div>
                                    
                                    <?php if ($contravention['demande_avocat']): ?>
                                        <div class="px-3 py-1 bg-blue-900 text-blue-100 rounded-full text-xs font-semibold">
                                            <i class="fas fa-gavel mr-1"></i> Avocat demandé
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($contravention['nb_photos'] > 0): ?>
                                        <div class="px-3 py-1 bg-purple-900 text-purple-100 rounded-full text-xs font-semibold">
                                            <i class="fas fa-camera mr-1"></i> <?php echo $contravention['nb_photos']; ?> photo(s)
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <?php if (!empty($contravention['notes'])): ?>
                                <div class="mt-3 p-3 bg-gray-800 rounded">
                                    <p class="text-sm text-gray-300">
                                        <?php echo nl2br(htmlspecialchars($contravention['notes'])); ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                            
                            <div class="mt-3 text-right space-x-3">
                                <a href="contravention_details.php?id=<?php echo $contravention['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm">
                                    <i class="fas fa-eye mr-1"></i> Voir les détails
                                </a>
                                <?php if($contravention['can_modify']): ?>
                                <a href="modifier_contravention.php?id=<?php echo $contravention['id']; ?>" class="text-orange-400 hover:text-orange-300 text-sm">
                                    <i class="fas fa-edit mr-1"></i> Modifier
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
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
        });
    </script>
</body>
</html> 