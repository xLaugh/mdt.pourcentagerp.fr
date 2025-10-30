<?php
// Afficher toutes les erreurs pour le débogage
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../../index.php");
    exit;
}

require_once "../../config/db.php";

// Initialisation des variables de recherche et pagination
$search = "";
$search_results = [];
$total_citoyens = 0;
$citoyens_par_page = 8; // Nombre de citoyens par page
$page_courante = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page_courante = max(1, $page_courante); // Assure que la page est au moins 1

// Récupérer le nombre total de citoyens
$sql = "SELECT COUNT(*) as total FROM citoyens";
if($result = $mysqli->query($sql)){
    if($row = $result->fetch_assoc()){
        $total_citoyens = $row["total"];
    }
    $result->free();
}

// Calculer le nombre total de pages
$total_pages = ceil($total_citoyens / $citoyens_par_page);
$page_courante = min($page_courante, max(1, $total_pages)); // Assure que la page n'est pas supérieure au total

// Calculer l'offset pour la requête SQL
$offset = ($page_courante - 1) * $citoyens_par_page;

// Traitement de la recherche
if(isset($_GET['search']) && !empty($_GET['search'])){
    $search = trim($_GET['search']);
    
    // Requête de recherche avec pagination
    $sql = "SELECT c.*, 
            (SELECT COUNT(*) FROM rapports r JOIN rapport_citoyen rc ON r.id = rc.rapport_id WHERE rc.citoyen_id = c.id) as nb_rapports,
            (SELECT COUNT(*) FROM plaintes p WHERE p.citoyen_id = c.id) as nb_plaintes,
            (SELECT COUNT(*) FROM vehicules v WHERE v.proprietaire_id = c.id) as nb_vehicules,
            (SELECT COUNT(*) FROM armes a WHERE a.proprietaire_id = c.id) as nb_armes,
            (SELECT COUNT(*) FROM contraventions co JOIN casiers ca ON co.casier_id = ca.id WHERE ca.citoyen_id = c.id) as nb_contraventions
            FROM citoyens c 
            WHERE c.prenom LIKE ? OR c.nom LIKE ? OR c.telephone LIKE ? 
            ORDER BY c.nom, c.prenom
            LIMIT ? OFFSET ?";
    
    if($stmt = $mysqli->prepare($sql)){
        $search_param = "%" . $search . "%";
        $stmt->bind_param("sssii", $search_param, $search_param, $search_param, $citoyens_par_page, $offset);
        
        if($stmt->execute()){
            $result = $stmt->get_result();
            
            while($row = $result->fetch_assoc()){
                $search_results[] = $row;
            }
        }
        
        $stmt->close();
    }
    
    // Compter le nombre total de résultats pour la pagination
    $sql_count = "SELECT COUNT(*) as total FROM citoyens c 
                 WHERE c.prenom LIKE ? OR c.nom LIKE ? OR c.telephone LIKE ?";
    
    if($stmt_count = $mysqli->prepare($sql_count)){
        $stmt_count->bind_param("sss", $search_param, $search_param, $search_param);
        
        if($stmt_count->execute()){
            $result_count = $stmt_count->get_result();
            if($row_count = $result_count->fetch_assoc()){
                $total_citoyens = $row_count["total"];
                $total_pages = ceil($total_citoyens / $citoyens_par_page);
            }
        }
        
        $stmt_count->close();
    }
} else {
    // Récupérer les citoyens avec pagination
    $sql = "SELECT c.*, 
            (SELECT COUNT(*) FROM rapports r JOIN rapport_citoyen rc ON r.id = rc.rapport_id WHERE rc.citoyen_id = c.id) as nb_rapports,
            (SELECT COUNT(*) FROM plaintes p WHERE p.citoyen_id = c.id) as nb_plaintes,
            (SELECT COUNT(*) FROM vehicules v WHERE v.proprietaire_id = c.id) as nb_vehicules,
            (SELECT COUNT(*) FROM armes a WHERE a.proprietaire_id = c.id) as nb_armes,
            (SELECT COUNT(*) FROM contraventions co JOIN casiers ca ON co.casier_id = ca.id WHERE ca.citoyen_id = c.id) as nb_contraventions
            FROM citoyens c 
            ORDER BY c.nom, c.prenom 
            LIMIT ? OFFSET ?";
    
    if($stmt = $mysqli->prepare($sql)){
        $stmt->bind_param("ii", $citoyens_par_page, $offset);
        
        if($stmt->execute()){
            $result = $stmt->get_result();
            
            while($row = $result->fetch_assoc()){
                $search_results[] = $row;
            }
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
    <title>Gestion des Citoyens - MDT Shérif</title>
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
        
        .card {
            background-color: #374151;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background-color: #4b5563;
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
            background-color: #4b5563;
        }
        
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.125rem 0.625rem;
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
        
        /* Styles pour la pagination */
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 1.5rem;
        }
        
        .pagination-item {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 2.5rem;
            height: 2.5rem;
            margin: 0 0.25rem;
            border-radius: 0.375rem;
            font-size: 0.875rem;
            font-weight: 500;
            transition: all 0.2s;
        }
        
        .pagination-item:hover {
            background-color: #4b5563;
        }
        
        .pagination-item.active {
            background-color: #3b82f6;
            color: white;
        }
        
        .pagination-item.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        .pagination-item.disabled:hover {
            background-color: transparent;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Gestion des Citoyens</h1>
            <a href="ajouter.php" class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-md flex items-center">
                <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                </svg>
                Ajouter un citoyen
            </a>
        </div>
        
        <div class="card p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center">
                    <svg class="w-5 h-5 text-gray-400 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span class="text-gray-400">Total des citoyens enregistrés: <span class="font-semibold text-white"><?php echo $total_citoyens; ?></span></span>
                </div>
            </div>
            
            <form action="" method="GET" class="mb-4">
                <div class="flex">
                    <div class="relative flex-grow">
                        <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Rechercher par nom, prénom ou téléphone..." class="w-full bg-gray-700 border border-gray-600 rounded-l-md py-2 px-4 text-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    </div>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-r-md">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </button>
                </div>
            </form>
            
            <?php if(empty($search_results)): ?>
            <div class="bg-gray-800 rounded-md p-4 text-center">
                <p class="text-gray-400">Aucun citoyen trouvé.</p>
            </div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full">
                    <thead>
                        <tr class="bg-gray-700 text-gray-200 uppercase text-sm leading-normal">
                            <th class="px-4 py-3 text-left">Sexe</th>
                            <th class="px-4 py-3 text-left">Nom</th>
                            <th class="px-4 py-3 text-left">Date de naissance</th>
                            <th class="px-4 py-3 text-left">Téléphone</th>
                            <th class="px-4 py-3 text-left">Licences</th>
                            <th class="px-4 py-3 text-left">Dossiers</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($search_results as $citoyen): ?>
                        <tr>
                            <td class="px-4 py-3">
                                <?php if($citoyen['sexe'] === 0): ?>
                                    <div class="h-10 w-10 rounded-full bg-blue-100 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="8" r="5"/>
                                            <line x1="12" y1="13" x2="12" y2="20"/>
                                            <line x1="9" y1="17" x2="15" y2="17"/>
                                        </svg>
                                    </div>
                                <?php elseif($citoyen['sexe'] === 1): ?>
                                    <div class="h-10 w-10 rounded-full bg-pink-100 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-pink-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="8" r="5"/>
                                            <line x1="12" y1="13" x2="12" y2="20"/>
                                            <circle cx="12" cy="21" r="2"/>
                                        </svg>
                                    </div>
                                <?php else: ?>
                                    <div class="h-10 w-10 rounded-full bg-gray-700 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                        </svg>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($citoyen['prenom'] . ' ' . $citoyen['nom']); ?></td>
                            <td class="px-4 py-3">
                                <?php 
                                if(!empty($citoyen['date_naissance'])) {
                                    echo date('d/m/Y', strtotime($citoyen['date_naissance']));
                                } else {
                                    echo 'Non renseigné';
                                }
                                ?>
                            </td>
                            <td><?php echo !empty($citoyen['telephone']) ? htmlspecialchars($citoyen['telephone']) : 'Non renseigné'; ?></td>
                            <td>
                                <div class="flex space-x-1">
                                    <?php if($citoyen['driver_licence']): ?>
                                    <span class="badge badge-green">Permis</span>
                                    <?php else: ?>
                                    <span class="badge badge-red">Pas de permis</span>
                                    <?php endif; ?>
                                    
                                    <?php if($citoyen['weapon_licence']): ?>
                                    <span class="badge badge-blue">PPA</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="flex space-x-2">
                                    <span class="badge badge-blue"><?php echo $citoyen['nb_rapports']; ?> rapport(s)</span>
                                    <span class="badge badge-yellow"><?php echo $citoyen['nb_vehicules']; ?> véhicule(s)</span>
                                    <span class="badge badge-red"><?php echo $citoyen['nb_armes']; ?> arme(s)</span>
                                    <span class="badge badge-green"><?php echo $citoyen['nb_contraventions']; ?> contravention(s)</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end space-x-2">
                                    <a href="details.php?id=<?php echo $citoyen['id']; ?>" class="text-blue-400 hover:text-blue-300" title="Voir les détails">
                                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </a>
                                    
                                    <?php if($_SESSION["grade"] == "Deputy 1" || $_SESSION["grade"] == "Deputy 2" || $_SESSION["grade"] == "Deputy 3" || $_SESSION["grade"] == "Senior Deputy" || $_SESSION["grade"] == "Sergent 1" || $_SESSION["grade"] == "Sergent 2" || $_SESSION["grade"] == "Lieutenant" || $_SESSION["grade"] == "Shérif Adjoint" || $_SESSION["grade"] == "Shérif"): ?>
                                    <a href="modifier.php?id=<?php echo $citoyen['id']; ?>" class="text-yellow-400 hover:text-yellow-300" title="Modifier">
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
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if($total_pages > 1): ?>
            <div class="pagination mt-6">
                <?php
                // Déterminer la plage de pages à afficher
                $range = 2; // Nombre de pages à afficher de chaque côté de la page courante
                $start_page = max(1, $page_courante - $range);
                $end_page = min($total_pages, $page_courante + $range);
                
                // Construire les paramètres d'URL pour la pagination
                $query_params = $_GET;
                
                // Bouton "Précédent"
                $query_params['page'] = $page_courante - 1;
                $prev_url = '?' . http_build_query($query_params);
                ?>
                
                <a href="<?php echo $page_courante > 1 ? $prev_url : '#'; ?>" class="pagination-item <?php echo $page_courante <= 1 ? 'disabled' : ''; ?>">
                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                </a>
                
                <?php
                // Afficher la première page et les points de suspension si nécessaire
                if($start_page > 1) {
                    $query_params['page'] = 1;
                    echo '<a href="?' . http_build_query($query_params) . '" class="pagination-item">1</a>';
                    
                    if($start_page > 2) {
                        echo '<span class="pagination-item">...</span>';
                    }
                }
                
                // Afficher les pages dans la plage
                for($i = $start_page; $i <= $end_page; $i++) {
                    $query_params['page'] = $i;
                    $active = $i == $page_courante ? 'active' : '';
                    echo '<a href="?' . http_build_query($query_params) . '" class="pagination-item ' . $active . '">' . $i . '</a>';
                }
                
                // Afficher la dernière page et les points de suspension si nécessaire
                if($end_page < $total_pages) {
                    if($end_page < $total_pages - 1) {
                        echo '<span class="pagination-item">...</span>';
                    }
                    
                    $query_params['page'] = $total_pages;
                    echo '<a href="?' . http_build_query($query_params) . '" class="pagination-item">' . $total_pages . '</a>';
                }
                
                // Bouton "Suivant"
                $query_params['page'] = $page_courante + 1;
                $next_url = '?' . http_build_query($query_params);
                ?>
                
                <a href="<?php echo $page_courante < $total_pages ? $next_url : '#'; ?>" class="pagination-item <?php echo $page_courante >= $total_pages ? 'disabled' : ''; ?>">
                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                </a>
            </div>
            <?php endif; ?>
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
                message = 'Vous n\'avez pas les droits nécessaires pour modifier un citoyen. Grade minimum requis: Deputy 1';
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