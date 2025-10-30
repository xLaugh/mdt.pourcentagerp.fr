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

// Initialiser les variables de recherche et de filtrage
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'all';

// Initialiser les variables pour les paramètres de requête
$params = [];
$types = '';

// Construire la requête SQL pour compter le nombre total de véhicules
$sql_count = "SELECT COUNT(*) as total FROM vehicules v";
$where_conditions = [];

// Ajouter les conditions de recherche si nécessaires
if(!empty($search)) {
    $search_param = "%$search%";
    $where_conditions[] = "(v.plaque LIKE ? OR v.modele LIKE ? OR EXISTS (SELECT 1 FROM citoyens c WHERE c.id = v.proprietaire_id AND (c.prenom LIKE ? OR c.nom LIKE ?)))";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "ssss";
}

// Ajouter le filtre de statut si nécessaire
if($filter_status == "stolen") {
    $where_conditions[] = "v.vehicule_vole = 1";
} elseif($filter_status == "normal") {
    $where_conditions[] = "v.vehicule_vole = 0";
}

// Ajouter les conditions WHERE à la requête si nécessaire
if(!empty($where_conditions)) {
    $sql_count .= " WHERE " . implode(" AND ", $where_conditions);
}

// Pagination
$results_per_page = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max(1, $page); // Assurer que la page est au moins 1

// Obtenir le nombre total de résultats
$total_results = 0;
if($stmt_count = $mysqli->prepare($sql_count)) {
    if(!empty($params)) {
        $stmt_count->bind_param($types, ...$params);
    }
    
    if($stmt_count->execute()) {
        $result_count = $stmt_count->get_result();
        $row_count = $result_count->fetch_assoc();
        $total_results = $row_count['total'];
    }
    
    $stmt_count->close();
}

$total_pages = ceil($total_results / $results_per_page);
$page = min($page, max(1, $total_pages)); // Assurer que la page n'est pas plus grande que le nombre total de pages

$offset = ($page - 1) * $results_per_page;

// Construire la requête SQL pour récupérer les véhicules
$sql = "SELECT v.*, c.prenom as proprietaire_prenom, c.nom as proprietaire_nom FROM vehicules v 
        LEFT JOIN citoyens c ON v.proprietaire_id = c.id";

// Réinitialiser les paramètres pour la requête principale
$params = [];
$types = '';

// Ajouter les conditions de recherche si nécessaires
if(!empty($search)) {
    $search_param = "%$search%";
    $where_conditions[] = "(v.plaque LIKE ? OR v.modele LIKE ? OR EXISTS (SELECT 1 FROM citoyens c2 WHERE c2.id = v.proprietaire_id AND (c2.prenom LIKE ? OR c2.nom LIKE ?)))";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "ssss";
}

// Ajouter le filtre de statut si nécessaire
if($filter_status == "stolen") {
    $where_conditions[] = "v.vehicule_vole = 1";
} elseif($filter_status == "normal") {
    $where_conditions[] = "v.vehicule_vole = 0";
}

// Ajouter les conditions WHERE à la requête si nécessaire
if(!empty($where_conditions)) {
    $sql .= " WHERE " . implode(" AND ", $where_conditions);
}

// Ajouter l'ordre et la pagination
$sql .= " ORDER BY v.id DESC LIMIT ?, ?";
$params[] = $offset;
$params[] = $results_per_page;
$types .= "ii";

// Exécuter la requête
$vehicules = [];
if($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param($types, ...$params);
    
    if($stmt->execute()) {
        $result = $stmt->get_result();
        
        while($row = $result->fetch_assoc()) {
            $vehicules[] = $row;
        }
    }
    
    $stmt->close();
}

$mysqli->close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Véhicules - MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #1f2937;
            color: #f3f4f6;
        }
        
        .main-content {
            margin-left: 16rem;
        }
        
        .pagination-item {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2.5rem;
            height: 2.5rem;
            margin: 0 0.25rem;
            border-radius: 0.375rem;
            background-color: #374151;
            color: #f3f4f6;
            font-weight: 500;
            transition: background-color 0.2s;
        }
        
        .pagination-item:hover:not(.active):not(.disabled) {
            background-color: #4b5563;
        }
        
        .pagination-item.active {
            background-color: #3b82f6;
        }
        
        .pagination-item.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Véhicules</h1>
            
            <a href="ajouter.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md flex items-center">
                <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                </svg>
                Ajouter un véhicule
            </a>
        </div>
        
        <?php if(isset($_GET['success']) && $_GET['success'] == 1): ?>
        <div class="bg-green-600 text-white px-4 py-3 rounded-md mb-6 alert">
            L'opération a été effectuée avec succès.
        </div>
        <?php endif; ?>
        
        <div class="bg-gray-800 rounded-md overflow-hidden mb-6">
            <div class="p-4">
                <form action="index.php" method="GET" class="flex flex-col md:flex-row md:space-x-4">
                    <div class="flex-1 mb-3 md:mb-0">
                        <input type="text" name="search" placeholder="Rechercher par plaque, modèle ou propriétaire..." value="<?php echo htmlspecialchars($search); ?>" class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                    </div>
                    <div class="mb-3 md:mb-0">
                        <select name="status" class="px-4 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                            <option value="all" <?php echo $filter_status == 'all' ? 'selected' : ''; ?>>Tous les statuts</option>
                            <option value="normal" <?php echo $filter_status == 'normal' ? 'selected' : ''; ?>>Normal</option>
                            <option value="stolen" <?php echo $filter_status == 'stolen' ? 'selected' : ''; ?>>Volé</option>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="w-full md:w-auto px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-md">Rechercher</button>
                    </div>
                </form>
            </div>
            
            <div class="overflow-x-auto">
                <table class="min-w-full">
                    <thead>
                        <tr>
                            <th class="px-6 py-3 bg-gray-700">Plaque</th>
                            <th class="px-6 py-3 bg-gray-700">Modèle</th>
                            <th class="px-6 py-3 bg-gray-700">Couleur</th>
                            <th class="px-6 py-3 bg-gray-700">Propriétaire</th>
                            <th class="px-6 py-3 bg-gray-700">Statut</th>
                            <th class="px-6 py-3 bg-gray-700">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-600">
                        <?php if(empty($vehicules)): ?>
                            <tr>
                                <td colspan="6" class="px-6 py-4 text-center text-gray-400">Aucun véhicule trouvé.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($vehicules as $vehicule): ?>
                                <tr class="hover:bg-gray-700">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <a href="details.php?id=<?php echo $vehicule['id']; ?>" class="text-blue-400 hover:text-blue-300 font-medium">
                                            <?php echo htmlspecialchars($vehicule['plaque']); ?>
                                        </a>
                                    </td>
                                    <td class="px-6 py-4"><?php echo htmlspecialchars($vehicule['modele']); ?></td>
                                    <td class="px-6 py-4"><?php echo htmlspecialchars($vehicule['couleur']); ?></td>
                                    <td class="px-6 py-4">
                                        <?php if($vehicule['proprietaire_id']): ?>
                                            <a href="../citoyens/details.php?id=<?php echo $vehicule['proprietaire_id']; ?>" class="text-blue-400 hover:text-blue-300">
                                                <?php echo htmlspecialchars($vehicule['proprietaire_prenom'] . ' ' . $vehicule['proprietaire_nom']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-gray-400">Non enregistré</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php if($vehicule['vehicule_vole']): ?>
                                            <span class="px-2 py-1 bg-red-900 text-red-100 rounded-full text-xs font-semibold">Volé</span>
                                        <?php else: ?>
                                            <span class="px-2 py-1 bg-green-900 text-green-100 rounded-full text-xs font-semibold">Normal</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex space-x-2">
                                            <a href="details.php?id=<?php echo $vehicule['id']; ?>" class="text-blue-400 hover:text-blue-300" title="Voir les détails">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                </svg>
                                            </a>
                                            <a href="modifier.php?id=<?php echo $vehicule['id']; ?>" class="text-yellow-400 hover:text-yellow-300" title="Modifier">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                </svg>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if($total_pages > 1): ?>
            <div class="p-4 flex justify-center">
                <div class="flex space-x-1">
                    <?php if($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo $filter_status != 'all' ? '&status=' . $filter_status : ''; ?>" class="pagination-item">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                            </svg>
                        </a>
                    <?php else: ?>
                        <span class="pagination-item disabled">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                            </svg>
                        </span>
                    <?php endif; ?>
                    
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $start_page + 4);
                    if ($end_page - $start_page < 4 && $start_page > 1) {
                        $start_page = max(1, $end_page - 4);
                    }
                    ?>
                    
                    <?php for($i = $start_page; $i <= $end_page; $i++): ?>
                        <?php if($i == $page): ?>
                            <span class="pagination-item active"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="?page=<?php echo $i; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo $filter_status != 'all' ? '&status=' . $filter_status : ''; ?>" class="pagination-item"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if($page < $total_pages): ?>
                        <a href="?page=<?php echo $page + 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo $filter_status != 'all' ? '&status=' . $filter_status : ''; ?>" class="pagination-item">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                            </svg>
                        </a>
                    <?php else: ?>
                        <span class="pagination-item disabled">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                            </svg>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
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