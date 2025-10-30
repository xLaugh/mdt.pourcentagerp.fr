<?php
// Afficher toutes les erreurs pour le débogage
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Définir le fuseau horaire sur Europe/Paris
date_default_timezone_set('Europe/Paris');

session_start();

// Vérifier si l'utilisateur est connecté
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../../index.php");
    exit;
}

require_once "../../config/db.php";

// Initialiser les variables de pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$records_per_page = 10;
$offset = ($page - 1) * $records_per_page;

// Initialiser les variables de recherche
$search = isset($_GET['search']) ? $_GET['search'] : '';
$search_condition = '';
if(!empty($search)) {
    $search_condition = " WHERE a.arme LIKE ? OR a.immatriculation LIKE ?";
}

// Compter le nombre total d'armes pour la pagination
$total_records_sql = "SELECT COUNT(*) FROM armes a" . $search_condition;
$total_records = 0;

if(!empty($search)) {
    if($stmt = $mysqli->prepare($total_records_sql)) {
        $search_param = "%" . $search . "%";
        $stmt->bind_param("ss", $search_param, $search_param);
        $stmt->execute();
        $stmt->bind_result($total_records);
        $stmt->fetch();
        $stmt->close();
    }
} else {
    if($result = $mysqli->query($total_records_sql)) {
        $row = $result->fetch_row();
        $total_records = $row[0];
        $result->free();
    }
}

$total_pages = ceil($total_records / $records_per_page);

// Récupérer la liste des armes
$armes = [];
$sql = "SELECT a.id, a.arme AS nom, 'Arme à feu' AS type, a.immatriculation AS numero_serie, 
               a.proprietaire_id, a.date_enregistrement AS date_creation, a.arme_volee,
               c.prenom AS proprietaire_prenom, c.nom AS proprietaire_nom
        FROM armes a
        LEFT JOIN citoyens c ON a.proprietaire_id = c.id" . $search_condition . "
        ORDER BY a.date_enregistrement DESC
        LIMIT ? OFFSET ?";

if($stmt = $mysqli->prepare($sql)) {
    if(!empty($search)) {
        $search_param = "%" . $search . "%";
        $stmt->bind_param("ssii", $search_param, $search_param, $records_per_page, $offset);
    } else {
        $stmt->bind_param("ii", $records_per_page, $offset);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    while($row = $result->fetch_assoc()) {
        $armes[] = $row;
    }
    
    $stmt->close();
}

// Traiter la suppression d'une arme si demandé
if(isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = (int)$_GET['delete'];
    
    // Supprimer l'arme
    $delete_sql = "DELETE FROM armes WHERE id = ?";
    
    if($delete_stmt = $mysqli->prepare($delete_sql)) {
        $delete_stmt->bind_param("i", $delete_id);
        
        if($delete_stmt->execute()) {
            // Enregistrer l'action dans les logs
            $agent_id = $_SESSION["id"];
            $action = "Suppression de l'arme #" . $delete_id;
            
            $log_sql = "INSERT INTO logs (agent_id, action, date_action) VALUES (?, ?, NOW())";
            if($log_stmt = $mysqli->prepare($log_sql)) {
                $log_stmt->bind_param("is", $agent_id, $action);
                $log_stmt->execute();
                $log_stmt->close();
            }
            
            // Rediriger pour éviter la resoumission du formulaire
            header("location: index.php?success=1");
            exit();
        } else {
            echo "Erreur lors de la suppression de l'arme.";
        }
        
        $delete_stmt->close();
    }
}

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Armes - MDT</title>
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
            <h1 class="text-2xl font-bold text-white">Gestion des Armes</h1>
            <a href="ajouter.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">Ajouter une arme</a>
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
                        <input type="text" name="search" placeholder="Rechercher par nom d'arme ou numéro de série..." value="<?php echo htmlspecialchars($search); ?>" class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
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
                            <th class="px-6 py-3 bg-gray-700">Arme</th>
                            <th class="px-6 py-3 bg-gray-700">Type</th>
                            <th class="px-6 py-3 bg-gray-700">Numéro de série</th>
                            <th class="px-6 py-3 bg-gray-700">Propriétaire</th>
                            <th class="px-6 py-3 bg-gray-700">Statut</th>
                            <th class="px-6 py-3 bg-gray-700">Date d'enregistrement</th>
                            <th class="px-6 py-3 bg-gray-700">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-600">
                        <?php if(empty($armes)): ?>
                            <tr>
                                <td colspan="7" class="px-6 py-4 text-center text-gray-400">Aucune arme trouvée.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($armes as $arme): ?>
                                <tr class="hover:bg-gray-700">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <a href="details.php?id=<?php echo $arme['id']; ?>" class="text-blue-400 hover:text-blue-300 font-medium">
                                            <?php echo htmlspecialchars($arme['nom']); ?>
                                        </a>
                                    </td>
                                    <td class="px-6 py-4"><?php echo htmlspecialchars($arme['type']); ?></td>
                                    <td class="px-6 py-4"><?php echo htmlspecialchars($arme['numero_serie']); ?></td>
                                    <td class="px-6 py-4">
                                        <?php if($arme['proprietaire_id']): ?>
                                            <a href="../citoyens/details.php?id=<?php echo $arme['proprietaire_id']; ?>" class="text-blue-400 hover:text-blue-300">
                                                <?php echo htmlspecialchars($arme['proprietaire_prenom'] . ' ' . $arme['proprietaire_nom']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-gray-400">Non enregistré</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php if($arme['arme_volee']): ?>
                                            <span class="px-2 py-1 bg-red-900 text-red-100 rounded-full text-xs font-semibold">Volée</span>
                                        <?php else: ?>
                                            <span class="px-2 py-1 bg-green-900 text-green-100 rounded-full text-xs font-semibold">Normale</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4"><?php echo date('d/m/Y', strtotime($arme['date_creation'])); ?></td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex space-x-2">
                                            <a href="details.php?id=<?php echo $arme['id']; ?>" class="text-blue-400 hover:text-blue-300" title="Voir les détails">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                </svg>
                                            </a>
                                            <a href="modifier.php?id=<?php echo $arme['id']; ?>" class="text-yellow-400 hover:text-yellow-300" title="Modifier">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                </svg>
                                            </a>
                                            <a href="index.php?delete=<?php echo $arme['id']; ?>" class="text-red-400 hover:text-red-300" title="Supprimer" onclick="return confirm('Êtes-vous sûr de vouloir supprimer cette arme ?');">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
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
                        <a href="?page=<?php echo $page - 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>" class="pagination-item">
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
                            <a href="?page=<?php echo $i; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>" class="pagination-item"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if($page < $total_pages): ?>
                        <a href="?page=<?php echo $page + 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>" class="pagination-item">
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