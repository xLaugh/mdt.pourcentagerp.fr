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

// Récupérer la liste des agents avec leurs statistiques
$agents = [];

// Requête pour récupérer les informations de base des agents
$sql = "SELECT id, prenom, nom, matricule, grade, role, date_creation FROM agents ORDER BY nom, prenom";
$result = $mysqli->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $agents[$row['id']] = [
            'id' => $row['id'],
            'prenom' => $row['prenom'],
            'nom' => $row['nom'],
            'matricule' => $row['matricule'],
            'grade' => $row['grade'],
            'role' => $row['role'],
            'date_creation' => $row['date_creation'],
            'derniere_connexion' => null,
            'nb_citoyens' => 0,
            'nb_vehicules' => 0,
            'nb_rapports' => 0,
            'nb_plaintes' => 0,
            'nb_logs' => 0
        ];
    }
    $result->free();
}

// Récupérer la dernière connexion de chaque agent
$sql = "SELECT agent_id, MAX(date_action) as derniere_connexion 
        FROM logs 
        WHERE action LIKE '%connexion%' 
        GROUP BY agent_id";
$result = $mysqli->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        if (isset($agents[$row['agent_id']])) {
            $agents[$row['agent_id']]['derniere_connexion'] = $row['derniere_connexion'];
        }
    }
    $result->free();
}

// Compter le nombre de citoyens créés par chaque agent en utilisant les logs
$sql = "SELECT agent_id, COUNT(*) as total 
        FROM logs 
        WHERE action LIKE '%création d\'un citoyen%' 
        GROUP BY agent_id";
$result = $mysqli->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        if (isset($agents[$row['agent_id']])) {
            $agents[$row['agent_id']]['nb_citoyens'] = $row['total'];
        }
    }
    $result->free();
}

// Compter le nombre de véhicules créés par chaque agent en utilisant les logs
$sql = "SELECT agent_id, COUNT(*) as total 
        FROM logs 
        WHERE action LIKE '%création d\'un véhicule%' 
        GROUP BY agent_id";
$result = $mysqli->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        if (isset($agents[$row['agent_id']])) {
            $agents[$row['agent_id']]['nb_vehicules'] = $row['total'];
        }
    }
    $result->free();
}

// Compter le nombre de rapports créés par chaque agent en utilisant les logs
$sql = "SELECT agent_id, COUNT(*) as total 
        FROM logs 
        WHERE action LIKE '%création d\'un rapport%' 
        GROUP BY agent_id";
$result = $mysqli->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        if (isset($agents[$row['agent_id']])) {
            $agents[$row['agent_id']]['nb_rapports'] = $row['total'];
        }
    }
    $result->free();
}

// Compter le nombre de plaintes créées par chaque agent en utilisant les logs
$sql = "SELECT agent_id, COUNT(*) as total 
        FROM logs 
        WHERE action LIKE '%création d\'une plainte%' 
        GROUP BY agent_id";
$result = $mysqli->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        if (isset($agents[$row['agent_id']])) {
            $agents[$row['agent_id']]['nb_plaintes'] = $row['total'];
        }
    }
    $result->free();
}

// Compter le nombre total d'actions dans les logs pour chaque agent
$sql = "SELECT agent_id, COUNT(*) as total FROM logs GROUP BY agent_id";
$result = $mysqli->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        if (isset($agents[$row['agent_id']])) {
            $agents[$row['agent_id']]['nb_logs'] = $row['total'];
        }
    }
    $result->free();
}

// Trier les agents par nombre total d'actions (du plus actif au moins actif)
usort($agents, function($a, $b) {
    return $b['nb_logs'] <=> $a['nb_logs'];
});

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistiques par agent - Administration MDT</title>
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
            transform: translateY(-2px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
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
            <h1 class="text-2xl font-bold">Statistiques par agent</h1>
            <div class="flex space-x-2">
                <span class="text-sm text-gray-400"><?php echo date("d/m/Y H:i"); ?></span>
            </div>
        </div>
        
        <!-- Navigation des statistiques -->
        <div class="mb-6">
            <div class="flex space-x-4">
                <a href="index.php" class="px-4 py-2 bg-gray-700 text-white rounded-md font-medium hover:bg-gray-600">Statistiques globales</a>
                <a href="agents.php" class="px-4 py-2 bg-blue-600 text-white rounded-md font-medium">Statistiques par agent</a>
            </div>
        </div>
        
        <!-- Tableau des agents -->
        <div class="card p-6">
            <h2 class="text-lg font-semibold mb-4">Activité des agents</h2>
            
            <?php if(empty($agents)): ?>
            <div class="text-center py-4 text-gray-400">
                Aucun agent trouvé
            </div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full">
                    <thead>
                        <tr>
                            <th>Agent</th>
                            <th>Dernière connexion</th>
                            <th>Citoyens créés</th>
                            <th>Véhicules créés</th>
                            <th>Rapports créés</th>
                            <th>Plaintes créées</th>
                            <th>Actions totales</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($agents as $agent): ?>
                        <tr>
                            <td>
                                <div class="flex items-center">
                                    <div>
                                        <p class="font-medium"><?php echo htmlspecialchars($agent['prenom'] . ' ' . $agent['nom']); ?></p>
                                        <div class="flex items-center mt-1">
                                            <span class="text-xs text-gray-400 mr-2"><?php echo htmlspecialchars($agent['matricule']); ?></span>
                                            <span class="text-xs text-gray-400"><?php echo htmlspecialchars($agent['grade']); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if($agent['derniere_connexion']): ?>
                                <span class="text-gray-300"><?php echo date('d/m/Y H:i', strtotime($agent['derniere_connexion'])); ?></span>
                                <?php else: ?>
                                <span class="text-gray-500">Jamais</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge badge-blue"><?php echo number_format($agent['nb_citoyens']); ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge badge-yellow"><?php echo number_format($agent['nb_vehicules']); ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge badge-purple"><?php echo number_format($agent['nb_rapports']); ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge badge-red"><?php echo number_format($agent['nb_plaintes']); ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge badge-green"><?php echo number_format($agent['nb_logs']); ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html> 