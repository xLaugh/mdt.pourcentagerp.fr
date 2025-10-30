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

// Paramètres de pagination
$records_per_page = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? $_GET['page'] : 1;
$offset = ($page - 1) * $records_per_page;

// Paramètres de filtrage
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$agent_id = isset($_GET['agent_id']) && !empty($_GET['agent_id']) ? intval($_GET['agent_id']) : 0;
$action_type = isset($_GET['action_type']) ? trim($_GET['action_type']) : '';
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';

// Construction de la requête SQL avec filtres
$sql_conditions = [];
$sql_params = [];
$param_types = "";

if (!empty($search)) {
    $sql_conditions[] = "(l.action LIKE ? OR l.description LIKE ?)";
    $sql_params[] = "%$search%";
    $sql_params[] = "%$search%";
    $param_types .= "ss";
}

if ($agent_id > 0) {
    $sql_conditions[] = "l.agent_id = ?";
    $sql_params[] = $agent_id;
    $param_types .= "i";
}

if (!empty($action_type)) {
    $sql_conditions[] = "l.action = ?";
    $sql_params[] = $action_type;
    $param_types .= "s";
}

if (!empty($date_from)) {
    $sql_conditions[] = "DATE(l.date_action) >= ?";
    $sql_params[] = $date_from;
    $param_types .= "s";
}

if (!empty($date_to)) {
    $sql_conditions[] = "DATE(l.date_action) <= ?";
    $sql_params[] = $date_to;
    $param_types .= "s";
}

$where_clause = !empty($sql_conditions) ? "WHERE " . implode(" AND ", $sql_conditions) : "";

// Requête pour compter le nombre total de logs (pour la pagination)
$count_sql = "SELECT COUNT(*) as total FROM logs l $where_clause";
$total_records = 0;

if (!empty($param_types)) {
    if ($stmt = $mysqli->prepare($count_sql)) {
        $stmt->bind_param($param_types, ...$sql_params);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $total_records = $row['total'];
        $stmt->close();
    }
} else {
    $result = $mysqli->query($count_sql);
    $row = $result->fetch_assoc();
    $total_records = $row['total'];
}

$total_pages = ceil($total_records / $records_per_page);

// Requête pour récupérer les logs avec pagination
$logs_sql = "SELECT l.*, a.prenom, a.nom, a.matricule 
             FROM logs l 
             LEFT JOIN agents a ON l.agent_id = a.id 
             $where_clause 
             ORDER BY l.date_action DESC 
             LIMIT ?, ?";

$logs = [];

if ($stmt = $mysqli->prepare($logs_sql)) {
    // Ajouter les paramètres de pagination
    $sql_params[] = $offset;
    $sql_params[] = $records_per_page;
    $param_types .= "ii";
    
    $stmt->bind_param($param_types, ...$sql_params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $logs[] = $row;
    }
    
    $stmt->close();
}

// Récupérer la liste des agents pour le filtre
$agents = [];
$agents_sql = "SELECT id, prenom, nom, matricule FROM agents ORDER BY nom, prenom";
$result = $mysqli->query($agents_sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $agents[] = $row;
    }
    $result->free();
}

// Récupérer les types d'actions uniques pour le filtre
$actions = [];
$actions_sql = "SELECT DISTINCT action FROM logs ORDER BY action";
$result = $mysqli->query($actions_sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $actions[] = $row['action'];
    }
    $result->free();
}

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journaux d'activité - Administration MDT</title>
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
        
        .form-input, .form-select {
            width: 100%;
            padding: 0.6rem 0.75rem;
            background-color: #334155;
            border: 1px solid #475569;
            border-radius: 0.5rem;
            color: #f3f4f6;
            font-size: 0.875rem;
            transition: all 0.2s ease;
        }
        
        .form-input:focus, .form-select:focus {
            outline: none;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .form-select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 0.5rem center;
            background-repeat: no-repeat;
            background-size: 1.5em 1.5em;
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
        
        .btn-danger {
            background-color: #ef4444;
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #dc2626;
            transform: translateY(-1px);
        }
        
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        th {
            background-color: #334155;
            padding: 0.75rem 1rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.875rem;
            color: #e2e8f0;
            border-bottom: 1px solid #475569;
        }
        
        th:first-child {
            border-top-left-radius: 0.5rem;
        }
        
        th:last-child {
            border-top-right-radius: 0.5rem;
        }
        
        td {
            padding: 0.75rem 1rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            font-size: 0.875rem;
        }
        
        tr:hover td {
            background-color: rgba(255, 255, 255, 0.02);
        }
        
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
            border-radius: 0.5rem;
            background-color: #334155;
            color: #e2e8f0;
            font-weight: 500;
            transition: all 0.2s ease;
        }
        
        .pagination-item:hover {
            background-color: #3b82f6;
            color: white;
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
            background-color: #334155;
            color: #e2e8f0;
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
        
        .badge-purple {
            background-color: rgba(139, 92, 246, 0.1);
            color: #a78bfa;
        }
    </style>
</head>
<body class="bg-gray-900 text-white">
    <?php include_once('../../../includes/navbar.php'); ?>
    
    <div class="container mx-auto px-4 py-8 ml-64">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold">Journaux d'activité</h1>
            <div class="flex space-x-2">
                <span class="text-sm text-gray-400"><?php echo date("d/m/Y H:i"); ?></span>
            </div>
        </div>
        
        <div class="card p-6 mb-6">
            <h2 class="text-lg font-semibold mb-4">Filtres</h2>
            <form action="" method="GET" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label for="search" class="block text-sm font-medium text-gray-400 mb-1">Recherche</label>
                        <input type="text" id="search" name="search" class="form-input" placeholder="Action ou description..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    
                    <div>
                        <label for="agent_id" class="block text-sm font-medium text-gray-400 mb-1">Agent</label>
                        <select id="agent_id" name="agent_id" class="form-select">
                            <option value="">Tous les agents</option>
                            <?php foreach($agents as $agent): ?>
                            <option value="<?php echo $agent['id']; ?>" <?php echo $agent_id == $agent['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($agent['matricule'] . ' - ' . $agent['prenom'] . ' ' . $agent['nom']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label for="action_type" class="block text-sm font-medium text-gray-400 mb-1">Type d'action</label>
                        <select id="action_type" name="action_type" class="form-select">
                            <option value="">Toutes les actions</option>
                            <?php foreach($actions as $action): ?>
                            <option value="<?php echo htmlspecialchars($action); ?>" <?php echo $action_type == $action ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($action); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label for="date_from" class="block text-sm font-medium text-gray-400 mb-1">Date début</label>
                            <input type="date" id="date_from" name="date_from" class="form-input" value="<?php echo htmlspecialchars($date_from); ?>">
                        </div>
                        
                        <div>
                            <label for="date_to" class="block text-sm font-medium text-gray-400 mb-1">Date fin</label>
                            <input type="date" id="date_to" name="date_to" class="form-input" value="<?php echo htmlspecialchars($date_to); ?>">
                        </div>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-3">
                    <a href="index.php" class="btn btn-secondary">Réinitialiser</a>
                    <button type="submit" class="btn btn-primary">
                        <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        Filtrer
                    </button>
                </div>
            </form>
        </div>
        
        <div class="card p-6">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-semibold">Liste des activités</h2>
                <p class="text-sm text-gray-400"><?php echo $total_records; ?> enregistrement(s) trouvé(s)</p>
            </div>
            
            <?php if(empty($logs)): ?>
            <div class="bg-gray-800 rounded-lg p-4 text-center">
                <p class="text-gray-400">Aucune activité trouvée.</p>
            </div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Agent</th>
                            <th>Action</th>
                            <th>Description</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($logs as $log): ?>
                        <tr>
                            <td class="whitespace-nowrap"><?php echo date('d/m/Y H:i', strtotime($log['date_action'])); ?></td>
                            <td>
                                <?php if(!empty($log['prenom']) && !empty($log['nom'])): ?>
                                <div class="flex items-center">
                                    <span class="font-medium"><?php echo htmlspecialchars($log['prenom'] . ' ' . $log['nom']); ?></span>
                                    <?php if(!empty($log['matricule'])): ?>
                                    <span class="ml-2 text-xs text-gray-400">(<?php echo htmlspecialchars($log['matricule']); ?>)</span>
                                    <?php endif; ?>
                                </div>
                                <?php else: ?>
                                <span class="text-gray-400">Agent inconnu</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $badge_class = 'badge-blue';
                                $action = strtolower($log['action']);
                                
                                if (strpos($action, 'ajout') !== false || strpos($action, 'création') !== false) {
                                    $badge_class = 'badge-green';
                                } elseif (strpos($action, 'suppression') !== false || strpos($action, 'supprimer') !== false) {
                                    $badge_class = 'badge-red';
                                } elseif (strpos($action, 'modification') !== false || strpos($action, 'modifier') !== false) {
                                    $badge_class = 'badge-yellow';
                                } elseif (strpos($action, 'connexion') !== false || strpos($action, 'login') !== false) {
                                    $badge_class = 'badge-purple';
                                }
                                ?>
                                <span class="badge <?php echo $badge_class; ?>"><?php echo htmlspecialchars($log['action']); ?></span>
                            </td>
                            <td><?php echo htmlspecialchars($log['description'] ?? ''); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if($total_pages > 1): ?>
            <div class="pagination mt-6">
                <a href="?page=1<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo $agent_id > 0 ? '&agent_id=' . $agent_id : ''; ?><?php echo !empty($action_type) ? '&action_type=' . urlencode($action_type) : ''; ?><?php echo !empty($date_from) ? '&date_from=' . urlencode($date_from) : ''; ?><?php echo !empty($date_to) ? '&date_to=' . urlencode($date_to) : ''; ?>" class="pagination-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                    </svg>
                </a>
                
                <a href="?page=<?php echo max(1, $page - 1); ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo $agent_id > 0 ? '&agent_id=' . $agent_id : ''; ?><?php echo !empty($action_type) ? '&action_type=' . urlencode($action_type) : ''; ?><?php echo !empty($date_from) ? '&date_from=' . urlencode($date_from) : ''; ?><?php echo !empty($date_to) ? '&date_to=' . urlencode($date_to) : ''; ?>" class="pagination-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                </a>
                
                <?php
                $start_page = max(1, min($page - 2, $total_pages - 4));
                $end_page = min($total_pages, max($page + 2, 5));
                
                for($i = $start_page; $i <= $end_page; $i++):
                ?>
                <a href="?page=<?php echo $i; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo $agent_id > 0 ? '&agent_id=' . $agent_id : ''; ?><?php echo !empty($action_type) ? '&action_type=' . urlencode($action_type) : ''; ?><?php echo !empty($date_from) ? '&date_from=' . urlencode($date_from) : ''; ?><?php echo !empty($date_to) ? '&date_to=' . urlencode($date_to) : ''; ?>" class="pagination-item <?php echo $i == $page ? 'active' : ''; ?>">
                    <?php echo $i; ?>
                </a>
                <?php endfor; ?>
                
                <a href="?page=<?php echo min($total_pages, $page + 1); ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo $agent_id > 0 ? '&agent_id=' . $agent_id : ''; ?><?php echo !empty($action_type) ? '&action_type=' . urlencode($action_type) : ''; ?><?php echo !empty($date_from) ? '&date_from=' . urlencode($date_from) : ''; ?><?php echo !empty($date_to) ? '&date_to=' . urlencode($date_to) : ''; ?>" class="pagination-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                </a>
                
                <a href="?page=<?php echo $total_pages; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo $agent_id > 0 ? '&agent_id=' . $agent_id : ''; ?><?php echo !empty($action_type) ? '&action_type=' . urlencode($action_type) : ''; ?><?php echo !empty($date_from) ? '&date_from=' . urlencode($date_from) : ''; ?><?php echo !empty($date_to) ? '&date_to=' . urlencode($date_to) : ''; ?>" class="pagination-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M5 5l7 7-7 7" />
                    </svg>
                </a>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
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