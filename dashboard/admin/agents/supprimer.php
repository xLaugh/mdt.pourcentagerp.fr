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

// Vérifier si l'ID de l'agent est spécifié
if(!isset($_GET["id"]) || empty(trim($_GET["id"]))){
    header("location: index.php?error=1");
    exit;
}

$id = trim($_GET["id"]);

// Empêcher la suppression de son propre compte
if($id == $_SESSION["id"]){
    header("location: index.php?error=3");
    exit;
}

// Récupérer les informations de l'agent
$agent_info = [];
$sql = "SELECT prenom, nom, matricule, grade FROM agents WHERE id = ?";
if($stmt = $mysqli->prepare($sql)){
    $stmt->bind_param("i", $param_id);
    $param_id = $id;
    
    if($stmt->execute()){
        $result = $stmt->get_result();
        
        if($result->num_rows == 1){
            $agent_info = $result->fetch_assoc();
        } else {
            // L'agent n'existe pas
            header("location: index.php?error=2");
            exit;
        }
    } else {
        echo "Oups! Une erreur est survenue. Veuillez réessayer plus tard.";
    }
    
    $stmt->close();
}

// Traitement de la suppression
if($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["confirm_delete"])){
    
    // Vérifier si l'agent a des rapports ou autres données associées
    $has_associated_data = false;
    
    // Vérifier si la table rapports existe et contient une colonne liée aux agents
    $table_exists = false;
    $column_name = "";
    
    // Vérifier si la table rapports existe
    $check_table = "SHOW TABLES LIKE 'rapports'";
    $table_result = $mysqli->query($check_table);
    if($table_result && $table_result->num_rows > 0) {
        $table_exists = true;
        
        // Vérifier les colonnes de la table rapports
        $check_columns = "SHOW COLUMNS FROM rapports";
        $columns_result = $mysqli->query($check_columns);
        if($columns_result) {
            while($column = $columns_result->fetch_assoc()) {
                // Chercher une colonne qui pourrait être liée aux agents
                if($column['Field'] == 'agent_id' || $column['Field'] == 'id_agent' || $column['Field'] == 'auteur_id') {
                    $column_name = $column['Field'];
                    break;
                }
            }
        }
    }
    
    // Si la table existe et qu'une colonne liée aux agents a été trouvée
    if($table_exists && !empty($column_name)) {
        // Vérifier les rapports
        $sql_check = "SELECT COUNT(*) as count FROM rapports WHERE $column_name = ?";
        if($stmt_check = $mysqli->prepare($sql_check)){
            $stmt_check->bind_param("i", $id);
            
            if($stmt_check->execute()){
                $result_check = $stmt_check->get_result();
                $row_check = $result_check->fetch_assoc();
                
                if($row_check["count"] > 0){
                    $has_associated_data = true;
                }
            }
            
            $stmt_check->close();
        }
    }
    
    // Si l'agent a des données associées, proposer de les anonymiser plutôt que de supprimer
    if($has_associated_data && !isset($_POST["force_delete"])){
        $error_message = "Cet agent a des rapports ou d'autres données associées. Vous ne pouvez pas le supprimer directement.";
    } else {
        // Procéder à la suppression ou à l'anonymisation
        if($has_associated_data && isset($_POST["force_delete"]) && $_POST["force_delete"] == "anonymize" && !empty($column_name)){
            // Anonymiser les données
            $sql_update = "UPDATE rapports SET $column_name = NULL WHERE $column_name = ?";
            if($stmt_update = $mysqli->prepare($sql_update)){
                $stmt_update->bind_param("i", $id);
                $stmt_update->execute();
                $stmt_update->close();
            }
        }
        
        // Supprimer l'agent
        $sql_delete = "DELETE FROM agents WHERE id = ?";
        if($stmt_delete = $mysqli->prepare($sql_delete)){
            $stmt_delete->bind_param("i", $id);
            
            if($stmt_delete->execute()){
                // Enregistrer l'action dans les logs
                $admin_id = $_SESSION["id"];
                $action = "Suppression de l'agent #" . $id . " (" . $agent_info["prenom"] . " " . $agent_info["nom"] . ")";
                
                $log_sql = "INSERT INTO logs (agent_id, action, date_action) VALUES (?, ?, NOW())";
                if($log_stmt = $mysqli->prepare($log_sql)){
                    $log_stmt->bind_param("is", $admin_id, $action);
                    $log_stmt->execute();
                    $log_stmt->close();
                }
                
                // Rediriger vers la page de liste des agents
                header("location: index.php?success=3");
                exit();
            } else {
                $error_message = "Une erreur est survenue lors de la suppression de l'agent.";
            }
            
            $stmt_delete->close();
        }
    }
}

$mysqli->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supprimer un agent - Administration MDT</title>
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
        
        .alert-danger {
            background-color: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #f87171;
            padding: 1rem;
            border-radius: 0.5rem;
            margin-bottom: 1.5rem;
        }
    </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-slate-900 to-slate-800">
    <?php include_once('../../../includes/navbar.php'); ?>
    
    <div class="main-content p-6">
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-3xl font-bold text-white">Supprimer un agent</h1>
                <p class="text-gray-400 mt-1">Confirmation de suppression</p>
            </div>
            
            <a href="index.php" class="btn btn-secondary">
                <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Retour à la liste
            </a>
        </div>
        
        <div class="card p-6">
            <?php if(isset($error_message)): ?>
            <div class="alert-danger mb-4">
                <p><?php echo $error_message; ?></p>
            </div>
            <?php endif; ?>
            
            <div class="mb-6">
                <h2 class="text-xl font-semibold text-white mb-2">Informations de l'agent</h2>
                <div class="bg-slate-800 p-4 rounded-lg">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <p class="text-gray-400 text-sm">Nom complet</p>
                            <p class="text-white font-medium"><?php echo htmlspecialchars($agent_info["prenom"] . " " . $agent_info["nom"]); ?></p>
                        </div>
                        <div>
                            <p class="text-gray-400 text-sm">Matricule</p>
                            <p class="text-white font-medium"><?php echo htmlspecialchars($agent_info["matricule"]); ?></p>
                        </div>
                        <div>
                            <p class="text-gray-400 text-sm">Grade</p>
                            <p class="text-white font-medium"><?php echo htmlspecialchars($agent_info["grade"]); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <?php if(isset($has_associated_data) && $has_associated_data): ?>
            <div class="bg-amber-900/20 border border-amber-500/20 p-4 rounded-lg mb-6">
                <div class="flex items-start">
                    <svg class="w-6 h-6 text-amber-500 mr-3 mt-0.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                    <div>
                        <h3 class="text-amber-500 font-medium">Attention</h3>
                        <p class="text-gray-300 mt-1">Cet agent a des rapports ou d'autres données associées. Si vous le supprimez, ces données seront anonymisées.</p>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <div class="bg-red-900/20 border border-red-500/20 p-4 rounded-lg mb-6">
                <div class="flex items-start">
                    <svg class="w-6 h-6 text-red-500 mr-3 mt-0.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                    <div>
                        <h3 class="text-red-500 font-medium">Avertissement</h3>
                        <p class="text-gray-300 mt-1">Vous êtes sur le point de supprimer définitivement cet agent du système. Cette action est irréversible.</p>
                    </div>
                </div>
            </div>
            
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?id=' . $id; ?>" method="post" class="space-y-4">
                <?php if(isset($has_associated_data) && $has_associated_data): ?>
                <div class="flex items-center mb-4">
                    <input type="hidden" name="force_delete" value="anonymize">
                    <input type="checkbox" id="confirm_anonymize" name="confirm_anonymize" class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-500 rounded" required>
                    <label for="confirm_anonymize" class="ml-2 block text-sm text-gray-300">Je comprends que les données associées à cet agent seront anonymisées</label>
                </div>
                <?php endif; ?>
                
                <div class="flex items-center mb-4">
                    <input type="checkbox" id="confirm_delete" name="confirm_delete" class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-500 rounded" required>
                    <label for="confirm_delete" class="ml-2 block text-sm text-gray-300">Je confirme vouloir supprimer définitivement cet agent</label>
                </div>
                
                <div class="flex justify-end space-x-3 pt-4 border-t border-gray-700">
                    <a href="index.php" class="btn btn-secondary">Annuler</a>
                    <button type="submit" class="btn btn-danger">
                        <svg class="w-5 h-5 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                        Supprimer définitivement
                    </button>
                </div>
            </form>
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