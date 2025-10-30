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

// Initialisation des variables de recherche et pagination
$search = "";
$search_results = [];
$total_plaintes = 0;
$plaintes_par_page = 8; // Nombre de plaintes par page
$page_courante = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page_courante = max(1, $page_courante); // Assure que la page est au moins 1

// Récupérer le nombre total de plaintes
$sql = "SELECT COUNT(*) as total FROM plaintes";
if($result = $mysqli->query($sql)){
    if($row = $result->fetch_assoc()){
        $total_plaintes = $row["total"];
    }
    $result->free();
}

// Calculer le nombre total de pages
$total_pages = ceil($total_plaintes / $plaintes_par_page);
$page_courante = min($page_courante, max(1, $total_pages)); // Assure que la page n'est pas supérieure au total

// Calculer l'offset pour la requête SQL
$offset = ($page_courante - 1) * $plaintes_par_page;

// Traitement de la recherche
if(isset($_GET['search']) && !empty($_GET['search'])){
    $search = trim($_GET['search']);
    
    // Requête de recherche avec pagination
    $sql = "SELECT p.*, a.prenom as agent_prenom, a.nom as agent_nom, 
            c.prenom as citoyen_prenom, c.nom as citoyen_nom
            FROM plaintes p 
            LEFT JOIN agents a ON p.officier_id = a.id 
            LEFT JOIN citoyens c ON p.citoyen_id = c.id
            WHERE p.titre LIKE ? OR p.description LIKE ? OR 
            CONCAT(a.prenom, ' ', a.nom) LIKE ? OR 
            CONCAT(c.prenom, ' ', c.nom) LIKE ?
            ORDER BY p.date_creation DESC
            LIMIT ? OFFSET ?";
    
    if($stmt = $mysqli->prepare($sql)){
        $search_param = "%" . $search . "%";
        $stmt->bind_param("ssssii", $search_param, $search_param, $search_param, $search_param, $plaintes_par_page, $offset);
        
        if($stmt->execute()){
            $result = $stmt->get_result();
            
            while($row = $result->fetch_assoc()){
                $search_results[] = $row;
            }
        }
        
        $stmt->close();
    }
    
    // Compter le nombre total de résultats pour la pagination
    $sql = "SELECT COUNT(*) as total 
            FROM plaintes p 
            LEFT JOIN agents a ON p.officier_id = a.id 
            LEFT JOIN citoyens c ON p.citoyen_id = c.id
            WHERE p.titre LIKE ? OR p.description LIKE ? OR 
            CONCAT(a.prenom, ' ', a.nom) LIKE ? OR 
            CONCAT(c.prenom, ' ', c.nom) LIKE ?";
    
    if($stmt = $mysqli->prepare($sql)){
        $stmt->bind_param("ssss", $search_param, $search_param, $search_param, $search_param);
        
        if($stmt->execute()){
            $result = $stmt->get_result();
            
            if($row = $result->fetch_assoc()){
                $total_plaintes = $row["total"];
                $total_pages = ceil($total_plaintes / $plaintes_par_page);
            }
        }
        
        $stmt->close();
    }
} else {
    // Requête standard avec pagination
    $sql = "SELECT p.*, a.prenom as agent_prenom, a.nom as agent_nom, 
            c.prenom as citoyen_prenom, c.nom as citoyen_nom
            FROM plaintes p 
            LEFT JOIN agents a ON p.officier_id = a.id 
            LEFT JOIN citoyens c ON p.citoyen_id = c.id
            ORDER BY p.date_creation DESC
            LIMIT ? OFFSET ?";
    
    if($stmt = $mysqli->prepare($sql)){
        $stmt->bind_param("ii", $plaintes_par_page, $offset);
        
        if($stmt->execute()){
            $result = $stmt->get_result();
            
            while($row = $result->fetch_assoc()){
                $search_results[] = $row;
            }
        }
        
        $stmt->close();
    }
}

// Construire les URLs pour la pagination
$base_url = "index.php";
$search_param = !empty($search) ? "&search=" . urlencode($search) : "";
$prev_url = $base_url . "?page=" . ($page_courante - 1) . $search_param;
$next_url = $base_url . "?page=" . ($page_courante + 1) . $search_param;

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plaintes - MDT</title>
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
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .status-en-cours {
            background-color: rgba(59, 130, 246, 0.1);
            color: #60a5fa;
        }
        
        .status-traitee {
            background-color: rgba(16, 185, 129, 0.1);
            color: #34d399;
        }
        
        .status-classee {
            background-color: rgba(239, 68, 68, 0.1);
            color: #f87171;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Plaintes</h1>
            <a href="ajouter.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">Nouvelle plainte</a>
        </div>
        
        <?php if(isset($_GET['success']) && $_GET['success'] == 1): ?>
        <div class="bg-green-600 text-white px-4 py-3 rounded-md mb-6 alert">
            La plainte a été ajoutée avec succès.
        </div>
        <?php endif; ?>
        
        <?php if(isset($_GET['updated']) && $_GET['updated'] == 1): ?>
        <div class="bg-green-600 text-white px-4 py-3 rounded-md mb-6 alert">
            La plainte a été mise à jour avec succès.
        </div>
        <?php endif; ?>
        
        <?php if(isset($_GET['deleted']) && $_GET['deleted'] == 1): ?>
        <div class="bg-red-600 text-white px-4 py-3 rounded-md mb-6 alert">
            La plainte a été supprimée avec succès.
        </div>
        <?php endif; ?>
        
        <div class="bg-gray-800 rounded-md overflow-hidden mb-6">
            <div class="p-4">
                <form action="index.php" method="GET" class="flex space-x-4">
                    <div class="flex-1">
                        <input type="text" name="search" placeholder="Rechercher par titre, description, citoyen ou agent..." value="<?php echo htmlspecialchars($search); ?>" class="w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-md text-white">
                    </div>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md">Rechercher</button>
                    <?php if(!empty($search)): ?>
                    <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-md">Réinitialiser</a>
                    <?php endif; ?>
                </form>
            </div>
            
            <div class="border-t border-gray-700">
                <table class="min-w-full divide-y divide-gray-700">
                    <thead>
                        <tr class="bg-gray-700 text-gray-200 uppercase text-sm leading-normal">
                            <th class="px-4 py-3 text-left">Titre</th>
                            <th class="px-4 py-3 text-left">Citoyen</th>
                            <th class="px-4 py-3 text-left">Agent</th>
                            <th class="px-4 py-3 text-left">Statut</th>
                            <th class="px-4 py-3 text-left">Date</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-300 divide-y divide-gray-700">
                        <?php if(empty($search_results)): ?>
                        <tr>
                            <td colspan="6" class="px-4 py-6 text-center text-gray-400">
                                <?php echo !empty($search) ? "Aucune plainte ne correspond à votre recherche." : "Aucune plainte disponible."; ?>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach($search_results as $plainte): ?>
                        <tr class="hover:bg-gray-700">
                            <td class="px-4 py-3">
                                <div class="font-medium"><?php echo htmlspecialchars($plainte['titre']); ?></div>
                            </td>
                            <td class="px-4 py-3">
                                <?php if($plainte['citoyen_id']): ?>
                                <a href="../citoyens/details.php?id=<?php echo $plainte['citoyen_id']; ?>" class="text-blue-400 hover:text-blue-300">
                                    <?php echo htmlspecialchars($plainte['citoyen_prenom'] . ' ' . $plainte['citoyen_nom']); ?>
                                </a>
                                <?php else: ?>
                                <span class="text-gray-500">Non spécifié</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <?php if($plainte['officier_id']): ?>
                                <?php echo htmlspecialchars($plainte['agent_prenom'] . ' ' . $plainte['agent_nom']); ?>
                                <?php else: ?>
                                <span class="text-gray-500">Non assigné</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <?php 
                                $status_class = '';
                                switch($plainte['status']) {
                                    case 'En cours':
                                        $status_class = 'status-en-cours';
                                        break;
                                    case 'Traitée':
                                        $status_class = 'status-traitee';
                                        break;
                                    case 'Classée sans suite':
                                        $status_class = 'status-classee';
                                        break;
                                }
                                ?>
                                <span class="status-badge <?php echo $status_class; ?>">
                                    <?php echo htmlspecialchars($plainte['status']); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <?php echo date("d/m/Y H:i", strtotime($plainte['date_creation'])); ?>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end space-x-2">
                                    <a href="details.php?id=<?php echo $plainte['id']; ?>" class="text-blue-400 hover:text-blue-300" title="Voir les détails">
                                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </a>
                                    
                                    <?php if($_SESSION["grade"] == "Deputy 1" || $_SESSION["grade"] == "Deputy 2" || $_SESSION["grade"] == "Deputy 3" || $_SESSION["grade"] == "Senior Deputy" || $_SESSION["grade"] == "Sergent 1" || $_SESSION["grade"] == "Sergent 2" || $_SESSION["grade"] == "Lieutenant" || $_SESSION["grade"] == "Shérif Adjoint" || $_SESSION["grade"] == "Shérif"): ?>
                                    <a href="modifier.php?id=<?php echo $plainte['id']; ?>" class="text-yellow-400 hover:text-yellow-300" title="Modifier">
                                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                    </a>
                                    <?php else: ?>
                                    <button onclick="showAccessDenied('modifier')" class="text-yellow-400 hover:text-yellow-300" title="Modifier">
                                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if($total_pages > 1): ?>
            <div class="px-4 py-3 border-t border-gray-700 flex justify-between items-center">
                <div class="text-sm text-gray-400">
                    Affichage de <?php echo min(($page_courante - 1) * $plaintes_par_page + 1, $total_plaintes); ?> à <?php echo min($page_courante * $plaintes_par_page, $total_plaintes); ?> sur <?php echo $total_plaintes; ?> plaintes
                </div>
                
                <div class="flex items-center space-x-1">
                    <a href="<?php echo $page_courante > 1 ? $prev_url : '#'; ?>" class="pagination-item <?php echo $page_courante <= 1 ? 'disabled' : ''; ?>">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                        </svg>
                    </a>
                    
                    <?php
                    // Afficher les liens de pagination
                    $start_page = max(1, min($page_courante - 2, $total_pages - 4));
                    $end_page = min($total_pages, max($page_courante + 2, 5));
                    
                    // Toujours afficher la première page
                    if($start_page > 1) {
                        echo '<a href="' . $base_url . '?page=1' . $search_param . '" class="pagination-item">1</a>';
                        if($start_page > 2) {
                            echo '<span class="pagination-item disabled">...</span>';
                        }
                    }
                    
                    // Afficher les pages intermédiaires
                    for($i = $start_page; $i <= $end_page; $i++) {
                        $active_class = $i == $page_courante ? 'active' : '';
                        echo '<a href="' . $base_url . '?page=' . $i . $search_param . '" class="pagination-item ' . $active_class . '">' . $i . '</a>';
                    }
                    
                    // Toujours afficher la dernière page
                    if($end_page < $total_pages) {
                        if($end_page < $total_pages - 1) {
                            echo '<span class="pagination-item disabled">...</span>';
                        }
                        echo '<a href="' . $base_url . '?page=' . $total_pages . $search_param . '" class="pagination-item">' . $total_pages . '</a>';
                    }
                    ?>
                    
                    <a href="<?php echo $page_courante < $total_pages ? $next_url : '#'; ?>" class="pagination-item <?php echo $page_courante >= $total_pages ? 'disabled' : ''; ?>">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                        </svg>
                    </a>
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

        // Fonction pour afficher la notification d'accès refusé
        function showAccessDenied(action) {
            const notification = document.createElement('div');
            notification.className = 'fixed bottom-4 right-4 bg-red-600 text-white px-4 py-2 rounded-md shadow-lg z-50 animate-fade-in';
            
            let message = '';
            if (action === 'modifier') {
                message = 'Vous n\'avez pas les droits nécessaires pour modifier une plainte. Grade minimum requis: Deputy 1';
            }
            
            notification.textContent = message;
            document.body.appendChild(notification);
            
            // Style pour l'animation
            const style = document.createElement('style');
            style.textContent = `
                @keyframes fadeIn {
                    from { opacity: 0; transform: translateY(20px); }
                    to { opacity: 1; transform: translateY(0); }
                }
                @keyframes fadeOut {
                    from { opacity: 1; transform: translateY(0); }
                    to { opacity: 0; transform: translateY(20px); }
                }
                .animate-fade-in {
                    animation: fadeIn 0.3s ease-out forwards;
                }
                .animate-fade-out {
                    animation: fadeOut 0.3s ease-out forwards;
                }
            `;
            document.head.appendChild(style);
            
            // Faire disparaître la notification après 3 secondes
            setTimeout(() => {
                notification.classList.remove('animate-fade-in');
                notification.classList.add('animate-fade-out');
                setTimeout(() => {
                    notification.remove();
                }, 300);
            }, 3000);
        }
    </script>
</body>
</html> 