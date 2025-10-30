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
    header("location: ../../../index.php");
    exit;
}

// Vérifier si l'utilisateur a les droits d'administration
if(!isset($_SESSION["role"]) || $_SESSION["role"] !== "administrateur"){
    header("location: ../../index.php");
    exit;
}

require_once "../../../config/db.php";

// Initialiser les variables de recherche et de filtrage
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_grade = isset($_GET['grade']) ? $_GET['grade'] : 'all';
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'all';

// Construire les conditions WHERE communes
$where_conditions = [];

// Ajouter les conditions de recherche si nécessaires
if(!empty($search)) {
    $search_param = "%$search%";
    $where_conditions[] = "(a.prenom LIKE ? OR a.nom LIKE ? OR a.matricule LIKE ?)";
}

// Ajouter le filtre de grade si nécessaire
if($filter_grade != "all") {
    $where_conditions[] = "a.grade = ?";
}

// Ajouter le filtre de statut si nécessaire
if($filter_status == "active") {
    $where_conditions[] = "a.status = ?";
} elseif($filter_status == "inactive") {
    $where_conditions[] = "a.status = ?";
}

// Construire la clause WHERE
$where_clause = '';
if(!empty($where_conditions)) {
    $where_clause = " WHERE " . implode(" AND ", $where_conditions);
}

// Pagination
$results_per_page = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max(1, $page); // Assurer que la page est au moins 1

// Construire la requête SQL pour compter le nombre total d'agents
$sql_count = "SELECT COUNT(*) as total FROM agents a" . $where_clause;

// Obtenir le nombre total de résultats
$total_results = 0;
if($stmt_count = $mysqli->prepare($sql_count)) {
    // Préparer les paramètres pour le comptage
    $params_count = [];
    $types_count = '';
    
    if(!empty($search)) {
        $search_param = "%$search%";
        $params_count[] = $search_param;
        $params_count[] = $search_param;
        $params_count[] = $search_param;
        $types_count .= "sss";
    }
    
    if($filter_grade != "all") {
        $params_count[] = $filter_grade;
        $types_count .= "s";
    }
    
    if($filter_status == "active" || $filter_status == "inactive") {
        $params_count[] = ($filter_status == "active") ? 1 : 0;
        $types_count .= "i";
    }
    
    if(!empty($params_count)) {
        $stmt_count->bind_param($types_count, ...$params_count);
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

// Construire la requête SQL pour récupérer les agents
$sql = "SELECT a.id, a.prenom, a.nom, a.matricule, a.grade, a.role, a.status,
        CASE WHEN a.role = 'administrateur' THEN 1 ELSE 0 END as admin
        FROM agents a" . $where_clause . " ORDER BY a.nom, a.prenom ASC LIMIT ?, ?";

// Préparer les paramètres pour la requête principale
$params = [];
$types = '';

if(!empty($search)) {
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sss";
}

if($filter_grade != "all") {
    $params[] = $filter_grade;
    $types .= "s";
}

if($filter_status == "active" || $filter_status == "inactive") {
    $params[] = ($filter_status == "active") ? 1 : 0;
    $types .= "i";
}

// Ajouter les paramètres de pagination
$params[] = $offset;
$params[] = $results_per_page;
$types .= "ii";

// Exécuter la requête
$agents = [];
if($stmt = $mysqli->prepare($sql)) {
    $stmt->bind_param($types, ...$params);
    
    if($stmt->execute()) {
        $result = $stmt->get_result();
        
        while($row = $result->fetch_assoc()) {
            $agents[] = $row;
        }
    }
    
    $stmt->close();
}

// Récupérer la liste des grades pour le filtre
$grades = [];
$sql_grades = "SELECT DISTINCT grade FROM agents ORDER BY FIELD(grade, 'Rookie', 'Deputy 1', 'Deputy 2', 'Deputy 3', 'Senior Deputy', 'Sergent 1', 'Sergent 2', 'Lieutenant', 'Shérif Adjoint', 'Shérif')";
if($result_grades = $mysqli->query($sql_grades)) {
    while($row = $result_grades->fetch_assoc()) {
        $grades[] = $row['grade'];
    }
    $result_grades->free();
}

// Traitement de la désactivation d'un agent
if(isset($_GET['desactiver']) && !empty($_GET['desactiver'])) {
    $id = intval($_GET['desactiver']);
    
    // Vérifier que l'agent n'est pas l'utilisateur actuel
    if($id == $_SESSION['id']) {
        $_SESSION['message'] = "Vous ne pouvez pas désactiver votre propre compte.";
        $_SESSION['message_type'] = "danger";
    } else {
        // Désactiver l'agent au lieu de le supprimer
        $sql = "UPDATE agents SET status = 0 WHERE id = ?";
        
        if($stmt = $mysqli->prepare($sql)) {
            $stmt->bind_param("i", $id);
            
            if($stmt->execute()) {
                // Enregistrer l'action dans les logs
                $description = "Désactivation de l'agent #$id";
                $ip = $_SERVER['REMOTE_ADDR'];
                $agent_id = $_SESSION['id'];
                
                $log_sql = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, ?, ?, ?)";
                if($log_stmt = $mysqli->prepare($log_sql)) {
                    $action = "Désactivation d'agent";
                    $log_stmt->bind_param("isss", $agent_id, $action, $description, $ip);
                    $log_stmt->execute();
                    $log_stmt->close();
                }
                
                $_SESSION['message'] = "L'agent a été désactivé avec succès.";
                $_SESSION['message_type'] = "success";
            } else {
                $_SESSION['message'] = "Une erreur est survenue lors de la désactivation de l'agent.";
                $_SESSION['message_type'] = "danger";
            }
            
            $stmt->close();
        }
    }
    
    // Rediriger vers la page des agents
    header("location: index.php");
    exit;
}

// Traitement de la réactivation d'un agent
if(isset($_GET['reactiver']) && !empty($_GET['reactiver'])) {
    $id = intval($_GET['reactiver']);
    
    // Réactiver l'agent
    $sql = "UPDATE agents SET status = 1 WHERE id = ?";
    
    if($stmt = $mysqli->prepare($sql)) {
        $stmt->bind_param("i", $id);
        
        if($stmt->execute()) {
            // Enregistrer l'action dans les logs
            $description = "Réactivation de l'agent #$id";
            $ip = $_SERVER['REMOTE_ADDR'];
            $agent_id = $_SESSION['id'];
            
            $log_sql = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, ?, ?, ?)";
            if($log_stmt = $mysqli->prepare($log_sql)) {
                $action = "Réactivation d'agent";
                $log_stmt->bind_param("isss", $agent_id, $action, $description, $ip);
                $log_stmt->execute();
                $log_stmt->close();
            }
            
            $_SESSION['message'] = "L'agent a été réactivé avec succès.";
            $_SESSION['message_type'] = "success";
        } else {
            $_SESSION['message'] = "Une erreur est survenue lors de la réactivation de l'agent.";
            $_SESSION['message_type'] = "danger";
        }
        
        $stmt->close();
    }
    
    // Rediriger vers la page des agents
    header("location: index.php");
    exit;
}

$mysqli->close();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des agents - Administration MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0f172a;
            color: #f3f4f6;
        }
        
        .main-content {
            margin-left: 16rem;
        }
        
        .card {
            background-color: #1e293b;
            border-radius: 1rem;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        
        .card:hover {
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            transform: translateY(-2px);
        }
        
        .form-input {
            width: 100%;
            padding: 0.6rem 0.75rem;
            background-color: #334155;
            border: 1px solid #475569;
            border-radius: 0.5rem;
            color: #f3f4f6;
            font-size: 0.875rem;
            transition: all 0.2s ease;
        }
        
        .form-input:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-select {
            width: 100%;
            padding: 0.6rem 0.75rem;
            background-color: #334155;
            border: 1px solid #475569;
            border-radius: 0.5rem;
            color: #f3f4f6;
            font-size: 0.875rem;
            transition: all 0.2s ease;
            appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 0.5rem center;
            background-repeat: no-repeat;
            background-size: 1.5em 1.5em;
        }
        
        .form-select:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.6rem 1.2rem;
            border-radius: 0.5rem;
            font-weight: 500;
            transition: all 0.2s ease;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
        }
        
        .btn-primary {
            background-color: #3b82f6;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #2563eb;
            transform: translateY(-1px);
        }
        
        .btn-secondary {
            background-color: #4b5563;
            color: white;
        }
        
        .btn-secondary:hover {
            background-color: #374151;
            transform: translateY(-1px);
        }
        
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .badge-green {
            background-color: rgba(16, 185, 129, 0.1);
            color: #34d399;
        }
        
        .badge-red {
            background-color: rgba(239, 68, 68, 0.1);
            color: #f87171;
        }
        
        .badge-blue {
            background-color: rgba(59, 130, 246, 0.1);
            color: #60a5fa;
        }
        
        .badge-yellow {
            background-color: rgba(245, 158, 11, 0.1);
            color: #fbbf24;
        }
        
        .badge-purple {
            background-color: rgba(139, 92, 246, 0.1);
            color: #a78bfa;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 2rem;
        }
        
        .pagination-item {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 2.5rem;
            height: 2.5rem;
            margin: 0 0.25rem;
            border-radius: 0.5rem;
            background-color: #1e293b;
            color: #f3f4f6;
            font-weight: 500;
            transition: all 0.2s ease;
        }
        
        .pagination-item:hover {
            background-color: #2d3748;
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
            background-color: #1e293b;
        }
        
        .table-container {
            overflow-x: auto;
            border-radius: 0.75rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .table th {
            background-color: #1e293b;
            padding: 1rem;
            text-align: left;
            font-weight: 500;
            color: #94a3b8;
            border-bottom: 1px solid #334155;
        }
        
        .table td {
            padding: 1rem;
            border-bottom: 1px solid #334155;
        }
        
        .table tr:last-child td {
            border-bottom: none;
        }
        
        .table tbody tr {
            background-color: #1e293b;
            transition: all 0.2s ease;
        }
        
        .table tbody tr:hover {
            background-color: #2d3748;
        }
        
        .action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2rem;
            height: 2rem;
            border-radius: 0.5rem;
            background-color: #334155;
            color: #94a3b8;
            transition: all 0.2s ease;
        }
        
        .action-btn:hover {
            background-color: #475569;
            color: #f3f4f6;
        }
        
        .action-btn.edit:hover {
            background-color: #3b82f6;
            color: white;
        }
        
        .action-btn.delete:hover {
            background-color: #ef4444;
            color: white;
        }
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-slate-900 to-slate-800">
    <?php include_once('../../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-3xl font-bold text-white">Gestion des agents</h1>
                <p class="text-gray-400 mt-1">Administration des comptes agents du MDT</p>
            </div>
            
            <a href="ajouter.php" class="btn btn-primary">
                <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                </svg>
                Ajouter un agent
            </a>
        </div>
        
        <div class="card p-6 mb-6">
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="get" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label for="search" class="block text-sm font-medium text-gray-400 mb-1">Rechercher</label>
                    <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>" class="form-input" placeholder="Nom, prénom, email, matricule...">
                </div>
                
                <div>
                    <label for="grade" class="block text-sm font-medium text-gray-400 mb-1">Grade</label>
                    <select id="grade" name="grade" class="form-select">
                        <option value="all" <?php echo $filter_grade == 'all' ? 'selected' : ''; ?>>Tous les grades</option>
                        <?php foreach($grades as $grade): ?>
                        <option value="<?php echo htmlspecialchars($grade); ?>" <?php echo $filter_grade == $grade ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($grade); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label for="status" class="block text-sm font-medium text-gray-400 mb-1">Statut</label>
                    <select id="status" name="status" class="form-select">
                        <option value="all" <?php echo $filter_status == 'all' ? 'selected' : ''; ?>>Tous les statuts</option>
                        <option value="active" <?php echo $filter_status == 'active' ? 'selected' : ''; ?>>Actif</option>
                        <option value="inactive" <?php echo $filter_status == 'inactive' ? 'selected' : ''; ?>>Inactif</option>
                    </select>
                </div>
                
                <div class="flex items-end">
                    <button type="submit" class="btn btn-primary w-full">
                        <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        Filtrer
                    </button>
                </div>
            </form>
        </div>
        
        <div class="card">
            <div class="table-container">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nom</th>
                            <th>Matricule</th>
                            <th>Grade</th>
                            <th>Statut</th>
                            <th>Admin</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($agents)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-8 text-gray-400">Aucun agent trouvé</td>
                        </tr>
                        <?php else: ?>
                        <?php foreach($agents as $agent): ?>
                        <tr>
                            <td class="font-medium">
                                <?php echo htmlspecialchars($agent['prenom'] . ' ' . $agent['nom']); ?>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($agent['matricule']); ?>
                            </td>
                            <td>
                                <span class="badge badge-blue">
                                    <?php echo htmlspecialchars($agent['grade']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if($agent['status'] == 1): ?>
                                <span class="badge badge-green">Actif</span>
                                <?php else: ?>
                                <span class="badge badge-red">Inactif</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if(isset($agent['admin']) && $agent['admin']): ?>
                                <span class="badge badge-purple">Admin</span>
                                <?php else: ?>
                                <span class="badge badge-yellow">Agent</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="flex space-x-2">
                                    <a href="modifier.php?id=<?php echo $agent['id']; ?>" class="action-btn edit" title="Modifier">
                                        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                    </a>
                                    <?php if($agent['id'] != $_SESSION['id']): ?>
                                        <?php if($agent['status'] == 1): ?>
                                        <a href="index.php?desactiver=<?php echo $agent['id']; ?>" class="action-btn delete" title="Désactiver" onclick="return confirm('Êtes-vous sûr de vouloir désactiver cet agent ?');">
                                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728L5.636 5.636m12.728 12.728L18.364 5.636M5.636 18.364l12.728-12.728" />
                                            </svg>
                                        </a>
                                        <?php else: ?>
                                        <a href="index.php?reactiver=<?php echo $agent['id']; ?>" class="action-btn edit" title="Réactiver" onclick="return confirm('Êtes-vous sûr de vouloir réactiver cet agent ?');">
                                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                            </svg>
                                        </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <?php if($total_pages > 1): ?>
        <div class="pagination">
            <a href="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?' . http_build_query(array_merge($_GET, ['page' => 1])); ?>" class="pagination-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                </svg>
            </a>
            
            <a href="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?' . http_build_query(array_merge($_GET, ['page' => max(1, $page - 1)])); ?>" class="pagination-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
            </a>
            
            <?php
            $start_page = max(1, min($page - 2, $total_pages - 4));
            $end_page = min($total_pages, max($page + 2, 5));
            
            for($i = $start_page; $i <= $end_page; $i++):
            ?>
            <a href="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?' . http_build_query(array_merge($_GET, ['page' => $i])); ?>" class="pagination-item <?php echo $i == $page ? 'active' : ''; ?>">
                <?php echo $i; ?>
            </a>
            <?php endfor; ?>
            
            <a href="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?' . http_build_query(array_merge($_GET, ['page' => min($total_pages, $page + 1)])); ?>" class="pagination-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </a>
            
            <a href="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?' . http_build_query(array_merge($_GET, ['page' => $total_pages])); ?>" class="pagination-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M5 5l7 7-7 7" />
                </svg>
            </a>
        </div>
        <?php endif; ?>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Ajouter une classe active au lien de navigation correspondant
            const currentPage = 'admin';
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