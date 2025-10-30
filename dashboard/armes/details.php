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

// Vérifier si l'ID est spécifié
if(!isset($_GET["id"]) || empty(trim($_GET["id"]))){
    header("location: index.php");
    exit;
}

$id = trim($_GET["id"]);

// Récupérer les informations de l'arme
$arme_details = null;
$sql = "SELECT a.*, c.prenom AS proprietaire_prenom, c.nom AS proprietaire_nom
        FROM armes a 
        LEFT JOIN citoyens c ON a.proprietaire_id = c.id 
        WHERE a.id = ?";

if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows == 1){
            $arme_details = $result->fetch_assoc();
        } else {
            // L'arme n'existe pas
            header("location: index.php");
            exit;
        }
    } else {
        echo "Une erreur s'est produite. Veuillez réessayer plus tard.";
    }
    
    $stmt->close();
}

// Récupérer l'historique des modifications de l'arme
$logs = [];
$sql_logs = "SELECT l.*, a.prenom AS agent_prenom, a.nom AS agent_nom 
             FROM logs l 
             LEFT JOIN agents a ON l.agent_id = a.id 
             WHERE l.action LIKE ? OR l.description LIKE ? 
             ORDER BY l.date_action DESC 
             LIMIT 10";

if($stmt_logs = $mysqli->prepare($sql_logs)){
    $search_term1 = "%arme #" . $id . "%";
    $search_term2 = "%Immatriculation: " . $arme_details['immatriculation'] . "%";
    $stmt_logs->bind_param("ss", $search_term1, $search_term2);
    
    if($stmt_logs->execute()){
        $result_logs = $stmt_logs->get_result();
        
        while($row = $result_logs->fetch_assoc()){
            $logs[] = $row;
        }
    }
    
    $stmt_logs->close();
}

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails de l'arme - MDT</title>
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
        
        .info-row {
            display: flex;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            padding: 0.75rem 0;
        }
        
        .info-row:last-child {
            border-bottom: none;
        }
        
        .info-label {
            width: 12rem;
            font-weight: 500;
            color: #94a3b8;
        }
        
        .info-value {
            flex: 1;
            color: #e2e8f0;
        }
        
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.5rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .badge-success {
            background-color: rgba(16, 185, 129, 0.2);
            color: #10b981;
        }
        
        .badge-danger {
            background-color: rgba(239, 68, 68, 0.2);
            color: #ef4444;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.75rem 1.5rem;
            border-radius: 0.5rem;
            font-weight: 500;
            transition: all 0.2s ease;
            font-size: 0.875rem;
            cursor: pointer;
        }
        
        .btn-primary {
            background-color: #3b82f6;
            color: white;
            border: none;
        }
        
        .btn-primary:hover {
            background-color: #2563eb;
        }
        
        .btn-secondary {
            background-color: #6b7280;
            color: white;
            border: none;
        }
        
        .btn-secondary:hover {
            background-color: #4b5563;
        }
        
        .timeline {
            position: relative;
            padding-left: 2rem;
        }
        
        .timeline::before {
            content: '';
            position: absolute;
            top: 0;
            bottom: 0;
            left: 0.5rem;
            width: 2px;
            background-color: #475569;
        }
        
        .timeline-item {
            position: relative;
            padding-bottom: 1.5rem;
        }
        
        .timeline-item:last-child {
            padding-bottom: 0;
        }
        
        .timeline-dot {
            position: absolute;
            top: 0.25rem;
            left: -1.5rem;
            width: 1rem;
            height: 1rem;
            border-radius: 50%;
            background-color: #3b82f6;
            border: 2px solid #0f172a;
        }
        
        .timeline-content {
            background-color: #1e293b;
            border-radius: 0.5rem;
            padding: 1rem;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        
        .timeline-date {
            font-size: 0.75rem;
            color: #94a3b8;
            margin-bottom: 0.25rem;
        }
        
        .timeline-title {
            font-weight: 600;
            color: #e2e8f0;
            margin-bottom: 0.25rem;
        }
        
        .timeline-description {
            font-size: 0.875rem;
            color: #cbd5e1;
        }
    </style>
</head>
<body class="min-h-screen bg-gray-900">
    <?php include_once('../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-3xl font-bold text-white">Détails de l'arme</h1>
                <p class="text-gray-400 mt-1">Informations complètes sur l'arme #<?php echo $id; ?></p>
            </div>
            
            <div class="flex space-x-3">
                <a href="index.php" class="btn btn-secondary">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    Retour à la liste
                </a>
                
                <a href="modifier.php?id=<?php echo $id; ?>" class="btn btn-primary">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                    Modifier
                </a>
            </div>
        </div>
        
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <div class="card p-6 mb-6">
                    <h2 class="text-xl font-semibold text-white mb-4">Informations sur l'arme</h2>
                    
                    <div class="info-row">
                        <div class="info-label">Type d'arme</div>
                        <div class="info-value"><?php echo htmlspecialchars($arme_details['arme']); ?></div>
                    </div>
                    
                    <div class="info-row">
                        <div class="info-label">Immatriculation</div>
                        <div class="info-value"><?php echo htmlspecialchars($arme_details['immatriculation']); ?></div>
                    </div>
                    
                    <div class="info-row">
                        <div class="info-label">Statut</div>
                        <div class="info-value">
                            <?php if($arme_details['arme_volee']): ?>
                                <span class="badge badge-danger">Volée</span>
                            <?php else: ?>
                                <span class="badge badge-success">Enregistrée</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="info-row">
                        <div class="info-label">Date d'enregistrement</div>
                        <div class="info-value"><?php echo date('d/m/Y H:i', strtotime($arme_details['date_enregistrement'])); ?></div>
                    </div>
                    
                    <div class="info-row">
                        <div class="info-label">Propriétaire</div>
                        <div class="info-value">
                            <?php if($arme_details['proprietaire_id']): ?>
                                <a href="../citoyens/details.php?id=<?php echo $arme_details['proprietaire_id']; ?>" class="text-blue-400 hover:underline">
                                    <?php echo htmlspecialchars($arme_details['proprietaire_prenom'] . ' ' . $arme_details['proprietaire_nom']); ?>
                                </a>
                            <?php else: ?>
                                <span class="text-gray-500">Non assignée</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <?php if(!empty($logs)): ?>
                <div class="card p-6">
                    <h2 class="text-xl font-semibold text-white mb-4">Historique des modifications</h2>
                    
                    <div class="timeline">
                        <?php foreach($logs as $log): ?>
                        <div class="timeline-item">
                            <div class="timeline-dot"></div>
                            <div class="timeline-content">
                                <div class="timeline-date"><?php echo date('d/m/Y H:i', strtotime($log['date_action'])); ?></div>
                                <div class="timeline-title"><?php echo htmlspecialchars($log['action']); ?></div>
                                <div class="timeline-description"><?php echo htmlspecialchars($log['description']); ?></div>
                                <?php if($log['agent_id']): ?>
                                <div class="text-sm text-gray-400 mt-1">
                                    Par: <?php echo htmlspecialchars($log['agent_prenom'] . ' ' . $log['agent_nom']); ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="lg:col-span-1">
                <?php if($arme_details['arme_volee']): ?>
                <div class="card p-6 bg-red-900 bg-opacity-30">
                    <div class="flex items-center mb-3">
                        <svg class="w-6 h-6 text-red-500 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <h2 class="text-xl font-semibold text-white">Arme signalée volée</h2>
                    </div>
                    
                    <p class="text-red-200 text-sm">Cette arme a été signalée comme volée. Si vous la retrouvez, veuillez contacter immédiatement les autorités compétentes.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Ajouter une classe active au lien de navigation correspondant
            const currentPage = 'armes';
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