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

// Récupérer les statistiques générales
$stats = [];

// Nombre total d'agents
$sql = "SELECT COUNT(*) as total FROM agents";
$result = $mysqli->query($sql);
if ($result) {
    $row = $result->fetch_assoc();
    $stats['total_agents'] = $row['total'];
    $result->free();
}

// Nombre total de citoyens
$sql = "SELECT COUNT(*) as total FROM citoyens";
$result = $mysqli->query($sql);
if ($result) {
    $row = $result->fetch_assoc();
    $stats['total_citoyens'] = $row['total'];
    $result->free();
}

// Nombre total de véhicules
$sql = "SELECT COUNT(*) as total FROM vehicules";
$result = $mysqli->query($sql);
if ($result) {
    $row = $result->fetch_assoc();
    $stats['total_vehicules'] = $row['total'];
    $result->free();
}

// Nombre total de rapports
$sql = "SELECT COUNT(*) as total FROM rapports";
$result = $mysqli->query($sql);
if ($result) {
    $row = $result->fetch_assoc();
    $stats['total_rapports'] = $row['total'];
    $result->free();
}

// Nombre total de plaintes
$sql = "SELECT COUNT(*) as total FROM plaintes";
$result = $mysqli->query($sql);
if ($result) {
    $row = $result->fetch_assoc();
    $stats['total_plaintes'] = $row['total'];
    $result->free();
}

// Récupérer le nombre total d'armes
$sql_armes = "SELECT COUNT(*) as total_armes FROM armes";
$result_armes = $mysqli->query($sql_armes);
$total_armes = $result_armes->fetch_assoc()['total_armes'];

// Récupérer le nombre d'armes volées
$sql_armes_volees = "SELECT COUNT(*) as total_armes_volees FROM armes WHERE arme_volee = 1";
$result_armes_volees = $mysqli->query($sql_armes_volees);
$total_armes_volees = $result_armes_volees->fetch_assoc()['total_armes_volees'];

// Calculer le pourcentage d'armes volées
$pourcentage_armes_volees = ($total_armes > 0) ? round(($total_armes_volees / $total_armes) * 100, 1) : 0;

// Statistiques des rapports par mois (12 derniers mois)
$rapports_par_mois = [];
$sql = "SELECT 
            YEAR(date_creation) as annee, 
            MONTH(date_creation) as mois, 
            COUNT(*) as total 
        FROM rapports 
        WHERE date_creation >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) 
        GROUP BY YEAR(date_creation), MONTH(date_creation) 
        ORDER BY YEAR(date_creation), MONTH(date_creation)";
$result = $mysqli->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $mois_nom = date("F Y", mktime(0, 0, 0, $row['mois'], 1, $row['annee']));
        $rapports_par_mois[$mois_nom] = $row['total'];
    }
    $result->free();
}

// Statistiques sur les citoyens par sexe
$sql = "SELECT 
            CASE 
                WHEN sexe = 0 THEN 'Homme'
                WHEN sexe = 1 THEN 'Femme'
                ELSE 'Non indiqué'
            END AS genre,
            COUNT(*) as total 
        FROM citoyens 
        GROUP BY genre";
$result = $mysqli->query($sql);

$citoyens_par_sexe = [
    'Homme' => 0,
    'Femme' => 0,
    'Non indiqué' => 0
];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $citoyens_par_sexe[$row['genre']] = $row['total'];
    }
    $result->free();
}

// Répartition des véhicules par modèle
$vehicules_par_modele = [];
$sql = "SELECT modele, COUNT(*) as total FROM vehicules GROUP BY modele";
$result = $mysqli->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $modele = $row['modele'] ?: 'Non spécifié';
        $vehicules_par_modele[$modele] = $row['total'];
    }
    $result->free();
}

// Activité récente (logs)
$activite_recente = [];
$sql = "SELECT 
            l.date_action, 
            l.action, 
            l.description, 
            a.prenom, 
            a.nom, 
            a.matricule 
        FROM logs l 
        LEFT JOIN agents a ON l.agent_id = a.id 
        ORDER BY l.date_action DESC 
        LIMIT 10";
$result = $mysqli->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $activite_recente[] = $row;
    }
    $result->free();
}

$mysqli->close();

// Convertir les données pour les graphiques
$rapports_mois_labels = json_encode(array_keys($rapports_par_mois));
$rapports_mois_data = json_encode(array_values($rapports_par_mois));

$citoyens_sexe_labels = json_encode(array_keys($citoyens_par_sexe));
$citoyens_sexe_data = json_encode(array_values($citoyens_par_sexe));

$vehicules_modele_labels = json_encode(array_keys($vehicules_par_modele));
$vehicules_modele_data = json_encode(array_values($vehicules_par_modele));
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistiques - Administration MDT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1;
        }
        
        .stat-label {
            font-size: 0.875rem;
            font-weight: 500;
            color: #94a3b8;
        }
        
        .stat-icon {
            width: 3rem;
            height: 3rem;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 0.75rem;
        }
        
        .activity-item {
            border-left: 2px solid #475569;
            padding-left: 1.5rem;
            position: relative;
        }
        
        .activity-item::before {
            content: '';
            position: absolute;
            width: 0.75rem;
            height: 0.75rem;
            border-radius: 9999px;
            background-color: #3b82f6;
            left: -0.4rem;
            top: 0.5rem;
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
            <h1 class="text-2xl font-bold">Statistiques du système</h1>
            <div class="flex space-x-2">
                <span class="text-sm text-gray-400"><?php echo date("d/m/Y H:i"); ?></span>
            </div>
        </div>
        
        <!-- Navigation des statistiques -->
        <div class="mb-6">
            <div class="flex space-x-4">
                <a href="index.php" class="px-4 py-2 bg-blue-600 text-white rounded-md font-medium">Statistiques globales</a>
                <a href="agents.php" class="px-4 py-2 bg-gray-700 text-white rounded-md font-medium hover:bg-gray-600">Statistiques par agent</a>
            </div>
        </div>
        
        <!-- Cartes de statistiques -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6 mb-8">
            <div class="card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="stat-value"><?php echo number_format($stats['total_agents']); ?></div>
                        <div class="stat-label mt-1">Agents</div>
                    </div>
                    <div class="stat-icon bg-blue-900 text-blue-400">
                        <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                    </div>
                </div>
            </div>
            
            <div class="card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="stat-value"><?php echo number_format($stats['total_citoyens']); ?></div>
                        <div class="stat-label mt-1">Citoyens</div>
                    </div>
                    <div class="stat-icon bg-green-900 text-green-400">
                        <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                    </div>
                </div>
            </div>
            
            <div class="card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="stat-value"><?php echo number_format($stats['total_vehicules']); ?></div>
                        <div class="stat-label mt-1">Véhicules</div>
                    </div>
                    <div class="stat-icon bg-yellow-900 text-yellow-400">
                        <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                        </svg>
                    </div>
                </div>
            </div>
            
            <div class="card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="stat-value"><?php echo number_format($stats['total_rapports']); ?></div>
                        <div class="stat-label mt-1">Rapports</div>
                    </div>
                    <div class="stat-icon bg-purple-900 text-purple-400">
                        <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </div>
                </div>
            </div>
            
            <div class="card p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="stat-value"><?php echo number_format($stats['total_plaintes']); ?></div>
                        <div class="stat-label mt-1">Plaintes</div>
                    </div>
                    <div class="stat-icon bg-red-900 text-red-400">
                        <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Graphiques -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
            <div class="card p-6">
                <h2 class="text-lg font-semibold mb-4">Rapports par mois</h2>
                <div class="h-80">
                    <canvas id="rapportsChart"></canvas>
                </div>
            </div>
            
            <div class="card p-6">
                <h2 class="text-lg font-semibold mb-4">Répartition des citoyens par sexe</h2>
                <div class="h-80">
                    <canvas id="citoyensChart"></canvas>
                </div>
            </div>
            
            <div class="card p-6">
                <h2 class="text-lg font-semibold mb-4">Répartition des véhicules par modèle</h2>
                <div class="h-80">
                    <canvas id="vehiculesChart"></canvas>
                </div>
            </div>
            
            <div class="card p-6">
                <h2 class="text-lg font-semibold mb-4">Activité récente</h2>
                
                <?php if(empty($activite_recente)): ?>
                <div class="text-center py-4 text-gray-400">
                    Aucune activité récente
                </div>
                <?php else: ?>
                <div class="space-y-6 max-h-80 overflow-y-auto">
                    <?php foreach($activite_recente as $activite): ?>
                    <div class="activity-item">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="font-medium">
                                    <?php if(!empty($activite['prenom']) && !empty($activite['nom'])): ?>
                                    <?php echo htmlspecialchars($activite['prenom'] . ' ' . $activite['nom']); ?>
                                    <?php if(!empty($activite['matricule'])): ?>
                                    <span class="text-sm text-gray-400">(<?php echo htmlspecialchars($activite['matricule']); ?>)</span>
                                    <?php endif; ?>
                                    <?php else: ?>
                                    <span class="text-gray-400">Agent inconnu</span>
                                    <?php endif; ?>
                                </p>
                                
                                <?php
                                $badge_class = 'badge-blue';
                                $action = strtolower($activite['action'] ?? '');
                                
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
                                
                                <div class="mt-1 flex items-center">
                                    <span class="badge <?php echo $badge_class; ?> mr-2"><?php echo htmlspecialchars($activite['action'] ?? ''); ?></span>
                                    <p class="text-gray-300"><?php echo htmlspecialchars($activite['description'] ?? ''); ?></p>
                                </div>
                            </div>
                            <span class="text-sm text-gray-400"><?php echo date('d/m/Y H:i', strtotime($activite['date_action'])); ?></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="mt-6 text-center">
                    <a href="../logs/index.php" class="inline-flex items-center text-blue-400 hover:text-blue-300">
                        Voir toutes les activités
                        <svg class="ml-1 w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                        </svg>
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Statistiques des armes -->
        <div class="card p-6 mb-8">
            <div class="flex items-center mb-4">
                <svg class="w-8 h-8 text-blue-500 mr-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
                <h2 class="text-xl font-semibold text-white">Armes</h2>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="bg-gray-800 p-4 rounded-lg">
                    <div class="text-gray-400 text-sm mb-1">Total des armes enregistrées</div>
                    <div class="text-2xl font-bold text-white"><?php echo number_format($total_armes, 0, ',', ' '); ?></div>
                </div>
                
                <div class="bg-gray-800 p-4 rounded-lg">
                    <div class="text-gray-400 text-sm mb-1">Armes signalées volées</div>
                    <div class="text-2xl font-bold text-white"><?php echo number_format($total_armes_volees, 0, ',', ' '); ?></div>
                    <div class="text-sm text-gray-400 mt-1"><?php echo $pourcentage_armes_volees; ?>% du total</div>
                    
                    <div class="w-full bg-gray-700 rounded-full h-2 mt-2">
                        <div class="bg-red-500 h-2 rounded-full" style="width: <?php echo $pourcentage_armes_volees; ?>%"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Configuration des graphiques
        const chartOptions = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        color: '#f3f4f6',
                        font: {
                            family: 'Inter'
                        }
                    }
                }
            },
            scales: {
                x: {
                    ticks: {
                        color: '#94a3b8',
                        font: {
                            family: 'Inter'
                        }
                    },
                    grid: {
                        color: 'rgba(255, 255, 255, 0.05)'
                    }
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        color: '#94a3b8',
                        font: {
                            family: 'Inter'
                        }
                    },
                    grid: {
                        color: 'rgba(255, 255, 255, 0.05)'
                    }
                }
            }
        };
        
        // Graphique des rapports par mois
        const rapportsCtx = document.getElementById('rapportsChart').getContext('2d');
        new Chart(rapportsCtx, {
            type: 'line',
            data: {
                labels: <?php echo $rapports_mois_labels; ?>,
                datasets: [{
                    label: 'Nombre de rapports',
                    data: <?php echo $rapports_mois_data; ?>,
                    backgroundColor: 'rgba(59, 130, 246, 0.2)',
                    borderColor: 'rgba(59, 130, 246, 1)',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: true
                }]
            },
            options: chartOptions
        });
        
        // Graphique des citoyens par sexe
        const citoyensCtx = document.getElementById('citoyensChart').getContext('2d');
        new Chart(citoyensCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo $citoyens_sexe_labels; ?>,
                datasets: [{
                    data: <?php echo $citoyens_sexe_data; ?>,
                    backgroundColor: [
                        'rgba(59, 130, 246, 0.7)',
                        'rgba(236, 72, 153, 0.7)',
                        'rgba(107, 114, 128, 0.7)'
                    ],
                    borderColor: [
                        'rgba(59, 130, 246, 1)',
                        'rgba(236, 72, 153, 1)',
                        'rgba(107, 114, 128, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#f3f4f6',
                            font: {
                                family: 'Inter'
                            }
                        }
                    }
                }
            }
        });
        
        // Graphique des véhicules par modèle
        const vehiculesCtx = document.getElementById('vehiculesChart').getContext('2d');
        new Chart(vehiculesCtx, {
            type: 'bar',
            data: {
                labels: <?php echo $vehicules_modele_labels; ?>,
                datasets: [{
                    label: 'Nombre de véhicules',
                    data: <?php echo $vehicules_modele_data; ?>,
                    backgroundColor: 'rgba(245, 158, 11, 0.7)',
                    borderColor: 'rgba(245, 158, 11, 1)',
                    borderWidth: 1
                }]
            },
            options: chartOptions
        });
    </script>
</body>
</html> 