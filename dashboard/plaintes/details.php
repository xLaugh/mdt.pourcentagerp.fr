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

// Vérifier si l'ID de la plainte est fourni
if(!isset($_GET["id"]) || empty(trim($_GET["id"]))){
    header("location: index.php");
    exit;
}

// Récupérer les détails de la plainte
$id = trim($_GET["id"]);
$plainte = null;
$citoyen = null;
$officier = null;

$sql = "SELECT p.*, c.prenom as citoyen_prenom, c.nom as citoyen_nom, c.date_naissance, c.telephone, 
        a.prenom as officier_prenom, a.nom as officier_nom, a.grade as officier_grade
        FROM plaintes p 
        LEFT JOIN citoyens c ON p.citoyen_id = c.id 
        LEFT JOIN agents a ON p.officier_id = a.id 
        WHERE p.id = ?";

if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $id);
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows == 1){
            $plainte = $result->fetch_assoc();
            
            // Formater les informations du citoyen
            if($plainte['citoyen_id']){
                $citoyen = [
                    'id' => $plainte['citoyen_id'],
                    'nom_complet' => $plainte['citoyen_prenom'] . ' ' . $plainte['citoyen_nom'],
                    'date_naissance' => $plainte['date_naissance'],
                    'telephone' => $plainte['telephone']
                ];
            }
            
            // Formater les informations de l'officier
            if($plainte['officier_id']){
                $officier = [
                    'id' => $plainte['officier_id'],
                    'nom_complet' => $plainte['officier_prenom'] . ' ' . $plainte['officier_nom'],
                    'grade' => $plainte['officier_grade']
                ];
            }
        } else{
            // Plainte non trouvée
            header("location: index.php");
            exit;
        }
    } else{
        echo "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
    }
    
    $stmt->close();
} else{
    echo "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
}

// Déterminer si l'utilisateur a les droits pour modifier la plainte
$can_edit = ($_SESSION["grade"] == "Deputy 1" || $_SESSION["grade"] == "Deputy 2" || $_SESSION["grade"] == "Deputy 3" || 
             $_SESSION["grade"] == "Senior Deputy" || $_SESSION["grade"] == "Sergent 1" || 
             $_SESSION["grade"] == "Sergent 2" || $_SESSION["grade"] == "Lieutenant" || 
             $_SESSION["grade"] == "Shérif Adjoint" || $_SESSION["grade"] == "Shérif");

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails de la plainte - MDT</title>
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
            <div>
                <a href="index.php" class="text-gray-400 hover:text-gray-300 flex items-center">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                    Retour à la liste
                </a>
                <h1 class="text-2xl font-bold text-white mt-2"><?php echo htmlspecialchars($plainte['titre']); ?></h1>
            </div>
            
            <div class="flex space-x-3">
                <?php if($can_edit): ?>
                <a href="modifier.php?id=<?php echo $plainte['id']; ?>" class="bg-yellow-600 hover:bg-yellow-700 text-white px-4 py-2 rounded-md flex items-center">
                    <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                    Modifier
                </a>
                <?php endif; ?>
                
                <a href="index.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-md">
                    Retour à la liste
                </a>
            </div>
        </div>
        
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <div class="bg-gray-800 rounded-md overflow-hidden mb-6">
                    <div class="p-6">
                        <div class="flex justify-between items-start mb-4">
                            <h2 class="text-xl font-semibold text-white">Détails de la plainte</h2>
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
                        </div>
                        
                        <div class="mb-6">
                            <div class="text-sm text-gray-400 mb-1">Date de création</div>
                            <div><?php echo date("d/m/Y H:i", strtotime($plainte['date_creation'])); ?></div>
                        </div>
                        
                        <div class="mb-6">
                            <div class="text-sm text-gray-400 mb-1">Description</div>
                            <div class="bg-gray-700 p-4 rounded-md whitespace-pre-wrap"><?php echo nl2br(htmlspecialchars($plainte['description'])); ?></div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="lg:col-span-1">
                <div class="bg-gray-800 rounded-md overflow-hidden mb-6">
                    <div class="p-6">
                        <h2 class="text-xl font-semibold text-white mb-4">Informations</h2>
                        
                        <div class="mb-6">
                            <h3 class="text-sm font-medium text-gray-400 mb-2">Citoyen concerné</h3>
                            <?php if($citoyen): ?>
                            <div class="bg-gray-700 p-4 rounded-md">
                                <div class="font-medium"><?php echo htmlspecialchars($citoyen['nom_complet']); ?></div>
                                <div class="text-sm text-gray-400 mt-1">
                                    <?php 
                                    $details = [];
                                    if(!empty($citoyen['date_naissance'])) {
                                        $date = new DateTime($citoyen['date_naissance']);
                                        $details[] = 'Né le ' . $date->format('d/m/Y');
                                    }
                                    if(!empty($citoyen['telephone'])) {
                                        $details[] = 'Tél: ' . $citoyen['telephone'];
                                    }
                                    echo implode(' • ', $details);
                                    ?>
                                </div>
                                <div class="mt-2">
                                    <a href="../citoyens/details.php?id=<?php echo $citoyen['id']; ?>" class="text-blue-400 hover:text-blue-300 text-sm">
                                        Voir le profil complet →
                                    </a>
                                </div>
                            </div>
                            <?php else: ?>
                            <div class="bg-gray-700 p-4 rounded-md text-gray-400">
                                Aucun citoyen spécifié
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div>
                            <h3 class="text-sm font-medium text-gray-400 mb-2">Agent responsable</h3>
                            <?php if($officier): ?>
                            <div class="bg-gray-700 p-4 rounded-md">
                                <div class="font-medium"><?php echo htmlspecialchars($officier['nom_complet']); ?></div>
                                <div class="text-sm text-gray-400 mt-1">
                                    <?php echo htmlspecialchars($officier['grade']); ?>
                                </div>
                            </div>
                            <?php else: ?>
                            <div class="bg-gray-700 p-4 rounded-md text-gray-400">
                                Aucun agent assigné
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Ajouter une classe active au lien de navigation correspondant
            const currentPage = 'plaintes';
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