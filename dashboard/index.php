<?php
// Afficher toutes les erreurs pour le débogage
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Définir le fuseau horaire sur Europe/Paris
date_default_timezone_set('Europe/Paris');

session_start();

if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: ../index.php");
    exit;
}

require_once "../config/db.php";

$total_citoyens = 0;
$total_rapports = 0;
$total_plaintes = 0;
$total_vehicules = 0;
$recent_activities = [];
$recent_reports = [];

// Récupérer le nombre total de citoyens
$sql = "SELECT COUNT(*) as total FROM citoyens";
if($result = $mysqli->query($sql)){
    if($row = $result->fetch_assoc()){
        $total_citoyens = $row["total"];
    }
    $result->free();
}

// Récupérer le nombre total de rapports
$sql = "SELECT COUNT(*) as total FROM rapports";
if($result = $mysqli->query($sql)){
    if($row = $result->fetch_assoc()){
        $total_rapports = $row["total"];
    }
    $result->free();
}

// Récupérer le nombre total de plaintes en cours
$sql = "SELECT COUNT(*) as total FROM plaintes WHERE status = 'En cours'";
if($result = $mysqli->query($sql)){
    if($row = $result->fetch_assoc()){
        $total_plaintes = $row["total"];
    }
    $result->free();
}

// Récupérer le nombre total de véhicules
$sql = "SELECT COUNT(*) as total FROM vehicules";
if($result = $mysqli->query($sql)){
    if($row = $result->fetch_assoc()){
        $total_vehicules = $row["total"];
    }
    $result->free();
}

// Récupérer les activités récentes (logs) - LIMITÉ À 5
$sql = "SELECT l.action, l.description, l.date_action, a.prenom, a.nom 
        FROM logs l 
        LEFT JOIN agents a ON l.agent_id = a.id 
        ORDER BY l.date_action DESC 
        LIMIT 5";
if($result = $mysqli->query($sql)){
    while($row = $result->fetch_assoc()){
        $recent_activities[] = $row;
    }
    $result->free();
}

// Récupérer les derniers rapports - LIMITÉ À 5
$sql = "SELECT r.id, r.titre, r.date_creation, a.prenom, a.nom 
        FROM rapports r 
        LEFT JOIN agents a ON r.officier_id = a.id 
        ORDER BY r.date_creation DESC 
        LIMIT 5";
if($result = $mysqli->query($sql)){
    while($row = $result->fetch_assoc()){
        $recent_reports[] = $row;
    }
    $result->free();
}

// Récupérer les amendes non payées depuis plus de 48 heures
$amendes_impayees = [];
$sql = "SELECT c.id, c.prenom, c.nom, co.id as contravention_id, co.montant_amende, co.date_enregistrement, co.infractions, co.statut_paiement
        FROM contraventions co
        JOIN casiers ca ON co.casier_id = ca.id
        JOIN citoyens c ON ca.citoyen_id = c.id
        WHERE co.statut_paiement = 1
        AND co.date_enregistrement < DATE_SUB(NOW(), INTERVAL 48 HOUR)
        ORDER BY co.date_enregistrement ASC
        LIMIT 10";
if($result = $mysqli->query($sql)){
    while($row = $result->fetch_assoc()){
        $amendes_impayees[] = $row;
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
    <title>MDT - Bureau du Shérif</title>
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
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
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
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-white">Tableau de bord</h1>
            <div class="flex space-x-2">
                <span class="text-sm text-gray-400"><?php echo date("d/m/Y H:i"); ?></span>
            </div>
        </div>
        
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="card p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-500 bg-opacity-10">
                        <svg class="h-8 w-8 text-blue-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-400">Citoyens</p>
                        <p class="text-2xl font-semibold text-white"><?php echo $total_citoyens; ?></p>
                    </div>
                </div>
            </div>
            
            <div class="card p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-500 bg-opacity-10">
                        <svg class="h-8 w-8 text-green-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-400">Rapports</p>
                        <p class="text-2xl font-semibold text-white"><?php echo $total_rapports; ?></p>
                    </div>
                </div>
            </div>
            
            <div class="card p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-red-500 bg-opacity-10">
                        <svg class="h-8 w-8 text-red-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" />
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-400">Plaintes en cours</p>
                        <p class="text-2xl font-semibold text-white"><?php echo $total_plaintes; ?></p>
                    </div>
                </div>
            </div>
            
            <div class="card p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-yellow-500 bg-opacity-10">
                        <svg class="h-8 w-8 text-yellow-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-gray-400">Véhicules</p>
                        <p class="text-2xl font-semibold text-white"><?php echo $total_vehicules; ?></p>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <div class="card p-6">
                <h2 class="text-lg font-semibold text-white mb-4">Derniers rapports</h2>
                <?php if(empty($recent_reports)): ?>
                <p class="text-gray-400">Aucun rapport disponible.</p>
                <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full">
                        <thead>
                            <tr>
                                <th class="rounded-tl-lg">Titre</th>
                                <th>Auteur</th>
                                <th class="rounded-tr-lg">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($recent_reports as $report): ?>
                            <tr>
                                <td>
                                    <a href="rapports/details.php?id=<?php echo $report['id']; ?>" class="text-blue-400 hover:text-blue-300">
                                        <?php echo htmlspecialchars($report['titre']); ?>
                                    </a>
                                </td>
                                <td><?php echo htmlspecialchars($report['prenom'] . ' ' . $report['nom']); ?></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($report['date_creation'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 text-right">
                    <a href="rapports/index.php" class="text-blue-400 hover:text-blue-300 text-sm font-medium">Voir tous les rapports →</a>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="card p-6">
                <h2 class="text-lg font-semibold text-white mb-4">Activités récentes</h2>
                <?php if(empty($recent_activities)): ?>
                <p class="text-gray-400">Aucune activité récente.</p>
                <?php else: ?>
                <div class="space-y-4">
                    <?php foreach($recent_activities as $activity): ?>
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <div class="h-8 w-8 rounded-full bg-gray-700 flex items-center justify-center">
                                <svg class="h-5 w-5 text-blue-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-white"><?php echo htmlspecialchars($activity['action'] ?? ''); ?></p>
                            <p class="text-sm text-gray-400"><?php echo htmlspecialchars($activity['description'] ?? ''); ?></p>
                            <div class="mt-1 flex items-center">
                                <p class="text-xs text-gray-500">
                                    <?php 
                                    $nom_complet = '';
                                    if (!empty($activity['prenom']) || !empty($activity['nom'])) {
                                        $nom_complet = trim(($activity['prenom'] ?? '') . ' ' . ($activity['nom'] ?? ''));
                                    }
                                    echo htmlspecialchars($nom_complet) . ($nom_complet ? ' - ' : '');
                                    echo date('d/m/Y H:i', strtotime($activity['date_action'])); 
                                    ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Section des amendes impayées -->
        <div class="card p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-white">Amendes impayées (>48h)</h2>
                <span class="bg-red-500 text-white text-xs px-2 py-1 rounded-full"><?php echo count($amendes_impayees); ?></span>
            </div>
            
            <?php if(empty($amendes_impayees)): ?>
            <div class="text-center py-8">
                <svg class="mx-auto h-12 w-12 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <h3 class="mt-2 text-sm font-medium text-gray-400">Aucune amende impayée</h3>
                <p class="mt-1 text-sm text-gray-500">Toutes les amendes ont été payées dans les délais.</p>
            </div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full">
                    <thead>
                        <tr>
                            <th class="rounded-tl-lg">Citoyen</th>
                            <th>Montant</th>
                            <th>Description</th>
                            <th>Date d'émission</th>
                            <th>Délai</th>
                            <th class="rounded-tr-lg">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($amendes_impayees as $amende): ?>
                                                 <?php 
                         $date_creation = new DateTime($amende['date_enregistrement']);
                         $maintenant = new DateTime();
                         $delai = $maintenant->diff($date_creation);
                         $delai_texte = '';
                         if($delai->days > 0) {
                             $delai_texte = $delai->days . ' jour(s)';
                         } else {
                             $delai_texte = $delai->h . ' heure(s)';
                         }
                         ?>
                         <tr>
                                                          <td>
                                 <a href="citoyens/details.php?id=<?php echo $amende['id']; ?>" class="text-blue-400 hover:text-blue-300 font-medium">
                                     <?php echo htmlspecialchars($amende['prenom'] . ' ' . $amende['nom']); ?>
                                 </a>
                             </td>
                             <td class="font-semibold text-green-400"><?php echo number_format($amende['montant_amende'], 2); ?>$</td>
                             <td class="max-w-xs truncate" title="<?php echo htmlspecialchars($amende['infractions']); ?>">
                                 <?php echo htmlspecialchars($amende['infractions']); ?>
                             </td>
                             <td><?php echo date('d/m/Y H:i', strtotime($amende['date_enregistrement'])); ?></td>
                             <td>
                                 <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                     <?php echo $delai_texte; ?>
                                 </span>
                             </td>
                             <td>
                                 <a href="casiers/contravention_details.php?id=<?php echo $amende['contravention_id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm">
                                     Voir détails
                                 </a>
                             </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="mt-4 text-right">
                <a href="casiers/index.php" class="text-blue-400 hover:text-blue-300 text-sm font-medium">Voir tous les casiers →</a>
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