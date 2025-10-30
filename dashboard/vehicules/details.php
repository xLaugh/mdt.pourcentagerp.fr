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

// Vérifier si l'ID du véhicule est fourni
if(!isset($_GET["id"]) || empty(trim($_GET["id"]))){
    header("location: index.php");
    exit;
}

// Récupérer les détails du véhicule
$id = trim($_GET["id"]);
$vehicule = null;

// Récupérer les informations sur l'agent connecté
$agent_id = $_SESSION["id"];
$agent_grade = $_SESSION["grade"];

$sql = "SELECT v.*, c.prenom as proprietaire_prenom, c.nom as proprietaire_nom, c.telephone as proprietaire_telephone 
        FROM vehicules v 
        LEFT JOIN citoyens c ON v.proprietaire_id = c.id 
        WHERE v.id = ?";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows == 1){
            $vehicule = $result->fetch_assoc();
        } else{
            // Véhicule non trouvé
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

// Vérifier si l'agent a le droit de modifier ce véhicule
// Tous les agents peuvent modifier les véhicules
$can_edit = true;

$mysqli->close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails du véhicule - MDT</title>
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
        
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .badge-red {
            background-color: rgba(239, 68, 68, 0.1);
            color: #f87171;
        }
        
        .badge-green {
            background-color: rgba(16, 185, 129, 0.1);
            color: #34d399;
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
        
        .btn-danger {
            background-color: #ef4444;
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #dc2626;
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
                    <?php echo htmlspecialchars($vehicule['modele']); ?>
                </h1>
                <div class="flex items-center mt-1">
                    <span class="text-gray-400 text-lg">
                        Plaque: <span class="font-medium text-white"><?php echo htmlspecialchars($vehicule['plaque']); ?></span>
                    </span>
                    <?php if($vehicule['vehicule_vole']): ?>
                    <span class="badge badge-red ml-3">Véhicule volé</span>
                    <?php else: ?>
                    <span class="badge badge-green ml-3">Normal</span>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="flex space-x-3">
                <?php if($can_edit): ?>
                <a href="modifier.php?id=<?php echo $vehicule['id']; ?>" class="btn btn-warning">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                    Modifier
                </a>
                
                <?php if($vehicule['vehicule_vole']): ?>
                <a href="signaler.php?id=<?php echo $vehicule['id']; ?>&action=retrouve" class="btn btn-primary">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    Marquer comme retrouvé
                </a>
                <?php else: ?>
                <a href="signaler.php?id=<?php echo $vehicule['id']; ?>&action=vole" class="btn btn-danger">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                    Signaler comme volé
                </a>
                <?php endif; ?>
                <?php endif; ?>
                
                <a href="index.php" class="btn btn-gray">
                    Retour à la liste
                </a>
            </div>
        </div>
        
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <div class="card p-6 mb-6">
                    <h2 class="text-xl font-semibold text-white mb-4">Informations du véhicule</h2>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <p class="text-sm text-gray-400">Modèle</p>
                            <p class="font-medium"><?php echo htmlspecialchars($vehicule['modele']); ?></p>
                        </div>
                        
                        <div>
                            <p class="text-sm text-gray-400">Plaque d'immatriculation</p>
                            <p class="font-medium"><?php echo htmlspecialchars($vehicule['plaque']); ?></p>
                        </div>
                        
                        <div>
                            <p class="text-sm text-gray-400">Couleur</p>
                            <p class="font-medium">
                                <?php echo !empty($vehicule['couleur']) ? htmlspecialchars($vehicule['couleur']) : "Non spécifiée"; ?>
                            </p>
                        </div>
                        
                        <div>
                            <p class="text-sm text-gray-400">Statut</p>
                            <p class="font-medium">
                                <?php if($vehicule['vehicule_vole']): ?>
                                <span class="text-red-400">Véhicule volé</span>
                                <?php else: ?>
                                <span class="text-green-400">Normal</span>
                                <?php endif; ?>
                            </p>
                        </div>
                        
                        <div>
                            <p class="text-sm text-gray-400">Date d'enregistrement</p>
                            <p class="font-medium">
                                <?php echo date('d/m/Y', strtotime($vehicule['date_enregistrement'])); ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="lg:col-span-1">
                <div class="card p-6 mb-6">
                    <h2 class="text-xl font-semibold text-white mb-4">Propriétaire</h2>
                    
                    <?php if(!empty($vehicule['proprietaire_id'])): ?>
                    <div class="bg-gray-800 p-4 rounded-lg">
                        <div class="font-medium text-lg">
                            <a href="../citoyens/details.php?id=<?php echo $vehicule['proprietaire_id']; ?>" class="text-blue-400 hover:text-blue-300">
                                <?php echo htmlspecialchars($vehicule['proprietaire_prenom'] . ' ' . $vehicule['proprietaire_nom']); ?>
                            </a>
                        </div>
                        
                        <?php if(!empty($vehicule['proprietaire_telephone'])): ?>
                        <div class="text-sm text-gray-400 mt-2 flex items-center">
                            <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                            </svg>
                            <?php echo htmlspecialchars($vehicule['proprietaire_telephone']); ?>
                        </div>
                        <?php endif; ?>
                        
                        <div class="mt-3">
                            <a href="../citoyens/details.php?id=<?php echo $vehicule['proprietaire_id']; ?>" class="text-sm text-blue-400 hover:text-blue-300 flex items-center">
                                <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                Voir la fiche du citoyen
                            </a>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="bg-gray-800 p-4 rounded-lg text-center">
                        <p class="text-gray-400">Aucun propriétaire enregistré.</p>
                        
                        <?php if($can_edit): ?>
                        <a href="modifier.php?id=<?php echo $vehicule['id']; ?>" class="text-sm text-blue-400 hover:text-blue-300 flex items-center justify-center mt-3">
                            <svg class="w-4 h-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                            </svg>
                            Ajouter un propriétaire
                        </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Ajouter une classe active au lien de navigation correspondant
            const currentPage = 'vehicules';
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